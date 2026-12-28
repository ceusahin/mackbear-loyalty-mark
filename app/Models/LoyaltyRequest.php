<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'resolved_at' => 'datetime',
            'seen_at' => 'datetime',
            'stamp_cost' => 'integer',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'branch' => $this->branch->name,
            'customer' => $this->customer->name,
            'username' => $this->customer->username,
            'initials' => $this->customer->initials(),
            'stamps' => BranchStamp::balance((int) $this->user_id, (int) $this->branch_id),
            'goal' => (int) $this->branch->loyaltySettings()->stamp_goal,
            'stamp_cost' => $this->stamp_cost,
            'reward_name' => $this->reward_name,
            'reason' => $this->reason,
            'remaining_seconds' => max(0, $this->expires_at->getTimestamp() - now()->getTimestamp()),
            'created_at' => $this->created_at->format('H:i'),
        ];
    }
}
