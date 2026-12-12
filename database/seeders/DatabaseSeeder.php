<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\User;
use App\Models\ZonaCampus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Siembra datos iniciales idempotentes para produccion y pruebas (UNA Puno).
     */
    public function run(): void
    {
        ZonaCampus::updateOrCreate(
            ['nombre' => 'Ciudad Universitaria UNA Puno'],
            [
                'poligono' => [
                    ['lat' => -15.8265, 'lng' => -70.0200],
                    ['lat' => -15.8265, 'lng' => -70.0135],
                    ['lat' => -15.8215, 'lng' => -70.0135],
                    ['lat' => -15.8215, 'lng' => -70.0200],
                ],
                'margen_error_m' => 15,
                'activa' => true,
            ]
        );

        $encargado = User::updateOrCreate(
            ['email' => 'encargado@unap.edu.pe'],
            [
                'name' => 'Encargado Comedor UNA Puno',
                'rol' => 'Encargado',
                'password' => Hash::make('NutriCampus2026!'),
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'estudiante@est.unap.edu.pe'],
            [
                'name' => 'Estudiante Demo UNA Puno',
                'rol' => 'Estudiante',
                'password' => Hash::make('NutriCampus2026!'),
                'email_verified_at' => now(),
            ]
        );

        $hoy = now()->toDateString();

        $menusDemo = [
            [
                'turno' => 'Desayuno',
                'platos' => [
                    [
                        'nombre' => 'Quinua con leche y pan con queso andino',
                        'descripcion' => 'Desayuno universitario nutritivo del comedor UNA Puno.',
                        'ingredientes' => 'Quinua perlada, leche evaporada, canela, clavo de olor, pan serrano, queso fresco andino',
                    ],
                ],
            ],
            [
                'turno' => 'Almuerzo',
                'platos' => [
                    [
                        'nombre' => 'Sopa de quinua',
                        'descripcion' => 'Entrada caliente altoandina.',
                        'ingredientes' => 'Quinua blanca, papa amarilla, zanahoria, apio, oregano, sal yodada',
                    ],
                    [
                        'nombre' => 'Trucha frita con arroz, papa hervida y ensalada',
                        'descripcion' => 'Plato de fondo balanceado con trucha del Lago Titicaca.',
                        'ingredientes' => 'Trucha fresca (150g), arroz blanco (100g), papa hervida (130g), lechuga, tomate, limon',
                    ],
                ],
            ],
        ];

        foreach ($menusDemo as $item) {
            $menu = Menu::whereDate('fecha', $hoy)
                ->where('turno', $item['turno'])
                ->first();

            if ($menu === null) {
                $menu = Menu::create([
                    'fecha' => $hoy,
                    'turno' => $item['turno'],
                    'user_id' => $encargado->id,
                ]);
            }

            if ($menu->platos()->count() === 0) {
                $menu->platos()->createMany($item['platos']);
            }
        }
    }
}
