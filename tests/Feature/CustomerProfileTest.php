<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string $username): User
    {
        $user = new User([
            'name' => 'Deniz Yılmaz',
            'first_name' => 'Deniz',
            'last_name' => 'Yılmaz',
            'username' => $username,
            'password' => 'Password123!',
        ]);
        $user->role = 'customer';
        $user->save();

        return $user;
    }

    private function login(User $user): void
    {
        $this->post('/giris', [
            'login' => $user->username,
            'password' => 'Password123!',
        ])->assertRedirect();
    }

    public function test_profile_displays_customer_loyalty_totals_excluding_reversals_and_other_customers(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = $this->customer('denize');
        $other = $this->customer('other');
        $transaction = function (User $user, string $type, int $amount, ?int $reversed = null): LoyaltyTransaction {
            return LoyaltyTransaction::create([
                'user_id' => $user->id,
                'actor_id' => $user->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => 0,
                'description' => 'Test',
                'reversed_transaction_id' => $reversed,
            ]);
        };
        $transaction($customer, 'stamp', 3);
        $reversed = $transaction($customer, 'stamp', 1);
        $transaction($customer, 'reversal', -1, $reversed->id);
        $transaction($customer, 'reward', -2);
        $transaction($other, 'stamp', 8);
        $this->login($customer);

        $response = $this->get('/profil');

        $response->assertOk()->assertViewIs('customer.profile')
            ->assertViewHas('totalStamps', 3)
            ->assertViewHas('totalRewards', 1);
    }

    public function test_customer_can_update_personal_information(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = $this->customer('denize');
        $this->login($customer);

        $response = $this->from('/profil')->post('/profil', [
            'first_name' => 'Ayşe',
            'last_name' => 'Kaya',
            'username' => 'ayse',
            'email' => 'ayse@example.com',
        ]);

        $response->assertRedirect('/profil')->assertSessionHasNoErrors();
        $customer->refresh();
        $this->assertSame('Ayşe Kaya', $customer->name);
        $this->assertSame('ayse', $customer->username);
        $this->assertSame('ayse@example.com', $customer->email);
        $this->get('/profil')->assertOk()->assertSee('Ayşe Kaya')->assertSee('ayse@example.com');
    }

    public function test_validation_errors_reopen_the_corresponding_profile_form(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = $this->customer('denize');
        $this->login($customer);

        $infoResponse = $this->from('/profil')->followingRedirects()->post('/profil', [
            'first_name' => '',
            'last_name' => 'Yılmaz',
            'username' => 'denize',
        ]);
        $infoResponse->assertOk()->assertSee('aria-invalid="true"', false);
        $this->assertSame(['profile-info' => true, 'profile-default-branch' => false, 'profile-password' => false], $this->editorStates($infoResponse->getContent()));

        $passwordResponse = $this->from('/profil')->followingRedirects()->post('/profil/sifre', [
            'current_password' => 'incorrect',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ]);
        $passwordResponse->assertOk()->assertSee('Mevcut şifreniz hatalı.');
        $this->assertSame(['profile-info' => false, 'profile-default-branch' => false, 'profile-password' => true], $this->editorStates($passwordResponse->getContent()));

        $this->assertSame('Deniz', $customer->fresh()->first_name);
    }

    public function test_customer_default_branch_controls_the_home_screen(): void
    {
        $this->seed(DatabaseSeeder::class);
        $serdivan = Branch::where('slug', 'serdivan')->firstOrFail();
        $cark = Branch::where('slug', 'cark')->firstOrFail();
        $customer = $this->customer('denize');
        $this->login($customer);

        $this->get('/profil')->assertOk()->assertSee('Varsayılan şube');
        $this->post('/profil/varsayilan-sube', ['default_branch_id' => $cark->id])
            ->assertRedirect('/profil')->assertSessionHasNoErrors();
        $this->assertSame($cark->id, (int) $customer->fresh()->default_branch_id);

        $this->withSession(['branch_id' => $serdivan->id]);
        $this->get('/damgalarim')->assertOk()
            ->assertViewHas('initial', fn ($initial) => $initial['branch_id'] === $cark->id)
            ->assertDontSee('customer-card-switcher', false);
        $this->getJson('/api/customer/state')->assertOk()->assertJsonPath('branch_id', $cark->id);

        $this->post('/profil/varsayilan-sube', ['default_branch_id' => 99999])->assertSessionHasErrors('default_branch_id');
        $serdivan->update(['is_active' => false]);
        $this->post('/profil/varsayilan-sube', ['default_branch_id' => $serdivan->id])->assertSessionHasErrors('default_branch_id');
        $this->assertSame($cark->id, (int) $customer->fresh()->default_branch_id);

        $this->post('/cikis');
        $this->login($customer);
        $this->get('/damgalarim')->assertOk()
            ->assertViewHas('initial', fn ($initial) => $initial['branch_id'] === $cark->id);
    }

    public function test_pages_opened_from_profile_return_to_profile(): void
    {
        $this->seed(DatabaseSeeder::class);
        $customer = $this->customer('denize');
        for ($i = 0; $i < 21; $i++) {
            LoyaltyTransaction::create([
                'user_id' => $customer->id,
                'actor_id' => $customer->id,
                'type' => 'stamp',
                'amount' => 1,
                'balance_after' => $i + 1,
                'description' => 'Test',
            ]);
        }
        $this->login($customer);

        $this->get('/profil')->assertOk()
            ->assertSee(route('customer.stamps', ['from' => 'profile']))
            ->assertSee(route('customer.history', ['from' => 'profile']));

        $backTarget = function (string $url): string {
            $response = $this->get($url)->assertOk();
            $document = new \DOMDocument;
            @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $links = (new \DOMXPath($document))->query('//a[contains(concat(" ", normalize-space(@class), " "), " back-link ")]');

            return $links->length ? $links->item(0)->getAttribute('href') : '';
        };

        $this->assertSame(route('customer.profile'), $backTarget('/damgalarim?from=profile'));
        $this->assertSame(route('customer.profile'), $backTarget('/damgalarim/gecmis?from=profile'));
        $this->assertSame(route('customer.stamps'), $backTarget('/damgalarim/gecmis'));
        $this->assertSame(route('customer.stamps'), $backTarget('/damgalarim/gecmis?from=https://example.com'));
        $this->assertSame('', $backTarget('/damgalarim'));
        $this->assertSame(route('customer.stamps', ['from' => 'profile']), $backTarget('/damgalarim/gecmis?from=profile-stamps'));
    }

    public function test_customer_home_stats_open_separate_stamp_and_reward_lists(): void
    {
        $this->seed(DatabaseSeeder::class);
        $serdivan = Branch::where('slug', 'serdivan')->firstOrFail();
        $cark = Branch::where('slug', 'cark')->firstOrFail();
        $customer = $this->customer('denize');
        $other = $this->customer('other');
        $customer->default_branch_id = $serdivan->id;
        $customer->save();
        $this->login($customer);

        $stampUrl = route('customer.history', ['type' => 'stamp']);
        $rewardUrl = route('customer.history', ['type' => 'reward']);
        $this->get('/damgalarim')->assertOk()->assertSee($stampUrl)->assertSee($rewardUrl);
        $this->get($stampUrl)->assertOk()->assertSee('Henüz hareket yok');
        $this->get($rewardUrl)->assertOk()->assertSee('Henüz ödül kullanmadın');

        $create = function (User $user, Branch $branch, string $type, int $amount, string $description, ?int $reversed = null) {
            return LoyaltyTransaction::create([
                'user_id' => $user->id,
                'actor_id' => $user->id,
                'branch_id' => $branch->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => 3,
                'description' => $description,
                'reversed_transaction_id' => $reversed,
            ]);
        };
        $stamp = $create($customer, $serdivan, 'stamp', 1, 'Gecerli damga');
        $create($customer, $serdivan, 'reward', -10, 'Gecerli odul');
        $reversed = $create($customer, $serdivan, 'stamp', 1, 'Geri alinan damga');
        $create($customer, $serdivan, 'reversal', -1, 'Geri alma', $reversed->id);
        $create($customer, $cark, 'stamp', 1, 'Cark damgasi');
        $create($customer, $cark, 'reward', -10, 'Cark odulu');
        $create($other, $serdivan, 'stamp', 1, 'Baska musteri damgasi');
        $create($other, $serdivan, 'reward', -10, 'Baska musteri odulu');

        $this->get($stampUrl)->assertOk()
            ->assertSee('Gecerli damga')
            ->assertSee('Şube: Serdivan')
            ->assertSee($stamp->created_at->format('d.m.Y H:i'))
            ->assertSee('İşlem sonrası bakiye: 3 damga')
            ->assertDontSee('Gecerli odul')
            ->assertDontSee('Geri alinan damga')
            ->assertDontSee('Cark damgasi')
            ->assertDontSee('Baska musteri damgasi')
            ->assertViewHas('transactions', fn ($transactions) => $transactions->count() === 1);

        $this->get($rewardUrl)->assertOk()
            ->assertSee('Gecerli odul')
            ->assertDontSee('Gecerli damga')
            ->assertDontSee('Cark odulu')
            ->assertDontSee('Baska musteri odulu')
            ->assertViewHas('transactions', fn ($transactions) => $transactions->count() === 1);

        $this->getJson('/damgalarim/gecmis?type=adjustment')->assertUnprocessable();
    }

    public function test_customer_home_shows_three_latest_transactions_and_history_shows_all(): void
    {
        $this->seed(DatabaseSeeder::class);
        $serdivan = Branch::where('slug', 'serdivan')->firstOrFail();
        $cark = Branch::where('slug', 'cark')->firstOrFail();
        $customer = $this->customer('denize');
        $other = $this->customer('other');
        $customer->default_branch_id = $serdivan->id;
        $customer->save();
        $this->login($customer);

        $this->get('/damgalarim')->assertOk()->assertSee('İlk damgan seni bekliyor');
        $this->get('/damgalarim/gecmis')->assertOk()->assertSee('Henüz hareket yok');

        for ($i = 1; $i <= 22; $i++) {
            LoyaltyTransaction::create([
                'user_id' => $customer->id,
                'actor_id' => $customer->id,
                'branch_id' => $i === 22 ? $cark->id : $serdivan->id,
                'type' => 'stamp',
                'amount' => 1,
                'balance_after' => 1,
                'description' => sprintf('Hareket kaydi %02d', $i),
            ]);
        }
        LoyaltyTransaction::create([
            'user_id' => $other->id,
            'actor_id' => $other->id,
            'branch_id' => $serdivan->id,
            'type' => 'stamp',
            'amount' => 1,
            'balance_after' => 1,
            'description' => 'Baska musterinin hareketi',
        ]);

        $expected = ['Hareket kaydi 21', 'Hareket kaydi 20', 'Hareket kaydi 19'];
        $home = $this->get('/damgalarim')->assertOk()
            ->assertSee(route('customer.history'))
            ->assertSeeInOrder($expected)
            ->assertDontSee('Hareket kaydi 18')
            ->assertDontSee('Baska musterinin hareketi');
        $this->assertSame($expected, array_column($home->viewData('initial')['transactions'], 'description'));
        $this->assertSame($expected, array_column($this->getJson('/api/customer/state')->assertOk()->json('transactions'), 'description'));

        $history = $this->get('/damgalarim/gecmis')->assertOk()->assertDontSee('Baska musterinin hareketi');
        $all = [];
        for ($i = 22; $i >= 1; $i--) {
            $all[] = sprintf('Hareket kaydi %02d', $i);
        }
        $history->assertSeeInOrder($all);
        $this->assertCount(22, $history->viewData('transactions'));
    }

    /** @return array<string, bool> */
    private function editorStates(string $html): array
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $states = [];
        foreach ($document->getElementsByTagName('details') as $details) {
            $states[$details->getAttribute('id')] = $details->hasAttribute('open');
        }

        return $states;
    }
}
