<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Support\AccountInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PanelController extends Controller
{
    public function __construct(private LoyaltyService $loyalty) {}

    private function scope($query, Request $request)
    {
        $user = $request->user();
        if (! $user->isAdmin()) {
            return $query->where('branch_id', $user->branch_id);
        }
        if ($request->filled('branch')) {
            $request->validate(['branch' => ['integer']]);
            $query->where('branch_id', (int) $request->input('branch'));
        }

        return $query;
    }

    public function dashboard(Request $request)
    {
        $this->loyalty->expire();
        $today = now()->startOfDay();

        $todayTx = $this->scope(LoyaltyTransaction::query(), $request)->where('created_at', '>=', $today);
        $stats = [
            'stamps' => (int) (clone $todayTx)->where('type', 'stamp')->whereDoesntHave('reversal')->sum('amount'),
            'rewards' => (clone $todayTx)->where('type', 'reward')->whereDoesntHave('reversal')->count(),
        ];

        $branches = Branch::when(! $request->user()->isAdmin(), fn ($q) => $q->whereKey($request->user()->branch_id))
            ->orderBy('id')->get();

        $transactions = $this->scope(LoyaltyTransaction::with(['customer', 'branch', 'actor', 'reversal']), $request)
            ->latest('id')->limit(10)->get();

        return view('panel.dashboard', compact('stats', 'branches', 'transactions'));
    }

    public function pending(Request $request)
    {
        $this->loyalty->expire();
        // Cashier and admin panels receive every request the staff member is authorized to handle.
        $user = $request->user();
        $requests = LoyaltyRequest::with(['customer', 'branch'])
            ->where('status', 'pending')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderBy('id')->get();

        return response()->json([
            'requests' => $requests->map->toPayload()->values(),
            'goal' => (int) LoyaltySetting::current()->stamp_goal,
            'revision' => (int) LoyaltyTransaction::query()
                ->when(! $user->isAdmin(), fn ($q) => $q->where('branch_id', $user->branch_id))->max('id'),
        ]);
    }

    public function decide(Request $request, int $id)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $loyalty = $this->loyalty->decide($request->user(), $id, $data['decision'] === 'approve', $data['reason'] ?? null);

        return response()->json(['status' => $loyalty->status]);
    }

    private function filteredTransactions(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', 'in:stamp,reward,reversal'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->scope(LoyaltyTransaction::with(['customer', 'branch', 'actor', 'reversal']), $request)
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->input('from').' 00:00:00'))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->input('to').' 23:59:59'))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('username', 'like', $term));
            })
            ->latest('id');
    }

    public function transactions(Request $request)
    {
        return view('panel.transactions', [
            'transactions' => $this->filteredTransactions($request)->paginate(25)->withQueryString(),
            'branches' => Branch::orderBy('id')->get(),
        ]);
    }

    public function export(Request $request)
    {
        $query = $this->filteredTransactions($request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['No', 'Tarih', 'Müşteri', 'Kullanıcı adı', 'Şube', 'İşlem', 'Damga', 'Bakiye', 'Çalışan'], ';', '"', '');
            foreach ($query->lazy(500) as $t) {
                $row = [
                    $t->id, $t->created_at->format('d.m.Y H:i'), $t->customer->name, $t->customer->username,
                    $t->branch?->name, $t->description, $t->amount, $t->balance_after, $t->actor->name,
                ];
                $row = array_map(function ($value) {
                    if (is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value)) {
                        return "'".$value;
                    }

                    return $value;
                }, $row);
                fputcsv($out, $row, ';', '"', '');
            }
            fclose($out);
        }, 'mackbear-islemler-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function reverse(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);
        $this->loyalty->reverse($request->user(), $id, $data['reason']);

        return back()->with('success', 'İşlem geri alındı ve düzeltme kaydı oluşturuldu.');
    }

    public function branches(Request $request)
    {
        $branches = Branch::when(! $request->user()->isAdmin(), fn ($q) => $q->whereKey($request->user()->branch_id))
            ->orderBy('id')->get();

        return view('panel.branches', compact('branches'));
    }

    public function printBranch(Request $request, int $id)
    {
        $branch = Branch::findOrFail($id);
        $this->loyalty->authorizeStaff($request->user(), $branch->id);

        return view('panel.print', compact('branch'));
    }

    public function saveBranch(Request $request, ?int $id = null)
    {
        $instagram = $request->input('instagram');
        if (is_string($instagram)) {
            $instagram = trim($instagram);
            if (preg_match('#^(?:https?://)?(?:www\.)?instagram\.com/([A-Za-z0-9._]+)/?(?:\?.*)?$#i', $instagram, $matches)) {
                $instagram = $matches[1];
            } else {
                $instagram = ltrim($instagram, '@');
            }
            $request->merge(['instagram' => $instagram === '' ? null : $instagram]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{5,30}$/'],
            'instagram' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]{1,30}$/'],
            'working_hours' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'phone.regex' => 'Geçerli bir telefon numarası girin.',
            'instagram.regex' => 'Instagram kullanıcı adını veya Instagram profil bağlantısını girin.',
        ]);

        DB::transaction(function () use ($data, $id, $request) {
            LoyaltySetting::lock();
            $branch = $id ? Branch::findOrFail($id) : new Branch;
            $branch->name = $data['name'];
            $branch->address = $data['address'] ?? null;
            foreach (['phone', 'instagram', 'working_hours', 'website'] as $field) {
                if (array_key_exists($field, $data)) {
                    $branch->{$field} = $data[$field];
                }
            }
            $branch->is_active = $id ? $request->boolean('is_active') : true;
            if (! $id) {
                $branch->slug = (Str::slug($data['name']) ?: 'sube').'-'.Str::lower(Str::random(6));
                $branch->qr_token = Str::random(32);
            }
            $branch->save();

            if (! $branch->is_active) {
                LoyaltyRequest::where('branch_id', $branch->id)->where('status', 'pending')->update([
                    'status' => 'rejected',
                    'pending_user_id' => null,
                    'reason' => 'Şube geçici olarak hizmet dışı.',
                    'handled_by' => $request->user()->id,
                    'resolved_at' => now(),
                ]);
            }
            AuditLog::record($request->user(), 'branch.save', $branch->name.' şubesi kaydedildi.');
        }, 3);

        return back()->with('success', 'Şube bilgileri kaydedildi.');
    }

    public function regenerateQr(Request $request, int $id)
    {
        DB::transaction(function () use ($id, $request) {
            LoyaltySetting::lock();
            $branch = Branch::findOrFail($id);
            $branch->update(['qr_token' => Str::random(32)]);
            AuditLog::record($request->user(), 'branch.qr', $branch->name.' şubesinin QR kodu yenilendi.');
        }, 3);

        return back()->with('success', 'QR kod yenilendi. Eski QR kod artık kullanılamaz.');
    }

    public function staff()
    {
        return view('panel.staff', [
            'staffMembers' => User::with('branch')->whereIn('role', ['admin', 'cashier'])->orderBy('role')->orderBy('name')->get(),
            'branches' => Branch::orderBy('id')->get(),
        ]);
    }

    public function saveStaff(Request $request, ?int $id = null)
    {
        AccountInput::normalize($request);
        $data = $request->validate([
            ...AccountInput::rules($id),
            'role' => ['required', 'in:admin,cashier'],
            'branch_id' => ['nullable', 'required_if:role,cashier', 'integer', Rule::exists('branches', 'id')],
            'password' => [$id ? 'nullable' : 'required', 'string', 'max:72', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $id, $request) {
            LoyaltySetting::lock();
            $user = $id ? User::whereIn('role', ['admin', 'cashier'])->findOrFail($id) : new User;
            $active = $id ? $request->boolean('is_active') : true;

            if ($id && $user->id === $request->user()->id && (! $active || $data['role'] !== 'admin')) {
                AccountInput::fail('role', 'Kendi yönetici hesabınızı pasifleştiremez veya yetkinizi değiştiremezsiniz.');
            }

            $branchId = $data['role'] === 'cashier' ? (int) $data['branch_id'] : null;
            $securityChanged = $id && (
                $user->role !== $data['role']
                || (int) $user->branch_id !== (int) $branchId
                || $user->is_active !== $active
                || ! empty($data['password'])
            );

            $user->fill([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'name' => $data['first_name'].' '.$data['last_name'],
                'username' => $data['username'],
                'phone' => $data['phone'] ?? null,
            ]);
            $user->role = $data['role'];
            $user->branch_id = $branchId;
            $user->is_active = $active;
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();
            if ($securityChanged) {
                $user->revokeSessions();
            }
            AuditLog::record($request->user(), 'staff.save', '@'.$user->username.' çalışan hesabı kaydedildi.');
        }, 3);

        return back()->with('success', 'Çalışan bilgileri kaydedildi.');
    }

    public function customers(Request $request)
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $customers = User::where('role', 'customer')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('username', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->latest('id')->paginate(25)->withQueryString();

        return view('panel.customers', compact('customers'));
    }

    public function updateCustomer(Request $request, int $id)
    {
        $data = $request->validate([
            'action' => ['required', 'in:toggle,password'],
            'password' => ['required_if:action,password', 'nullable', 'string', 'max:72', Password::min(8)],
        ]);

        DB::transaction(function () use ($data, $id, $request) {
            LoyaltySetting::lock();
            $customer = User::where('role', 'customer')->findOrFail($id);
            if ($data['action'] === 'toggle') {
                $customer->is_active = ! $customer->is_active;
            } else {
                $customer->password = $data['password'];
            }
            $customer->revokeSessions();

            if (! $customer->is_active) {
                LoyaltyRequest::where('pending_user_id', $customer->id)->update([
                    'status' => 'cancelled',
                    'pending_user_id' => null,
                    'resolved_at' => now(),
                    'seen_at' => now(),
                ]);
            }

            AuditLog::record(
                $request->user(),
                'customer.'.$data['action'],
                '@'.$customer->username.($data['action'] === 'toggle'
                    ? ($customer->is_active ? ' hesabı etkinleştirildi.' : ' hesabı pasifleştirildi.')
                    : ' hesabının şifresi sıfırlandı.')
            );
        }, 3);

        return back()->with('success', 'Müşteri hesabı güncellendi.');
    }

    public function settings()
    {
        return view('panel.settings', [
            'settings' => LoyaltySetting::current(),
            'logs' => AuditLog::with('actor')->latest('id')->paginate(20),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'stamp_goal' => ['required', 'integer', 'min:2', 'max:20'],
            'reward_name' => ['required', 'string', 'max:120'],
            'request_ttl_minutes' => ['required', 'integer', 'min:1', 'max:30'],
            'cooldown_seconds' => ['required', 'integer', 'min:0', 'max:3600'],
        ]);

        DB::transaction(function () use ($data, $request) {
            $settings = LoyaltySetting::lock();
            $settings->update($data);
            AuditLog::record($request->user(), 'settings.save', "Sadakat ayarları güncellendi: {$data['stamp_goal']} damga = {$data['reward_name']}.");
        }, 3);

        return back()->with('success', 'Sadakat programı ayarları kaydedildi.');
    }
}
