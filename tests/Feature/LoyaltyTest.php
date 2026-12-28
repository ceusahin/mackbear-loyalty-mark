<?php

namespace Tests\Feature;

use App\Models\Branch;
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
        $this->admin = $this->user('admin', 'admin');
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
            'phone' => '0555 123 45 67',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'privacy' => '1',
            'remember' => '1',
            'role' => 'admin',
        ])->assertRedirect('/damgalarim');

        $user = User::where('username', 'ayse')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertSame('+905551234567', $user->phone);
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
        $this->scan($this->cark)->assertStatus(422);
    }

    public function test_reward_rejection_expiration_and_reversal(): void
    {
        $this->customer->stamps = 10;
        $this->customer->save();
        $this->login($this->customer);
        $this->scan()->assertStatus(422);

        $id = $this->scan($this->cark, 'reward')->assertOk()->json('request.id');
        $this->login($this->otherCashier);
        $this->postJson("/api/panel/requests/$id", ['decision' => 'approve'])->assertOk();
        $this->assertSame(0, $this->customer->fresh()->stamps);

        $this->login($this->admin);
        $transaction = LoyaltyTransaction::firstOrFail();
        $this->post("/panel/islemler/{$transaction->id}/geri-al", ['reason' => 'Yanlış işlem'])->assertRedirect();
        $this->assertSame(10, $this->customer->fresh()->stamps);

        $this->customer->refresh();
        $this->customer->stamps = 2;
        $this->customer->save();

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

        $this->post('/panel/musteriler/'.$this->customer->id, ['action' => 'toggle'])->assertRedirect();
        $this->assertFalse($this->customer->fresh()->is_active);

        $this->login($this->cashier);
        $this->get('/panel')->assertOk();
        $this->get('/panel/musteriler')->assertForbidden();
        $this->get('/panel/subeler/'.$this->cark->id.'/yazdir')->assertForbidden();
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
        $this->assertSame(0, $user->fresh()->stamps);

        $this->get('/damgalarim')->assertOk();
        $this->getJson('/api/customer/state')->assertOk()
            ->assertJsonPath('request.id', $loyalty->id)
            ->assertJsonPath('request.status', 'pending');
        $this->assertDatabaseCount('loyalty_requests', 1);

        $this->login($this->otherCashier);
        $this->getJson('/api/panel/pending')->assertOk()->assertJsonCount(1, 'requests');
        $this->postJson("/api/panel/requests/{$loyalty->id}", ['decision' => 'approve'])->assertOk();
        $this->assertSame(1, $user->fresh()->stamps);
    }

    public function test_registration_without_new_qr_scan_does_not_send_stamp_request(): void
    {
        $this->withCookie('mackbear_branch', (string) $this->serdivan->id)
            ->post('/kayit', $this->registrationData('dogrudan'))
            ->assertRedirect('/damgalarim');

        $this->assertDatabaseHas('users', ['username' => 'dogrudan']);
        $this->assertDatabaseCount('loyalty_requests', 0);
    }

    public function test_registration_succeeds_if_scanned_branch_becomes_inactive(): void
    {
        $this->get('/q/'.$this->serdivan->qr_token);
        $this->serdivan->update(['is_active' => false]);

        $this->post('/kayit', $this->registrationData('yenimusteri'))
            ->assertRedirect('/damgalarim')
            ->assertSessionHasErrors('loyalty');

        $this->assertDatabaseHas('users', ['username' => 'yenimusteri']);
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
