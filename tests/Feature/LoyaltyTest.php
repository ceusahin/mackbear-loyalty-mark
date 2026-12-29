<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchStamp;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $otherCashier;

    private User $customer;

    private Branch $serdivan;

    private Branch $cark;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->serdivan = Branch::where('slug', 'serdivan')->firstOrFail();
        $this->cark = Branch::where('slug', 'cark')->firstOrFail();
        $this->admin = $this->user('admin', 'admin', $this->serdivan->id);
        $this->cashier = $this->user('serdivan', 'cashier', $this->serdivan->id);
        $this->otherCashier = $this->user('cark', 'cashier', $this->cark->id);
        $this->customer = $this->user('musteri', 'customer');
    }

    private function user(string $username, string $role, ?int $branch = null): User
    {
        $user = new User([
            'name' => ucfirst($username).' Test',
            'first_name' => ucfirst($username),
            'last_name' => 'Test',
            'username' => $username,
            'password' => 'Password123!',
        ]);
        $user->role = $role;
        $user->branch_id = $branch;
        $user->save();

        return $user;
    }

    private function login(User $user, array $extra = []): void
    {
        $this->post('/giris', array_merge([
            'login' => $user->username,
            'password' => 'Password123!',
        ], $extra))->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    private function setStamps(int $stamps): void
    {
        BranchStamp::updateOrCreate(
            ['user_id' => $this->customer->id, 'branch_id' => $this->serdivan->id],
            ['stamps' => $stamps],
        );
        $this->customer->refresh();
        $this->customer->stamps = (int) BranchStamp::where('user_id', $this->customer->id)->sum('stamps');
        $this->customer->save();
    }

    private function scan(?Branch $branch = null, string $type = 'stamp')
    {
        return $this->postJson('/api/customer/scan', [
            'qr' => ($branch ?? $this->serdivan)->qrUrl(),
            'type' => $type,
        ]);
    }

    public function test_branch_qr_registration_and_customer_pages(): void
    {
        $this->get('/q/'.$this->serdivan->qr_token)->assertRedirect('/giris');
        $this->get('/giris')->assertOk()->assertSee('Serdivan')->assertSee('Kayıt ol');
        $this->get('/kayit')->assertOk();

        $this->post('/kayit', [
            'first_name' => 'Ayşe',
            'last_name' => 'Kaya',
            'username' => 'ayse',
            'email' => ' Ayse@Example.COM ',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'privacy' => '1',
            'remember' => '1',
            'role' => 'admin',
        ])->assertRedirect('/damgalarim');

        $user = User::where('username', 'ayse')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertSame('ayse@example.com', $user->email);
        $this->get('/damgalarim')->assertOk()->assertSee('Ayşe');
        $this->get('/profil')->assertOk();
        $this->get('/damgalarim/gecmis')->assertOk();
        $this->get('/panel')->assertForbidden();
    }

    public function test_stamp_requires_authorized_approval_and_is_added_once(): void
    {
        $this->login($this->customer);
        $id = $this->scan()->assertOk()->json('request.id');
        $this->scan()->assertOk()->assertJsonPath('request.id', $id);
        $this->assertSame(0, $this->customer->fresh()->stamps);

        $this->login($this->otherCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(0, 'requests');
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertForbidden();

        $this->login($this->cashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(1, 'requests');
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertStatus(422);
        $this->assertSame(1, $this->customer->fresh()->stamps);

        $this->login($this->customer);
        $this->getJson('/api/customer/state')->assertOk()
            ->assertJsonPath('stamps', 1)
            ->assertJsonPath('request.status', 'approved');
        $this->scan($this->serdivan)->assertStatus(422);
        $this->scan($this->cark)->assertStatus(422);
        $this->travel(61)->seconds();
        $this->scan($this->cark)->assertOk();
    }

    public function test_reward_rejection_expiration_and_reversal(): void
    {
        $this->setStamps(10);
        $this->login($this->customer);
        $this->scan()->assertStatus(422);

        $id = $this->scan($this->serdivan, 'reward')->assertOk()->json('request.id');
        $this->login($this->cashier);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $this->assertSame(2, $this->customer->fresh()->stamps);
        $this->assertDatabaseHas('loyalty_transactions', [
            'user_id' => $this->customer->id,
            'type' => 'starting',
            'amount' => 2,
            'balance_after' => 2,
            'description' => 'Ödül sonrası 2 başlangıç damgası',
        ]);

        $this->login($this->admin);
        $transaction = LoyaltyTransaction::where('type', 'reward')->firstOrFail();
        $this->post("/panel/islemler/{$transaction->id}/geri-al", ['reason' => 'Yanlış işlem'])->assertRedirect();
        $this->assertSame(10, $this->customer->fresh()->stamps);

        $this->setStamps(2);

        $this->login($this->customer);
        $id = $this->scan()->json('request.id');
        $this->login($this->cashier);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'reject'])->assertOk();

        $this->login($this->customer);
        $id = $this->scan()->json('request.id');
        $this->travel(6)->minutes();
        $this->login($this->cashier);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertStatus(422);
        $this->assertSame('expired', LoyaltyRequest::find($id)->status);
        $this->assertSame(2, $this->customer->fresh()->stamps);
    }

    public function test_invalid_qr_and_cancellation(): void
    {
        $this->login($this->customer);
        $this->postJson('/api/customer/scan', [
            'qr' => 'https://example.com/q/'.$this->serdivan->qr_token,
            'type' => 'stamp',
        ])->assertStatus(422);

        $id = $this->scan()->json('request.id');
        $this->postJson("/api/customer/requests/$id/cancel")->assertOk();
        $this->assertSame('cancelled', LoyaltyRequest::find($id)->status);
    }

    public function test_remember_me_restores_session_and_disabled_users_are_logged_out(): void
    {
        $response = $this->post('/giris', [
            'login' => 'musteri',
            'password' => 'Password123!',
            'pwa' => '1',
        ]);
        $name = auth()->guard('web')->getRecallerName();
        $cookie = $response->getCookie($name);
        $this->assertNotNull($cookie);
        $this->assertGreaterThan(time() + 300 * 86400, $cookie->getExpiresTime());

        $this->flushSession();
        auth()->forgetGuards();

        $user = $this->customer->fresh();
        $value = $user->id.'|'.$user->getRememberToken().'|'.auth()->guard('web')->hashPasswordForCookie($user->getAuthPassword());
        $this->withCookie($name, $value)->get('/damgalarim')->assertOk();
        $this->assertAuthenticatedAs($this->customer);

        $this->customer->is_active = false;
        $this->customer->revokeSessions();
        auth()->forgetGuards();
        $this->withCredentials()->getJson('/api/customer/state')->assertUnauthorized();
    }

    public function test_admin_pages_render_and_cashier_is_restricted(): void
    {
        $this->login($this->admin);
        foreach ([
            '/panel', '/panel/islemler', '/panel/islemler/csv', '/panel/subeler',
            '/panel/subeler/'.$this->serdivan->id.'/yazdir', '/panel/calisanlar',
            '/panel/musteriler', '/panel/ayarlar', '/panel/profil',
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post('/panel/musteriler/'.$this->customer->id, ['action' => 'toggle'])->assertForbidden();
        $mainAdmin = $this->user('main.admin', 'admin');
        $this->login($mainAdmin);
        $this->post('/panel/musteriler/'.$this->customer->id, ['action' => 'toggle'])->assertRedirect();
        $this->assertFalse($this->customer->fresh()->is_active);

        $this->login($this->cashier);
        $this->get('/panel')->assertOk()
            ->assertSee('Bugünkü damgalar')
            ->assertDontSee('Toplam müşteri')
            ->assertDontSee('Şubeler ve QR kodlar');
        $this->get('/panel/musteriler')->assertForbidden();
        $this->get('/panel/subeler')->assertForbidden();
        $this->get('/panel/subeler/'.$this->serdivan->id.'/yazdir')->assertForbidden();
        $this->get('/panel/subeler/'.$this->cark->id.'/yazdir')->assertForbidden();

        $otherAdmin = $this->user('cark.admin', 'admin', $this->cark->id);
        $this->login($this->admin);
        $this->get('/panel/subeler/'.$this->cark->id.'/yazdir')->assertForbidden();
        $this->post('/panel/subeler/'.$this->cark->id, [
            'name' => 'Çark',
            'is_active' => '1',
        ])->assertForbidden();
        $this->get('/panel/calisanlar')->assertOk()->assertDontSee('@cark');

        $this->login($otherAdmin);
        $this->get('/panel')->assertOk()->assertSee('Çark')->assertDontSee('Serdivan yöneticisi');
        $this->get('/panel/subeler')->assertOk()->assertSee('Mackbear Çark')->assertDontSee('Mackbear Serdivan');
        $this->get('/panel/subeler/'.$this->serdivan->id.'/yazdir')->assertForbidden();

        $this->customer->is_active = true;
        $this->customer->save();
        $this->login($this->customer);
        $id = $this->scan($this->cark)->assertOk()->json('request.id');
        $this->login($this->otherCashier);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $transaction = LoyaltyTransaction::where('branch_id', $this->cark->id)->firstOrFail();
        $this->login($this->admin);
        $this->post("/panel/islemler/{$transaction->id}/geri-al", ['reason' => 'Yanlış işlem'])->assertForbidden();
        $this->assertSame(1, $this->customer->fresh()->stamps);
    }

    public function test_admin_dashboard_shows_membership_totals_and_charts(): void
    {
        $this->setStamps(8);

        $this->login($this->admin);
        $this->get('/panel')->assertOk()
            ->assertSee('Toplam müşteri')
            ->assertSee('Bu ay yeni üye')
            ->assertSee('Son 14 gün damgalar')
            ->assertSee('Son 14 gün yeni müşteriler')
            ->assertSee('Şube performansı')
            ->assertSee('Musteri Test')
            ->assertSee('Şubeler ve QR kodlar')
            ->assertSee('Mackbear · Serdivan')
            ->assertSee('Serdivan yöneticisi')
            ->assertDontSee('Tüm şubeler')
            ->assertDontSee('Çark yöneticisi');
        $this->get('/panel/subeler')->assertOk()
            ->assertSee('Şube ve QR kod')
            ->assertSee('Serdivan')
            ->assertDontSee('Mackbear Çark');
        $this->get('/panel')->assertOk()
            ->assertSee('panel-skeleton', false)
            ->assertSee('panel-nav.js', false);
    }

    private function registrationData(string $username): array
    {
        return [
            'first_name' => 'Yeni',
            'last_name' => 'Müşteri',
            'username' => $username,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'privacy' => '1',
        ];
    }

    public function test_registration_via_qr_sends_one_stamp_request_to_scanned_branch(): void
    {
        $this->get('/q/'.$this->serdivan->qr_token)->assertRedirect('/giris');
        $this->get('/q/'.$this->cark->qr_token)->assertRedirect('/giris');

        $this->post('/kayit', array_merge($this->registrationData('yenimusteri'), ['privacy' => '0']))
            ->assertSessionHasErrors('privacy');
        $this->assertDatabaseCount('loyalty_requests', 0);

        $this->post('/kayit', $this->registrationData('yenimusteri'))->assertRedirect('/damgalarim');
        $user = User::where('username', 'yenimusteri')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('loyalty_requests', 1);
        $loyalty = LoyaltyRequest::firstOrFail();
        $this->assertSame($user->id, $loyalty->user_id);
        $this->assertSame($this->cark->id, $loyalty->branch_id);
        $this->assertSame('pending', $loyalty->status);
        $this->assertSame('stamp', $loyalty->type);
        $this->assertSame(2, $user->fresh()->stamps);
        $this->assertDatabaseHas('loyalty_transactions', [
            'user_id' => $user->id,
            'type' => 'starting',
            'amount' => 2,
            'balance_after' => 2,
        ]);

        $this->get('/damgalarim')->assertOk();
        $this->getJson('/api/customer/state')->assertOk()
            ->assertJsonPath('request.id', $loyalty->id)
            ->assertJsonPath('request.status', 'pending')
            ->assertJsonPath('stamps', 2);
        $this->assertDatabaseCount('loyalty_requests', 1);

        $this->login($this->otherCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(1, 'requests');
        $this->postJson("/api/panel/requests/{$loyalty->id}", ['decision' => 'approve'])->assertOk();
        $this->assertSame(3, $user->fresh()->stamps);
    }

    public function test_registration_without_new_qr_scan_does_not_send_stamp_request(): void
    {
        $this->withCookie('mackbear_branch', (string) $this->serdivan->id)
            ->post('/kayit', $this->registrationData('dogrudan'))
            ->assertRedirect('/damgalarim');

        $this->assertDatabaseHas('users', ['username' => 'dogrudan', 'stamps' => 2]);
        $this->assertDatabaseCount('loyalty_requests', 0);
    }

    public function test_new_accounts_receive_the_configured_starting_stamps(): void
    {
        $this->assertSame(2, (int) LoyaltySetting::current()->starting_stamps);

        $this->post('/kayit', $this->registrationData('baslangic'))->assertRedirect('/damgalarim');
        $user = User::where('username', 'baslangic')->firstOrFail();
        $this->assertSame(2, $user->stamps);
        $this->assertDatabaseHas('loyalty_transactions', [
            'user_id' => $user->id,
            'type' => 'starting',
            'amount' => 2,
            'balance_after' => 2,
            'description' => '2 başlangıç damgası',
        ]);
        $this->get('/damgalarim')->assertOk()
            ->assertSee('2 başlangıç damgası')
            ->assertViewHas('initial', fn ($initial) => $initial['stamps'] === 2 && $initial['total_stamps'] === 2);
        $this->get('/damgalarim/gecmis?type=stamp')->assertOk()->assertSee('2 başlangıç damgası');
        $this->scan()->assertOk();
    }

    public function test_admin_starting_stamp_setting_applies_only_to_new_accounts(): void
    {
        $existing = $this->customer->fresh();
        $this->assertSame(0, $existing->stamps);

        $main = $this->user('ana.yonetici', 'admin');
        $this->login($main);
        $this->get('/panel/ayarlar')->assertOk()->assertSee('Başlangıç damgası');
        $this->post('/panel/ayarlar', [
            'stamp_goal' => 10,
            'starting_stamps' => 4,
            'reward_name' => '1 ücretsiz içecek',
            'request_ttl_minutes' => 5,
            'cooldown_seconds' => 60,
        ])->assertRedirect('/panel/ayarlar')->assertSessionHasNoErrors();
        $this->assertSame(4, (int) LoyaltySetting::current()->starting_stamps);
        $this->assertSame(0, $existing->fresh()->stamps);

        $this->post('/cikis');
        $this->post('/kayit', $this->registrationData('dortdamga'))->assertRedirect('/damgalarim');
        $this->assertSame(4, User::where('username', 'dortdamga')->firstOrFail()->stamps);

        $this->login($main);
        $this->post('/panel/ayarlar', [
            'stamp_goal' => 10,
            'starting_stamps' => 0,
            'reward_name' => '1 ücretsiz içecek',
            'request_ttl_minutes' => 5,
            'cooldown_seconds' => 60,
        ])->assertSessionHasNoErrors();
        $this->post('/cikis');
        $this->post('/kayit', $this->registrationData('sifirdamga'))->assertRedirect('/damgalarim');
        $zero = User::where('username', 'sifirdamga')->firstOrFail();
        $this->assertSame(0, $zero->stamps);
        $this->assertDatabaseMissing('loyalty_transactions', ['user_id' => $zero->id, 'type' => 'starting']);
    }

    public function test_starting_stamps_must_stay_below_the_stamp_goal(): void
    {
        $main = $this->user('ana.yonetici', 'admin');
        $this->login($main);
        $this->from('/panel/ayarlar')->post('/panel/ayarlar', [
            'stamp_goal' => 10,
            'starting_stamps' => 10,
            'reward_name' => '1 ücretsiz içecek',
            'request_ttl_minutes' => 5,
            'cooldown_seconds' => 60,
        ])->assertRedirect('/panel/ayarlar')->assertSessionHasErrors('starting_stamps');
        $this->assertSame(2, (int) LoyaltySetting::current()->starting_stamps);

        $this->login($this->admin);
        $this->post('/panel/ayarlar', [
            'stamp_goal' => 10,
            'starting_stamps' => 3,
            'reward_name' => '1 ücretsiz içecek',
            'request_ttl_minutes' => 5,
            'cooldown_seconds' => 60,
        ])->assertForbidden();
    }

    public function test_registration_succeeds_if_scanned_branch_becomes_inactive(): void
    {
        $this->get('/q/'.$this->serdivan->qr_token);
        $this->serdivan->update(['is_active' => false]);

        $this->post('/kayit', $this->registrationData('yenimusteri'))
            ->assertRedirect('/damgalarim')
            ->assertSessionHasErrors('loyalty');

        $this->assertDatabaseHas('users', ['username' => 'yenimusteri', 'stamps' => 2]);
        $this->assertDatabaseCount('loyalty_requests', 0);
    }

    public function test_admin_can_manage_branch_details_shown_to_customers(): void
    {
        $this->login($this->customer);
        $this->get('/damgalarim')->assertOk()
            ->assertSee('branch-dialog-'.$this->serdivan->id)
            ->assertSee('tel:+905547441145', false)
            ->assertSee('tel:+905458790671', false)
            ->assertSee('https://www.instagram.com/mackbearcoffee/', false);

        $this->login($this->admin);
        $payload = [
            'name' => 'Serdivan',
            'address' => $this->serdivan->address,
            'phone' => '+90 555 111 22 33',
            'instagram' => 'https://www.instagram.com/mackbear.serdivan/',
            'working_hours' => 'Her gün 09:00 – 22:00',
            'website' => 'https://www.mackbearcoffee.com/',
            'is_active' => '1',
        ];
        $this->post('/panel/subeler/'.$this->serdivan->id, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('mackbear.serdivan', $this->serdivan->fresh()->instagram);
        $this->get('/panel/subeler')->assertOk()->assertSee('mackbear.serdivan');

        $this->post('/panel/subeler/'.$this->serdivan->id, array_merge($payload, [
            'instagram' => 'javascript:alert(1)',
            'website' => 'javascript:alert(1)',
        ]))->assertSessionHasErrors(['instagram', 'website']);

        $this->login($this->customer);
        $this->get('/damgalarim')->assertOk()
            ->assertSee('tel:+905551112233', false)
            ->assertSee('Her gün 09:00 – 22:00')
            ->assertSee('@mackbear.serdivan');
    }

    public function test_manual_reward_request_requires_approval_and_is_only_available_in_test_environments(): void
    {
        $this->login($this->customer);
        $goal = (int) LoyaltySetting::current()->stamp_goal;
        $this->setStamps($goal - 1);

        $this->postJson('/api/customer/test-request', ['branch_id' => $this->serdivan->id, 'type' => 'reward'])
            ->assertUnprocessable();
        $this->postJson('/api/customer/test-request', ['branch_id' => $this->serdivan->id, 'type' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->assertDatabaseCount('loyalty_requests', 0);

        $this->setStamps($goal);
        $this->get('/damgalarim')->assertOk()->assertSee('manual-reward-button');

        $this->app['env'] = 'production';
        $this->get('/damgalarim')->assertOk()->assertDontSee('manual-reward-button');
        $this->withSession(['_token' => 'test-token'])->withHeader('X-CSRF-TOKEN', 'test-token')
            ->postJson('/api/customer/test-request', ['branch_id' => $this->serdivan->id, 'type' => 'reward'])->assertNotFound();
        $this->app['env'] = 'testing';

        $id = $this->postJson('/api/customer/test-request', ['branch_id' => $this->serdivan->id, 'type' => 'reward'])
            ->assertOk()->assertJsonPath('request.status', 'pending')
            ->assertJsonPath('request.type', 'reward')->json('request.id');
        $this->assertSame($goal, $this->customer->fresh()->stamps);

        $this->login($this->cashier);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $this->assertSame(2, $this->customer->fresh()->stamps);
        $this->assertDatabaseHas('loyalty_transactions', [
            'user_id' => $this->customer->id,
            'branch_id' => $this->serdivan->id,
            'type' => 'reward',
            'amount' => -$goal,
            'balance_after' => 0,
        ]);
    }

    public function test_manual_request_sends_stamp_request_for_approval_only_in_test_environments(): void
    {
        $this->login($this->customer);
        $this->get('/damgalarim')->assertOk()->assertSee('manual-request-button');
        $id = $this->postJson('/api/customer/test-request', ['branch_id' => $this->serdivan->id])
            ->assertOk()->assertJsonPath('request.status', 'pending')->json('request.id');
        $this->assertSame(0, $this->customer->fresh()->stamps);

        $this->app['env'] = 'production';
        $this->get('/damgalarim')->assertOk()->assertDontSee('manual-request-button');
        $this->withSession(['_token' => 'test-token'])->withHeader('X-CSRF-TOKEN', 'test-token')
            ->postJson('/api/customer/test-request', ['branch_id' => $this->serdivan->id])->assertNotFound();
        $this->app['env'] = 'testing';

        $this->login($this->cashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(1, 'requests');
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $this->assertSame(1, $this->customer->fresh()->stamps);
    }
}
