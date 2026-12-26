<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class Batch extends Model
{
    protected $guarded = [];

    protected $casts = [
        'rights_confirmed_at' => 'datetime',
        'expires_at' => 'datetime',
        'files_deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $b) {
            $b->token ??= (string) Str::uuid();
            $b->expires_at ??= now()->addHours(config('amarchobi.keep_hours'));
        });
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function isBusy(): bool
    {
        return in_array($this->status, ['queued', 'working'], true);
    }

    public function dir(string $sub = ''): string
    {
        $dir = storage_path('app/private/batches/'.$this->token.($sub ? '/'.$sub : ''));
        // Three uploads arrive at once, so another request may create it first
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('The server could not create a folder for these photos.');
        }

        return $dir;
    }

    public function deleteFiles(): void
    {
        File::deleteDirectory(storage_path('app/private/batches/'.$this->token));
        $this->update(['files_deleted_at' => now(), 'links' => null]);
    }
}
