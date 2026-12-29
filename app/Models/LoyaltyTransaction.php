<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyTransaction extends Model
{
    protected $guarded = ['id'];

    /** @var list<string> */
    public const STAMP_TYPES = ['stamp', 'starting'];

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function reversal()
    {
        return $this->hasOne(self::class, 'reversed_transaction_id');
    }

    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => (int) $this->amount,
            'description' => $this->description,
            'branch' => $this->branch?->name ?? 'Mackbear',
            'date' => $this->created_at->format('d.m.Y H:i'),
        ];
    }
}
