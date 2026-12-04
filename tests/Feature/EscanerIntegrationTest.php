<?php

namespace Tests\Feature;

use App\Services\VisionIA\ProveedorAlternativoIA;
use App\Services\VisionIA\ServicioVisionIA;
use Tests\TestCase;

class EscanerIntegrationTest extends TestCase
{
    public function test_integracion_vision_ia_y_calculo_nutricional_exitoso(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 2400,
            'porciones' => [
                'trucha_frita' => 150,
                'arroz_blanco' => 100,
                'papa_hervida' => 130,
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('reporte.calorias_kcal', 528.1)
            ->assertJsonPath('reporte.proteinas_g', 36.7)
            ->assertJsonPath('reporte.carbohidratos_g', 54)
            ->assertJsonCount(3, 'reporte.alimentos');
    }

    public function test_rechazo_imagen_supera_5mb_rf08_rnf02(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo_pesado.jpg',
            'tamano_kb' => 6500,
            'porciones' => [
                'trucha_frita' => 150,
                'arroz_blanco' => 100,
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR')
            ->assertJsonPath('mensaje', 'La imagen supera el tamano maximo de 5 MB (5120 KB)');
    }

    public function test_rechazo_formato_imagen_no_permitido_rf08(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'menu.pdf',
            'tamano_kb' => 1200,
            'porciones' => [
                'trucha_frita' => 150,
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR')
            ->assertJsonPath('mensaje', 'Formato de imagen no permitido. Use JPG, JPEG o PNG');
    }

    public function test_reemplazo_adaptador_ia_patron_adapter_rnf08_p18(): void
    {
        $this->app->bind(ServicioVisionIA::class, ProveedorAlternativoIA::class);

        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo_alternativo.jpg',
            'tamano_kb' => 1200,
            'porciones' => [
                'pesque_quinua' => 180,
                'guiso_res' => 140,
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('reporte.proveedor', 'proveedor-alternativo-ia')
            ->assertJsonPath('reporte.calorias_kcal', 520);
    }

    public function test_endpoint_health_disponible(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('servicio', 'nutricampus-api')
            ->assertJsonStructure(['estado', 'servicio', 'timestamp']);
    }

    public function test_rechazo_tamano_invalido_cero_o_negativo(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo.jpg',
            'tamano_kb' => 0,
            'porciones' => [
                'trucha_frita' => 150,
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR')
            ->assertJsonPath('mensaje', 'El tamano de la imagen debe ser mayor a 0 KB');
    }

    public function test_evaluacion_nutricional_plato_adecuado_rf09(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo_equilibrado.jpg',
            'tamano_kb' => 1800,
            'porciones' => [
                'trucha_frita' => 150,
                'arroz_blanco' => 100,
                'papa_hervida' => 130,
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('reporte.calorias_kcal', 528.1)
            ->assertJsonPath('reporte.evaluacion_nutricional.nivel_calorico', 'ADECUADO')
            ->assertJsonPath('reporte.evaluacion_nutricional.alertas', [])
            ->assertJsonPath('reporte.evaluacion_nutricional.recomendacion', 'Plato equilibrado para un almuerzo universitario.');
    }

    public function test_evaluacion_nutricional_alerta_exceso_calorico_y_carbohidratos_rf09(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo_excesivo.jpg',
            'tamano_kb' => 2100,
            'porciones' => [
                'pollo_frito' => 250,
                'arroz_chaufa' => 250,
                'papa_hervida' => 150,
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('reporte.calorias_kcal', 1163)
            ->assertJsonPath('reporte.carbohidratos_g', 110)
            ->assertJsonPath('reporte.evaluacion_nutricional.nivel_calorico', 'ALTO')
            ->assertJsonCount(2, 'reporte.evaluacion_nutricional.alertas')
            ->assertJsonPath('reporte.evaluacion_nutricional.alertas.0', 'Exceso calorico detectado (> 800 kcal). Considere moderar las porciones.')
            ->assertJsonPath('reporte.evaluacion_nutricional.alertas.1', 'Alto contenido de carbohidratos (> 90 g).');
    }

    public function test_evaluacion_nutricional_alerta_bajo_calorico_y_baja_proteina_rf09(): void
    {
        $response = $this->postJson('/api/escaneos', [
            'archivo' => 'almuerzo_ligero.jpg',
            'tamano_kb' => 950,
            'porciones' => [
                'ensalada' => 150,
                'papa_hervida' => 150,
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('reporte.calorias_kcal', 168)
            ->assertJsonPath('reporte.proteinas_g', 4.5)
            ->assertJsonPath('reporte.evaluacion_nutricional.nivel_calorico', 'BAJO')
            ->assertJsonCount(2, 'reporte.evaluacion_nutricional.alertas')
            ->assertJsonPath('reporte.evaluacion_nutricional.alertas.0', 'Aporte calorico bajo para un almuerzo universitario (< 400 kcal).')
            ->assertJsonPath('reporte.evaluacion_nutricional.alertas.1', 'Aporte proteico bajo (< 20 g). Se recomienda complementar con una fuente de proteina.');
    }
}
