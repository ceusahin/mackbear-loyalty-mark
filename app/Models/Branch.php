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

    public function loyaltySettings(?LoyaltySetting $defaults = null): LoyaltySetting
    {
        $defaults ??= LoyaltySetting::current();
        $settings = $defaults->replicate();
        foreach (['stamp_goal', 'reward_name', 'request_ttl_minutes', 'cooldown_seconds'] as $field) {
            $settings->{$field} = $this->{$field} ?? $defaults->{$field};
        }

        return $settings;
    }

    public function qrUrl(): string
    {
        return route('branch.qr', ['token' => $this->qr_token]);
    }
}
