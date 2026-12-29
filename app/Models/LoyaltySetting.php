<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltySetting extends Model
{
    protected $guarded = ['id'];

    protected $fillable = [
        'stamp_goal',
        'starting_stamps',
        'reward_name',
        'request_ttl_minutes',
        'cooldown_seconds',
    ];

    protected function casts(): array
    {
        return [
            'stamp_goal' => 'integer',
            'starting_stamps' => 'integer',
            'request_ttl_minutes' => 'integer',
            'cooldown_seconds' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::findOrFail(1);
    }

    public static function lock(): self
    {
        return static::whereKey(1)->lockForUpdate()->firstOrFail();
    }
}
