<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $username, string $role = 'customer', ?string $email = null): User
    {
        $user = new User([
            'name' => 'Deniz Yılmaz',
            'first_name' => 'Deniz',
            'last_name' => 'Yılmaz',
            'username' => $username,
            'email' => $email,
            'password' => 'Password123!',
        ]);
        $user->role = $role;
        $user->save();

        return $user;
    }

    private function login(User $user): void
    {
        $this->post('/giris', [
            'login' => $user->username,
            'password' => 'Password123!',
        ])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    /** @return array<string, string> */
    private function registration(string $username): array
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

    public function test_multiple_customers_can_register_without_email(): void
    {
        $this->user('mevcut');
        $this->get('/kayit')->assertOk()
            ->assertSee('name="email"', false)
            ->assertDontSee('name="phone"', false);

        $this->post('/kayit', [...$this->registration('birinci'), 'email' => '', 'phone' => '05551234567'])
            ->assertRedirect('/damgalarim')->assertSessionHasNoErrors();
        $this->post('/cikis');

        $this->post('/kayit', [...$this->registration('ikinci'), 'email' => ''])
            ->assertRedirect('/damgalarim')->assertSessionHasNoErrors();

        foreach (['birinci', 'ikinci'] as $username) {
            $user = User::where('username', $username)->firstOrFail();
            $this->assertNull($user->email);
            $this->assertNull($user->phone);
        }
    }

    public function test_registration_rejects_invalid_and_duplicate_email_addresses(): void
    {
        $this->user('mevcut', 'customer', 'mevcut@example.com');

        $this->from('/kayit')->followingRedirects()
            ->post('/kayit', [...$this->registration('yeni'), 'email' => 'gecersiz'])
            ->assertOk()->assertSee('Geçerli bir e-posta adresi girin.');

        $this->from('/kayit')->post('/kayit', [...$this->registration('yeni'), 'email' => 'MEVCUT@example.com'])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['username' => 'yeni']);
    }

    public function test_customer_can_add_validate_and_remove_optional_profile_email(): void
    {
        $customer = $this->user('denize');
        $this->user('diger', 'customer', 'diger@example.com');
        $this->login($customer);
        $profile = ['first_name' => 'Deniz', 'last_name' => 'Yılmaz', 'username' => 'denize'];

        $this->get('/profil')->assertOk()
            ->assertSee('name="email"', false)
            ->assertDontSee('name="phone"', false);

        $this->from('/profil')->post('/profil', [...$profile, 'email' => 'deniz@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('deniz@example.com', $customer->fresh()->email);

        $this->from('/profil')->post('/profil', [...$profile, 'email' => 'deniz@example.com'])
            ->assertSessionHasNoErrors();

        foreach (['gecersiz', 'diger@example.com'] as $email) {
            $response = $this->from('/profil')->followingRedirects()->post('/profil', [...$profile, 'email' => $email])
                ->assertOk();
            $this->assertTrue($response->viewData('errors')->has('email'));
            $this->assertMatchesRegularExpression('/id="profile-info"\s+open/', $response->getContent());
            $this->assertSame('deniz@example.com', $customer->fresh()->email);
        }

        $this->from('/profil')->post('/profil', [...$profile, 'email' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->email);
    }

    public function test_customer_can_log_in_with_email_and_username(): void
    {
        $email = str_repeat('a', 60).'@'.str_repeat('b', 50).'.example.com';
        $customer = $this->user('denize', 'customer', $email);

        foreach ([$email, strtoupper($email), 'denize'] as $login) {
            $this->post('/giris', ['login' => $login, 'password' => 'Password123!'])
                ->assertRedirect('/damgalarim');
            $this->assertAuthenticatedAs($customer);
            $this->post('/cikis');
        }
    }

    public function test_admin_can_manage_optional_staff_email_and_search_customers_by_email(): void
    {
        $admin = $this->user('yonetici', 'admin');
        $branch = Branch::where('slug', 'serdivan')->firstOrFail();
        $this->user('denize', 'customer', 'deniz@example.com');
        $this->user('diger', 'customer', 'diger@example.com');
        $this->login($admin);

        $staff = [
            'first_name' => 'Ali',
            'last_name' => 'Kaya',
            'username' => 'ali',
            'email' => 'ali@example.com',
            'role' => 'cashier',
            'branch_id' => $branch->id,
            'password' => 'Password123!',
            'is_active' => '1',
        ];

        $this->post('/panel/calisanlar', $staff)->assertSessionHasNoErrors();
        $member = User::where('username', 'ali')->firstOrFail();
        $this->assertSame('ali@example.com', $member->email);
        $this->get('/panel/calisanlar')->assertOk()
            ->assertSee('ali@example.com')
            ->assertDontSee('name="phone"', false);

        $this->get('/panel/musteriler?q=deniz@example.com')->assertOk()
            ->assertSee('deniz@example.com')
            ->assertDontSee('diger@example.com');

        $this->post('/cikis');
        $this->login($member);
        $this->get('/panel/profil')->assertOk()
            ->assertSee('ali@example.com')
            ->assertDontSee('name="phone"', false);
        $this->from('/panel/profil')->post('/profil', [
            'first_name' => 'Ali',
            'last_name' => 'Kaya',
            'username' => 'ali',
            'email' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull($member->fresh()->email);
    }
}
