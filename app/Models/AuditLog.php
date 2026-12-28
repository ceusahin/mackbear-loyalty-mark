<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = ['id'];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(?User $actor, string $action, string $description, ?int $branchId = null): void
    {
        static::create([
            'actor_id' => $actor?->id,
            'branch_id' => $branchId ?? ($actor?->isStaff() ? $actor->branch_id : null),
            'action' => $action,
            'description' => mb_substr($description, 0, 500),
        ]);
    }
}
