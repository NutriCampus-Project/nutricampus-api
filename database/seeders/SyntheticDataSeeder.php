<?php

namespace Database\Seeders;

use App\Models\AnalisisNutricional;
use App\Models\Menu;
use App\Models\User;
use App\Repositories\HistorialRepository;
use App\Services\VisionIA\ServicioVisionIA;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class SyntheticDataSeeder extends Seeder
{
    /**
     * Siembra datos sintéticos idempotentes (usuarios, menús semanales e historial)
     * para pruebas fuera del campus y evidencia del informe técnico.
     */
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        $encargado = User::where('email', 'encargado@unap.edu.pe')->firstOrFail();
        $estudiantes = $this->seedEstudiantes();

        $this->seedMenusSemanales($encargado);
        $this->seedAnalisisSinteticos($estudiantes);
    }

    /**
     * @return list<User>
     */
    private function seedEstudiantes(): array
    {
        $definiciones = [
            ['email' => 'estudiante@est.unap.edu.pe', 'nombres' => 'Estudiante Demo', 'apellidos' => 'UNA Puno'],
            ['email' => 'maria.quispe@est.unap.edu.pe', 'nombres' => 'María', 'apellidos' => 'Quispe Condori'],
            ['email' => 'carlos.mamani@est.unap.edu.pe', 'nombres' => 'Carlos', 'apellidos' => 'Mamani Apaza'],
            ['email' => 'lucia.flores@est.unap.edu.pe', 'nombres' => 'Lucía', 'apellidos' => 'Flores Choque'],
            ['email' => 'diego.rojas@est.unap.edu.pe', 'nombres' => 'Diego', 'apellidos' => 'Rojas Paredes'],
        ];

        $estudiantes = [];

        foreach ($definiciones as $item) {
            $estudiantes[] = User::updateOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['nombres'].' '.$item['apellidos'],
                    'nombres' => $item['nombres'],
                    'apellidos' => $item['apellidos'],
                    'rol' => 'Estudiante',
                    'password' => Hash::make('NutriCampus2026!'),
                    'email_verified_at' => now(),
                ]
            );
        }

        return $estudiantes;
    }

    private function seedMenusSemanales(User $encargado): void
    {
        $plantillasDesayuno = [
            [
                'nombre' => 'Quinua con leche y pan con queso andino',
                'descripcion' => 'Desayuno universitario nutritivo del comedor UNA Puno.',
                'ingredientes' => 'Quinua perlada, leche evaporada, canela, clavo de olor, pan serrano, queso fresco andino',
            ],
            [
                'nombre' => 'Avena con manzana y pan con palta',
                'descripcion' => 'Desayuno energético de media mañana.',
                'ingredientes' => 'Avena en hojuelas, manzana israel, canela, pan serrano, palta hass',
            ],
            [
                'nombre' => 'Maca con leche y tortilla de verduras',
                'descripcion' => 'Desayuno altoandino rico en proteínas.',
                'ingredientes' => 'Harina de maca, leche evaporada, huevo, espinaca, cebolla, pan serrano',
            ],
        ];

        $plantillasAlmuerzo = [
            [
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
            [
                [
                    'nombre' => 'Chaquepa de trigo',
                    'descripcion' => 'Sopa tradicional puneña de trigo partido.',
                    'ingredientes' => 'Trigo partido, papa blanca, zanahoria, hierbabuena, sal yodada',
                ],
                [
                    'nombre' => 'Guiso de res con arroz blanco y papa sancochada',
                    'descripcion' => 'Segundo rico en hierro y proteínas.',
                    'ingredientes' => 'Carne de res (150g), arroz blanco (110g), papa hervida (100g), tomate, cebolla',
                ],
            ],
            [
                [
                    'nombre' => 'Crema de habas verdes',
                    'descripcion' => 'Entrada regional nutritiva.',
                    'ingredientes' => 'Habas frescas, papa amarilla, queso fresco, leche evaporada',
                ],
                [
                    'nombre' => 'Pollo al horno con arroz blanco y ensalada fresca',
                    'descripcion' => 'Plato balanceado bajo en grasas.',
                    'ingredientes' => 'Pollo al horno (160g), arroz blanco (120g), lechuga, zanahoria, pepino',
                ],
            ],
            [
                [
                    'nombre' => 'Sopa de sémola con verduras',
                    'descripcion' => 'Entrada ligera de mediodía.',
                    'ingredientes' => 'Sémola de trigo, zanahoria, apio, papa amarilla',
                ],
                [
                    'nombre' => 'Lentejas guisadas con arroz y trucha frita',
                    'descripcion' => 'Combinación proteica de menestras y pescado.',
                    'ingredientes' => 'Lentejas (180g), arroz blanco (120g), trucha frita (120g)',
                ],
            ],
        ];

        for ($diasAtras = 6; $diasAtras >= 0; $diasAtras--) {
            $fecha = now()->subDays($diasAtras)->toDateString();

            $desayuno = Menu::whereDate('fecha', $fecha)
                ->where('turno', 'Desayuno')
                ->first();

            if ($desayuno === null) {
                $desayuno = Menu::create([
                    'fecha' => $fecha,
                    'turno' => 'Desayuno',
                    'user_id' => $encargado->id,
                ]);
            }

            if ($desayuno->platos()->count() === 0) {
                $desayuno->platos()->create($plantillasDesayuno[$diasAtras % count($plantillasDesayuno)]);
            }

            $almuerzo = Menu::whereDate('fecha', $fecha)
                ->where('turno', 'Almuerzo')
                ->first();

            if ($almuerzo === null) {
                $almuerzo = Menu::create([
                    'fecha' => $fecha,
                    'turno' => 'Almuerzo',
                    'user_id' => $encargado->id,
                ]);
            }

            if ($almuerzo->platos()->count() === 0) {
                $almuerzo->platos()->createMany($plantillasAlmuerzo[$diasAtras % count($plantillasAlmuerzo)]);
            }
        }
    }

    /**
     * @param  list<User>  $estudiantes
     */
    private function seedAnalisisSinteticos(array $estudiantes): void
    {
        /** @var ServicioVisionIA $servicioIA */
        $servicioIA = app(ServicioVisionIA::class);
        /** @var HistorialRepository $historial */
        $historial = app(HistorialRepository::class);

        $escaneos = [
            // 7 casos ADECUADO (400 - 800 kcal)
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_01_almuerzo_trucha.jpg',
                'tamano_kb' => 2150,
                'dias_atras' => 0,
                'hora' => 12,
                'minuto' => 35,
                'latitud' => -15.8240,
                'longitud' => -70.0168,
                'porciones' => ['trucha_frita' => 150, 'arroz_blanco' => 100, 'papa_hervida' => 130, 'ensalada' => 80],
            ],
            [
                'user_idx' => 1,
                'archivo' => 'sintetico_02_pollo_horno.jpg',
                'tamano_kb' => 1890,
                'dias_atras' => 1,
                'hora' => 13,
                'minuto' => 10,
                'latitud' => -15.8402,
                'longitud' => -70.0280,
                'porciones' => ['pollo_horno' => 160, 'arroz_blanco' => 120, 'ensalada' => 90],
            ],
            [
                'user_idx' => 2,
                'archivo' => 'sintetico_03_guiso_res.jpg',
                'tamano_kb' => 2040,
                'dias_atras' => 2,
                'hora' => 12,
                'minuto' => 50,
                'latitud' => -15.8235,
                'longitud' => -70.0172,
                'porciones' => ['guiso_res' => 150, 'arroz_blanco' => 110, 'papa_hervida' => 100],
            ],
            [
                'user_idx' => 3,
                'archivo' => 'sintetico_04_pesque_pollo.jpg',
                'tamano_kb' => 1760,
                'dias_atras' => 3,
                'hora' => 13,
                'minuto' => 20,
                'latitud' => -15.8382,
                'longitud' => -70.0276,
                'porciones' => ['pesque_quinua' => 220, 'pollo_horno' => 120, 'ensalada' => 70],
            ],
            [
                'user_idx' => 4,
                'archivo' => 'sintetico_05_lentejas_trucha.jpg',
                'tamano_kb' => 2310,
                'dias_atras' => 4,
                'hora' => 12,
                'minuto' => 45,
                'latitud' => -15.8248,
                'longitud' => -70.0160,
                'porciones' => ['lentejas' => 180, 'arroz_blanco' => 120, 'trucha_frita' => 120],
            ],
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_06_frijoles_pollo.jpg',
                'tamano_kb' => 1950,
                'dias_atras' => 5,
                'hora' => 13,
                'minuto' => 5,
                'latitud' => -15.8620,
                'longitud' => -70.0095,
                'porciones' => ['frijoles' => 170, 'arroz_blanco' => 120, 'pollo_horno' => 110, 'ensalada' => 60],
            ],
            [
                'user_idx' => 1,
                'archivo' => 'sintetico_07_chaquepa_trucha.jpg',
                'tamano_kb' => 1640,
                'dias_atras' => 6,
                'hora' => 12,
                'minuto' => 25,
                'latitud' => -15.8241,
                'longitud' => -70.0165,
                'porciones' => ['chaquepa' => 250, 'trucha_frita' => 130, 'chuno_cocido' => 90],
            ],
            // 4 casos ALTO (> 800 kcal)
            [
                'user_idx' => 2,
                'archivo' => 'sintetico_08_pollo_chaufa.jpg',
                'tamano_kb' => 2480,
                'dias_atras' => 0,
                'hora' => 13,
                'minuto' => 40,
                'latitud' => -15.8402,
                'longitud' => -70.0280,
                'porciones' => ['pollo_frito' => 240, 'arroz_chaufa' => 250, 'papa_hervida' => 150],
            ],
            [
                'user_idx' => 3,
                'archivo' => 'sintetico_09_tallarines_pollo.jpg',
                'tamano_kb' => 2290,
                'dias_atras' => 2,
                'hora' => 13,
                'minuto' => 15,
                'latitud' => -15.8050,
                'longitud' => -70.0310,
                'porciones' => ['tallarines_rojos' => 320, 'pollo_frito' => 180, 'papa_hervida' => 100],
            ],
            [
                'user_idx' => 4,
                'archivo' => 'sintetico_10_chaufa_chuno.jpg',
                'tamano_kb' => 2100,
                'dias_atras' => 4,
                'hora' => 13,
                'minuto' => 30,
                'latitud' => -15.8242,
                'longitud' => -70.0170,
                'porciones' => ['arroz_chaufa' => 300, 'pollo_frito' => 180, 'chuno_cocido' => 100],
            ],
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_11_guiso_doble_carbo.jpg',
                'tamano_kb' => 2620,
                'dias_atras' => 5,
                'hora' => 12,
                'minuto' => 55,
                'latitud' => -15.8402,
                'longitud' => -70.0280,
                'porciones' => ['guiso_res' => 200, 'arroz_blanco' => 200, 'chuno_cocido' => 150, 'papa_hervida' => 150],
            ],
            // 4 casos BAJO (< 400 kcal)
            [
                'user_idx' => 1,
                'archivo' => 'sintetico_12_sopa_quinua_ligera.jpg',
                'tamano_kb' => 1120,
                'dias_atras' => 1,
                'hora' => 8,
                'minuto' => 15,
                'latitud' => -15.8239,
                'longitud' => -70.0169,
                'porciones' => ['sopa_quinua' => 250, 'mate_coca' => 200],
            ],
            [
                'user_idx' => 2,
                'archivo' => 'sintetico_13_ensalada_papa.jpg',
                'tamano_kb' => 980,
                'dias_atras' => 3,
                'hora' => 12,
                'minuto' => 15,
                'latitud' => -15.8382,
                'longitud' => -70.0276,
                'porciones' => ['ensalada' => 150, 'papa_hervida' => 150],
            ],
            [
                'user_idx' => 3,
                'archivo' => 'sintetico_14_habas_chuno.jpg',
                'tamano_kb' => 1240,
                'dias_atras' => 5,
                'hora' => 18,
                'minuto' => 20,
                'latitud' => -15.8620,
                'longitud' => -70.0095,
                'porciones' => ['habas_sancochadas' => 150, 'chuno_cocido' => 100, 'mate_coca' => 200],
            ],
            [
                'user_idx' => 4,
                'archivo' => 'sintetico_15_chaquepa_ligera.jpg',
                'tamano_kb' => 1050,
                'dias_atras' => 6,
                'hora' => 12,
                'minuto' => 10,
                'latitud' => -15.8243,
                'longitud' => -70.0167,
                'porciones' => ['chaquepa' => 220, 'ensalada' => 100, 'mate_coca' => 200],
            ],
            // 5 registros extra para completar los 7 días de historial en estudiante@est.unap.edu.pe
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_16_demo_d1.jpg',
                'tamano_kb' => 1820,
                'dias_atras' => 1,
                'hora' => 13,
                'minuto' => 0,
                'latitud' => -15.8240,
                'longitud' => -70.0168,
                'porciones' => ['pollo_horno' => 160, 'arroz_blanco' => 110, 'ensalada' => 80],
            ],
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_17_demo_d2.jpg',
                'tamano_kb' => 1940,
                'dias_atras' => 2,
                'hora' => 12,
                'minuto' => 40,
                'latitud' => -15.8241,
                'longitud' => -70.0166,
                'porciones' => ['pesque_quinua' => 210, 'trucha_frita' => 120, 'ensalada' => 60],
            ],
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_18_demo_d3.jpg',
                'tamano_kb' => 2350,
                'dias_atras' => 3,
                'hora' => 13,
                'minuto' => 20,
                'latitud' => -15.8402,
                'longitud' => -70.0280,
                'porciones' => ['tallarines_rojos' => 300, 'pollo_frito' => 180, 'papa_hervida' => 100],
            ],
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_19_demo_d4.jpg',
                'tamano_kb' => 2010,
                'dias_atras' => 4,
                'hora' => 12,
                'minuto' => 50,
                'latitud' => -15.8240,
                'longitud' => -70.0168,
                'porciones' => ['lentejas' => 180, 'arroz_blanco' => 110, 'pollo_horno' => 120],
            ],
            [
                'user_idx' => 0,
                'archivo' => 'sintetico_20_demo_d6.jpg',
                'tamano_kb' => 1100,
                'dias_atras' => 6,
                'hora' => 8,
                'minuto' => 30,
                'latitud' => -15.8240,
                'longitud' => -70.0168,
                'porciones' => ['sopa_quinua' => 260, 'mate_coca' => 200],
            ],
        ];

        foreach ($escaneos as $item) {
            $usuario = $estudiantes[$item['user_idx']];
            $imagenPath = $this->prepararImagenDemo($item['archivo']);

            $existente = AnalisisNutricional::where('user_id', $usuario->id)
                ->where('archivo', $item['archivo'])
                ->first();

            if ($existente !== null) {
                if ($imagenPath !== null && $existente->imagen_path !== $imagenPath) {
                    $existente->timestamps = false;
                    $existente->imagen_path = $imagenPath;
                    $existente->save();
                }

                continue;
            }

            $resultado = $servicioIA->analizarImagen(
                $item['archivo'],
                $item['tamano_kb'],
                $item['porciones'],
            );

            if (! $resultado->esExitoso()) {
                continue;
            }

            $analisis = $historial->guardarAnalisis(
                $usuario,
                $resultado,
                $item['latitud'],
                $item['longitud'],
                $imagenPath,
            );

            $fechaHora = now()
                ->subDays($item['dias_atras'])
                ->setTime($item['hora'], $item['minuto'], 0);

            $analisis->timestamps = false;
            $analisis->forceFill([
                'created_at' => $fechaHora,
                'updated_at' => $fechaHora,
            ])->save();
        }
    }

    private function prepararImagenDemo(string $archivo): ?string
    {
        $origen = database_path("seeders/assets/demo/{$archivo}");
        if (! is_file($origen) || ! is_readable($origen)) {
            return null;
        }

        $rutaPublica = "escaneos/demo/{$archivo}";
        if (! Storage::disk('public')->exists($rutaPublica)) {
            $contenido = file_get_contents($origen);
            if ($contenido === false || ! Storage::disk('public')->put($rutaPublica, $contenido)) {
                return null;
            }
        }

        return $rutaPublica;
    }
}
