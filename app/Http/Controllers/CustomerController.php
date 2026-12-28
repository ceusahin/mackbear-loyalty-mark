<?php

namespace App\Http\Controllers;

use App\Models\Branch;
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
        return view('customer.stamps', [
            'initial' => $this->data($request),
            'branch' => AuthController::contextBranch($request),
            'branches' => Branch::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function history(Request $request)
    {
        $transactions = LoyaltyTransaction::with('branch')
            ->where('user_id', $request->user()->id)
            ->latest('id')->paginate(20);

        return view('customer.history', compact('transactions'));
    }

    public function state(Request $request)
    {
        return response()->json($this->data($request));
    }

    private function data(Request $request): array
    {
        $this->loyalty->expire();
        $user = $request->user()->fresh();
        $settings = LoyaltySetting::current();
        $latest = LoyaltyRequest::with(['branch', 'customer'])
            ->where('user_id', $user->id)
            ->whereNull('seen_at')
            ->latest('id')->first();

        return [
            'stamps' => $user->stamps,
            'goal' => (int) $settings->stamp_goal,
            'reward_name' => $settings->reward_name,
            'total_stamps' => (int) LoyaltyTransaction::where('user_id', $user->id)
                ->where('type', 'stamp')->whereDoesntHave('reversal')->sum('amount'),
            'total_rewards' => LoyaltyTransaction::where('user_id', $user->id)
                ->where('type', 'reward')->whereDoesntHave('reversal')->count(),
            'request' => $latest?->toPayload(),
            'transactions' => LoyaltyTransaction::with('branch')->where('user_id', $user->id)
                ->latest('id')->limit(5)->get()->map->toPayload()->values()->all(),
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
        ]);
        $branch = Branch::where('is_active', true)->findOrFail($data['branch_id']);
        $loyalty = $this->loyalty->create($request->user(), $branch, 'stamp');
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
