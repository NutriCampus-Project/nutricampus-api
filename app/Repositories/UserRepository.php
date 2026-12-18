<?php

namespace App\Repositories;

use App\Models\EmailVerificationCode;
use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserRepository
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): User
    {
        return User::create($datos);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(User $usuario, array $datos): User
    {
        $usuario->fill($datos);
        $usuario->save();

        return $usuario;
    }

    public function buscarPorCorreo(string $correo): ?User
    {
        return User::where('email', strtolower(trim($correo)))->first();
    }

    public function buscarPorId(int $id): ?User
    {
        return User::find($id);
    }

    public function reemplazarCodigoVerificacion(
        User $usuario,
        string $codigoPlano,
        int $minutosValidez = 15
    ): EmailVerificationCode {
        $usuario->verificationCodes()->delete();

        return $usuario->verificationCodes()->create([
            'codigo_hash' => Hash::make($codigoPlano),
            'expires_at' => now()->addMinutes($minutosValidez),
            'attempts' => 0,
        ]);
    }

    public function obtenerUltimoCodigoVerificacion(User $usuario): ?EmailVerificationCode
    {
        return $usuario->verificationCodes()
            ->latest('id')
            ->first();
    }

    public function eliminarCodigosVerificacion(User $usuario): void
    {
        $usuario->verificationCodes()->delete();
    }

    public function reemplazarCodigoRecuperacion(
        User $usuario,
        string $codigoPlano,
        int $minutosValidez = 15
    ): PasswordResetCode {
        $usuario->passwordResetCodes()->delete();

        return $usuario->passwordResetCodes()->create([
            'codigo_hash' => Hash::make($codigoPlano),
            'expires_at' => now()->addMinutes($minutosValidez),
            'attempts' => 0,
        ]);
    }

    public function obtenerUltimoCodigoRecuperacion(User $usuario): ?PasswordResetCode
    {
        return $usuario->passwordResetCodes()
            ->latest('id')
            ->first();
    }

    public function eliminarCodigosRecuperacion(User $usuario): void
    {
        $usuario->passwordResetCodes()->delete();
    }
}
