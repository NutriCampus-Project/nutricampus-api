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
        Schema::create('zonas_campus', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->json('poligono');
            $table->unsignedInteger('margen_error_m')->default(15);
            $table->boolean('activa')->default(true)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zonas_campus');
    }
};
