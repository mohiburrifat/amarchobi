<?php

namespace App\Jobs;

use App\Models\Batch;
use App\Services\Engine;
use App\Services\LinkFetcher;
use App\Services\PhotoIntake;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CleanBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 0;

    public function __construct(public int $batchId) {}

    public function handle(LinkFetcher $links, PhotoIntake $intake, Engine $engine): void
    {
        $batch = Batch::find($this->batchId);
        if (! $batch || $batch->files_deleted_at) {
            return;
        }
        $batch->update(['status' => 'working', 'expires_at' => now()->addDays(30), 'step' => $batch->source === 'link' ? 'fetching' : 'reading', 'done' => 0, 'total' => $batch->photos()->count()]);
        try {
            if ($batch->source === 'link') {
                $links->fetch($batch, fn ($done, $total) => $batch->update(['done' => $done, 'total' => $total]));
            } else {
                foreach (File::glob($batch->dir('zips').'/*.zip') as $zip) {
                    $intake->addZip($batch, $zip);
                    File::delete($zip);
                }
            }
            // Finished photos go along after a restart, because the logo is learned from the whole set
            $photos = $batch->photos()->orderBy('id')->get();
            if ($photos->isEmpty()) {
                throw new RuntimeException('No JPG, PNG or WebP photos were found.');
            }
            $engine->run($batch, $photos, 'auto');
            $batch->update(['status' => 'done', 'step' => null, 'links' => null, 'expires_at' => now()->addHours(config('amarchobi.keep_hours'))]);
        } catch (RuntimeException $e) {
            $batch->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'expires_at' => now()->addHours(config('amarchobi.keep_hours'))]);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Batch failed', ['batch' => $this->batchId, 'error' => $e?->getMessage()]);
        Batch::whereKey($this->batchId)->update(['status' => 'failed', 'error' => 'Something went wrong on our side. Try again.']);
    }
}
