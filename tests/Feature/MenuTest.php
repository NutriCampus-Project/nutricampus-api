<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_encargado_puede_publicar_en_formato_estructurado_y_simple_julissa(): void
    {
        $encargado = User::factory()->encargado()->create();
        Sanctum::actingAs($encargado);

        $hoy = now()->toDateString();

        $resEstructurado = $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Almuerzo',
            'platos' => [
                [
                    'nombre' => 'Sopa de quinua',
                    'descripcion' => 'Entrada caliente',
                    'ingredientes' => 'Quinua, papa, zanahoria, apio',
                ],
                [
                    'nombre' => 'Trucha frita con arroz',
                    'ingredientes' => 'Trucha, arroz, papa hervida, ensalada',
                ],
            ],
        ]);

        $resEstructurado->assertStatus(201)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('menu.fecha', $hoy)
            ->assertJsonPath('menu.turno', 'Almuerzo')
            ->assertJsonCount(2, 'menu.platos');

        $resSimple = $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Desayuno',
            'plato_principal' => 'Pollo al horno con pure de papa',
            'ingredientes' => 'Pollo, papa amarilla, leche, mantequilla, ensalada',
        ]);

        $resSimple->assertStatus(201)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('menu.turno', 'Desayuno')
            ->assertJsonPath('menu.platos.0.nombre', 'Pollo al horno con pure de papa');
    }

    public function test_estudiante_y_anonimo_no_pueden_publicar_menus(): void
    {
        $this->postJson('/api/menus', [
            'fecha' => now()->toDateString(),
            'turno' => 'Desayuno',
            'plato_principal' => 'Quinua con leche',
            'ingredientes' => 'Quinua, leche',
        ])->assertStatus(401);

        $estudiante = User::factory()->create(['rol' => 'Estudiante']);
        Sanctum::actingAs($estudiante);

        $this->postJson('/api/menus', [
            'fecha' => now()->toDateString(),
            'turno' => 'Desayuno',
            'plato_principal' => 'Quinua con leche',
            'ingredientes' => 'Quinua, leche',
        ])->assertStatus(403)
            ->assertJsonPath('estado', 'ERROR');
    }

    public function test_validaciones_julissa_y_conflicto_duplicado_409(): void
    {
        $encargado = User::factory()->encargado()->create();
        Sanctum::actingAs($encargado);
        $hoy = now()->toDateString();

        $this->postJson('/api/menus', [
            'fecha' => '12/12/2026',
            'turno' => 'Almuerzo',
            'plato_principal' => 'Trucha frita',
            'ingredientes' => 'Trucha, arroz',
        ])->assertStatus(422)
            ->assertJsonPath('mensaje', 'Fecha no válida. Use el formato AAAA-MM-DD.');

        $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Lonche',
            'plato_principal' => 'Mate de coca',
            'ingredientes' => 'Hoja de coca, agua',
        ])->assertStatus(422)
            ->assertJsonPath('mensaje', 'Turno no válido. Seleccione Desayuno o Almuerzo.');

        $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Cena',
            'plato_principal' => 'Pollo al horno',
            'ingredientes' => 'Pollo, papa',
        ])->assertStatus(422)
            ->assertJsonPath('mensaje', 'Turno no válido. Seleccione Desayuno o Almuerzo.');

        $this->getJson('/api/menus?turno=Cena')
            ->assertStatus(422)
            ->assertJsonPath('mensaje', 'Turno no válido. Seleccione Desayuno o Almuerzo.');

        $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Desayuno',
            'plato_principal' => str_repeat('A', 101),
            'ingredientes' => 'Quinua, leche',
        ])->assertStatus(422)
            ->assertJsonPath('mensaje', 'El nombre del plato no puede superar los 100 caracteres.');

        $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Desayuno',
            'plato_principal' => 'Quinua con leche',
            'ingredientes' => '   ',
        ])->assertStatus(422)
            ->assertJsonPath('mensaje', 'El nombre del plato y los ingredientes son obligatorios.');

        $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Desayuno',
            'plato_principal' => 'Quinua con leche',
            'ingredientes' => 'Quinua, leche',
        ])->assertStatus(201);

        $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Desayuno',
            'plato_principal' => 'Avena con manzana',
            'ingredientes' => 'Avena, manzana',
        ])->assertStatus(409)
            ->assertJsonPath('estado', 'ERROR')
            ->assertJsonStructure(['estado', 'mensaje', 'menu_id']);
    }

    public function test_consulta_publica_hoy_filtros_actualizacion_y_eliminacion(): void
    {
        $this->getJson('/api/menus/hoy')
            ->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('menus', []);

        $encargado = User::factory()->encargado()->create();
        Sanctum::actingAs($encargado);
        $hoy = now()->toDateString();

        $creado = $this->postJson('/api/menus', [
            'fecha' => $hoy,
            'turno' => 'Almuerzo',
            'plato_principal' => 'Guiso de res con chuno',
            'ingredientes' => 'Res, chuno, arroz, papa',
        ]);
        $menuId = $creado->json('menu.id');

        $this->getJson('/api/menus/hoy')
            ->assertStatus(200)
            ->assertJsonCount(1, 'menus')
            ->assertJsonPath('menus.0.turno', 'Almuerzo');

        $this->getJson("/api/menus?fecha={$hoy}&turno=Almuerzo")
            ->assertStatus(200)
            ->assertJsonCount(1, 'menus');

        $this->putJson("/api/menus/{$menuId}", [
            'fecha' => $hoy,
            'turno' => 'Almuerzo',
            'platos' => [
                [
                    'nombre' => 'Pesque de quinua con queso',
                    'ingredientes' => 'Quinua, queso fresco, leche',
                ],
            ],
        ])->assertStatus(200)
            ->assertJsonPath('menu.platos.0.nombre', 'Pesque de quinua con queso');

        $this->deleteJson("/api/menus/{$menuId}")
            ->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        $this->getJson('/api/menus/hoy')
            ->assertStatus(200)
            ->assertJsonPath('menus', []);
    }
}
