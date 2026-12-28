<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'first_name', 'last_name', 'username', 'phone', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'auth_version'])]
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

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'cashier'], true);
    }

    public function canAccess(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->role !== 'cashier' || ($this->branch && $this->branch->is_active);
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
