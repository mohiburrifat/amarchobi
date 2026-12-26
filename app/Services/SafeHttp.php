<?php

namespace App\Services;

use RuntimeException;

/**
 * Downloads links that strangers paste. Every hop is resolved first and pinned to a public
 * address, so nobody can use the site to read this machine, the router or the office network.
 */
class SafeHttp
{
    /** @return array{type: string, name: ?string, url: string, bytes: int} */
    public function download(string $url, string $to, int $maxBytes): array
    {
        for ($hop = 0; $hop < 8; $hop++) {
            [$host, $port, $ips] = $this->check($url);
            $fh = fopen($to, 'wb');
            $head = [];
            $size = 0;
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RESOLVE => ["$host:$port:".implode(',', array_map(fn ($ip) => str_contains($ip, ':') ? "[$ip]" : $ip, $ips))],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_PROXY => '',
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 0, // large ZIPs take as long as they take, a stalled one is dropped below
                CURLOPT_LOW_SPEED_LIMIT => 500,
                CURLOPT_LOW_SPEED_TIME => 40,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AmarChobi/1.0',
                CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$head) {
                    if (str_contains($line, ':')) {
                        [$k, $v] = explode(':', $line, 2);
                        $head[strtolower(trim($k))] = trim($v);
                    }

                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => function ($c, $data) use ($fh, &$size, $maxBytes) {
                    $size += strlen($data);

                    return $size > $maxBytes ? 0 : fwrite($fh, $data);
                },
            ];
            if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }
            curl_setopt_array($ch, $opts);
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            fclose($fh);

            if ($size > $maxBytes) {
                throw new RuntimeException('One file behind the link is too large, or the server is short of disk space.');
            }
            if (! $ok) {
                throw new RuntimeException('The link did not answer'.($error ? " ($error)" : '').'.');
            }
            if ($code >= 300 && $code < 400 && isset($head['location'])) {
                $url = $this->join($url, $head['location']);

                continue;
            }
            if ($code !== 200) {
                throw new RuntimeException(in_array($code, [401, 403, 404], true)
                    ? 'The link is private or no longer exists. Set sharing to "Anyone with the link".'
                    : "The link answered with an error ($code).");
            }
            $name = null;
            $cd = $head['content-disposition'] ?? '';
            if (preg_match("/filename\*=UTF-8''([^;]+)/i", $cd, $m)) {
                $name = rawurldecode($m[1]);
            } elseif (preg_match('/filename="?([^";]+)"?/i', $cd, $m)) {
                $name = $m[1];
            }

            return ['type' => strtolower($head['content-type'] ?? ''), 'name' => $name, 'url' => $url, 'bytes' => $size];
        }

        throw new RuntimeException('The link redirects too many times.');
    }

    public function text(string $url, int $maxBytes = 80_000_000): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'saf');
        try {
            $this->download($url, $tmp, $maxBytes);

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /** @return array{0: string, 1: int, 2: string[]} */
    public function check(string $url): array
    {
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? '');
        $host = strtolower(trim($p['host'] ?? '', '[]'));
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! in_array($port, [80, 443], true) || isset($p['user'])) {
            throw new RuntimeException('That does not look like a normal web link.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            // IPv4 only. Every host this app needs has it, and it keeps the check simple
            $ips = gethostbynamel($host) ?: [];
        }
        if (! $ips) {
            throw new RuntimeException("The address $host could not be found.");
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new RuntimeException('That link points to a private network address.');
            }
        }

        return [$host, $port, $ips];
    }

    public static function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $n = ip2long($ip);
        foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 4]] as [$net, $bits]) {
            if (($n >> (32 - $bits)) === (ip2long($net) >> (32 - $bits))) {
                return false;
            }
        }

        return true;
    }

    private function join(string $base, string $to): string
    {
        if (preg_match('#^https?://#i', $to)) {
            return $to;
        }
        $p = parse_url($base);
        if (str_starts_with($to, '//')) {
            return $p['scheme'].':'.$to;
        }
        $root = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');

        return str_starts_with($to, '/') ? $root.$to : $root.rtrim(dirname($p['path'] ?? '/'), '/\\').'/'.$to;
    }
}
