<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Photo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Runs engine/cleaner.py and copies its progress into the database. */
class Engine
{
    public static function python(): string
    {
        if ($set = config('amarchobi.python')) {
            return $set;
        }
        foreach (['engine/.venv/Scripts/python.exe', 'engine/.venv/bin/python'] as $p) {
            if (is_file(base_path($p))) {
                return base_path($p);
            }
        }

        return PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
    }

    /** @param iterable<Photo> $photos */
    public function run(Batch $batch, iterable $photos, string $mode, bool $whole = false): void
    {
        $list = [];
        $byId = [];
        foreach ($photos as $p) {
            $p->setRelation('batch', $batch);
            $byId[$p->id] = $p;
            $again = $mode === 'manual' && $p->status === 'cleaned' && is_file($p->path('clean'));
            $list[] = [
                'id' => $p->id,
                'src' => $again ? $p->path('clean') : $p->path('original'),
                'out' => $p->path('clean'),
                'before' => $p->path('before'),
                'preview' => $p->path('after'),
                'thumb' => $p->path('thumb'),
            ] + ($mode === 'auto' && $p->status !== 'waiting' ? ['skip' => true] : []) + ($mode === 'manual' ? ['boxes' => $p->getAttribute('marked'), 'whole' => $whole] : []);
        }
        if (! $list) {
            return;
        }
        $file = $batch->dir().DIRECTORY_SEPARATOR.'job-'.Str::random(8).'.json';
        file_put_contents($file, json_encode(['mode' => $mode, 'photos' => $list], JSON_THROW_ON_ERROR));

        $process = new Process([self::python(), base_path('engine/cleaner.py'), $file], base_path('engine'), ['PYTHONUTF8' => '1', 'PYTHONIOENCODING' => 'utf-8']);
        $process->setTimeout(null);
        $process->setIdleTimeout(900);
        $rest = '';
        $finished = false;
        $read = function (string $line) use ($batch, $byId, &$finished) {
            $m = json_decode($line, true);
            match ($m['type'] ?? null) {
                'step' => $batch->update(['step' => $m['step'], 'done' => $m['done'], 'total' => $m['total']]),
                'photo' => $this->save($byId[$m['id']], $m),
                'done' => $finished = true,
                default => null,
            };
        };
        try {
            $process->run(function ($type, $data) use (&$rest, $read) {
                if ($type !== Process::OUT) {
                    return;
                }
                $rest .= $data;
                while (($at = strpos($rest, "\n")) !== false) {
                    $read(trim(substr($rest, 0, $at)));
                    $rest = substr($rest, $at + 1);
                }
            });
        } finally {
            @unlink($file);
        }
        if (! $finished) {
            Log::error('Engine stopped early', ['exit' => $process->getExitCode(), 'error' => Str::limit($process->getErrorOutput(), 3000)]);
            throw new RuntimeException('The photo engine stopped before it finished. Its message is in storage/logs/laravel.log.');
        }
    }

    private function save(Photo $photo, array $m): void
    {
        if (isset($m['error'])) {
            Log::warning('Photo failed', ['photo' => $photo->id, 'error' => $m['error']]);
        }
        $manual = $photo->getAttribute('marked') !== null;
        unset($photo->marked);
        // A hand-marked pass that fails must not undo an earlier good result
        if ($manual && $m['status'] !== 'cleaned') {
            $photo->update(['note' => $m['note'] ?? null, 'updated_at' => now()]);

            return;
        }
        $photo->update([
            'status' => $m['status'],
            'note' => $m['note'] ?? null,
            'boxes' => $manual && $photo->status === 'cleaned' ? array_merge($photo->boxes ?? [], $m['boxes']) : ($m['boxes'] ?? null),
            'updated_at' => now(),
        ] + (isset($m['crc']) ? ['crc' => $m['crc'], 'clean_bytes' => $m['bytes']] : []));
    }
}
