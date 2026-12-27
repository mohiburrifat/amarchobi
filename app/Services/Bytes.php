<?php

namespace App\Services;

class Bytes
{
    /**
     * A file size in words, without PHP's intl extension.
     *
     * Laravel's Number::fileSize() needs ext-intl, which XAMPP ships switched off,
     * so the admin page died on a stock Windows install.
     */
    public static function say(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $n = max(0, (float) $bytes);
        $at = 0;
        while ($n >= 1024 && $at < count($units) - 1) {
            $n /= 1024;
            $at++;
        }

        return ($at >= 3 ? number_format($n, 1) : number_format($n)).' '.$units[$at];
    }
}
