<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStamp;
use App\Models\User;
use App\Services\InitialAdmin;
use App\Services\LoyaltyService;
use App\Services\PersistentLogin;
use App\Support\AccountInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public static function contextBranch(Request $request): ?Branch
    {
        $id = $request->session()->get('branch_id') ?? $request->cookie('mackbear_branch');

        return $id ? Branch::whereKey($id)->where('is_active', true)->first() : null;
    }

    public function home(Request $request)
    {
        return $request->user()
            ? redirect()->route($request->user()->homeRoute())
            : redirect()->route('login');
    }

    public function qr(Request $request, string $token)
    {
        $branch = Branch::where('qr_token', $token)->first();
        if (! $branch || ! $branch->is_active) {
            return response()->view('auth.invalid-qr', [], 404);
        }

        $request->session()->put('branch_id', $branch->id);
        if (! $request->user()) {
            $request->session()->put('registration_qr', [
                'branch_id' => $branch->id,
                'token' => $branch->qr_token,
            ]);
        }
        Cookie::queue(Cookie::make('mackbear_branch', (string) $branch->id, 60 * 24 * 30));

        if ($user = $request->user()) {
            return redirect()->route($user->homeRoute());
        }

        return redirect()->route('login');
    }

    public function showLogin(Request $request)
    {
        $staff = $request->routeIs('panel.login');
        if ($request->attributes->get('initial_database_setup')) {
            return view('auth.login', ['staff' => $staff, 'branch' => null]);
        }
        if ($user = $request->user()) {
            return redirect()->route($user->homeRoute());
        }

        return view('auth.login', ['staff' => $staff, 'branch' => self::contextBranch($request)]);
    }

    public function showRegister(Request $request)
    {
        if ($user = $request->user()) {
            return redirect()->route($user->homeRoute());
        }

        return view('auth.register', ['branch' => self::contextBranch($request)]);
    }

    public function login(Request $request)
    {
        AccountInput::normalize($request);
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['nullable', 'boolean'],
            'pwa' => ['nullable', 'boolean'],
        ]);

        $staff = $request->routeIs('panel.login.submit');
        $key = 'login:'.sha1($data['login'].'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            AccountInput::fail('login', 'Çok fazla giriş denemesi yapıldı. '.RateLimiter::availableIn($key).' saniye sonra tekrar deneyin.');
        }

        if ($request->attributes->get('initial_database_setup')) {
            if (! InitialAdmin::check($data['login'], $data['password'])) {
                RateLimiter::hit($key, 60);
                AccountInput::fail('login', 'Kullanıcı adı veya şifre hatalı.');
            }

            RateLimiter::clear($key);
            $request->session()->regenerate();
            $request->session()->put('initial_admin', InitialAdmin::fingerprint());

            $initialAdmin = InitialAdmin::virtualUser();
            Auth::guard('web')->setUser($initialAdmin);
            $request->setUserResolver(fn () => Auth::guard('web')->user());

            $response = app(DatabaseMigrationController::class)->run($request);
            $authenticated = Auth::guard('web')->user();
            if ($authenticated?->exists) {
                return redirect()->route($authenticated->homeRoute());
            }

            return $response;
        }

        $user = User::where('username', $data['login'])
            ->when(str_contains($data['login'], '@'), fn ($q) => $q->orWhere('email', $data['login']))
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            AccountInput::fail('login', 'Kullanıcı adı veya şifre hatalı.');
        }

        if (! $user->canAccess()) {
            AccountInput::fail('login', 'Hesabınız veya bağlı olduğunuz şube aktif değil. Lütfen yönetimle iletişime geçin.');
        }

        if ($staff && ! $user->isStaff()) {
            AccountInput::fail('login', 'Bu giriş ekranı Mackbear çalışanları içindir.');
        }

        RateLimiter::clear($key);
        $remember = $request->boolean('remember')
            || ($user->role === 'customer' && $request->boolean('pwa'));

        PersistentLogin::start($request, $user, $remember);
        $request->session()->forget('registration_qr');

        return redirect()->route($user->homeRoute());
    }

    public function register(Request $request)
    {
        AccountInput::normalize($request);
        $data = $request->validate([
            ...AccountInput::rules(),
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)],
            'privacy' => ['accepted'],
            'remember' => ['nullable', 'boolean'],
            'pwa' => ['nullable', 'boolean'],
        ]);

        $user = DB::transaction(function () use ($data): User {
            $user = new User;
            $user->fill([
                'name' => $data['first_name'].' '.$data['last_name'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
            ]);
            $user->role = 'customer';
            $user->privacy_accepted_at = now();
            $user->save();
            app(LoyaltyService::class)->grantStartingStamps($user);

            return $user->fresh();
        });

        $contextBranch = self::contextBranch($request);
        if ($contextBranch) {
            BranchStamp::attach($user->id, $contextBranch->id);
        }

        PersistentLogin::start($request, $user, $request->boolean('remember') || $request->boolean('pwa'));

        $qr = $request->session()->pull('registration_qr');
        if ($qr) {
            $branch = Branch::whereKey($qr['branch_id'])
                ->where('qr_token', $qr['token'])
                ->where('is_active', true)
                ->first();

            if (! $branch) {
                return redirect()->route('customer.stamps')->withErrors([
                    'loyalty' => 'Hesabın oluşturuldu. QR kod artık geçerli olmadığı için damga isteği gönderilemedi. Kasadaki güncel QR kodu okutabilirsin.',
                ]);
            }

            try {
                app(LoyaltyService::class)->create($user, $branch, 'stamp');
            } catch (ValidationException $e) {
                return redirect()->route('customer.stamps')->withErrors([
                    'loyalty' => 'Hesabın oluşturuldu ancak damga isteği gönderilemedi. '.collect($e->errors())->flatten()->first(),
                ]);
            }
        }

        return redirect()->route('customer.stamps');
    }

    public function persist(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'customer', 403);

        if (! $request->session()->get('persistent_login')) {
            PersistentLogin::remember($request, $user);
        }

        return response()->json(['ok' => true]);
    }

    public function logout(Request $request)
    {
        if ($request->attributes->get('initial_database_setup')) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('panel.login');
        }

        $staff = $request->user()?->isStaff();
        PersistentLogin::end($request);

        return redirect()->route($staff ? 'panel.login' : 'login');
    }
}
