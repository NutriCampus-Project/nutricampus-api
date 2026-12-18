<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nombres', 100)->nullable()->after('name');
            $table->string('apellidos', 100)->nullable()->after('nombres');
        });

        Schema::table('analisis_nutricionales', function (Blueprint $table) {
            $table->string('imagen_path', 255)->nullable()->after('archivo');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['nombres', 'apellidos']);
        });

        Schema::table('analisis_nutricionales', function (Blueprint $table) {
            $table->dropColumn('imagen_path');
        });
    }
};
