<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Services\InitialAdmin;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $username, string $role, ?int $branchId = null): User
    {
        $user = new User([
            'name' => $username.' Kisi',
            'first_name' => $username,
            'last_name' => 'Kisi',
            'username' => $username,
            'password' => 'Password123!',
        ]);
        $user->role = $role;
        $user->branch_id = $branchId;
        $user->save();

        return $user;
    }

    private function loginAs(User $user): void
    {
        $this->post('/giris', ['login' => $user->username, 'password' => 'Password123!'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_main_admin_runs_only_pending_migrations_and_preserves_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->user('admin', 'admin');
        $branch = Branch::where('slug', 'serdivan')->firstOrFail();
        $branch->update(['name' => 'Özel Serdivan']);

        $migration = require database_path('migrations/2026_12_28_134935_add_default_branch_id_to_users_table.php');
        $migration->down();
        DB::table('migrations')->where('migration', '2026_12_28_134935_add_default_branch_id_to_users_table')->delete();

        $this->loginAs($admin);
        $this->get('/panel')->assertOk()->assertSee('Database Migration');
        $this->get('/panel/database-migration')->assertOk()
            ->assertViewHas('pendingCount', 1)
            ->assertSee('2026_12_28_134935_add_default_branch_id_to_users_table');

        $this->post('/panel/database-migration')->assertRedirect('/panel/database-migration')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '1 migration başarıyla çalıştırıldı.');

        $this->assertTrue(Schema::hasColumn('users', 'default_branch_id'));
        $this->assertSame('Özel Serdivan', $branch->fresh()->name);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'database.migrated']);

        $this->post('/panel/database-migration')->assertSessionHas('success', 'Veritabanı güncel. Çalıştırılacak migration yok.');
        $this->get('/panel/database-migration')->assertOk()->assertViewHas('pendingCount', 0);
    }

    public function test_other_users_cannot_access_or_run_migrations(): void
    {
        $this->seed(DatabaseSeeder::class);
        $branch = Branch::firstOrFail();
        $this->user('admin', 'admin');

        $this->get('/panel/database-migration')->assertRedirect('/panel/giris');
        $this->post('/panel/database-migration')->assertRedirect();

        foreach ([
            $this->user('branchadmin', 'admin', $branch->id),
            $this->user('cashier', 'cashier', $branch->id),
            $this->user('customer', 'customer'),
        ] as $user) {
            $this->loginAs($user);
            $this->get('/panel/database-migration')->assertForbidden();
            $this->post('/panel/database-migration')->assertForbidden();
            if ($user->isStaff()) {
                $this->get('/panel')->assertOk()->assertDontSee('Database Migration');
            }
            $this->post('/cikis');
        }
    }

    public function test_configured_main_admin_logs_in_and_initializes_an_empty_database(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('users')->delete();
        DB::table('branches')->delete();
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            Schema::drop($table);
        }
        Schema::enableForeignKeyConstraints();

        config(['auth.initial_admin.username' => 'admin', 'auth.initial_admin.password' => 'Password123!']);

        $this->get('/')->assertRedirect('/panel/giris');
        $this->get('/panel/database-migration')->assertRedirect('/panel/giris');
        $this->post('/panel/database-migration')->assertRedirect('/panel/giris');
        $this->get('/panel/giris')->assertOk()->assertSee('İlk kurulum için ana yönetici hesabınızla giriş yapın.');

        $this->post('/panel/giris', ['login' => 'admin', 'password' => 'wrong'])->assertSessionHasErrors('login');
        $this->assertFalse(Schema::hasTable('users'));

        $this->withSession(['initial_admin' => InitialAdmin::fingerprint()]);

        $this->get('/panel/database-migration')->assertOk()
            ->assertSee('Database Migration')
            ->assertViewHas('pendingCount', count(glob(database_path('migrations/*.php'))));
        $this->assertFalse(Schema::hasTable('users'));
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(0, 'requests');

        $this->post('/cikis')->assertRedirect('/panel/giris');
        $this->get('/panel/database-migration')->assertRedirect('/panel/giris');

        $this->post('/panel/giris', ['login' => 'admin', 'password' => 'Password123!'])
            ->assertRedirect('/panel')
            ->assertSessionHasNoErrors();

        $files = glob(database_path('migrations/*.php'));
        $this->assertSame(count($files), DB::table('migrations')->count());
        $this->assertSame(2, Branch::count());
        $this->assertDatabaseHas('loyalty_settings', ['id' => 1]);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->isMainAdmin());
        $this->assertAuthenticatedAs($admin);

        $this->get('/panel/database-migration')->assertOk()->assertViewHas('pendingCount', 0);
        $this->get('/panel')->assertOk();

        $this->post('/cikis');
        $this->loginAs($admin);
    }
}
