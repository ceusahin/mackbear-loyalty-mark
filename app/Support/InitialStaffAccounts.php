<?php

namespace App\Support;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InitialStaffAccounts
{
    public const ADMIN_USERNAME = 'baesdigital';

    public const ADMIN_PASSWORD_HASH = '$2y$12$IljTNT4wdbgDB6FOZkm86.opicLmUqlaFs4dWFrfVHcQe/CMCnLqq';

    public const STAFF_PASSWORD_HASH = '$2y$12$aSofSr.cT809er9MFnRMyeT3vHfu/R1O2Vask9CAuqY7UAfO7NMo2';

    public static function create(): void
    {
        DB::transaction(function () {
            app(DatabaseSeeder::class)->run();

            self::createAccount(self::ADMIN_USERNAME, 'Mackbear', 'Yönetici', 'admin', null, self::ADMIN_PASSWORD_HASH);

            foreach (DB::table('branches')->orderBy('id')->get() as $branch) {
                $prefix = strtolower((string) $branch->slug);
                if (! preg_match('/^[a-z]/', $prefix)) {
                    $prefix = 'sube.'.$prefix;
                }

                self::createAccount(
                    substr($prefix, 0, 30 - strlen('.yonetici')).'.yonetici',
                    (string) $branch->name,
                    'Yönetici',
                    'admin',
                    (int) $branch->id,
                    self::STAFF_PASSWORD_HASH,
                );
                self::createAccount(
                    substr($prefix, 0, 30 - strlen('.kasiyer')).'.kasiyer',
                    (string) $branch->name,
                    'Kasiyer',
                    'cashier',
                    (int) $branch->id,
                    self::STAFF_PASSWORD_HASH,
                );
            }
        });
    }

    private static function createAccount(string $username, string $firstName, string $lastName, string $role, ?int $branchId, string $passwordHash): void
    {
        $existing = DB::table('users')->where('username', $username)->first();
        if ($existing) {
            $existingBranch = $existing->branch_id === null ? null : (int) $existing->branch_id;
            if ($existing->role !== $role || $existingBranch !== $branchId) {
                throw new RuntimeException("{$username} kullanıcı adı farklı bir hesap tarafından kullanılıyor.");
            }

            return;
        }

        DB::table('users')->insert([
            'name' => $firstName.' '.$lastName,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'username' => $username,
            'password' => $passwordHash,
            'role' => $role,
            'branch_id' => $branchId,
            'is_active' => true,
            'auth_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
