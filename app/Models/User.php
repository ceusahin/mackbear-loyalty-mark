<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'first_name', 'last_name', 'username', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'auth_version', 'phone'])]
class User extends Authenticatable
{
    use Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'stamps' => 'integer',
            'auth_version' => 'integer',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isMainAdmin(): bool
    {
        return $this->isAdmin() && $this->branch_id === null;
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'cashier'], true);
    }

    public function managesBranch(int $branchId): bool
    {
        return $this->isMainAdmin() || ($this->isStaff() && $this->branch_id !== null && (int) $this->branch_id === $branchId);
    }

    public function branchStamps()
    {
        return $this->hasMany(BranchStamp::class);
    }

    public function canAccess(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return ! $this->isStaff() || $this->isMainAdmin() || ($this->branch && $this->branch->is_active);
    }

    public function homeRoute(): string
    {
        return $this->isStaff() ? 'panel.dashboard' : 'customer.stamps';
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name ?? $this->name, 0, 1).mb_substr($this->last_name ?? '', 0, 1), 'UTF-8');
    }

    public function revokeSessions(): void
    {
        $this->auth_version = ((int) $this->auth_version) + 1;
        $this->setRememberToken(Str::random(60));
        $this->save();
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }
}
