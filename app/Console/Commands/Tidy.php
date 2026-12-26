<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\Visit;
use Illuminate\Console\Command;

class Tidy extends Command
{
    protected $signature = 'amarchobi:tidy';

    protected $description = 'Delete expired photos and old visitor records';

    public function handle(): int
    {
        $n = 0;
        Batch::whereNull('files_deleted_at')->where('expires_at', '<', now())->whereNotIn('status', ['working'])
            ->each(function (Batch $b) use (&$n) {
                $b->deleteFiles();
                $n++;
            });
        // A set that says "working" long after it expired was cut off by a restart
        Batch::whereNull('files_deleted_at')->where('status', 'working')->where('expires_at', '<', now()->subHours(6))
            ->each(fn (Batch $b) => $b->deleteFiles());
        $old = now()->subDays(config('amarchobi.keep_visits_days'));
        $v = Visit::where('created_at', '<', $old)->delete();
        Batch::where('created_at', '<', $old)->whereNotNull('files_deleted_at')->delete();
        $this->info("Deleted the photos of $n sets and $v old visits.");

        return self::SUCCESS;
    }
}
