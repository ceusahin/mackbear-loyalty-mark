<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchStamp;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoyaltyService
{
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['loyalty' => $message]);
    }

    public function expire(): void
    {
        $expired = LoyaltyRequest::where('status', 'pending')->where('expires_at', '<=', now());
        if ($expired->exists()) {
            DB::transaction(function () {
                LoyaltySetting::lock();
                $this->expireLocked();
            }, 3);
        }
    }

    private function expireLocked(): void
    {
        LoyaltyRequest::where('status', 'pending')->where('expires_at', '<=', now())->update([
            'status' => 'expired',
            'pending_user_id' => null,
            'resolved_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function resolveQr(string $content, Request $request): Branch
    {
        $parts = parse_url(trim($content));
        $path = $parts['path'] ?? '';
        $basePath = rtrim($request->getBaseUrl(), '/');

        $validHost = isset($parts['host'])
            && strtolower($parts['host']) === strtolower($request->getHost())
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);

        $expectedPort = $request->getPort();
        $actualPort = $parts['port'] ?? (($parts['scheme'] ?? '') === 'https' ? 443 : 80);

        // Accept the configured public URL as well, including when TLS terminates at a proxy.
        $configured = parse_url((string) config('app.url')) ?: [];
        $matchesConfigured = isset($parts['host'], $configured['host'])
            && strtolower($parts['host']) === strtolower($configured['host'])
            && ($parts['port'] ?? null) === ($configured['port'] ?? null)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);

        $matchesCurrent = $validHost && (int) $actualPort === (int) $expectedPort;
        if (! $matchesCurrent && $validHost && $request->isSecure() === false) {
            // cPanel may terminate HTTPS before forwarding the request to PHP.
            $matchesCurrent = ($parts['scheme'] ?? '') === 'https'
                && ! isset($parts['port']) && in_array((int) $expectedPort, [80, 443], true);
        }

        if ((! $matchesCurrent && ! $matchesConfigured)
            || ! preg_match('#^'.preg_quote($basePath, '#').'/q/([A-Za-z0-9]{16,64})/?$#', $path, $matches)) {
            $this->fail('Bu QR kod bir Mackbear şubesine ait değil. Kasadaki Mackbear QR kodunu okutun.');
        }

        $branch = Branch::where('qr_token', $matches[1])->where('is_active', true)->first();
        if (! $branch) {
            $this->fail('Bu QR kod geçersiz veya şube şu anda kapalı.');
        }

        return $branch;
    }

    public function create(User $customer, Branch $branch, string $type): LoyaltyRequest
    {
        return DB::transaction(function () use ($customer, $branch, $type) {
            $settings = LoyaltySetting::lock();
            $this->expireLocked();
            $customer = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $branch = Branch::findOrFail($branch->id);
            $settings = $branch->loyaltySettings($settings);

            if (! $customer->is_active || $customer->role !== 'customer') {
                $this->fail('Bu hesapla damga işlemi yapılamıyor.');
            }
            if (! $branch->is_active) {
                $this->fail('Bu şube şu anda aktif değil.');
            }

            $pending = LoyaltyRequest::where('pending_user_id', $customer->id)->first();
            if ($pending) {
                if ($pending->branch_id === $branch->id && $pending->type === $type) {
                    return $pending;
                }
                $this->fail('Zaten onay bekleyen bir isteğiniz var. Önce o isteği tamamlayın veya iptal edin.');
            }

            $balance = BranchStamp::balance($customer->id, $branch->id);

            if ($type === 'stamp') {
                if ($balance >= $settings->stamp_goal) {
                    $this->fail('Damga kartınız dolu. Yeni damga almadan önce ödülünüzü kullanabilirsiniz.');
                }
                if ($settings->cooldown_seconds > 0) {
                    $last = LoyaltyTransaction::where('user_id', $customer->id)
                        ->where('branch_id', $branch->id)
                        ->where('type', 'stamp')
                        ->whereDoesntHave('reversal')
                        ->latest('id')->first();
                    if ($last) {
                        $elapsed = now()->getTimestamp() - $last->created_at->getTimestamp();
                        if ($elapsed < $settings->cooldown_seconds) {
                            $wait = $settings->cooldown_seconds - $elapsed;
                            $this->fail("Yeni bir damga için {$wait} saniye sonra tekrar deneyin.");
                        }
                    }
                }
            } elseif ($type === 'reward') {
                if ($balance < $settings->stamp_goal) {
                    $this->fail('Ödül kullanmak için yeterli damganız yok.');
                }
            } else {
                $this->fail('Geçersiz işlem.');
            }

            LoyaltyRequest::where('user_id', $customer->id)->whereNull('seen_at')->update(['seen_at' => now()]);
            BranchStamp::attach($customer->id, $branch->id);

            return LoyaltyRequest::create([
                'user_id' => $customer->id,
                'branch_id' => $branch->id,
                'type' => $type,
                'status' => 'pending',
                'pending_user_id' => $customer->id,
                'stamp_cost' => $type === 'reward' ? $settings->stamp_goal : 1,
                'reward_name' => $type === 'reward' ? $settings->reward_name : null,
                'expires_at' => now()->addMinutes($settings->request_ttl_minutes),
            ]);
        }, 3);
    }

    public function authorizeStaff(User $staff, int $branchId): void
    {
        abort_unless(
            $staff->canAccess()
                && $staff->isStaff()
                && $staff->managesBranch($branchId),
            403,
            'Bu şubenin işlemleri için yetkiniz yok.'
        );
    }

    private function changeBalance(User $customer, int $branchId, int $amount): int
    {
        $card = BranchStamp::attach($customer->id, $branchId);
        $card->stamps = (int) $card->stamps + $amount;
        $card->save();

        $customer->stamps = (int) BranchStamp::where('user_id', $customer->id)->sum('stamps');
        $customer->save();

        return (int) $card->stamps;
    }

    public function decide(User $staff, int $id, bool $approve, ?string $reason = null): LoyaltyRequest
    {
        $result = DB::transaction(function () use ($staff, $id, $approve, $reason) {
            $settings = LoyaltySetting::lock();
            $staff = User::findOrFail($staff->id);
            $loyalty = LoyaltyRequest::findOrFail($id);
            $this->authorizeStaff($staff, (int) $loyalty->branch_id);

            if ($loyalty->status !== 'pending') {
                $this->fail('Bu istek daha önce sonuçlandırılmış.');
            }

            if ($loyalty->expires_at->lessThanOrEqualTo(now())) {
                $this->expireLocked();

                return null;
            }

            $customer = User::whereKey($loyalty->user_id)->lockForUpdate()->firstOrFail();
            $settings = $loyalty->branch->loyaltySettings($settings);
            $balance = BranchStamp::balance($customer->id, (int) $loyalty->branch_id);

            if ($approve) {
                if (! $customer->is_active || $customer->role !== 'customer') {
                    $this->fail('Müşteri hesabı aktif değil.');
                }
                if (! $loyalty->branch->is_active) {
                    $this->fail('Bu şube aktif değil.');
                }

                if ($loyalty->type === 'stamp') {
                    if ($balance >= $settings->stamp_goal) {
                        $this->fail('Müşterinin damga kartı dolu.');
                    }
                    $amount = 1;
                    $description = '1 damga eklendi';
                } else {
                    if ($balance < $loyalty->stamp_cost) {
                        $this->fail('Müşterinin yeterli damgası yok.');
                    }
                    $amount = -$loyalty->stamp_cost;
                    $description = 'Ödül kullanıldı: '.$loyalty->reward_name;
                }

                $balance = $this->changeBalance($customer, (int) $loyalty->branch_id, $amount);

                LoyaltyTransaction::create([
                    'user_id' => $customer->id,
                    'branch_id' => $loyalty->branch_id,
                    'actor_id' => $staff->id,
                    'loyalty_request_id' => $loyalty->id,
                    'type' => $loyalty->type,
                    'amount' => $amount,
                    'balance_after' => $balance,
                    'description' => $description,
                ]);
            }

            $loyalty->update([
                'status' => $approve ? 'approved' : 'rejected',
                'pending_user_id' => null,
                'handled_by' => $staff->id,
                'reason' => $approve ? null : $reason,
                'resolved_at' => now(),
            ]);

            return $loyalty;
        }, 3);

        if (! $result) {
            $this->fail('İsteğin süresi dolmuş.');
        }

        return $result;
    }

    public function cancel(User $customer, int $id): void
    {
        DB::transaction(function () use ($customer, $id) {
            LoyaltySetting::lock();
            $loyalty = LoyaltyRequest::where('user_id', $customer->id)->findOrFail($id);
            if ($loyalty->status !== 'pending') {
                $this->fail('Bu istek daha önce sonuçlandırılmış.');
            }
            $loyalty->update([
                'status' => 'cancelled',
                'pending_user_id' => null,
                'resolved_at' => now(),
                'seen_at' => now(),
            ]);
        }, 3);
    }

    public function reverse(User $admin, int $id, string $reason): void
    {
        abort_unless($admin->isAdmin(), 403);

        DB::transaction(function () use ($admin, $id, $reason) {
            LoyaltySetting::lock();
            $transaction = LoyaltyTransaction::findOrFail($id);
            $this->authorizeStaff($admin, (int) $transaction->branch_id);
            if ($transaction->type === 'reversal' || $transaction->reversal()->exists()) {
                $this->fail('Bu işlem geri alınamaz veya daha önce geri alınmış.');
            }
            if (LoyaltyRequest::where('pending_user_id', $transaction->user_id)->exists()) {
                $this->expireLocked();
                if (LoyaltyRequest::where('pending_user_id', $transaction->user_id)->exists()) {
                    $this->fail('Müşterinin bekleyen isteği sonuçlandıktan sonra tekrar deneyin.');
                }
            }

            $customer = User::whereKey($transaction->user_id)->lockForUpdate()->firstOrFail();
            $amount = -$transaction->amount;
            $balance = BranchStamp::balance($customer->id, (int) $transaction->branch_id) + $amount;
            if ($balance < 0) {
                $this->fail('Bu damgalar kullanıldığı için işlem geri alınamıyor.');
            }

            $this->changeBalance($customer, (int) $transaction->branch_id, $amount);

            LoyaltyTransaction::create([
                'user_id' => $customer->id,
                'branch_id' => $transaction->branch_id,
                'actor_id' => $admin->id,
                'reversed_transaction_id' => $transaction->id,
                'type' => 'reversal',
                'amount' => $amount,
                'balance_after' => $balance,
                'description' => mb_substr('Düzeltme: '.$reason, 0, 255),
            ]);
            AuditLog::record($admin, 'transaction.reverse', "#{$transaction->id} numaralı işlem geri alındı. {$reason}", (int) $transaction->branch_id);
        }, 3);
    }

    public function adjustStamps(User $admin, int $customerId, int $branchId, int $stamps, string $reason, ?int $expectedStamps = null): void
    {
        abort_unless($admin->isAdmin(), 403);

        DB::transaction(function () use ($admin, $customerId, $branchId, $stamps, $reason, $expectedStamps) {
            $settings = LoyaltySetting::lock();
            $admin = User::findOrFail($admin->id);
            abort_unless($admin->isAdmin(), 403);
            $this->authorizeStaff($admin, $branchId);

            $branch = Branch::findOrFail($branchId);
            $customer = User::where('role', 'customer')->whereKey($customerId)->lockForUpdate()->firstOrFail();
            $settings = $branch->loyaltySettings($settings);

            if (! $admin->isMainAdmin() && ! BranchStamp::where('user_id', $customer->id)->where('branch_id', $branch->id)->exists()) {
                abort(403, 'Bu müşteri şubenize kayıtlı değil.');
            }

            $this->expireLocked();
            if (LoyaltyRequest::where('pending_user_id', $customer->id)->exists()) {
                $this->fail('Müşterinin bekleyen isteği sonuçlandıktan sonra tekrar deneyin.');
            }

            $current = BranchStamp::balance($customer->id, $branch->id);
            if ($expectedStamps !== null && $expectedStamps !== $current) {
                $this->fail('Müşterinin damga sayısı bu sırada değişti. Güncel değeri kontrol edip tekrar deneyin.');
            }
            if ($stamps < 0 || ($stamps > (int) $settings->stamp_goal && $stamps > $current)) {
                $this->fail("Damga sayısı 0 ile {$settings->stamp_goal} arasında olmalıdır.");
            }
            if ($stamps === $current) {
                $this->fail('Yeni damga sayısı mevcut damga sayısıyla aynı.');
            }

            $balance = $this->changeBalance($customer, $branch->id, $stamps - $current);

            LoyaltyTransaction::create([
                'user_id' => $customer->id,
                'branch_id' => $branch->id,
                'actor_id' => $admin->id,
                'type' => 'adjustment',
                'amount' => $stamps - $current,
                'balance_after' => $balance,
                'description' => mb_substr('Manuel düzeltme: '.$reason, 0, 255),
            ]);

            AuditLog::record(
                $admin,
                'customer.stamps',
                "@{$customer->username} müşterisinin {$branch->name} şubesindeki damga sayısı {$current} → {$balance} olarak değiştirildi. {$reason}",
                (int) $branch->id,
            );
        }, 3);
    }
}
