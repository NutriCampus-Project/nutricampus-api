<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('menus')->where('turno', 'Cena')->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Eliminación irreversible de registros heredados del turno Cena.
    }
};
