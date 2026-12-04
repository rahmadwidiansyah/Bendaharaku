<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_model_catalog', function (Blueprint $table) {
            // Capability tool calling per model, diisi saat discovery.
            // Nullable: baris lama memakai heuristik nama di ModelResolver
            // sampai discovery berikutnya menulis flag eksplisit.
            $table->boolean('supports_tools')->nullable()->after('supports_generate');
        });
    }

    public function down(): void
    {
        Schema::table('ai_model_catalog', function (Blueprint $table) {
            $table->dropColumn('supports_tools');
        });
    }
};
