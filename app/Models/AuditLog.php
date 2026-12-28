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

    public static function record(?User $actor, string $action, string $description): void
    {
        static::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'description' => mb_substr($description, 0, 500),
        ]);
    }
}
