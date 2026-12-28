<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStamp;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(private LoyaltyService $loyalty) {}

    public function stamps(Request $request)
    {
        $initial = $this->data($request);

        return view('customer.stamps', [
            'initial' => $initial,
            'branch' => $initial['branch_id'] ? Branch::find($initial['branch_id']) : null,
            'branches' => Branch::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function history(Request $request)
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:stamp,reward'],
        ]);
        $type = $filters['type'] ?? null;
        $branch = $type ? self::displayBranch($request) : null;

        $transactions = LoyaltyTransaction::with('branch')
            ->where('user_id', $request->user()->id)
            ->when($type, fn ($q) => $q->where('branch_id', $branch?->id)
                ->where('type', $type)
                ->whereDoesntHave('reversal'))
            ->latest('id')->get();

        return view('customer.history', compact('transactions', 'type', 'branch'));
    }

    public function state(Request $request)
    {
        return response()->json($this->data($request));
    }

    public static function displayBranch(Request $request): ?Branch
    {
        $user = $request->user();
        if ($user->default_branch_id) {
            $preferred = Branch::find($user->default_branch_id);
            if ($preferred) {
                return $preferred;
            }
        }

        $contextId = $request->session()->get('branch_id') ?? $request->cookie('mackbear_branch');
        $branch = $contextId ? Branch::find((int) $contextId) : null;

        if (! $branch) {
            $lastTransaction = LoyaltyTransaction::where('user_id', $user->id)->whereNotNull('branch_id')->latest('id')->first();
            $branch = $lastTransaction?->branch;
        }
        if (! $branch) {
            $card = BranchStamp::where('user_id', $user->id)->orderBy('id')->first();
            $branch = $card?->branch;
        }

        return $branch ?? Branch::where('is_active', true)->orderBy('id')->first();
    }

    private function data(Request $request): array
    {
        $this->loyalty->expire();
        $user = $request->user()->fresh();
        $defaults = LoyaltySetting::current();
        $latest = LoyaltyRequest::with(['branch', 'customer'])
            ->where('user_id', $user->id)
            ->whereNull('seen_at')
            ->latest('id')->first();

        $branch = self::displayBranch($request);

        $settings = $branch ? $branch->loyaltySettings($defaults) : $defaults;
        $branchId = $branch?->id;

        return [
            'branch_id' => $branchId,
            'branch_name' => $branch?->name,
            'stamps' => $branchId ? BranchStamp::balance($user->id, $branchId) : 0,
            'goal' => (int) $settings->stamp_goal,
            'reward_name' => $settings->reward_name,
            'total_stamps' => (int) LoyaltyTransaction::where('user_id', $user->id)
                ->where('branch_id', $branchId)
                ->where('type', 'stamp')->whereDoesntHave('reversal')->sum('amount'),
            'total_rewards' => LoyaltyTransaction::where('user_id', $user->id)
                ->where('branch_id', $branchId)
                ->where('type', 'reward')->whereDoesntHave('reversal')->count(),
            'request' => $latest?->toPayload(),
            'transactions' => LoyaltyTransaction::with('branch')->where('user_id', $user->id)
                ->where('branch_id', $branchId)
                ->latest('id')->limit(3)->get()->map->toPayload()->values()->all(),
        ];
    }

    public function scan(Request $request)
    {
        $data = $request->validate([
            'qr' => ['required', 'string', 'max:1000'],
            'type' => ['required', 'in:stamp,reward'],
        ]);
        $branch = $this->loyalty->resolveQr($data['qr'], $request);
        $loyalty = $this->loyalty->create($request->user(), $branch, $data['type']);
        $request->session()->put('branch_id', $branch->id);

        return response()->json(['request' => $loyalty->load(['branch', 'customer'])->toPayload()]);
    }

    public function testRequest(Request $request)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'type' => ['sometimes', 'required', 'in:stamp,reward'],
        ]);
        $branch = Branch::where('is_active', true)->findOrFail($data['branch_id']);
        $loyalty = $this->loyalty->create($request->user(), $branch, $data['type'] ?? 'stamp');
        $request->session()->put('branch_id', $branch->id);

        return response()->json(['request' => $loyalty->load(['branch', 'customer'])->toPayload()]);
    }

    public function cancel(Request $request, int $id)
    {
        $this->loyalty->cancel($request->user(), $id);

        return response()->json($this->data($request));
    }

    public function acknowledge(Request $request, int $id)
    {
        $loyalty = LoyaltyRequest::where('user_id', $request->user()->id)->findOrFail($id);
        if ($loyalty->status !== 'pending') {
            LoyaltyRequest::whereKey($loyalty->id)->where('status', '!=', 'pending')->update(['seen_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }
}
