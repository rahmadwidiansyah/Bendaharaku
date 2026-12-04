<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_provider_accounts', function (Blueprint $table): void {
            $table->integer('success_count')->default(0)->after('consecutive_failures');
            $table->integer('failure_count')->default(0)->after('success_count');
            $table->timestamp('last_success_at')->nullable()->after('failure_count');
            $table->timestamp('last_failure_at')->nullable()->after('last_success_at');
            $table->integer('avg_latency_ms')->nullable()->after('last_failure_at');
            $table->string('circuit_state', 10)->default('closed')->after('avg_latency_ms'); // closed|open|half_open
            $table->timestamp('circuit_opened_at')->nullable()->after('circuit_state');
        });
    }

    public function down(): void
    {
        Schema::table('ai_provider_accounts', function (Blueprint $table): void {
            $table->dropColumn(['success_count', 'failure_count', 'last_success_at', 'last_failure_at', 'avg_latency_ms', 'circuit_state', 'circuit_opened_at']);
        });
    }
};
