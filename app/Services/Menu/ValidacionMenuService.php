<?php

namespace App\Services\Menu;

use DateTime;

/**
 * Servicio de validacion de reglas de negocio para menus diarios (RF03, RF04).
 * Portado desde el prototipo de Julissa Mestas a Laravel 12.
 */
class ValidacionMenuService
{
    /**
     * @var list<string>
     */
    public const TURNOS_VALIDOS = ['Desayuno', 'Almuerzo', 'Cena'];

    public function validarFecha(string $fecha): ?string
    {
        $fechaValida = DateTime::createFromFormat('Y-m-d', $fecha);
        if (! $fechaValida || $fechaValida->format('Y-m-d') !== $fecha) {
            return 'Fecha no válida. Use el formato AAAA-MM-DD.';
        }

        return null;
    }

    public function validarTurno(string $turno): ?string
    {
        if (! in_array($turno, self::TURNOS_VALIDOS, true)) {
            return 'Turno no válido. Seleccione Desayuno, Almuerzo o Cena.';
        }

        return null;
    }

    public function validarPlato(string $nombrePlato, string $ingredientes): ?string
    {
        $nombre = trim($nombrePlato);
        $ing = trim($ingredientes);

        if ($nombre === '' || $ing === '') {
            return 'El nombre del plato y los ingredientes son obligatorios.';
        }

        if (mb_strlen($nombre, 'UTF-8') > 100) {
            return 'El nombre del plato no puede superar los 100 caracteres.';
        }

        return null;
    }

    public function validar(string $fecha, string $turno, string $nombrePlato, string $ingredientes): ?string
    {
        return $this->validarFecha($fecha)
            ?? $this->validarTurno($turno)
            ?? $this->validarPlato($nombrePlato, $ingredientes);
    }

    /**
     * Valida y normaliza tanto el formato de arreglo `platos` como el formato simple de Julissa
     * (`plato_principal` + `ingredientes`).
     *
     * @param  array<string, mixed>  $payload
     * @return array{error: ?string, fecha?: string, turno?: string, platos?: list<array{nombre: string, descripcion: ?string, ingredientes: string}>}
     */
    public function validarPayload(array $payload): array
    {
        $fecha = trim((string) ($payload['fecha'] ?? ''));
        $turno = trim((string) ($payload['turno'] ?? ''));

        $errorCabecera = $this->validarFecha($fecha) ?? $this->validarTurno($turno);
        if ($errorCabecera !== null) {
            return ['error' => $errorCabecera];
        }

        $platosNormalizados = [];

        if (isset($payload['platos'])) {
            if (! is_array($payload['platos']) || empty($payload['platos'])) {
                return ['error' => 'Debe incluir al menos un plato en el menú.'];
            }

            foreach ($payload['platos'] as $item) {
                if (! is_array($item)) {
                    return ['error' => 'Cada plato debe tener nombre e ingredientes válidos.'];
                }

                $nombre = (string) ($item['nombre'] ?? ($item['plato_principal'] ?? ''));
                $ingredientes = (string) ($item['ingredientes'] ?? '');
                $descripcionRaw = $item['descripcion'] ?? null;
                $descripcion = is_string($descripcionRaw) && trim($descripcionRaw) !== ''
                    ? trim($descripcionRaw)
                    : null;

                $errorPlato = $this->validarPlato($nombre, $ingredientes);
                if ($errorPlato !== null) {
                    return ['error' => $errorPlato];
                }

                $platosNormalizados[] = [
                    'nombre' => trim($nombre),
                    'descripcion' => $descripcion,
                    'ingredientes' => trim($ingredientes),
                ];
            }
        } else {
            $nombrePrincipal = (string) ($payload['plato_principal'] ?? ($payload['nombre'] ?? ''));
            $ingredientes = (string) ($payload['ingredientes'] ?? '');
            $descripcionRaw = $payload['descripcion'] ?? null;
            $descripcion = is_string($descripcionRaw) && trim($descripcionRaw) !== ''
                ? trim($descripcionRaw)
                : null;

            $errorPlato = $this->validarPlato($nombrePrincipal, $ingredientes);
            if ($errorPlato !== null) {
                return ['error' => $errorPlato];
            }

            $platosNormalizados[] = [
                'nombre' => trim($nombrePrincipal),
                'descripcion' => $descripcion,
                'ingredientes' => trim($ingredientes),
            ];
        }

        return [
            'error' => null,
            'fecha' => $fecha,
            'turno' => $turno,
            'platos' => $platosNormalizados,
        ];
    }
}
