<?php

namespace App\Http\Controllers;

use App\Services\PersistentLogin;
use App\Support\AccountInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return view($request->user()->isStaff() ? 'panel.profile' : 'customer.profile');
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
            'phone' => $data['phone'] ?? null,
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
