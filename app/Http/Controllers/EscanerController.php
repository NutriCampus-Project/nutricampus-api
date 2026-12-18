<?php

namespace App\Http\Controllers;

use App\Repositories\HistorialRepository;
use App\Repositories\ZonaCampusRepository;
use App\Services\Geolocalizacion\GeolocalizacionCampusService;
use App\Services\VisionIA\ServicioVisionIA;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Controlador del escaner nutricional con IA bajo el patron Adapter (Figura 7).
 */
class EscanerController extends Controller
{
    private const MAX_ESCANEOS_INVITADO = 3;

    private const VENTANA_INVITADO_SEGUNDOS = 3600;

    public function __construct(
        private readonly ServicioVisionIA $servicioIA,
        private readonly HistorialRepository $historial,
        private readonly ZonaCampusRepository $zonasCampus,
        private readonly GeolocalizacionCampusService $geoService,
    ) {}

    /**
     * Endpoint POST /api/escaneos
     * Integra EscanerController -> ServicioVisionIA -> ProveedorVisionIA -> ClienteApiExterna -> ResultadoVision (RF08, RF09).
     * Soporta subida multipart (foto), codificacion imagen_base64 desde Flutter, modo invitado dentro del campus
     * y persistencia automatica en historial cuando el usuario esta autenticado con Sanctum (RF10).
     */
    public function escanear(Request $request): JsonResponse
    {
        $usuario = ($request->bearerToken() !== null || auth('sanctum')->hasUser())
            ? $request->user('sanctum')
            : null;

        if ($usuario === null) {
            $respuestaInvitado = $this->validarAccesoInvitado($request);
            if ($respuestaInvitado !== null) {
                return $respuestaInvitado;
            }
        }

        $rutaImagen = null;
        $archivoTemporal = null;

        if ($request->hasFile('foto')) {
            $foto = $request->file('foto');
            $archivo = (string) ($request->input('archivo') ?: $foto->getClientOriginalName());
            $tamanoKb = (int) ($request->input('tamano_kb') ?: max(1, (int) ceil($foto->getSize() / 1024)));
            $rutaImagen = $foto->getRealPath() ?: null;
        } elseif ($request->filled('imagen_base64')) {
            $decodificada = $this->prepararImagenBase64(
                (string) $request->input('imagen_base64'),
                $request->input('archivo')
            );
            if ($decodificada === null) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => 'Contenido imagen_base64 invalido o vacio',
                    'archivo' => (string) $request->input('archivo', ''),
                    'tamano_kb' => 0,
                    'proveedor' => 'proveedor-vision-ia',
                ], 422);
            }

            $archivo = $decodificada['archivo'];
            $tamanoKb = $request->filled('tamano_kb')
                ? (int) $request->input('tamano_kb')
                : $decodificada['tamano_kb'];
            $rutaImagen = $decodificada['ruta_temporal'];
            $archivoTemporal = $decodificada['ruta_temporal'];
        } else {
            $archivo = (string) $request->input('archivo', '');
            $tamanoKb = (int) $request->input('tamano_kb', 0);
        }

        $porcionesRaw = $request->input('porciones', []);
        if (is_string($porcionesRaw)) {
            $porciones = json_decode($porcionesRaw, true) ?? [];
        } elseif (is_array($porcionesRaw)) {
            $porciones = $porcionesRaw;
        } else {
            $porciones = [];
        }

        try {
            $resultado = $this->servicioIA->analizarImagen($archivo, $tamanoKb, $porciones, $rutaImagen);

            if (! $resultado->esExitoso()) {
                return response()->json($resultado->toArray(), 422);
            }

            $respuesta = [
                'estado' => 'OK',
                'mensaje' => 'Analisis nutricional con IA completado correctamente.',
                'reporte' => $resultado->toArray(),
            ];

            if ($usuario !== null) {
                [$latitud, $longitud] = $this->extraerCoordenadas($request);
                $imagenPath = $this->guardarImagenPublica($request, (int) $usuario->id, $archivo, $archivoTemporal);
                $analisis = $this->historial->guardarAnalisis($usuario, $resultado, $latitud, $longitud, $imagenPath);
                $respuesta['analisis_id'] = $analisis->id;
                $respuesta['imagen_url'] = $imagenPath !== null ? Storage::disk('public')->url($imagenPath) : null;
                $respuesta['fecha'] = $analisis->created_at?->toIso8601String();
            }
        } finally {
            if ($archivoTemporal !== null && is_file($archivoTemporal)) {
                @unlink($archivoTemporal);
            }
        }

        return response()->json($respuesta, 200);
    }

    private function validarAccesoInvitado(Request $request): ?JsonResponse
    {
        $geofenceActivo = (bool) config('services.nutricampus.campus_geofence_enabled', false);

        if ($geofenceActivo && filter_var($request->input('modo_invitado', false), FILTER_VALIDATE_BOOLEAN)) {
            $validator = Validator::make($request->only(['latitud', 'longitud']), [
                'latitud' => 'required|numeric|between:-90,90',
                'longitud' => 'required|numeric|between:-180,180',
            ], [
                'latitud.required' => 'La latitud es obligatoria en modo invitado.',
                'latitud.numeric' => 'La latitud debe ser numérica.',
                'latitud.between' => 'La latitud debe estar entre -90 y 90.',
                'longitud.required' => 'La longitud es obligatoria en modo invitado.',
                'longitud.numeric' => 'La longitud debe ser numérica.',
                'longitud.between' => 'La longitud debe estar entre -180 y 180.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => $validator->errors()->first(),
                ], 422);
            }

            $zonasActivas = $this->zonasCampus->listarActivas();
            if ($zonasActivas->isEmpty()) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => 'No hay zonas de campus configuradas para validar el modo invitado.',
                ], 503);
            }

            $evaluacion = $this->geoService->evaluarEnZonas(
                (float) $request->input('latitud'),
                (float) $request->input('longitud'),
                $zonasActivas,
                (int) config('services.nutricampus.gps_extra_margin_m', 0),
            );

            if ($evaluacion === null || ! $evaluacion['dentro_campus']) {
                return response()->json([
                    'estado' => 'ERROR',
                    'dentro_campus' => false,
                    'distancia_borde_m' => $evaluacion['distancia_borde_m'] ?? 0.0,
                    'margen_error_m' => $evaluacion['margen_error_m'] ?? 0,
                    'mensaje' => 'El modo invitado solo está disponible dentro del campus de la UNA Puno.',
                ], 403);
            }
        }

        if ((bool) config('services.nutricampus.guest_rate_limit_enabled', false)) {
            $deviceId = trim((string) $request->header('X-Device-Id', ''));
            $rateKey = $deviceId !== ''
                ? 'guest_scan:device:'.hash('sha256', $deviceId)
                : 'guest_scan:ip:'.$request->ip();

            if (RateLimiter::tooManyAttempts($rateKey, self::MAX_ESCANEOS_INVITADO)) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => 'Límite de 3 escaneos por hora alcanzado para modo invitado. Inicie sesión con su correo institucional UNA Puno para uso ilimitado.',
                ], 429);
            }

            RateLimiter::hit($rateKey, self::VENTANA_INVITADO_SEGUNDOS);
        }

        return null;
    }

    /**
     * @return array{0: ?float, 1: ?float}
     */
    private function extraerCoordenadas(Request $request): array
    {
        $latRaw = $request->input('latitud');
        $lngRaw = $request->input('longitud');

        if (! is_numeric($latRaw) || ! is_numeric($lngRaw)) {
            return [null, null];
        }

        $lat = (float) $latRaw;
        $lng = (float) $lngRaw;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return [null, null];
        }

        return [$lat, $lng];
    }

    /**
     * Decodifica una imagen enviada en Base64 o Data URI hacia un archivo temporal seguro.
     *
     * @return array{archivo: string, tamano_kb: int, ruta_temporal: ?string}|null
     */
    private function prepararImagenBase64(string $rawBase64, mixed $nombreExplicito): ?array
    {
        $extensionDetectada = 'jpg';
        $payload = trim($rawBase64);

        if (preg_match('/^data:image\/([a-zA-Z0-9]+);base64,(.+)$/s', $payload, $coincidencias) === 1) {
            $subtipo = strtolower($coincidencias[1]);
            $extensionDetectada = $subtipo === 'jpeg' ? 'jpg' : $subtipo;
            $payload = $coincidencias[2];
        }

        $binario = base64_decode($payload, true);
        if ($binario === false || $binario === '') {
            return null;
        }

        $tamanoKb = max(1, (int) ceil(strlen($binario) / 1024));
        $archivo = is_string($nombreExplicito) && trim($nombreExplicito) !== ''
            ? trim($nombreExplicito)
            : "captura_plato.{$extensionDetectada}";

        $rutaTemporal = null;
        $extArchivo = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        if ($tamanoKb <= 5120 && in_array($extArchivo, ['jpg', 'jpeg', 'png'], true)) {
            $base = tempnam(sys_get_temp_dir(), 'nutricampus_');
            if ($base !== false) {
                $rutaConExtension = "{$base}.{$extArchivo}";
                if (@rename($base, $rutaConExtension) && file_put_contents($rutaConExtension, $binario) !== false) {
                    $rutaTemporal = $rutaConExtension;
                } else {
                    @unlink($base);
                    @unlink($rutaConExtension);
                }
            }
        }

        return [
            'archivo' => $archivo,
            'tamano_kb' => $tamanoKb,
            'ruta_temporal' => $rutaTemporal,
        ];
    }

    private function guardarImagenPublica(
        Request $request,
        int $userId,
        string $archivo,
        ?string $archivoTemporal
    ): ?string {
        $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        if (! in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            $ext = 'jpg';
        }

        $directorio = "escaneos/{$userId}";
        $nombreArchivo = Str::uuid()->toString().".{$ext}";
        $rutaRelativa = "{$directorio}/{$nombreArchivo}";

        if ($request->hasFile('foto')) {
            $request->file('foto')?->storeAs($directorio, $nombreArchivo, 'public');

            return $rutaRelativa;
        }

        if ($archivoTemporal !== null && is_file($archivoTemporal)) {
            $contenido = file_get_contents($archivoTemporal);
            if ($contenido !== false && Storage::disk('public')->put($rutaRelativa, $contenido)) {
                return $rutaRelativa;
            }
        }

        return null;
    }

    /**
     * Metodo auxiliar para invocacion directa desde scripts CLI de prueba e integracion.
     *
     * @param  array<string, float|int>  $porciones
     * @return array<string, mixed>
     */
    public function escanearPlato(
        string $archivo,
        int $tamanoKb,
        array $porciones = [],
        ?string $rutaImagen = null
    ): array {
        $resultado = $this->servicioIA->analizarImagen($archivo, $tamanoKb, $porciones, $rutaImagen);

        if (! $resultado->esExitoso()) {
            return array_merge(['http_status' => 422], $resultado->toArray());
        }

        return [
            'http_status' => 200,
            'estado' => 'OK',
            'mensaje' => 'Analisis nutricional con IA completado correctamente.',
            'reporte' => $resultado->toArray(),
        ];
    }
}
