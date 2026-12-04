<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mengembalikan Default UI sebagai tema default aplikasi.
 *
 * - Default kolom users.ui_theme kembali 'm3' → 'default' (user baru).
 * - Nilai 'm3' yang ada dibackfill ke 'default' agar redesign Default UI
 *   langsung terpakai; M3 tetap tersedia sebagai tema alternatif di Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'ui_theme')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('ui_theme', 20)->default('default')->change();
            });

            DB::table('users')->where('ui_theme', 'm3')->update(['ui_theme' => 'default']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'ui_theme')) {
            DB::table('users')->where('ui_theme', 'default')->update(['ui_theme' => 'm3']);

            Schema::table('users', function (Blueprint $table) {
                $table->string('ui_theme', 20)->default('m3')->change();
            });
        }
    }
};
