<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchStamp;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Support\AccountInput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PanelController extends Controller
{
    public function __construct(private LoyaltyService $loyalty) {}

    private function selectedBranchId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user->isMainAdmin()) {
            return (int) $user->branch_id;
        }

        if ($request->filled('branch')) {
            $request->validate(['branch' => ['integer', Rule::exists('branches', 'id')]]);

            return (int) $request->input('branch');
        }

        return null;
    }

    private function scope($query, Request $request)
    {
        $branchId = $this->selectedBranchId($request);

        return $branchId !== null ? $query->where('branch_id', $branchId) : $query;
    }

    private function accessibleBranches(Request $request): Collection
    {
        return Branch::query()
            ->when(! $request->user()->isMainAdmin(), fn ($q) => $q->whereKey($request->user()->branch_id))
            ->orderBy('id')->get();
    }

    private function authorizeOwnBranch(Request $request, int $branchId): void
    {
        abort_unless($request->user()->managesBranch($branchId), 403, 'Bu şubenin işlemleri için yetkiniz yok.');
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

        $branches = $this->accessibleBranches($request);
        $selectedBranchId = $this->selectedBranchId($request);
        $visibleBranches = $selectedBranchId !== null
            ? $branches->where('id', $selectedBranchId)->values()
            : $branches;

        $transactions = $this->scope(LoyaltyTransaction::with(['customer', 'branch', 'actor', 'reversal']), $request)
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->whereIn('type', ['stamp', 'reward']))
            ->latest('id')->limit(10)->get();

        $insights = $request->user()->isAdmin()
            ? $this->adminInsights($request, $visibleBranches)
            : null;

        return view('panel.dashboard', compact('stats', 'branches', 'transactions', 'insights'));
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return array<string, mixed>
     */
    private function adminInsights(Request $request, $branches): array
    {
        $defaults = LoyaltySetting::current();
        $branchId = $this->selectedBranchId($request);
        $settings = $branchId !== null
            ? Branch::findOrFail($branchId)->loyaltySettings($defaults)
            : $defaults;
        $goal = (int) $settings->stamp_goal;

        $cards = BranchStamp::query()
            ->whereHas('customer', fn ($q) => $q->where('role', 'customer'))
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

        $customers = User::query()->where('role', 'customer')
            ->when($branchId !== null, fn ($q) => $q->whereHas('branchStamps', fn ($s) => $s->where('branch_id', $branchId)));

        if ($branchId !== null) {
            $firstVisits = (clone $cards)->pluck('created_at', 'user_id')
                ->map(fn ($at) => Carbon::parse($at));
        } else {
            $firstVisits = (clone $customers)->pluck('created_at', 'id')
                ->map(fn ($at) => Carbon::parse($at));
        }

        $today = now()->startOfDay();
        $weekStart = now()->startOfWeek();
        $monthStart = now()->startOfMonth();

        $customerTotal = (clone $customers)->count();
        $activeCustomers = (clone $customers)->where('is_active', true)->count();

        $readyCustomers = [];
        $nearCustomers = [];
        $stampBalance = 0;
        foreach ($branches as $branch) {
            $branchGoal = (int) $branch->loyaltySettings($defaults)->stamp_goal;
            $branchCards = BranchStamp::query()->where('branch_id', $branch->id)
                ->whereHas('customer', fn ($q) => $q->where('role', 'customer'));
            $stampBalance += (int) (clone $branchCards)->sum('stamps');
            foreach ((clone $branchCards)->where('stamps', '>=', $branchGoal)->pluck('user_id') as $id) {
                $readyCustomers[$id] = true;
            }
            foreach ((clone $branchCards)->where('stamps', '>=', max($branchGoal - 2, 1))->where('stamps', '<', $branchGoal)->pluck('user_id') as $id) {
                $nearCustomers[$id] = true;
            }
        }

        $newToday = $firstVisits->filter(fn ($at) => $at >= $today)->count();
        $newWeek = $firstVisits->filter(fn ($at) => $at >= $weekStart)->count();
        $newMonth = $firstVisits->filter(fn ($at) => $at >= $monthStart)->count();

        $allTx = $this->scope(LoyaltyTransaction::query(), $request)->whereDoesntHave('reversal');
        $pending = $this->scope(LoyaltyRequest::query(), $request)
            ->where('status', 'pending')
            ->count();

        $chartStart = now()->subDays(13)->startOfDay();
        $chartTransactions = $this->scope(LoyaltyTransaction::query(), $request)
            ->where('created_at', '>=', $chartStart)
            ->whereDoesntHave('reversal')
            ->whereIn('type', ['stamp', 'reward'])
            ->get(['created_at', 'type', 'amount']);
        $chartMembers = $firstVisits->filter(fn ($at) => $at >= $chartStart);

        $stampChart = [];
        $memberChart = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $chartStart->copy()->addDays($i);
            $key = $day->toDateString();
            $stampChart[$key] = [
                'label' => $day->locale('tr')->translatedFormat('d M'),
                'stamps' => 0,
                'rewards' => 0,
            ];
            $memberChart[$key] = [
                'label' => $day->locale('tr')->translatedFormat('d M'),
                'members' => 0,
            ];
        }
        foreach ($chartTransactions as $transaction) {
            $key = $transaction->created_at->toDateString();
            if (! isset($stampChart[$key])) {
                continue;
            }
            if ($transaction->type === 'stamp') {
                $stampChart[$key]['stamps'] += (int) $transaction->amount;
            }
            if ($transaction->type === 'reward') {
                $stampChart[$key]['rewards']++;
            }
        }
        foreach ($chartMembers as $visitedAt) {
            $key = $visitedAt->toDateString();
            if (isset($memberChart[$key])) {
                $memberChart[$key]['members']++;
            }
        }

        $maxStamps = max(1, ...array_column($stampChart, 'stamps'));
        $maxMembers = max(1, ...array_column($memberChart, 'members'));
        $stampChart = array_map(function (array $point) use ($maxStamps) {
            $point['height'] = (int) round(($point['stamps'] / $maxStamps) * 100);

            return $point;
        }, array_values($stampChart));
        $memberChart = array_map(function (array $point) use ($maxMembers) {
            $point['height'] = (int) round(($point['members'] / $maxMembers) * 100);

            return $point;
        }, array_values($memberChart));

        $branchStats = LoyaltyTransaction::query()
            ->whereDoesntHave('reversal')
            ->whereIn('type', ['stamp', 'reward'])
            ->whereIn('branch_id', $branches->pluck('id'))
            ->selectRaw('branch_id')
            ->selectRaw("coalesce(sum(case when type = 'stamp' then amount else 0 end), 0) as stamps")
            ->selectRaw("coalesce(sum(case when type = 'reward' then 1 else 0 end), 0) as rewards")
            ->selectRaw('count(distinct user_id) as customers')
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        $branchPerformance = $branches->map(function (Branch $branch) use ($branchStats) {
            $row = $branchStats->get($branch->id);

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'active' => $branch->is_active,
                'stamps' => (int) ($row->stamps ?? 0),
                'rewards' => (int) ($row->rewards ?? 0),
                'customers' => (int) ($row->customers ?? 0),
            ];
        });

        $recentIds = $firstVisits->sortDesc()->keys()->take(6)->all();
        $recentMembers = User::query()
            ->where('role', 'customer')
            ->whereIn('id', $recentIds ?: [0])
            ->get(['id', 'name', 'first_name', 'last_name', 'username', 'stamps', 'created_at', 'is_active'])
            ->sortBy(fn (User $member) => array_search($member->id, $recentIds, true))
            ->values();

        if ($branchId !== null) {
            $recentBalances = BranchStamp::where('branch_id', $branchId)->whereIn('user_id', $recentIds)->pluck('stamps', 'user_id');
            foreach ($recentMembers as $member) {
                $member->stamps = (int) ($recentBalances[$member->id] ?? 0);
            }
        }

        return [
            'is_global' => $branchId === null,
            'customers' => $customerTotal,
            'active_customers' => $activeCustomers,
            'new_today' => $newToday,
            'new_week' => $newWeek,
            'new_month' => $newMonth,
            'ready_for_reward' => count($readyCustomers),
            'near_reward' => count($nearCustomers),
            'avg_stamps' => $customerTotal > 0 ? round($stampBalance / $customerTotal, 1) : 0,
            'stamps_total' => (int) (clone $allTx)->where('type', 'stamp')->sum('amount'),
            'rewards_total' => (clone $allTx)->where('type', 'reward')->count(),
            'pending' => $pending,
            'stamp_goal' => $goal,
            'reward_name' => $settings->reward_name,
            'stamp_chart' => $stampChart,
            'member_chart' => $memberChart,
            'branches' => $branchPerformance,
            'recent_members' => $recentMembers,
        ];
    }

    public function pending(Request $request)
    {
        $this->loyalty->expire();
        $user = $request->user();
        $requests = LoyaltyRequest::with(['customer', 'branch'])
            ->where('status', 'pending')
            ->when(! $user->isMainAdmin(), fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderBy('id')->get();

        $settings = LoyaltySetting::current();
        if (! $user->isMainAdmin()) {
            $settings = $user->branch->loyaltySettings($settings);
        }

        return response()->json([
            'requests' => $requests->map->toPayload()->values(),
            'goal' => (int) $settings->stamp_goal,
            'revision' => (int) LoyaltyTransaction::query()
                ->when(! $user->isMainAdmin(), fn ($q) => $q->where('branch_id', $user->branch_id))->max('id'),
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
            'type' => ['nullable', 'in:stamp,reward,reversal,adjustment'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->scope(LoyaltyTransaction::with(['customer', 'branch', 'actor', 'reversal']), $request)
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->whereIn('type', ['stamp', 'reward']))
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
            'branches' => $this->accessibleBranches($request),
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
        $branchId = $this->selectedBranchId($request);
        $allBranches = $this->accessibleBranches($request);
        $branches = $branchId !== null ? $allBranches->where('id', $branchId)->values() : $allBranches;

        return view('panel.branches', compact('branches', 'allBranches'));
    }

    public function printBranch(Request $request, int $id)
    {
        $this->authorizeOwnBranch($request, $id);
        $branch = Branch::findOrFail($id);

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

        if ($id) {
            $this->authorizeOwnBranch($request, $id);
        } else {
            abort_unless($request->user()->isMainAdmin(), 403, 'Yeni şubeyi yalnızca ana yönetici ekleyebilir.');
        }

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
            if ($id) {
                $branch->is_active = $request->user()->isMainAdmin()
                    ? $request->boolean('is_active')
                    : $branch->is_active;
            } else {
                $branch->is_active = true;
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
            AuditLog::record($request->user(), 'branch.save', $branch->name.' şubesi kaydedildi.', (int) $branch->id);
        }, 3);

        return back()->with('success', 'Şube bilgileri kaydedildi.');
    }

    public function regenerateQr(Request $request, int $id)
    {
        $this->authorizeOwnBranch($request, $id);

        DB::transaction(function () use ($id, $request) {
            LoyaltySetting::lock();
            $branch = Branch::findOrFail($id);
            $branch->update(['qr_token' => Str::random(32)]);
            AuditLog::record($request->user(), 'branch.qr', $branch->name.' şubesinin QR kodu yenilendi.', (int) $branch->id);
        }, 3);

        return back()->with('success', 'QR kod yenilendi. Eski QR kod artık kullanılamaz.');
    }

    public function staff(Request $request)
    {
        $branchId = $this->selectedBranchId($request);

        return view('panel.staff', [
            'staffMembers' => User::with('branch')
                ->whereIn('role', ['admin', 'cashier'])
                ->whereNotNull('branch_id')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('role')->orderBy('name')->get(),
            'branches' => $this->accessibleBranches($request),
        ]);
    }

    public function saveStaff(Request $request, ?int $id = null)
    {
        $actor = $request->user();
        AccountInput::normalize($request);

        if (! $actor->isMainAdmin()) {
            if ($request->input('role', 'cashier') !== 'cashier') {
                abort(403, 'Şube yöneticileri yalnızca kendi şubelerinin kasiyerlerini yönetebilir.');
            }
            if ($request->filled('branch_id')) {
                abort_unless(
                    is_scalar($request->input('branch_id')) && (string) $request->input('branch_id') === (string) $actor->branch_id,
                    403,
                    'Bu şubenin işlemleri için yetkiniz yok.'
                );
            }
            $request->merge(['role' => 'cashier', 'branch_id' => $actor->branch_id]);
        }

        $data = $request->validate([
            ...AccountInput::rules($id),
            'role' => ['required', 'in:admin,cashier'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'password' => [$id ? 'nullable' : 'required', 'string', 'max:72', Password::min(8)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $id, $request, $actor) {
            LoyaltySetting::lock();
            $user = $id ? User::whereIn('role', ['admin', 'cashier'])->findOrFail($id) : new User;
            $active = $id ? $request->boolean('is_active') : true;

            if ($id && $user->isMainAdmin()) {
                abort(403, 'Ana yönetici hesabı bu ekrandan değiştirilemez.');
            }
            if ($id && ! $actor->isMainAdmin()) {
                abort_unless(
                    $user->role === 'cashier' && (int) $user->branch_id === (int) $actor->branch_id,
                    403,
                    'Şube yöneticileri yalnızca kendi şubelerinin kasiyerlerini yönetebilir.'
                );
            }

            $branchId = (int) $data['branch_id'];
            $previousBranchId = $id ? (int) $user->branch_id : null;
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
                'email' => $data['email'] ?? null,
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
            AuditLog::record($request->user(), 'staff.save', '@'.$user->username.' çalışan hesabı kaydedildi.', $branchId);
            if ($previousBranchId !== null && $previousBranchId !== $branchId) {
                AuditLog::record($request->user(), 'staff.move', '@'.$user->username.' çalışan hesabı başka bir şubeye taşındı.', $previousBranchId);
            }
        }, 3);

        return back()->with('success', 'Çalışan bilgileri kaydedildi.');
    }

    public function customers(Request $request)
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $branchId = $this->selectedBranchId($request);
        $customers = User::with(['branchStamps' => function ($q) use ($branchId) {
            $q->with('branch')->when($branchId !== null, fn ($s) => $s->where('branch_id', $branchId))->orderBy('branch_id');
        }])
            ->where('role', 'customer')
            ->when($branchId !== null, fn ($q) => $q->whereHas('branchStamps', fn ($s) => $s->where('branch_id', $branchId)))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('username', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->latest('id')->paginate(25)->withQueryString();

        $branches = $this->accessibleBranches($request);
        $defaultSettings = LoyaltySetting::current();

        return view('panel.customers', compact('customers', 'branches', 'branchId', 'defaultSettings'));
    }

    public function adjustCustomerStamps(Request $request, int $id)
    {
        $actor = $request->user();
        if (! $actor->isMainAdmin()) {
            if ($request->filled('branch_id')) {
                abort_unless(
                    is_scalar($request->input('branch_id')) && (string) $request->input('branch_id') === (string) $actor->branch_id,
                    403,
                    'Bu şubenin işlemleri için yetkiniz yok.'
                );
            }
            $request->merge(['branch_id' => $actor->branch_id]);
        }

        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'stamps' => ['required', 'integer', 'min:0', 'max:1000'],
            'current_stamps' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        $this->loyalty->adjustStamps(
            $actor,
            $id,
            (int) $data['branch_id'],
            (int) $data['stamps'],
            $data['reason'],
            isset($data['current_stamps']) ? (int) $data['current_stamps'] : null,
        );

        return back()->with('success', 'Müşterinin damga sayısı güncellendi.');
    }

    public function addCustomerToBranch(Request $request)
    {
        $actor = $request->user();
        if (! $actor->isMainAdmin()) {
            if ($request->filled('branch_id')) {
                abort_unless(
                    is_scalar($request->input('branch_id')) && (string) $request->input('branch_id') === (string) $actor->branch_id,
                    403,
                    'Bu şubenin işlemleri için yetkiniz yok.'
                );
            }
            $request->merge(['branch_id' => $actor->branch_id]);
        }

        AccountInput::normalize($request);
        $data = $request->validate([
            'username' => ['required', 'string', 'max:40'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
        ]);

        $customer = User::where('role', 'customer')->where('username', $data['username'])->first();
        if (! $customer) {
            AccountInput::fail('username', 'Bu kullanıcı adıyla kayıtlı bir müşteri bulunamadı.');
        }

        DB::transaction(function () use ($customer, $data, $actor) {
            LoyaltySetting::lock();
            $branchId = (int) $data['branch_id'];
            if (BranchStamp::where('user_id', $customer->id)->where('branch_id', $branchId)->exists()) {
                AccountInput::fail('username', 'Bu müşteri zaten seçilen şubede kayıtlı.');
            }
            BranchStamp::attach($customer->id, $branchId);
            AuditLog::record($actor, 'customer.attach', '@'.$customer->username.' müşterisi şubeye eklendi.', $branchId);
        }, 3);

        return redirect()->route('panel.customers', array_filter([
            'q' => $customer->username,
            'branch' => $actor->isMainAdmin() ? $data['branch_id'] : null,
        ]))->with('success', 'Müşteri şubeye eklendi. Artık damga sayısını düzenleyebilirsiniz.');
    }

    public function updateCustomer(Request $request, int $id)
    {
        abort_unless($request->user()->isMainAdmin(), 403, 'Müşteri hesabının genel durumunu ve şifresini yalnızca ana yönetici değiştirebilir.');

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

    public function settings(Request $request)
    {
        $branchId = $this->selectedBranchId($request);
        $defaults = LoyaltySetting::current();
        $branches = $this->accessibleBranches($request);
        $branch = $branchId !== null ? Branch::findOrFail($branchId) : null;

        return view('panel.settings', [
            'settings' => $branch ? $branch->loyaltySettings($defaults) : $defaults,
            'branch' => $branch,
            'branches' => $branches,
            'branchSettings' => $branches->mapWithKeys(fn (Branch $item) => [$item->id => $item->loyaltySettings($defaults)]),
            'logs' => $this->scope(AuditLog::with('actor'), $request)->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $actor = $request->user();
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'apply_to_all' => ['nullable', 'boolean'],
            'stamp_goal' => ['required', 'integer', 'min:2', 'max:20'],
            'reward_name' => ['required', 'string', 'max:120'],
            'request_ttl_minutes' => ['required', 'integer', 'min:1', 'max:30'],
            'cooldown_seconds' => ['required', 'integer', 'min:0', 'max:3600'],
        ]);

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        if (! $actor->isMainAdmin()) {
            if ($branchId !== null) {
                $this->authorizeOwnBranch($request, $branchId);
            }
            abort_if($request->boolean('apply_to_all'), 403);
            $branchId = (int) $actor->branch_id;
        }

        $values = [
            'stamp_goal' => (int) $data['stamp_goal'],
            'reward_name' => $data['reward_name'],
            'request_ttl_minutes' => (int) $data['request_ttl_minutes'],
            'cooldown_seconds' => (int) $data['cooldown_seconds'],
        ];

        DB::transaction(function () use ($values, $request, $actor, $branchId) {
            $settings = LoyaltySetting::lock();
            $description = "Sadakat ayarları güncellendi: {$values['stamp_goal']} damga = {$values['reward_name']}.";

            if ($branchId !== null) {
                $branch = Branch::findOrFail($branchId);
                $branch->update($values);
                AuditLog::record($actor, 'settings.save', $branch->name.' şubesi için '.$description, $branchId);

                return;
            }

            $settings->update($values);
            AuditLog::record($actor, 'settings.save', 'Genel varsayılanlar güncellendi: '.$values['stamp_goal'].' damga = '.$values['reward_name'].'.');

            if ($request->boolean('apply_to_all')) {
                foreach (Branch::orderBy('id')->get() as $branch) {
                    $branch->update($values);
                    AuditLog::record($actor, 'settings.save', $branch->name.' şubesi için '.$description, (int) $branch->id);
                }
            }
        }, 3);

        return redirect()->route('panel.settings', $actor->isMainAdmin() && $branchId !== null ? ['branch' => $branchId] : [])
            ->with('success', 'Sadakat programı ayarları kaydedildi.');
    }
}
