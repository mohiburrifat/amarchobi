<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Photo extends Model
{
    protected $guarded = [];

    protected $casts = ['boxes' => 'array', 'clean_bytes' => 'integer'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** kind: original, clean, before, after, thumb */
    public function path(string $kind): string
    {
        $ext = in_array($kind, ['original', 'clean'], true) ? $this->ext : 'jpg';

        return $this->batch->dir($kind).DIRECTORY_SEPARATOR.$this->id.'.'.$ext;
    }

    public function shape(): string
    {
        return $this->width >= $this->height ? 'wide' : 'tall';
    }

    public function downloadName(): string
    {
        return pathinfo($this->name, PATHINFO_FILENAME).'.'.$this->ext;
    }

    public function forPage(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'note' => $this->note,
            'boxes' => $this->boxes ?? [],
            'w' => $this->width,
            'h' => $this->height,
            'v' => $this->updated_at?->getTimestampMs() ?? 0,
        ];
    }
}
