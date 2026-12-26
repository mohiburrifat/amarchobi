<?php

namespace App\Console\Commands;

use App\Jobs\CleanBatch;
use App\Models\Batch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Resume extends Command
{
    protected $signature = 'amarchobi:resume';

    protected $description = 'Continue sets that were cut off when the computer or the worker stopped. Run it only while no worker is running';

    public function handle(): int
    {
        DB::table('jobs')->whereNotNull('reserved_at')->delete();
        foreach (Batch::where('status', 'working')->whereNull('files_deleted_at')->get() as $b) {
            if ($b->links) {
                // The link was still being read. Start that set again so nothing arrives twice
                $b->photos()->delete();
            }
            if ($b->links || $b->photos()->where('status', 'waiting')->exists() || glob($b->dir('zips').'/*.zip')) {
                $b->update(['status' => 'queued']);
                CleanBatch::dispatch($b->id);
                $this->info("Continuing a set of {$b->photos()->count()} photos");
            } else {
                $b->update(['status' => 'done', 'step' => null]);
            }
        }

        return self::SUCCESS;
    }
}
