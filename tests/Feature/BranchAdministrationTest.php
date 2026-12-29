<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchStamp;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $serdivan;

    private Branch $cark;

    private User $main;

    private User $serdivanAdmin;

    private User $carkAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->serdivan = Branch::where('slug', 'serdivan')->firstOrFail();
        $this->cark = Branch::where('slug', 'cark')->firstOrFail();
        $this->main = $this->user('admin', 'admin');
        $this->serdivanAdmin = $this->user('admin.serdivan', 'admin', $this->serdivan->id);
        $this->carkAdmin = $this->user('admin.cark', 'admin', $this->cark->id);
    }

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
        $this->post('/giris', [
            'login' => $user->username,
            'password' => 'Password123!',
        ])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    private function card(User $customer, Branch $branch, int $stamps): void
    {
        BranchStamp::updateOrCreate(
            ['user_id' => $customer->id, 'branch_id' => $branch->id],
            ['stamps' => $stamps],
        );
        $customer->stamps = (int) BranchStamp::where('user_id', $customer->id)->sum('stamps');
        $customer->save();
    }

    /** @return array<string, mixed> */
    private function settings(int $goal, ?int $branchId = null): array
    {
        return [
            'branch_id' => $branchId,
            'stamp_goal' => $goal,
            'starting_stamps' => 2,
            'reward_name' => 'Odul '.$goal,
            'request_ttl_minutes' => 5,
            'cooldown_seconds' => 0,
        ];
    }

    /** @return array<string, mixed> */
    private function staff(string $username, string $role, int $branchId): array
    {
        return [
            'first_name' => 'Yeni',
            'last_name' => 'Calisan',
            'username' => $username,
            'role' => $role,
            'branch_id' => $branchId,
            'password' => 'Password123!',
            'is_active' => 1,
        ];
    }

    public function test_main_admin_sees_and_filters_all_branches(): void
    {
        $serdivanCustomer = $this->user('serdivanmusteri', 'customer');
        $carkCustomer = $this->user('carkmusteri', 'customer');
        $this->card($serdivanCustomer, $this->serdivan, 3);
        $this->card($carkCustomer, $this->cark, 4);
        $this->user('serdivankasa', 'cashier', $this->serdivan->id);
        $this->user('carkkasa', 'cashier', $this->cark->id);

        foreach ([[$serdivanCustomer, $this->serdivan, 'Serdivan hareketi'], [$carkCustomer, $this->cark, 'Cark hareketi']] as [$customer, $branch, $description]) {
            LoyaltyTransaction::create([
                'user_id' => $customer->id,
                'branch_id' => $branch->id,
                'actor_id' => $this->main->id,
                'type' => 'stamp',
                'amount' => 1,
                'balance_after' => 1,
                'description' => $description,
            ]);
        }

        $this->loginAs($this->main);
        $this->get('/panel')->assertOk()
            ->assertSee('Mackbear · Tüm şubeler')
            ->assertSee('Serdivan hareketi')
            ->assertSee('Cark hareketi')
            ->assertViewHas('insights', fn ($insights) => $insights['customers'] === 2 && $insights['branches']->count() === 2);
        $this->get('/panel?branch='.$this->cark->id)->assertOk()
            ->assertSee('Cark hareketi')
            ->assertDontSee('Serdivan hareketi')
            ->assertViewHas('insights', fn ($insights) => $insights['customers'] === 1);

        foreach (['/panel/subeler', '/panel/calisanlar', '/panel/musteriler', '/panel/ayarlar', '/panel/islemler'] as $url) {
            $this->get($url)->assertOk();
            $this->get($url.'?branch='.$this->cark->id)->assertOk();
        }
        $this->get('/panel/subeler')->assertSee('Mackbear Serdivan')->assertSee('Mackbear Çark');
        $this->get('/panel/subeler?branch='.$this->cark->id)->assertSee('Mackbear Çark')->assertDontSee('Mackbear Serdivan');
        $this->get('/panel/calisanlar?branch='.$this->cark->id)->assertSee('@carkkasa')->assertDontSee('@serdivankasa');
        $this->get('/panel/musteriler')->assertSee('@serdivanmusteri')->assertSee('@carkmusteri');
        $this->get('/panel/musteriler?branch='.$this->cark->id)->assertSee('@carkmusteri')->assertDontSee('@serdivanmusteri');
        $this->get('/panel/subeler/'.$this->cark->id.'/yazdir')->assertOk();

        $this->loginAs($this->serdivanAdmin);
        $query = '?branch='.$this->cark->id;
        $this->get('/panel'.$query)->assertOk()->assertSee('Serdivan hareketi')->assertDontSee('Cark hareketi');
        $this->get('/panel/islemler'.$query)->assertOk()->assertSee('Serdivan hareketi')->assertDontSee('Cark hareketi');
        $csv = $this->get('/panel/islemler/csv'.$query)->assertOk()->streamedContent();
        $this->assertStringContainsString('Serdivan hareketi', $csv);
        $this->assertStringNotContainsString('Cark hareketi', $csv);
        $this->get('/panel/musteriler'.$query)->assertOk()->assertSee('@serdivanmusteri')->assertDontSee('@carkmusteri');
        $this->get('/panel/calisanlar'.$query)->assertOk()->assertSee('@serdivankasa')->assertDontSee('@carkkasa');
    }

    public function test_main_admin_creates_branches_and_staff_while_branch_admin_only_manages_own_cashiers(): void
    {
        $this->loginAs($this->main);
        $this->post('/panel/subeler', ['name' => 'Kentpark'])->assertRedirect()->assertSessionHasNoErrors();
        $newBranch = Branch::where('name', 'Kentpark')->firstOrFail();
        $this->assertNotEmpty($newBranch->qr_token);

        $this->post('/panel/calisanlar', $this->staff('admin.kentpark', 'admin', $newBranch->id))->assertSessionHasNoErrors();
        $this->post('/panel/calisanlar', $this->staff('kentpark.kasa', 'cashier', $newBranch->id))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'admin.kentpark', 'role' => 'admin', 'branch_id' => $newBranch->id]);
        $this->assertDatabaseHas('users', ['username' => 'kentpark.kasa', 'role' => 'cashier', 'branch_id' => $newBranch->id]);

        $this->loginAs($this->serdivanAdmin);
        $this->post('/panel/subeler', ['name' => 'Yetkisiz'])->assertForbidden();
        $this->post('/panel/calisanlar', $this->staff('serdivan.kasa', 'cashier', $this->serdivan->id))->assertSessionHasNoErrors();
        $cashier = User::where('username', 'serdivan.kasa')->firstOrFail();
        $this->assertSame($this->serdivan->id, $cashier->branch_id);

        $this->post('/panel/calisanlar', $this->staff('baska.kasa', 'cashier', $this->cark->id))->assertForbidden();
        $this->post('/panel/calisanlar', $this->staff('baska.admin', 'admin', $this->serdivan->id))->assertForbidden();
        $this->post('/panel/calisanlar/'.$cashier->id, $this->staff('serdivan.kasa', 'admin', $this->serdivan->id))->assertForbidden();
        $this->post('/panel/calisanlar/'.$this->carkAdmin->id, $this->staff('admin.cark', 'cashier', $this->serdivan->id))->assertForbidden();
        $this->post('/panel/calisanlar/'.$this->main->id, $this->staff('admin', 'cashier', $this->serdivan->id))->assertForbidden();

        $this->post('/panel/calisanlar/'.$cashier->id, array_merge($this->staff('serdivan.kasa', 'cashier', $this->serdivan->id), [
            'password' => '',
            'is_active' => 0,
        ]))->assertSessionHasNoErrors();
        $this->assertFalse($cashier->fresh()->is_active);

        $this->loginAs($this->main);
        $this->post('/panel/calisanlar/'.$this->main->id, $this->staff('admin', 'cashier', $this->serdivan->id))->assertForbidden();
        $this->assertTrue($this->main->fresh()->isMainAdmin());
    }

    public function test_customers_share_one_card_across_branches_and_approvals_go_to_the_scanned_branch(): void
    {
        $this->loginAs($this->serdivanAdmin);
        $this->post('/panel/ayarlar', $this->settings(6, $this->serdivan->id))->assertForbidden();
        $this->get('/panel/ayarlar')->assertOk()->assertSee('Ortak damga ve ödül kuralları');

        $this->loginAs($this->main);
        $this->get('/panel/ayarlar')->assertOk()->assertSee('Başlangıç damgası');
        $this->post('/panel/ayarlar', $this->settings(8))->assertSessionHasNoErrors();
        $this->assertSame(2, (int) LoyaltySetting::current()->starting_stamps);

        $customer = $this->user('musteri', 'customer');
        $serdivanCashier = $this->user('serdivankasa', 'cashier', $this->serdivan->id);
        $carkCashier = $this->user('carkkasa', 'cashier', $this->cark->id);
        $this->card($customer, $this->serdivan, 6);
        $this->card($customer, $this->cark, 1);

        $this->loginAs($customer);
        $id = $this->postJson('/api/customer/scan', ['qr' => $this->cark->qrUrl(), 'type' => 'stamp'])
            ->assertOk()->assertJsonPath('request.stamps', 7)->json('request.id');

        $this->loginAs($serdivanCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(0, 'requests');
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertForbidden();

        $this->loginAs($carkCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(1, 'requests')
            ->assertJsonPath('requests.0.id', $id);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();

        $this->loginAs($customer);
        $this->withSession(['branch_id' => $this->serdivan->id]);
        $this->get('/damgalarim')->assertOk()
            ->assertViewHas('initial', fn ($initial) => $initial['stamps'] === 8 && $initial['goal'] === 8);
        $this->postJson('/api/customer/scan', ['qr' => $this->serdivan->qrUrl(), 'type' => 'stamp'])->assertStatus(422);
        $reward = $this->postJson('/api/customer/scan', ['qr' => $this->serdivan->qrUrl(), 'type' => 'reward'])
            ->assertOk()->json('request.id');

        $this->loginAs($carkCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(0, 'requests');
        $this->postJson("/api/panel/requests/$reward", ['decision' => 'approve'])->assertForbidden();

        $this->loginAs($serdivanCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(1, 'requests')
            ->assertJsonPath('requests.0.id', $reward);
        $this->postJson("/api/panel/requests/$reward", ['decision' => 'approve'])->assertOk();
        $this->assertSame(2, $customer->fresh()->stamps);
        $this->assertDatabaseHas('loyalty_transactions', ['loyalty_request_id' => $id, 'branch_id' => $this->cark->id, 'balance_after' => 8]);
        $this->assertDatabaseHas('loyalty_transactions', ['loyalty_request_id' => $reward, 'branch_id' => $this->serdivan->id, 'balance_after' => 0]);
        $this->assertDatabaseHas('loyalty_transactions', ['user_id' => $customer->id, 'type' => 'starting', 'amount' => 2, 'balance_after' => 2]);

        $this->loginAs($this->main);
        $this->post('/panel/ayarlar', $this->settings(12))->assertSessionHasNoErrors();
        $this->assertSame(12, (int) LoyaltySetting::current()->stamp_goal);
    }

    public function test_migration_combines_existing_branch_stamps_and_preserves_configured_rules(): void
    {
        $customer = $this->user('musteri', 'customer');
        $this->card($customer, $this->serdivan, 6);
        $this->card($customer, $this->cark, 7);
        $customer->stamps = 0;
        $customer->save();

        $this->serdivan->update(['stamp_goal' => 8, 'reward_name' => 'Ortak odul', 'cooldown_seconds' => 0]);
        AuditLog::record($this->main, 'settings.save', 'Ayarlar', $this->serdivan->id);

        $migration = require database_path('migrations/2026_12_28_160559_unify_loyalty_cards_across_branches.php');
        $migration->up();

        $this->assertSame(13, $customer->fresh()->stamps);
        $this->assertSame(8, (int) LoyaltySetting::current()->stamp_goal);
        $this->assertSame('Ortak odul', LoyaltySetting::current()->reward_name);
        $this->assertSame(0, (int) LoyaltySetting::current()->cooldown_seconds);
        $this->assertNull($this->serdivan->fresh()->stamp_goal);

        $this->loginAs($customer);
        $id = $this->postJson('/api/customer/scan', ['qr' => $this->cark->qrUrl(), 'type' => 'reward'])->assertOk()->json('request.id');
        $this->loginAs($this->carkAdmin);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $this->assertSame(7, $customer->fresh()->stamps);
    }

    public function test_cashier_sees_only_stamp_and_reward_transactions_from_their_branch(): void
    {
        $customer = $this->user('musteri', 'customer');
        $cashier = $this->user('kasiyer', 'cashier', $this->serdivan->id);

        foreach ([
            [$this->serdivan, 'stamp', 'Serdivan damga kaydi'],
            [$this->serdivan, 'reward', 'Serdivan odul kaydi'],
            [$this->serdivan, 'adjustment', 'Serdivan manuel kaydi'],
            [$this->serdivan, 'reversal', 'Serdivan geri alma kaydi'],
            [$this->cark, 'stamp', 'Cark damga kaydi'],
            [$this->cark, 'reward', 'Cark odul kaydi'],
        ] as [$branch, $type, $description]) {
            LoyaltyTransaction::create([
                'user_id' => $customer->id,
                'branch_id' => $branch->id,
                'actor_id' => $this->main->id,
                'type' => $type,
                'amount' => 1,
                'balance_after' => 1,
                'description' => $description,
            ]);
        }

        $this->loginAs($cashier);
        foreach (['/panel', '/panel/islemler', '/panel/islemler/csv'] as $url) {
            $response = $this->get($url)->assertOk();
            $content = $url === '/panel/islemler/csv' ? $response->streamedContent() : $response->getContent();
            $this->assertStringContainsString('Serdivan damga kaydi', $content);
            $this->assertStringContainsString('Serdivan odul kaydi', $content);
            foreach (['Serdivan manuel kaydi', 'Serdivan geri alma kaydi', 'Cark damga kaydi', 'Cark odul kaydi'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $content);
            }
        }
        $this->get('/panel/islemler?type=adjustment')->assertOk()->assertDontSee('Serdivan manuel kaydi');

        foreach ([$this->serdivanAdmin, $this->main] as $admin) {
            $this->loginAs($admin);
            $this->get('/panel')->assertOk()->assertSee('Serdivan manuel kaydi')->assertSee('Serdivan odul kaydi');
            $this->get('/panel/islemler')->assertOk()->assertSee('Serdivan geri alma kaydi');
        }
    }

    public function test_admins_adjust_stamps_only_within_their_branches(): void
    {
        $customer = $this->user('musteri', 'customer');
        $this->card($customer, $this->serdivan, 3);
        $this->card($customer, $this->cark, 5);
        $url = '/panel/musteriler/'.$customer->id.'/damga';

        $this->loginAs($this->serdivanAdmin);
        $this->post($url, ['branch_id' => $this->serdivan->id, 'stamps' => 9, 'current_stamps' => 8, 'reason' => 'Eksik damga'])
            ->assertSessionHasNoErrors();
        $this->assertSame(9, $customer->fresh()->stamps);
        $this->assertDatabaseHas('loyalty_transactions', [
            'user_id' => $customer->id,
            'branch_id' => $this->serdivan->id,
            'actor_id' => $this->serdivanAdmin->id,
            'type' => 'adjustment',
            'amount' => 1,
            'balance_after' => 9,
        ]);

        $this->post($url, ['branch_id' => $this->cark->id, 'stamps' => 1, 'reason' => 'Yetkisiz'])->assertForbidden();
        $this->post($url, ['branch_id' => $this->serdivan->id, 'stamps' => -1, 'reason' => 'Negatif'])->assertSessionHasErrors('stamps');
        $this->post($url, ['branch_id' => $this->serdivan->id, 'stamps' => 11, 'reason' => 'Fazla'])->assertSessionHasErrors('loyalty');
        $this->post($url, ['branch_id' => $this->serdivan->id, 'stamps' => 2])->assertSessionHasErrors('reason');
        $this->post($url, ['branch_id' => $this->serdivan->id, 'stamps' => 2, 'current_stamps' => 3, 'reason' => 'Eski deger'])->assertSessionHasErrors('loyalty');

        $other = $this->user('digermusteri', 'customer');
        $this->card($other, $this->cark, 1);
        $this->post('/panel/musteriler/'.$other->id.'/damga', ['stamps' => 2, 'reason' => 'Yetkisiz'])->assertForbidden();

        $this->post('/panel/musteriler/ekle', ['username' => 'digermusteri'])->assertSessionHasNoErrors();
        $this->post('/panel/musteriler/'.$other->id.'/damga', ['stamps' => 2, 'reason' => 'Kaydedilmeyen damga'])->assertSessionHasNoErrors();
        $this->assertSame(2, $other->fresh()->stamps);

        $cashier = $this->user('kasiyer', 'cashier', $this->serdivan->id);
        $this->loginAs($cashier);
        $this->post($url, ['branch_id' => $this->serdivan->id, 'stamps' => 1, 'reason' => 'Kasiyer'])->assertForbidden();

        $this->loginAs($this->main);
        $this->post($url, ['branch_id' => $this->cark->id, 'stamps' => 0, 'reason' => 'Hatali damga'])->assertSessionHasNoErrors();
        $this->assertSame(0, $customer->fresh()->stamps);
        $this->get('/panel/islemler?type=adjustment')->assertOk()->assertSee('Manuel düzeltme: Hatali damga');
    }
}
