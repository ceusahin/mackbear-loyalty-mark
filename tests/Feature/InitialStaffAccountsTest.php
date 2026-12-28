<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Support\InitialStaffAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InitialStaffAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_creates_main_admin_and_staff_for_each_branch(): void
    {
        $this->assertDatabaseCount('users', 5);

        $accounts = [
            ['baesdigital', 'HAKO123BATU', 'admin', null],
            ['serdivan.yonetici', 'Mackbear123!', 'admin', 'serdivan'],
            ['serdivan.kasiyer', 'Mackbear123!', 'cashier', 'serdivan'],
            ['cark.yonetici', 'Mackbear123!', 'admin', 'cark'],
            ['cark.kasiyer', 'Mackbear123!', 'cashier', 'cark'],
        ];

        foreach ($accounts as [$username, $password, $role, $slug]) {
            $user = User::where('username', $username)->firstOrFail();
            $this->assertSame($role, $user->role);
            $this->assertTrue($user->is_active);
            if ($slug === null) {
                $this->assertTrue($user->isMainAdmin());
            } else {
                $this->assertSame(Branch::where('slug', $slug)->value('id'), $user->branch_id);
            }

            $this->post('/panel/giris', ['login' => $username, 'password' => $password])
                ->assertRedirect('/panel');
            $this->assertAuthenticatedAs($user);
            $this->post('/cikis');
        }
    }

    public function test_initial_account_creation_preserves_changed_passwords(): void
    {
        $cashier = User::where('username', 'serdivan.kasiyer')->firstOrFail();
        $cashier->password = 'ChangedPassword123!';
        $cashier->save();

        InitialStaffAccounts::create();

        $this->assertDatabaseCount('users', 5);
        $this->assertTrue(Hash::check('ChangedPassword123!', $cashier->fresh()->password));
    }

    public function test_default_admin_can_initialize_an_empty_database_from_the_panel(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('users')->delete();
        DB::table('branches')->delete();
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            Schema::drop($table);
        }
        Schema::enableForeignKeyConstraints();

        config(['auth.initial_admin.username' => 'admin', 'auth.initial_admin.password' => null]);

        $this->post('/panel/giris', ['login' => 'baesdigital', 'password' => 'HAKO123BATU'])
            ->assertRedirect('/panel')
            ->assertSessionHasNoErrors();

        $admin = User::where('username', 'baesdigital')->firstOrFail();
        $this->assertAuthenticatedAs($admin);
        $this->assertSame(5, DB::table('users')->count());
        $this->get('/panel')->assertOk();
    }
}
