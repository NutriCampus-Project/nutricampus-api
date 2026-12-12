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
        Schema::create('alimentos_detectados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analisis_nutricional_id')
                ->constrained('analisis_nutricionales')
                ->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->double('porcion_g');
            $table->double('calorias_kcal');
            $table->double('proteinas_g');
            $table->double('carbohidratos_g');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alimentos_detectados');
    }
};
