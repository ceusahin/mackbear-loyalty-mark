<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PrepareInitialDatabaseSetup;
use App\Models\AuditLog;
use App\Services\InitialAdmin;
use App\Services\PersistentLogin;
use Closure;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class DatabaseMigrationController extends Controller
{
    public function __construct(private Migrator $migrator) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->route('panel.login');
        }

        $this->authorizeMainAdmin($request);

        $migrations = $this->migrations();

        return view('panel.database-migration', [
            'migrations' => $migrations,
            'pendingCount' => collect($migrations)->where('ran', false)->count(),
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $this->authorizeMainAdmin($request);

        return $this->withLock(function () use ($request): RedirectResponse {
            try {
                $initial = (bool) $request->attributes->get('initial_database_setup');
                if ($initial) {
                    abort_unless(PrepareInitialDatabaseSetup::needsInitialSetup() && InitialAdmin::authenticated($request), 403);

                    $tables = Schema::getTableListing(schemaQualified: false);
                    if ($tables !== [] && ! $this->migrator->repositoryExists()) {
                        return redirect()->route('panel.database-migration')->withErrors([
                            'migration' => 'Seçilen veritabanında farklı tablolar bulunuyor. Mackbear için boş bir veritabanı kullanın.',
                        ]);
                    }
                }

                $before = collect($this->migrations())->where('ran', true)->count();
                $needsSeed = $initial || ! Schema::hasTable('loyalty_settings') || ! DB::table('loyalty_settings')->exists();

                $this->migrate();

                $admin = $request->user();
                DB::transaction(function () use ($initial, $needsSeed, &$admin): void {
                    if ($needsSeed) {
                        app(DatabaseSeeder::class)->__invoke();
                    }
                    if ($initial) {
                        $admin = InitialAdmin::create();
                    }
                });

                $count = collect($this->migrations())->where('ran', true)->count() - $before;
                $message = $count > 0
                    ? "{$count} migration başarıyla çalıştırıldı."
                    : 'Veritabanı güncel. Çalıştırılacak migration yok.';

                if ($count > 0 || $initial) {
                    AuditLog::record($admin, 'database.migrated', $message);
                }

                if ($initial) {
                    InitialAdmin::forget();
                    $request->session()->forget('initial_admin');
                    PersistentLogin::start($request, $admin, false);

                    $originalDriver = $request->attributes->get('initial_session_driver');
                    if ($originalDriver && $originalDriver !== config('session.driver')) {
                        $request->session()->setHandler(app('session')->driver($originalDriver)->getHandler());
                    }
                }

                return redirect()->route('panel.database-migration')->with('success', $message);
            } catch (Throwable $exception) {
                report($exception);

                return redirect()->route('panel.database-migration')->withErrors([
                    'migration' => 'Migration işlemi tamamlanamadı: '.$exception->getMessage(),
                ]);
            }
        });
    }

    private function authorizeMainAdmin(Request $request): void
    {
        abort_unless($request->user()?->isMainAdmin(), 403);
    }

    private function migrate(): void
    {
        $exitCode = Artisan::call('migrate', [
            '--force' => true,
            '--no-interaction' => true,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException(trim(Artisan::output()) ?: 'Migration komutu başarısız oldu.');
        }
    }

    /** @return list<array{name: string, ran: bool, batch: int|null}> */
    private function migrations(): array
    {
        $ran = [];
        if ($this->migrator->repositoryExists()) {
            $table = config('database.migrations.table', 'migrations');
            foreach (DB::table($table)->get(['migration', 'batch']) as $migration) {
                $ran[$migration->migration] = (int) $migration->batch;
            }
        }

        $files = $this->migrator->getMigrationFiles(
            array_merge($this->migrator->paths(), [database_path('migrations')])
        );

        $migrations = [];
        foreach (array_keys($files) as $name) {
            $migrations[] = [
                'name' => (string) $name,
                'ran' => array_key_exists($name, $ran),
                'batch' => $ran[$name] ?? null,
            ];
        }

        return $migrations;
    }

    private function withLock(Closure $callback): RedirectResponse
    {
        $directory = storage_path('framework');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $lock = fopen($directory.'/database-migration.lock', 'c');
        if (! $lock) {
            throw new RuntimeException('Migration kilidi oluşturulamadı. storage klasörünün yazma izinlerini kontrol edin.');
        }

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                return redirect()->route('panel.database-migration')->withErrors([
                    'migration' => 'Başka bir migration işlemi devam ediyor. Lütfen biraz sonra tekrar deneyin.',
                ]);
            }

            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            ignore_user_abort(true);

            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
