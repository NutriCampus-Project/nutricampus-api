<?php

namespace App\Services\Geolocalizacion;

use App\Models\ZonaCampus;

/**
 * Servicio geografico para validar ubicacion dentro de la Ciudad Universitaria UNA Puno (RF05, RF06, RNF03).
 * Utiliza ray-casting punto-en-poligono y distancia geodésica Haversine al borde mas cercano.
 */
class GeolocalizacionCampusService
{
    private const RADIO_TIERRA_M = 6371000.0;

    /**
     * @return array{dentro_campus: bool, distancia_borde_m: float, margen_error_m: int, mensaje: string}
     */
    public function evaluarCoordenada(float $lat, float $lng, ZonaCampus $zona, int $margenExtraM = 0): array
    {
        $poligono = is_array($zona->poligono) ? array_values($zona->poligono) : [];
        $margenError = (int) $zona->margen_error_m + max(0, $margenExtraM);

        if (count($poligono) < 3) {
            return [
                'dentro_campus' => false,
                'distancia_borde_m' => 0.0,
                'margen_error_m' => $margenError,
                'mensaje' => 'El polígono del campus no está configurado correctamente.',
            ];
        }

        if ($this->estaDentroPoligono($lat, $lng, $poligono)) {
            return [
                'dentro_campus' => true,
                'distancia_borde_m' => 0.0,
                'margen_error_m' => $margenError,
                'mensaje' => "Ubicación verificada dentro de {$zona->nombre}.",
            ];
        }

        $distanciaBorde = round($this->distanciaMinimaAlBorde($lat, $lng, $poligono), 2);
        $dentroConTolerancia = $distanciaBorde <= (float) $margenError;

        $mensaje = $dentroConTolerancia
            ? "Ubicación aceptada dentro del margen de tolerancia GPS ({$margenError} m) de {$zona->nombre}."
            : "Ubicación fuera de {$zona->nombre} (a {$distanciaBorde} m del límite, margen máximo {$margenError} m).";

        return [
            'dentro_campus' => $dentroConTolerancia,
            'distancia_borde_m' => $distanciaBorde,
            'margen_error_m' => $margenError,
            'mensaje' => $mensaje,
        ];
    }

    /**
     * Evalua una coordenada contra multiples zonas activas, retornando la coincidencia o la mas cercana.
     *
     * @param  iterable<ZonaCampus>  $zonas
     * @return array{zona: ZonaCampus, dentro_campus: bool, distancia_borde_m: float, margen_error_m: int, mensaje: string}|null
     */
    public function evaluarEnZonas(float $lat, float $lng, iterable $zonas, int $margenExtraM = 0): ?array
    {
        $mejorFuera = null;

        foreach ($zonas as $zona) {
            $evaluacion = $this->evaluarCoordenada($lat, $lng, $zona, $margenExtraM);
            $resultado = array_merge(['zona' => $zona], $evaluacion);

            if ($evaluacion['dentro_campus']) {
                return $resultado;
            }

            if ($mejorFuera === null || $evaluacion['distancia_borde_m'] < $mejorFuera['distancia_borde_m']) {
                $mejorFuera = $resultado;
            }
        }

        return $mejorFuera;
    }

    /**
     * Algoritmo Ray-Casting punto-en-poligono.
     *
     * @param  list<array{lat: float|int|string, lng: float|int|string}>  $poligono
     */
    private function estaDentroPoligono(float $lat, float $lng, array $poligono): bool
    {
        $dentro = false;
        $total = count($poligono);

        for ($i = 0, $j = $total - 1; $i < $total; $j = $i++) {
            $latI = (float) ($poligono[$i]['lat'] ?? 0.0);
            $lngI = (float) ($poligono[$i]['lng'] ?? 0.0);
            $latJ = (float) ($poligono[$j]['lat'] ?? 0.0);
            $lngJ = (float) ($poligono[$j]['lng'] ?? 0.0);

            $cruzaLatitud = (($latI > $lat) !== ($latJ > $lat));
            if (! $cruzaLatitud) {
                continue;
            }

            $deltaLat = $latJ - $latI;
            if (abs($deltaLat) < 1e-12) {
                continue;
            }

            $lngInterseccion = (($lngJ - $lngI) * ($lat - $latI) / $deltaLat) + $lngI;
            if ($lng < $lngInterseccion) {
                $dentro = ! $dentro;
            }
        }

        return $dentro;
    }

    /**
     * Calcula la distancia minima en metros desde P(lat, lng) a las aristas del poligono.
     *
     * @param  list<array{lat: float|int|string, lng: float|int|string}>  $poligono
     */
    private function distanciaMinimaAlBorde(float $lat, float $lng, array $poligono): float
    {
        $total = count($poligono);
        $minima = INF;
        $cosLat = cos(deg2rad($lat));

        for ($i = 0; $i < $total; $i++) {
            $j = ($i + 1) % $total;
            $latA = (float) ($poligono[$i]['lat'] ?? 0.0);
            $lngA = (float) ($poligono[$i]['lng'] ?? 0.0);
            $latB = (float) ($poligono[$j]['lat'] ?? 0.0);
            $lngB = (float) ($poligono[$j]['lng'] ?? 0.0);

            // Proyeccion local tangente centrada en P(0, 0) en metros para hallar el parametro t en [0, 1].
            $ax = deg2rad($lngA - $lng) * $cosLat * self::RADIO_TIERRA_M;
            $ay = deg2rad($latA - $lat) * self::RADIO_TIERRA_M;
            $bx = deg2rad($lngB - $lng) * $cosLat * self::RADIO_TIERRA_M;
            $by = deg2rad($latB - $lat) * self::RADIO_TIERRA_M;

            $abx = $bx - $ax;
            $aby = $by - $ay;
            $lenSq = ($abx * $abx) + ($aby * $aby);

            $t = $lenSq > 0.0
                ? max(0.0, min(1.0, -(($ax * $abx) + ($ay * $aby)) / $lenSq))
                : 0.0;

            $latQ = $latA + ($t * ($latB - $latA));
            $lngQ = $lngA + ($t * ($lngB - $lngA));

            $dist = $this->distanciaHaversineMetros($lat, $lng, $latQ, $lngQ);
            if ($dist < $minima) {
                $minima = $dist;
            }
        }

        return $minima === INF ? 0.0 : $minima;
    }

    public function distanciaHaversineMetros(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return self::RADIO_TIERRA_M * $c;
    }
}
