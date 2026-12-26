<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function place(): BelongsTo
    {
        return $this->belongsTo(IpPlace::class, 'ip', 'ip');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
