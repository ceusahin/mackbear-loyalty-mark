<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->unsignedInteger('stamp_goal')->nullable();
            $table->string('reward_name', 120)->nullable();
            $table->unsignedInteger('request_ttl_minutes')->nullable();
            $table->unsignedInteger('cooldown_seconds')->nullable();
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained('branches');
        });

        Schema::create('branch_stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('branch_id')->constrained('branches');
            $table->unsignedInteger('stamps')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'branch_id']);
        });

        if (config('app.generating_install_sql')) {
            return;
        }

        DB::transaction(function () {
            $hasMainAdmin = DB::table('users')->where('role', 'admin')->whereNull('branch_id')->exists();
            if (! $hasMainAdmin) {
                $mainAdmin = DB::table('users')->where('role', 'admin')->orderBy('id')->first();
                if ($mainAdmin) {
                    DB::table('users')->where('id', $mainAdmin->id)->update(['branch_id' => null]);
                }
            }

            $oldCarkAdmin = DB::table('users')->where('username', 'cark.admin')->where('role', 'admin')->first();
            if ($oldCarkAdmin && ! DB::table('users')->where('username', 'admin.cark')->exists()) {
                DB::table('users')->where('id', $oldCarkAdmin->id)->update(['username' => 'admin.cark']);
            }

            foreach (DB::table('users')->whereNotNull('branch_id')->get(['id', 'branch_id']) as $staff) {
                DB::table('audit_logs')->where('actor_id', $staff->id)->update(['branch_id' => $staff->branch_id]);
            }

            $firstBranchId = DB::table('branches')->orderBy('id')->value('id');
            if (! $firstBranchId) {
                return;
            }

            DB::table('users')->where('role', 'customer')->orderBy('id')->chunkById(200, function ($customers) use ($firstBranchId) {
                foreach ($customers as $customer) {
                    $balances = [];
                    $created = [];

                    $remember = function (int $branchId, $at) use (&$balances, &$created) {
                        if (! array_key_exists($branchId, $balances)) {
                            $balances[$branchId] = 0;
                            $created[$branchId] = $at;
                        } elseif ($at && $at < $created[$branchId]) {
                            $created[$branchId] = $at;
                        }
                    };

                    foreach (DB::table('loyalty_requests')->where('user_id', $customer->id)->orderBy('id')->get() as $request) {
                        $remember((int) $request->branch_id, $request->created_at);
                    }

                    foreach (DB::table('loyalty_transactions')->where('user_id', $customer->id)->orderBy('id')->get() as $transaction) {
                        $branchId = (int) ($transaction->branch_id ?: $firstBranchId);
                        $remember($branchId, $transaction->created_at);
                        $amount = (int) $transaction->amount;
                        if ($amount >= 0) {
                            $balances[$branchId] += $amount;

                            continue;
                        }

                        $remaining = -$amount;
                        $deducted = min($balances[$branchId], $remaining);
                        $balances[$branchId] -= $deducted;
                        $remaining -= $deducted;
                        foreach (array_keys($balances) as $otherBranchId) {
                            if ($remaining === 0) {
                                break;
                            }
                            $deducted = min($balances[$otherBranchId], $remaining);
                            $balances[$otherBranchId] -= $deducted;
                            $remaining -= $deducted;
                        }
                    }

                    $target = (int) $customer->stamps;
                    $total = array_sum($balances);
                    if ($total < $target) {
                        $branchId = $balances === [] ? (int) $firstBranchId : (int) array_key_last($balances);
                        $remember($branchId, $customer->created_at);
                        $balances[$branchId] += $target - $total;
                    } elseif ($total > $target) {
                        $excess = $total - $target;
                        foreach (array_reverse(array_keys($balances)) as $branchId) {
                            $deducted = min($balances[$branchId], $excess);
                            $balances[$branchId] -= $deducted;
                            $excess -= $deducted;
                        }
                    }

                    foreach ($balances as $branchId => $stamps) {
                        DB::table('branch_stamps')->insert([
                            'user_id' => $customer->id,
                            'branch_id' => $branchId,
                            'stamps' => $stamps,
                            'created_at' => $created[$branchId] ?? now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_stamps');

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['stamp_goal', 'reward_name', 'request_ttl_minutes', 'cooldown_seconds']);
        });
    }
};
