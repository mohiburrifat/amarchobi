<?php

namespace App\Jobs;

use App\Models\Batch;
use App\Services\Engine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Removes the areas a visitor marked, or confirmed, by hand. */
class CleanMarked implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 0;

    /** @param array<int, array> $marks photo id => boxes */
    public function __construct(public int $batchId, public array $marks, public bool $whole = false) {}

    public function handle(Engine $engine): void
    {
        $batch = Batch::find($this->batchId);
        if (! $batch || $batch->files_deleted_at) {
            return;
        }
        $photos = $batch->photos()->whereKey(array_keys($this->marks))->get()
            ->each(fn ($p) => $p->setAttribute('marked', $this->marks[$p->id]));
        $batch->update(['status' => 'working', 'step' => 'removing', 'done' => 0, 'total' => $photos->count()]);
        try {
            $engine->run($batch, $photos, 'manual', $this->whole);
        } catch (RuntimeException $e) {
            Log::error('Marked pass failed', ['batch' => $batch->id, 'error' => $e->getMessage()]);
        }
        $batch->update(['status' => 'done', 'step' => null]);
    }

    public function failed(?Throwable $e): void
    {
        Batch::whereKey($this->batchId)->update(['status' => 'done', 'step' => null]);
    }
}
