<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'stamp_goal' => 'integer',
            'request_ttl_minutes' => 'integer',
            'cooldown_seconds' => 'integer',
        ];
    }

    public function qrUrl(): string
    {
        return route('branch.qr', ['token' => $this->qr_token]);
    }
}
