<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZonaCampusTest extends TestCase
{
    use RefreshDatabase;

    public function test_consulta_poligono_activo_una_puno(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->getJson('/api/zonas-campus');

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('zona.nombre', 'Ciudad Universitaria UNA Puno')
            ->assertJsonPath('zona.margen_error_m', 15)
            ->assertJsonCount(4, 'zona.poligono');
    }

    public function test_valida_coordenada_dentro_en_margen_15m_y_fuera_del_campus(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Centro aproximado de Ciudad Universitaria UNA Puno
        $this->postJson('/api/zonas-campus/validar', [
            'latitud' => -15.8240,
            'longitud' => -70.0168,
        ])->assertStatus(200)
            ->assertJsonPath('dentro_campus', true)
            ->assertJsonPath('distancia_borde_m', 0)
            ->assertJsonPath('margen_error_m', 15);

        // ~10 metros al sur del limite (-15.8265), dentro del margen de error GPS de 15 m
        $this->postJson('/api/zonas-campus/validar', [
            'latitud' => -15.82659,
            'longitud' => -70.0168,
        ])->assertStatus(200)
            ->assertJsonPath('dentro_campus', true)
            ->assertJsonPath('margen_error_m', 15);

        // Plaza de Armas de Puno (fuera del campus)
        $this->postJson('/api/zonas-campus/validar', [
            'latitud' => -15.8402,
            'longitud' => -70.0280,
        ])->assertStatus(200)
            ->assertJsonPath('dentro_campus', false);

        // Coordenadas invalidas
        $this->postJson('/api/zonas-campus/validar', [
            'latitud' => 120.5,
            'longitud' => -70.0168,
        ])->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR');
    }

    public function test_validacion_permite_acceso_cuando_geofence_esta_desactivado(): void
    {
        $this->seed(DatabaseSeeder::class);
        config()->set('services.nutricampus.campus_geofence_enabled', false);

        // Plaza de Armas de Puno (fuera del campus), permitida en modo abierto
        $this->postJson('/api/zonas-campus/validar', [
            'latitud' => -15.8402,
            'longitud' => -70.0280,
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('dentro_campus', true)
            ->assertJsonPath('geofence_activo', false);
    }

    public function test_margen_extra_gps_evita_falsos_negativos_en_interiores(): void
    {
        $this->seed(DatabaseSeeder::class);
        config()->set('services.nutricampus.campus_geofence_enabled', true);
        config()->set('services.nutricampus.gps_extra_margin_m', 50);

        // ~40 metros al sur del limite (-15.8265): falla con 15m, pasa con 15m + 50m = 65m
        $this->postJson('/api/zonas-campus/validar', [
            'latitud' => -15.82686,
            'longitud' => -70.0168,
        ])->assertStatus(200)
            ->assertJsonPath('dentro_campus', true)
            ->assertJsonPath('geofence_activo', true)
            ->assertJsonPath('margen_error_m', 65);
    }
}
