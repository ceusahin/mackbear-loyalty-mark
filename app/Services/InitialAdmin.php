<?php

namespace App\Services;

use App\Models\User;
use App\Support\InitialStaffAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class InitialAdmin
{
    /** @return array{username: string, first_name: string, last_name: string, password: string, hashed: bool}|null */
    public static function credentials(): ?array
    {
        $file = storage_path('initial-admin.json');
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && ! empty($data['username']) && ! empty($data['password_hash'])) {
                return [
                    'username' => (string) $data['username'],
                    'first_name' => (string) ($data['first_name'] ?? 'Mackbear'),
                    'last_name' => (string) ($data['last_name'] ?? 'Yönetici'),
                    'password' => (string) $data['password_hash'],
                    'hashed' => true,
                ];
            }
        }

        $password = (string) config('auth.initial_admin.password');
        if ($password === '') {
            return [
                'username' => InitialStaffAccounts::ADMIN_USERNAME,
                'first_name' => 'Mackbear',
                'last_name' => 'Yönetici',
                'password' => InitialStaffAccounts::ADMIN_PASSWORD_HASH,
                'hashed' => true,
            ];
        }

        return [
            'username' => mb_strtolower(trim((string) config('auth.initial_admin.username', 'admin'))),
            'first_name' => 'Mackbear',
            'last_name' => 'Yönetici',
            'password' => $password,
            'hashed' => false,
        ];
    }

    public static function check(string $username, string $password): bool
    {
        $credentials = self::credentials();
        if (! $credentials || ! hash_equals($credentials['username'], $username)) {
            return false;
        }

        return $credentials['hashed']
            ? Hash::check($password, $credentials['password'])
            : hash_equals($credentials['password'], $password);
    }

    public static function fingerprint(): ?string
    {
        $credentials = self::credentials();

        return $credentials
            ? hash_hmac('sha256', $credentials['username']."\0".$credentials['password'], (string) config('app.key'))
            : null;
    }

    public static function authenticated(Request $request): bool
    {
        $fingerprint = self::fingerprint();
        $stored = $request->session()->get('initial_admin');

        return $fingerprint !== null && is_string($stored) && hash_equals($fingerprint, $stored);
    }

    public static function virtualUser(): User
    {
        $credentials = self::credentials();
        $user = new User;
        $user->setRawAttributes([
            'name' => $credentials['first_name'].' '.$credentials['last_name'],
            'first_name' => $credentials['first_name'],
            'last_name' => $credentials['last_name'],
            'username' => $credentials['username'],
            'role' => 'admin',
            'branch_id' => null,
            'is_active' => true,
            'auth_version' => 1,
        ]);

        return $user;
    }

    public static function create(): User
    {
        $credentials = self::credentials();
        if (! $credentials) {
            throw new \RuntimeException('Genel yönetici hesabı tanımlanmamış.');
        }

        $existing = User::where('username', $credentials['username'])->first();
        if ($existing && $existing->isMainAdmin()) {
            return $existing;
        }

        $id = DB::table('users')->insertGetId([
            'name' => $credentials['first_name'].' '.$credentials['last_name'],
            'first_name' => $credentials['first_name'],
            'last_name' => $credentials['last_name'],
            'username' => $credentials['username'],
            'password' => $credentials['hashed'] ? $credentials['password'] : Hash::make($credentials['password']),
            'role' => 'admin',
            'branch_id' => null,
            'is_active' => true,
            'auth_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    public static function forget(): void
    {
        foreach (['initial-admin.json', 'install-key.txt'] as $name) {
            $file = storage_path($name);
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
