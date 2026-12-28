<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('mackbear:admin {username=admin} {branch?}', function () {
    $username = strtolower((string) $this->argument('username'));
    $branchSlug = strtolower((string) $this->argument('branch'));
    $password = $this->secret('Yönetici şifresi (en az 8 karakter)');
    $branchId = $branchSlug !== '' ? DB::table('branches')->where('slug', $branchSlug)->value('id') : null;

    if (! preg_match('/^[a-z][a-z0-9_.]{2,29}$/', $username) || ! is_string($password) || strlen($password) < 8) {
        $this->error('Geçerli bir kullanıcı adı ve en az 8 karakterlik şifre girin.');

        return 1;
    }
    if ($branchSlug !== '' && ! $branchId) {
        $this->error('Geçerli bir şube seçin.');

        return 1;
    }
    if (User::where('username', $username)->exists()) {
        $this->error('Bu kullanıcı adı zaten kullanılıyor.');

        return 1;
    }

    $user = new User([
        'name' => 'Mackbear Yönetici',
        'first_name' => 'Mackbear',
        'last_name' => 'Yönetici',
        'username' => $username,
        'password' => $password,
    ]);
    $user->role = 'admin';
    $user->branch_id = $branchId;
    $user->save();
    $this->info($branchId ? 'Şube yöneticisi hesabı oluşturuldu.' : 'Ana yönetici hesabı oluşturuldu.');
})->purpose('Mackbear ana yöneticisi veya şube yöneticisi hesabı oluşturur');

Artisan::command('mackbear:demo', function () {
    if (! app()->environment('local', 'testing')) {
        $this->error('Demo hesapları yalnızca yerel ortamda oluşturulabilir.');

        return 1;
    }

    $this->call('db:seed', ['--force' => true]);

    $accounts = [
        ['admin', 'Mackbear', 'Yönetici', 'admin', null],
        ['admin.serdivan', 'Serdivan', 'Yönetici', 'admin', 'serdivan'],
        ['admin.cark', 'Çark', 'Yönetici', 'admin', 'cark'],
        ['serdivan', 'Serdivan', 'Kasiyer', 'cashier', 'serdivan'],
        ['cark', 'Çark', 'Kasiyer', 'cashier', 'cark'],
        ['musteri', 'Deniz', 'Yılmaz', 'customer', null],
    ];

    DB::transaction(function () use ($accounts) {
        foreach ($accounts as [$username, $first, $last, $role, $slug]) {
            if (User::where('username', $username)->exists()) {
                continue;
            }
            $user = new User([
                'name' => "$first $last",
                'first_name' => $first,
                'last_name' => $last,
                'username' => $username,
                'password' => 'Mackbear123!',
            ]);
            $user->role = $role;
            $user->branch_id = $slug ? DB::table('branches')->where('slug', $slug)->value('id') : null;
            $user->save();
        }
    });

    $this->info('Yerel demo hesapları hazır: admin (ana yönetici), admin.serdivan, admin.cark, serdivan, cark, musteri. Şifre: Mackbear123!');
})->purpose('Yerel geliştirme için demo hesapları oluşturur');
