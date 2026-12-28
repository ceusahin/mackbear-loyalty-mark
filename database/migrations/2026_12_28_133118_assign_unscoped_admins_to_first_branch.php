<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $branchId = DB::table('branches')->orderBy('id')->value('id');
        if (! $branchId) {
            return;
        }

        DB::table('users')
            ->where('role', 'admin')
            ->whereNull('branch_id')
            ->update(['branch_id' => $branchId]);
    }

    public function down(): void
    {
        // Branch assignment is not reversed automatically.
    }
};
