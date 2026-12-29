<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyTransaction;
use App\Services\PersistentLogin;
use App\Support\AccountInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        if ($user->isStaff()) {
            return view('panel.profile');
        }

        return view('customer.profile', [
            'totalStamps' => (int) LoyaltyTransaction::where('user_id', $user->id)
                ->whereIn('type', LoyaltyTransaction::STAMP_TYPES)->whereDoesntHave('reversal')->sum('amount'),
            'totalRewards' => LoyaltyTransaction::where('user_id', $user->id)
                ->where('type', 'reward')->whereDoesntHave('reversal')->count(),
        ]);
    }

    public function update(Request $request)
    {
        AccountInput::normalize($request);
        $user = $request->user();
        $data = $request->validate(AccountInput::rules($user->id));

        $user->update([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'name' => $data['first_name'].' '.$data['last_name'],
            'username' => $data['username'],
            'email' => $data['email'] ?? null,
        ]);

        return back()->with('success', 'Profil bilgileriniz güncellendi.');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)],
        ], [
            'current_password.current_password' => 'Mevcut şifreniz hatalı.',
        ]);

        $user = $request->user();
        $remember = (bool) $request->session()->get('persistent_login');
        $branch = $request->session()->get('branch_id');

        DB::transaction(function () use ($user, $data) {
            $user->password = $data['password'];
            $user->revokeSessions();
        });

        PersistentLogin::start($request, $user->fresh(), $remember);
        if ($branch) {
            $request->session()->put('branch_id', $branch);
        }

        return back()->with('success', 'Şifreniz değiştirildi. Diğer cihazlardaki oturumlar kapatıldı.');
    }
}
