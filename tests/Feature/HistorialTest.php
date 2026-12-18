<?php

namespace Tests\Feature;

use App\Models\AnalisisNutricional;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SyntheticDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HistorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_escaneo_autenticado_persiste_historial_y_previene_idor(): void
    {
        $usuarioA = User::factory()->create();
        $usuarioB = User::factory()->create();

        Sanctum::actingAs($usuarioA);

        $escaneo = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo_unap.jpg',
            'tamano_kb' => 2400,
            'latitud' => -15.8240,
            'longitud' => -70.0168,
            'porciones' => [
                'trucha_frita' => 150,
                'arroz_blanco' => 100,
                'papa_hervida' => 130,
            ],
        ]);

        $escaneo->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonStructure(['estado', 'mensaje', 'analisis_id', 'reporte']);

        $analisisId = $escaneo->json('analisis_id');

        $this->getJson('/api/historial')
            ->assertStatus(200)
            ->assertJsonCount(1, 'historial')
            ->assertJsonPath('historial.0.id', $analisisId)
            ->assertJsonPath('historial.0.calorias_kcal', 528.1)
            ->assertJsonCount(3, 'historial.0.alimentos');

        $this->getJson("/api/historial/{$analisisId}")
            ->assertStatus(200)
            ->assertJsonPath('analisis.id', $analisisId);

        // Usuario B no puede ver ni eliminar el analisis de Usuario A (anti-IDOR)
        Sanctum::actingAs($usuarioB);

        $this->getJson('/api/historial')
            ->assertStatus(200)
            ->assertJsonCount(0, 'historial');

        $this->getJson("/api/historial/{$analisisId}")
            ->assertStatus(404);

        $this->deleteJson("/api/historial/{$analisisId}")
            ->assertStatus(404);

        // Usuario A si puede eliminar su propio analisis
        Sanctum::actingAs($usuarioA);

        $this->deleteJson("/api/historial/{$analisisId}")
            ->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        $this->assertDatabaseMissing('analisis_nutricionales', ['id' => $analisisId]);
        $this->assertDatabaseCount('alimentos_detectados', 0);
    }

    public function test_modo_invitado_exige_campus_y_aplica_limite_por_device_id(): void
    {
        $this->seed(DatabaseSeeder::class);
        config()->set('services.nutricampus.guest_rate_limit_enabled', true);

        $deviceA = 'flutter-uuid-device-a';
        $deviceB = 'flutter-uuid-device-b';
        RateLimiter::clear('guest_scan:device:'.hash('sha256', $deviceA));
        RateLimiter::clear('guest_scan:device:'.hash('sha256', $deviceB));

        // Sin coordenadas en modo_invitado=true -> 422
        $this->withHeader('X-Device-Id', $deviceA)->postJson('/api/escaneos', [
            'modo_invitado' => true,
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(422);

        // Fuera del campus -> 403
        $this->withHeader('X-Device-Id', $deviceA)->postJson('/api/escaneos', [
            'modo_invitado' => true,
            'latitud' => -15.8402,
            'longitud' => -70.0280,
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(403)
            ->assertJsonPath('dentro_campus', false);

        // 3 escaneos validos dentro del campus para deviceA
        for ($i = 1; $i <= 3; $i++) {
            $res = $this->withHeader('X-Device-Id', $deviceA)->postJson('/api/escaneos', [
                'modo_invitado' => true,
                'latitud' => -15.8240,
                'longitud' => -70.0168,
                'archivo' => 'almuerzo.jpg',
                'tamano_kb' => 1200,
                'porciones' => ['trucha_frita' => 150],
            ]);
            $res->assertStatus(200)
                ->assertJsonMissingPath('analisis_id');
        }

        // 4to escaneo para deviceA -> 429
        $this->withHeader('X-Device-Id', $deviceA)->postJson('/api/escaneos', [
            'modo_invitado' => true,
            'latitud' => -15.8240,
            'longitud' => -70.0168,
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(429);

        // deviceB en la misma IP (Wi-Fi NAT campus) sigue teniendo su propia cuota -> 200
        $this->withHeader('X-Device-Id', $deviceB)->postJson('/api/escaneos', [
            'modo_invitado' => true,
            'latitud' => -15.8240,
            'longitud' => -70.0168,
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(200);

        // Modo invitado no guarda historial en BD
        $this->assertDatabaseCount('analisis_nutricionales', 0);

        // Usuario autenticado nunca es bloqueado por cuota de invitado
        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $this->withHeader('X-Device-Id', $deviceA)->postJson('/api/escaneos', [
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(200)
            ->assertJsonStructure(['estado', 'mensaje', 'analisis_id', 'reporte']);
    }

    public function test_escaneo_permite_acceso_libre_cuando_geofence_esta_desactivado(): void
    {
        $this->seed(DatabaseSeeder::class);
        config()->set('services.nutricampus.campus_geofence_enabled', false);
        config()->set('services.nutricampus.guest_rate_limit_enabled', false);

        // Sin coordenadas aunque el cliente envie modo_invitado=true -> 200
        $this->postJson('/api/escaneos', [
            'modo_invitado' => true,
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        // Fuera del campus (Plaza de Armas de Puno) -> 200
        $this->postJson('/api/escaneos', [
            'modo_invitado' => true,
            'latitud' => -15.8402,
            'longitud' => -70.0280,
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 1200,
            'porciones' => ['trucha_frita' => 150],
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK');
    }

    public function test_seeder_datos_sinteticos_es_idempotente_y_cubre_niveles_caloricos(): void
    {
        Storage::fake('public');

        $this->seed(SyntheticDataSeeder::class);
        $this->seed(SyntheticDataSeeder::class);

        $this->assertDatabaseCount('analisis_nutricionales', 20);
        $this->assertSame(6, User::count());

        $niveles = AnalisisNutricional::all()
            ->pluck('evaluacion_nutricional.nivel_calorico')
            ->countBy()
            ->all();

        $this->assertSame(10, $niveles['ADECUADO'] ?? 0);
        $this->assertSame(5, $niveles['ALTO'] ?? 0);
        $this->assertSame(5, $niveles['BAJO'] ?? 0);

        $demo = User::where('email', 'estudiante@est.unap.edu.pe')->firstOrFail();
        $analisisDemo = AnalisisNutricional::where('user_id', $demo->id)->get();
        $fechasDemo = $analisisDemo
            ->map(fn (AnalisisNutricional $a): string => $a->created_at?->toDateString() ?? '')
            ->unique()
            ->count();

        $this->assertCount(8, $analisisDemo);
        $this->assertSame(7, $fechasDemo);

        foreach ($analisisDemo as $item) {
            $this->assertNotNull($item->imagen_path);
            Storage::disk('public')->assertExists($item->imagen_path);
        }
    }

    public function test_escaneo_con_imagen_real_guarda_imagen_url_y_borra_archivo_al_eliminar(): void
    {
        Storage::fake('public');
        config()->set('services.vision_ia.provider', 'local');

        $usuario = User::factory()->create();
        Sanctum::actingAs($usuario);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $archivo = UploadedFile::fake()->createWithContent('plato_trucha.png', $pngBytes);

        $res = $this->post('/api/escaneos', [
            'foto' => $archivo,
            'latitud' => -15.8240,
            'longitud' => -70.0168,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonStructure(['estado', 'mensaje', 'analisis_id', 'imagen_url', 'fecha', 'reporte']);

        $analisisId = (int) $res->json('analisis_id');
        $imagenUrl = (string) $res->json('imagen_url');

        $this->assertStringContainsString('/storage/escaneos/'.$usuario->id.'/', $imagenUrl);
        $this->assertStringEndsWith('.png', $imagenUrl);

        $registro = AnalisisNutricional::findOrFail($analisisId);
        $this->assertNotNull($registro->imagen_path);
        Storage::disk('public')->assertExists($registro->imagen_path);

        $this->getJson('/api/historial')
            ->assertStatus(200)
            ->assertJsonPath('historial.0.imagen_url', $imagenUrl);

        $this->getJson("/api/historial/{$analisisId}")
            ->assertStatus(200)
            ->assertJsonPath('analisis.imagen_url', $imagenUrl);

        $this->deleteJson("/api/historial/{$analisisId}")
            ->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        Storage::disk('public')->assertMissing($registro->imagen_path);
    }
}
