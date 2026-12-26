<?php

namespace App\Http\Controllers;

use App\Jobs\CleanBatch;
use App\Jobs\CleanMarked;
use App\Models\Batch;
use App\Models\Photo;
use App\Services\Limits;
use App\Services\LinkFetcher;
use App\Services\PhotoIntake;
use App\Services\ZipStream;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BatchController extends Controller
{
    public function home()
    {
        return view('home', ['limits' => ['count' => config('amarchobi.photo_limit'), 'file' => config('amarchobi.file_limit_mb') * 1048576, 'piece' => Limits::piece()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source' => 'required|in:upload,link',
            'rights' => 'accepted',
            'links' => 'required_if:source,link|nullable|string|max:5000000',
        ], [
            'rights.accepted' => 'Tick the box to say the photos are yours to edit.',
            'links.required_if' => 'Paste at least one link.',
        ]);
        if ($data['source'] === 'link' && ! LinkFetcher::split($data['links'])) {
            throw ValidationException::withMessages(['links' => 'Links start with https://']);
        }
        $batch = Batch::create([
            'source' => $data['source'],
            'links' => $data['source'] === 'link' ? $data['links'] : null,
            'ip' => $request->ip(),
            'rights_confirmed_at' => now(),
            'status' => $data['source'] === 'link' ? 'queued' : 'open',
        ]);
        if ($data['source'] === 'link') {
            CleanBatch::dispatch($batch->id);
        }

        return response()->json([
            'page' => route('batch.show', $batch),
            'upload' => route('batch.upload', $batch),
            'start' => route('batch.start', $batch),
        ], 201);
    }

    /**
     * One piece of one file. Files of any size arrive this way, so php.ini limits do not matter,
     * and a piece that gets lost is sent again without repeating the rest.
     */
    public function upload(Request $request, Batch $batch, PhotoIntake $intake): JsonResponse
    {
        abort_unless($batch->status === 'open', 409, 'This set has already started.');
        $data = $request->validate([
            'piece' => 'required|file',
            'key' => ['required', 'regex:/^[a-z0-9]{8,40}$/'],
            'name' => 'required|string|max:500',
            'at' => 'required|integer|min:0',
            'size' => 'required|integer|min:1',
        ], ['piece.*' => 'Part of a file did not arrive. Try again.']);
        [$at, $size] = [(int) $data['at'], (int) $data['size']];
        $zip = (bool) preg_match('/\.zip$/i', $data['name']);
        abort_if(! $zip && $size > Limits::fileBytes(), 422, 'This photo is too large.');

        $part = $batch->dir('incoming').DIRECTORY_SEPARATOR.$data['key'];
        if (is_file("$part.ok")) {
            return response()->json(['at' => $size]); // finished before, only the answer was lost
        }
        $have = is_file("$part.part") ? filesize("$part.part") : 0;
        if ($have < $at) {
            return response()->json(['at' => $have]); // the browser continues from here
        }
        if (Limits::room() < $request->file('piece')->getSize()) {
            abort(507, 'The server is running out of disk space. Delete older sets or free some space, then try again.');
        }
        $in = fopen($request->file('piece')->getRealPath(), 'rb');
        $out = fopen("$part.part", 'c+b');
        ftruncate($out, $at);
        fseek($out, $at);
        $wrote = stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, "$part.part");
        if ($wrote !== $request->file('piece')->getSize()) {
            abort(507, 'The server could not store the file. Its disk may be full.');
        }
        if ($at + $wrote < $size) {
            return response()->json(['at' => $at + $wrote]);
        }

        try {
            if ($intake->isZip("$part.part")) {
                rename("$part.part", $batch->dir('zips').DIRECTORY_SEPARATOR.$data['key'].'.zip');
            } elseif (! $intake->add($batch, "$part.part", $data['name'])) {
                @unlink("$part.part");
                abort(422, 'Not a JPG, PNG or WebP photo.');
            }
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (RuntimeException $e) {
            @unlink("$part.part");
            abort(422, $e->getMessage());
        }
        touch("$part.ok");

        return response()->json(['at' => $size]);
    }

    public function start(Batch $batch): JsonResponse
    {
        $ready = $batch->photos()->exists() || glob($batch->dir('zips').'/*.zip');
        abort_unless($ready, 422, 'No photos arrived.');
        if (Batch::whereKey($batch->id)->where('status', 'open')->update(['status' => 'queued'])) {
            File::deleteDirectory($batch->dir('incoming'));
            CleanBatch::dispatch($batch->id);
        }

        return response()->json(['page' => route('batch.show', $batch)]);
    }

    public function show(Batch $batch)
    {
        if ($batch->files_deleted_at || $batch->expires_at->isPast()) {
            return response()->view('gone', [], 410);
        }

        return view('batch', ['batch' => $batch, 'state' => $this->state($batch)]);
    }

    /** ?since= sends only the photos that changed, so following a set of thousands stays light. */
    public function status(Request $request, Batch $batch): JsonResponse
    {
        abort_if($batch->files_deleted_at !== null, 410);

        return response()->json($this->state($batch, $request->integer('since')));
    }

    private function state(Batch $batch, int $since = 0): array
    {
        return [
            'now' => now()->getTimestamp() - 1,
            'status' => $batch->status,
            'step' => $batch->step,
            'done' => $batch->done,
            'total' => $batch->total,
            'error' => $batch->error,
            'ahead' => $batch->status === 'queued' ? Batch::where('id', '<', $batch->id)->whereIn('status', ['queued', 'working'])->count() : 0,
            'photos' => $batch->photos()->when($since, fn ($p) => $p->where('updated_at', '>=', Carbon::createFromTimestamp($since, config('app.timezone'))))
                ->orderBy('id')->get()->map->forPage(),
        ];
    }

    public function mark(Request $request, Batch $batch): JsonResponse
    {
        abort_if($batch->isBusy(), 409, 'Wait until the current photos are finished.');
        abort_if($batch->files_deleted_at !== null, 410);
        $data = $request->validate([
            'photo' => 'required|integer',
            'boxes' => 'required|array|min:1|max:6',
            'boxes.*.x' => 'required|numeric|between:0,1',
            'boxes.*.y' => 'required|numeric|between:0,1',
            'boxes.*.w' => 'required|numeric|between:0.004,1',
            'boxes.*.h' => 'required|numeric|between:0.004,1',
            'whole' => 'boolean',
            'all' => 'boolean',
        ]);
        $photo = $batch->photos()->findOrFail($data['photo']);
        abort_if($photo->status === 'refused', 422, $photo->note ?? '');
        $boxes = array_map(fn ($b) => array_map(floatval(...), array_intersect_key($b, array_flip(['x', 'y', 'w', 'h']))), $data['boxes']);

        $targets = collect([$photo]);
        if ($request->boolean('all')) {
            $same = $photo->status === 'cleaned' ? ['cleaned'] : ['check', 'none'];
            $targets = $batch->photos()->whereIn('status', $same)->get()->filter(fn (Photo $p) => $p->shape() === $photo->shape());
        }
        $area = fn (array $list) => array_sum(array_map(fn ($b) => $b['w'] * $b['h'], $list));
        $marks = [];
        foreach ($targets as $p) {
            $before = $p->status === 'cleaned' ? $area($p->boxes ?? []) : 0;
            if ($before + $area($boxes) <= config('amarchobi.max_marked') * ($before > 0 ? 1.5 : 1)) {
                $marks[$p->id] = $boxes;
            }
        }
        abort_unless($marks, 422, 'That area is too large. Mark only the logo.');

        return $this->sendMarks($batch, $marks, $request->boolean('whole'));
    }

    /** "Yes, those are logos" for every photo with a suggestion. */
    public function confirm(Batch $batch): JsonResponse
    {
        abort_if($batch->isBusy(), 409, 'Wait until the current photos are finished.');
        abort_if($batch->files_deleted_at !== null, 410);
        $marks = $batch->photos()->where('status', 'check')->get()->mapWithKeys(fn ($p) => [$p->id => $p->boxes])->filter()->all();
        abort_unless($marks, 422, 'Nothing is waiting for a check.');

        return $this->sendMarks($batch, $marks, false);
    }

    private function sendMarks(Batch $batch, array $marks, bool $whole): JsonResponse
    {
        $batch->update(['status' => 'queued', 'step' => 'removing', 'done' => 0, 'total' => count($marks)]);
        CleanMarked::dispatch($batch->id, $marks, $whole);

        return response()->json($this->state($batch->fresh()));
    }

    public function image(Batch $batch, Photo $photo, string $kind)
    {
        $file = $photo->path($kind);
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function download(Batch $batch, Photo $photo)
    {
        abort_unless($photo->status === 'cleaned' && is_file($photo->path('clean')), 404);

        return response()->download($photo->path('clean'), $photo->downloadName());
    }

    public function downloadAll(Request $request, Batch $batch)
    {
        abort_if($batch->isBusy(), 409, 'Wait until the photos are finished.');
        abort_if($batch->files_deleted_at !== null, 410);
        @set_time_limit(0);
        $zip = new ZipStream;
        $used = [];
        foreach ($batch->photos()->where('status', 'cleaned')->orderBy('id')->lazy(500) as $p) {
            $p->setRelation('batch', $batch);
            $path = $p->path('clean');
            $bytes = @filesize($path);
            if (! $bytes) {
                continue;
            }
            if (! $p->crc || $p->clean_bytes !== $bytes) {
                $p->timestamps = false;
                $p->update(['crc' => hash_file('crc32b', $path), 'clean_bytes' => $bytes]);
            }
            $name = $p->downloadName();
            for ($n = 2; isset($used[mb_strtolower($name)]); $n++) {
                $name = pathinfo($p->name, PATHINFO_FILENAME)." ($n).".$p->ext;
            }
            $used[mb_strtolower($name)] = true;
            $zip->add($name, $path, $bytes, $p->crc, $p->created_at->getTimestamp());
        }
        abort_unless($used, 404);

        return $zip->response($request, 'photos-without-logo.zip');
    }

    public function destroy(Batch $batch): JsonResponse
    {
        abort_if($batch->isBusy(), 409, 'Wait until the current photos are finished.');
        $batch->deleteFiles();

        return response()->json(['page' => route('home')]);
    }
}
