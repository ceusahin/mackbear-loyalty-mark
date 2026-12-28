<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('stamp_goal')->default(10);
            $table->string('reward_name', 120)->default('1 ücretsiz içecek');
            $table->unsignedInteger('request_ttl_minutes')->default(5);
            $table->unsignedInteger('cooldown_seconds')->default(60);
            $table->timestamps();
        });

        Schema::create('loyalty_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('type', 20);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('pending_user_id')->nullable()->unique();
            $table->unsignedInteger('stamp_cost')->default(1);
            $table->string('reward_name', 120)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users');
            $table->string('reason')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('seen_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('loyalty_request_id')->nullable()->unique()->constrained('loyalty_requests');
            $table->foreignId('reversed_transaction_id')->nullable()->unique()->constrained('loyalty_transactions');
            $table->string('type', 20);
            $table->integer('amount');
            $table->unsignedInteger('balance_after');
            $table->string('description');
            $table->timestamps();
            $table->index(['branch_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action', 100);
            $table->string('description', 500);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('loyalty_requests');
        Schema::dropIfExists('loyalty_settings');
    }
};
