<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchStamp extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stamps' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public static function attach(int $userId, int $branchId): self
    {
        return static::firstOrCreate(
            ['user_id' => $userId, 'branch_id' => $branchId],
            ['stamps' => 0],
        );
    }

    public static function balance(int $userId, int $branchId): int
    {
        return (int) static::where('user_id', $userId)->where('branch_id', $branchId)->value('stamps');
    }
}
