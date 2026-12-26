<?php

namespace App\Jobs;

use App\Models\IpPlace;
use App\Services\SafeHttp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** City and country for one IP address, for the admin log. Looked up once per address. */
class FindPlace implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $ip) {}

    public function handle(SafeHttp $http): void
    {
        if (IpPlace::find($this->ip)) {
            return;
        }
        try {
            $r = json_decode($http->text('https://ipwho.is/'.rawurlencode($this->ip), 100_000), true) ?: [];
        } catch (Throwable) {
            return;
        }
        if ($r['success'] ?? false) {
            IpPlace::create([
                'ip' => $this->ip,
                'city' => mb_substr($r['city'] ?? '', 0, 100) ?: null,
                'region' => mb_substr($r['region'] ?? '', 0, 100) ?: null,
                'country' => mb_substr($r['country'] ?? '', 0, 100) ?: null,
                'network' => mb_substr($r['connection']['isp'] ?? '', 0, 150) ?: null,
            ]);
        }
    }
}
