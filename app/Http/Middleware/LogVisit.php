<?php

namespace App\Http\Middleware;

use App\Jobs\FindPlace;
use App\Models\Batch;
use App\Models\IpPlace;
use App\Models\Visit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LogVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** Runs after the page is sent, so logging never slows a visitor or breaks a page. */
    public function terminate(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200 || $request->expectsJson() || $request->user()) {
            return;
        }
        try {
            $ua = (string) $request->userAgent();
            [$device, $browser, $system] = self::agent($ua);
            $batch = $request->route('batch');
            $ref = $request->headers->get('referer');
            $ip = (string) $request->ip();
            Visit::create([
                'ip' => $ip,
                'path' => $batch ? '/b/…' : '/'.mb_substr(ltrim($request->path(), '/'), 0, 180),
                'referrer' => $ref && parse_url($ref, PHP_URL_HOST) !== $request->getHost() ? mb_substr($ref, 0, 300) : null,
                'device' => $device,
                'browser' => $browser,
                'system' => $system,
                'user_agent' => mb_substr($ua, 0, 400),
                'batch_id' => $batch instanceof Batch ? $batch->id : null,
            ]);
            $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            if ($public && config('amarchobi.ip_lookup') && ! IpPlace::whereKey($ip)->exists()) {
                FindPlace::dispatch($ip);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{0: string, 1: string, 2: string} */
    public static function agent(string $ua): array
    {
        $pick = function (array $rules) use ($ua) {
            foreach ($rules as $re => $name) {
                if (preg_match($re, $ua)) {
                    return $name;
                }
            }

            return 'Other';
        };
        $system = $pick(['/Android/' => 'Android', '/iPhone|iPad|iPod/' => 'iOS', '/Windows/' => 'Windows', '/Mac OS X/' => 'macOS', '/CrOS/' => 'ChromeOS', '/Linux/' => 'Linux']);
        $browser = $pick(['/bot|crawl|spider|curl|wget|python/i' => 'Bot', '/FBAN|FBAV/' => 'Facebook app', '/Instagram/' => 'Instagram app', '/Edg/' => 'Edge', '/OPR|Opera/' => 'Opera', '/SamsungBrowser/' => 'Samsung Internet', '/Firefox|FxiOS/' => 'Firefox', '/Chrome|CriOS/' => 'Chrome', '/Safari/' => 'Safari']);
        $device = $browser === 'Bot' ? 'Bot' : (preg_match('/iPad|Tablet|Android(?!.*Mobile)/', $ua) ? 'Tablet' : (preg_match('/Mobi|iPhone/', $ua) ? 'Phone' : 'Computer'));

        return [$device, $browser, $system];
    }
}
