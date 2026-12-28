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
            $table->string('phone', 30)->nullable();
            $table->string('instagram', 30)->nullable();
            $table->string('working_hours', 120)->nullable();
            $table->string('website', 255)->nullable();
        });

        // A fresh SQL installation inserts branch contact details directly.
        if (config('app.generating_install_sql')) {
            return;
        }

        DB::table('branches')->where('slug', 'serdivan')->update([
            'phone' => '+90 554 744 11 45',
            'instagram' => 'mackbearcoffee',
            'website' => 'https://www.mackbearcoffee.com/',
        ]);
        DB::table('branches')->where('slug', 'cark')->update([
            'phone' => '+90 545 879 06 71',
            'instagram' => 'mackbearcoffee',
            'working_hours' => 'Her gün 07:00 – 23:30',
            'website' => 'https://www.mackbearcoffee.com/',
        ]);
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['phone', 'instagram', 'working_hours', 'website']);
        });
    }
};
