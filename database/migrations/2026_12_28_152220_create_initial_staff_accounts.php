<?php

use App\Support\InitialStaffAccounts;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (config('app.generating_install_sql')) {
            return;
        }

        InitialStaffAccounts::create();
    }

    /**
     * Preserve accounts and their history when rolling back.
     */
    public function down(): void {}
};
