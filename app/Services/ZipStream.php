<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sends many files as one ZIP without writing the ZIP to disk first. Photos are stored, not
 * compressed, so every byte position is known up front. That gives the browser an exact size
 * and lets it resume a broken download where it stopped.
 */
class ZipStream
{
    /** @var array<int, array{0: int, 1: string, 2: bool}> length, bytes or path, is a file */
    private array $parts = [];

    private int $at = 0;

    private string $central = '';

    private int $count = 0;

    private string $tag = '';

    /** @param string $crc eight hex digits */
    public function add(string $name, string $path, int $bytes, string $crc, int $time): void
    {
        $d = getdate($time);
        $dos = ((max(1980, $d['year']) - 1980) << 25) | ($d['mon'] << 21) | ($d['mday'] << 16) | ($d['hours'] << 11) | ($d['minutes'] << 5) | ($d['seconds'] >> 1);
        $sum = hexdec($crc);
        $big = $bytes >= 0xFFFFFFFF;
        $far = $this->at >= 0xFFFFFFFF;
        $size = $big ? 0xFFFFFFFF : $bytes;
        // flag 0x0800: the name is UTF-8, so Bangla file names survive
        $extra = $big ? pack('vvPP', 1, 16, $bytes, $bytes) : '';
        $local = pack('VvvvVVVVvv', 0x04034B50, 45, 0x0800, 0, $dos, $sum, $size, $size, strlen($name), strlen($extra)).$name.$extra;
        $wide = ($big ? pack('PP', $bytes, $bytes) : '').($far ? pack('P', $this->at) : '');
        $extra = $wide === '' ? '' : pack('vv', 1, strlen($wide)).$wide;
        $this->central .= pack('VvvvvVVVVvvvvvVV', 0x02014B50, 45, 45, 0x0800, 0, $dos, $sum, $size, $size, strlen($name), strlen($extra), 0, 0, 0, 0, $far ? 0xFFFFFFFF : $this->at).$name.$extra;
        $this->push($local, false, strlen($local));
        $this->push($path, true, $bytes);
        $this->count++;
        $this->tag = md5($this->tag.$name.$crc.$bytes);
    }

    private function push(string $v, bool $file, int $n): void
    {
        $this->parts[] = [$n, $v, $file];
        $this->at += $n;
    }

    public function response(Request $request, string $name): StreamedResponse
    {
        $start = $this->at;
        $len = strlen($this->central);
        $end = $this->central;
        if ($this->count >= 0xFFFF || $start >= 0xFFFFFFFF || $len >= 0xFFFFFFFF) {
            $end .= pack('VPvvVVPPPP', 0x06064B50, 44, 45, 45, 0, 0, $this->count, $this->count, $len, $start)
                .pack('VVPV', 0x07064B50, 0, $start + $len, 1);
        }
        $n = min($this->count, 0xFFFF);
        $end .= pack('VvvvvVVv', 0x06054B50, 0, 0, $n, $n, min($len, 0xFFFFFFFF), min($start, 0xFFFFFFFF), 0);
        $this->push($end, false, strlen($end));

        $total = $this->at;
        $etag = '"'.$this->tag.'"';
        $from = 0;
        $to = $total - 1;
        $status = 200;
        $headers = [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Accept-Ranges' => 'bytes',
            'ETag' => $etag,
            'Cache-Control' => 'private, no-transform',
            'X-Accel-Buffering' => 'no',
        ];
        $if = $request->headers->get('If-Range');
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) $request->headers->get('Range'), $m) && $m[0] !== 'bytes=-' && (! $if || $if === $etag)) {
            if ($m[1] === '') {
                $from = max(0, $total - (int) $m[2]);
            } else {
                $from = (int) $m[1];
                $to = $m[2] === '' ? $to : min($to, (int) $m[2]);
            }
            if ($from > $to) {
                return new StreamedResponse(fn () => null, 416, ['Content-Range' => "bytes */$total"]);
            }
            $status = 206;
            $headers['Content-Range'] = "bytes $from-$to/$total";
        }
        $headers['Content-Length'] = (string) ($to - $from + 1);

        return new StreamedResponse(fn () => $this->send($from, $to), $status, $headers);
    }

    private function send(int $from, int $to): void
    {
        @set_time_limit(0);
        while (ob_get_level()) {
            ob_end_clean();
        }
        $pos = 0;
        foreach ($this->parts as [$len, $v, $file]) {
            $a = max($from - $pos, 0);
            $b = min($to - $pos, $len - 1);
            $pos += $len;
            if ($a > $b) {
                if ($pos > $to) {
                    return;
                }

                continue;
            }
            if (! $file) {
                echo substr($v, $a, $b - $a + 1);

                continue;
            }
            $fh = @fopen($v, 'rb');
            if (! $fh) {
                return; // the browser sees a short download and offers to resume, instead of getting a broken ZIP
            }
            fseek($fh, $a);
            for ($left = $b - $a + 1; $left > 0; $left -= strlen($data)) {
                $data = fread($fh, min(1 << 20, $left));
                if ($data === false || $data === '') {
                    fclose($fh);

                    return;
                }
                echo $data;
                flush();
                if (connection_aborted()) {
                    fclose($fh);

                    return;
                }
            }
            fclose($fh);
        }
    }
}
