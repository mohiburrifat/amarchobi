<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IpPlace extends Model
{
    protected $primaryKey = 'ip';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public function label(): string
    {
        return collect([$this->city, $this->region !== $this->city ? $this->region : null, $this->country])
            ->filter()->implode(', ') ?: 'Unknown';
    }
}
