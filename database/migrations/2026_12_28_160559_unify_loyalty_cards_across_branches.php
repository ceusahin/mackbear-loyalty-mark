<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (config('app.generating_install_sql')) {
            return;
        }

        DB::transaction(function (): void {
            $fields = ['stamp_goal', 'reward_name', 'request_ttl_minutes', 'cooldown_seconds'];

            DB::table('users')->where('role', 'customer')->orderBy('id')->chunkById(200, function ($customers): void {
                foreach ($customers as $customer) {
                    $cards = DB::table('branch_stamps')->where('user_id', $customer->id);
                    if ($cards->exists()) {
                        DB::table('users')->where('id', $customer->id)->update([
                            'stamps' => (int) DB::table('branch_stamps')->where('user_id', $customer->id)->sum('stamps'),
                        ]);
                    }
                }
            });

            $defaults = DB::table('loyalty_settings')->where('id', 1)->first();
            if (! $defaults) {
                return;
            }

            $latest = DB::table('audit_logs')->where('action', 'settings.save')->orderByDesc('id')->first();
            $source = null;
            if ($latest) {
                if ($latest->branch_id !== null) {
                    $source = DB::table('branches')->where('id', $latest->branch_id)->first();
                }
            } else {
                $source = DB::table('branches')->where(function ($query) use ($fields): void {
                    foreach ($fields as $field) {
                        $query->orWhereNotNull($field);
                    }
                })->orderByDesc('is_active')->orderBy('id')->first();
            }

            if ($source) {
                $values = [];
                foreach ($fields as $field) {
                    $values[$field] = $source->{$field} ?? $defaults->{$field};
                }
                DB::table('loyalty_settings')->where('id', 1)->update($values + ['updated_at' => now()]);
            }

            DB::table('branches')->update(array_fill_keys($fields, null));
        });
    }

    /**
     * Restore a single branch balance per customer. Previous branch-specific settings cannot be restored.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('users')->where('role', 'customer')->orderBy('id')->chunkById(200, function ($customers): void {
                foreach ($customers as $customer) {
                    $first = DB::table('branch_stamps')->where('user_id', $customer->id)->orderBy('id')->value('id');
                    if ($first) {
                        DB::table('branch_stamps')->where('user_id', $customer->id)->update(['stamps' => 0]);
                        DB::table('branch_stamps')->where('id', $first)->update(['stamps' => (int) $customer->stamps]);
                    }
                }
            });
        });
    }
};
