<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Photo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Puts one incoming file, from an upload, a link or a ZIP, into a batch. */
class PhotoIntake
{
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    /** The file is moved, not copied, so a large set never needs twice its size on disk. */
    public function add(Batch $batch, string $file, string $name): ?Photo
    {
        // The content decides the type. The name and the browser's claim are not trusted
        $info = @getimagesize($file);
        $ext = $info ? (self::TYPES[$info[2]] ?? null) : null;
        if (! $ext || $info[0] < 64 || $info[1] < 64 || $info[0] * $info[1] > config('amarchobi.max_pixels')) {
            return null;
        }
        if (config('amarchobi.photo_limit') && $batch->photos()->count() >= Limits::photos()) {
            throw new RuntimeException('The limit is '.Limits::photos().' photos at a time.');
        }
        [$w, $h] = $info;
        if ($ext === 'jpg' && function_exists('exif_read_data')) {
            $turn = (@exif_read_data($file) ?: [])['Orientation'] ?? 1;
            if ($turn >= 5) {
                [$w, $h] = [$h, $w];
            }
        }
        $photo = $batch->photos()->create([
            'name' => $this->cleanName($name, $ext),
            'ext' => $ext,
            'width' => $w,
            'height' => $h,
            'bytes' => filesize($file),
        ]);
        $photo->setRelation('batch', $batch);
        $to = $photo->path('original');
        if (! @rename($file, $to) && ! File::copy($file, $to)) {
            $photo->delete();
            throw new RuntimeException('The server could not store the photo. Its disk may be full.');
        }

        return $photo;
    }

    public function isZip(string $file): bool
    {
        return file_get_contents($file, false, null, 0, 4) === "PK\x03\x04";
    }

    /** Entries are read one by one into new file names, so a crafted path inside the ZIP goes nowhere. */
    public function addZip(Batch $batch, string $file): int
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('ZIP support is off. Turn on extension=zip in php.ini.');
        }
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new RuntimeException('The ZIP file could not be opened.');
        }
        $max = Limits::fileBytes();
        $added = 0;
        $tmp = $batch->dir('incoming').DIRECTORY_SEPARATOR.Str::random(12);
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! $stat || $stat['size'] === 0 || $stat['size'] > $max || str_contains($stat['name'], '__MACOSX')
                    || ! preg_match('/\.(jpe?g|png|webp)$/i', $stat['name'])) {
                    continue;
                }
                Limits::needRoom($stat['size']);
                $in = $zip->getStreamIndex($i);
                $out = fopen($tmp, 'wb');
                $copied = $in ? stream_copy_to_stream($in, $out, $stat['size'] + 1) : 0;
                fclose($out);
                if ($in) {
                    fclose($in);
                }
                if ($copied === $stat['size'] && $this->add($batch, $tmp, basename(str_replace('\\', '/', $stat['name'])))) {
                    $added++;
                }
            }
        } finally {
            $zip->close();
            @unlink($tmp);
        }

        return $added;
    }

    private function cleanName(string $name, string $ext): string
    {
        $base = pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME);
        $base = trim(preg_replace('/[\x00-\x1f<>:"\/\\\\|?*]+/u', ' ', mb_scrub($base)) ?? '', ' .');

        return (Str::limit($base, 120, '') ?: 'photo').'.'.$ext;
    }
}
