<?php

namespace App\Services;

use RuntimeException;

/** Every size limit in one place. 0 in .env means no limit. */
class Limits
{
    public static function photos(): int
    {
        return config('amarchobi.photo_limit') ?: PHP_INT_MAX;
    }

    public static function fileBytes(): int
    {
        $mb = config('amarchobi.file_limit_mb');

        return $mb ? $mb * 1048576 : PHP_INT_MAX;
    }

    /** Room that may still be filled. */
    public static function room(): int
    {
        $free = @disk_free_space(storage_path());

        return $free === false ? PHP_INT_MAX : max(0, (int) $free - config('amarchobi.keep_free_mb') * 1048576);
    }

    public static function needRoom(int $bytes): void
    {
        if ($bytes > self::room()) {
            throw new RuntimeException('The server is running out of disk space. Delete older sets or free some space, then try again.');
        }
    }

    /** Uploads travel in pieces, so php.ini never limits the size of a file, only the size of a piece. */
    public static function piece(): int
    {
        $bytes = function (string $v): int {
            $n = (int) $v;

            return match (strtolower(substr(trim($v), -1))) {
                'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n,
            } ?: PHP_INT_MAX;
        };
        $php = min($bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size')) - 65536);

        return max(262144, min($php, 8 << 20));
    }
}
