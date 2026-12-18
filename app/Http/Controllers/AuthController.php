<?php

namespace App\Http\Controllers;

use App\Mail\CodigoRecuperacionMail;
use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class AuthController extends Controller
{
    private const REGEX_CORREO_UNAP = '/^[a-z0-9._%+-]+@(?:est\.|epg\.)?unap\.edu\.pe$/i';

    private const MAX_INTENTOS_OTP = 5;

    private const MINUTOS_VALIDEZ_OTP = 15;

    public function __construct(
        private readonly UserRepository $users
    ) {}

    public function register(Request $request): JsonResponse
    {
        $correoNormalizado = strtolower(trim((string) $request->input('correo', '')));

        $validator = Validator::make(array_merge($request->all(), ['correo' => $correoNormalizado]), [
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
            'correo' => ['required', 'email', 'regex:'.self::REGEX_CORREO_UNAP],
            'rol' => 'required|in:Estudiante,Docente,Administrativo,Encargado',
            'password' => 'required|string|min:8',
        ], [
            'correo.regex' => 'Debe ingresar un correo institucional válido (@unap.edu.pe, @est.unap.edu.pe o @epg.unap.edu.pe).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $rol = (string) $request->input('rol');

        if (str_ends_with($correoNormalizado, '@est.unap.edu.pe') && $rol !== 'Estudiante') {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Los correos @est.unap.edu.pe solo pueden registrarse con el rol Estudiante.',
            ], 422);
        }

        if ($rol === 'Encargado') {
            $codigoEsperado = (string) config('services.nutricampus.encargado_code', '');
            $codigoRecibido = (string) $request->input('codigo_encargado', '');

            if ($codigoEsperado === '' || ! hash_equals($codigoEsperado, $codigoRecibido)) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => 'Código de autorización inválido o faltante para registrar el rol Encargado.',
                ], 403);
            }
        }

        $existente = $this->users->buscarPorCorreo($correoNormalizado);
        if ($existente !== null && $existente->email_verified_at !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'El correo ya está registrado.',
            ], 422);
        }

        $nombres = trim((string) $request->input('nombres'));
        $apellidos = trim((string) $request->input('apellidos'));
        $nombreCompleto = $nombres.' '.$apellidos;
        $datosUsuario = [
            'name' => $nombreCompleto,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'email' => $correoNormalizado,
            'rol' => $rol,
            'password' => Hash::make((string) $request->input('password')),
            'email_verified_at' => null,
        ];

        $codigoPlano = $this->generarCodigoOtp();

        DB::beginTransaction();
        try {
            $usuario = $existente !== null
                ? $this->users->actualizar($existente, $datosUsuario)
                : $this->users->crear($datosUsuario);

            $this->users->reemplazarCodigoVerificacion($usuario, $codigoPlano, self::MINUTOS_VALIDEZ_OTP);
            Mail::to($usuario->email)->send(new CodigoVerificacionMail($usuario->name, $codigoPlano, self::MINUTOS_VALIDEZ_OTP));

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No se pudo enviar el correo de verificación en este momento. Intente nuevamente.',
            ], 503);
        }

        return response()->json([
            'estado' => 'OK',
            'verificacion_pendiente' => true,
            'mensaje' => 'Registro iniciado. Ingrese el código de 6 dígitos enviado a su correo institucional.',
            'usuario' => $this->formatearUsuario($usuario),
        ], 201);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $correoNormalizado = strtolower(trim((string) $request->input('correo', '')));

        $validator = Validator::make([
            'correo' => $correoNormalizado,
            'codigo' => $request->input('codigo'),
        ], [
            'correo' => 'required|email',
            'codigo' => 'required|digits:6',
        ], [
            'codigo.digits' => 'El código de verificación debe tener exactamente 6 dígitos numéricos.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $usuario = $this->users->buscarPorCorreo($correoNormalizado);
        if ($usuario === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No existe una cuenta registrada con ese correo.',
            ], 404);
        }

        if ($usuario->email_verified_at !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'El correo institucional ya se encuentra verificado.',
            ], 409);
        }

        $registro = $this->users->obtenerUltimoCodigoVerificacion($usuario);
        if ($registro === null || $registro->expires_at->isPast()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'El código de verificación ha expirado o no existe. Solicite uno nuevo.',
            ], 422);
        }

        if ($registro->attempts >= self::MAX_INTENTOS_OTP) {
            $this->users->eliminarCodigosVerificacion($usuario);

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Se superó el máximo de 5 intentos. Solicite un nuevo código de verificación.',
            ], 429);
        }

        $codigo = (string) $request->input('codigo');
        if (! Hash::check($codigo, $registro->codigo_hash)) {
            $registro->attempts = $registro->attempts + 1;
            $registro->save();

            if ($registro->attempts >= self::MAX_INTENTOS_OTP) {
                $this->users->eliminarCodigosVerificacion($usuario);

                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => 'Se superó el máximo de 5 intentos. Solicite un nuevo código de verificación.',
                ], 429);
            }

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Código de verificación incorrecto.',
            ], 422);
        }

        DB::transaction(function () use ($usuario): void {
            $this->users->actualizar($usuario, ['email_verified_at' => now()]);
            $this->users->eliminarCodigosVerificacion($usuario);
        });

        $token = $usuario->createToken('nutricampus-api')->plainTextToken;

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Correo verificado correctamente.',
            'token' => $token,
            'usuario' => $this->formatearUsuario($usuario),
        ], 200);
    }

    public function resendCode(Request $request): JsonResponse
    {
        $correoNormalizado = strtolower(trim((string) $request->input('correo', '')));

        $validator = Validator::make(['correo' => $correoNormalizado], [
            'correo' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $usuario = $this->users->buscarPorCorreo($correoNormalizado);
        if ($usuario === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No existe una cuenta registrada con ese correo.',
            ], 404);
        }

        if ($usuario->email_verified_at !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'El correo institucional ya se encuentra verificado.',
            ], 409);
        }

        $codigoPlano = $this->generarCodigoOtp();

        DB::beginTransaction();
        try {
            $this->users->reemplazarCodigoVerificacion($usuario, $codigoPlano, self::MINUTOS_VALIDEZ_OTP);
            Mail::to($usuario->email)->send(new CodigoVerificacionMail($usuario->name, $codigoPlano, self::MINUTOS_VALIDEZ_OTP));

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No se pudo reenviar el código de verificación. Intente nuevamente.',
            ], 503);
        }

        return response()->json([
            'estado' => 'OK',
            'verificacion_pendiente' => true,
            'mensaje' => 'Se ha enviado un nuevo código de verificación a su correo institucional.',
        ], 200);
    }

    public function login(Request $request): JsonResponse
    {
        $correoRaw = $request->input('correo', $request->input('email', ''));
        $correoNormalizado = strtolower(trim((string) $correoRaw));

        $validator = Validator::make([
            'correo' => $correoNormalizado,
            'password' => $request->input('password'),
        ], [
            'correo' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $usuario = $this->users->buscarPorCorreo($correoNormalizado);
        if ($usuario === null || ! Hash::check((string) $request->input('password'), $usuario->password)) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Credenciales inválidas.',
            ], 401);
        }

        if ($usuario->email_verified_at === null) {
            return response()->json([
                'estado' => 'ERROR',
                'verificacion_pendiente' => true,
                'mensaje' => 'Debe verificar su correo institucional antes de iniciar sesión.',
            ], 403);
        }

        $token = $usuario->createToken('nutricampus-api')->plainTextToken;

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Inicio de sesión exitoso.',
            'token' => $token,
            'usuario' => $this->formatearUsuario($usuario),
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Sesión cerrada correctamente.',
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return response()->json([
            'estado' => 'OK',
            'usuario' => $this->formatearUsuario($usuario),
        ], 200);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $correoNormalizado = strtolower(trim((string) $request->input('correo', $request->input('email', ''))));

        $validator = Validator::make(['correo' => $correoNormalizado], [
            'correo' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $usuario = $this->users->buscarPorCorreo($correoNormalizado);
        if ($usuario === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No existe una cuenta registrada con ese correo.',
            ], 404);
        }

        if ($usuario->email_verified_at === null) {
            return response()->json([
                'estado' => 'ERROR',
                'verificacion_pendiente' => true,
                'mensaje' => 'Debe verificar su correo institucional antes de recuperar su contraseña.',
            ], 403);
        }

        $codigoPlano = $this->generarCodigoOtp();

        DB::beginTransaction();
        try {
            $this->users->reemplazarCodigoRecuperacion($usuario, $codigoPlano, self::MINUTOS_VALIDEZ_OTP);
            Mail::to($usuario->email)->send(new CodigoRecuperacionMail($usuario->name, $codigoPlano, self::MINUTOS_VALIDEZ_OTP));

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No se pudo enviar el código de recuperación en este momento. Intente nuevamente.',
            ], 503);
        }

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Se envió un código de 6 dígitos a su correo institucional para restablecer la contraseña.',
        ], 200);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $correoNormalizado = strtolower(trim((string) $request->input('correo', $request->input('email', ''))));

        $validator = Validator::make([
            'correo' => $correoNormalizado,
            'codigo' => $request->input('codigo'),
            'password' => $request->input('password'),
        ], [
            'correo' => 'required|email',
            'codigo' => 'required|digits:6',
            'password' => 'required|string|min:8',
        ], [
            'codigo.digits' => 'El código de recuperación debe tener exactamente 6 dígitos numéricos.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $usuario = $this->users->buscarPorCorreo($correoNormalizado);
        if ($usuario === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No existe una cuenta registrada con ese correo.',
            ], 404);
        }

        $registro = $this->users->obtenerUltimoCodigoRecuperacion($usuario);
        if ($registro === null || $registro->expires_at->isPast()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'El código de recuperación ha expirado o no existe. Solicite uno nuevo.',
            ], 422);
        }

        if ($registro->attempts >= self::MAX_INTENTOS_OTP) {
            $this->users->eliminarCodigosRecuperacion($usuario);

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Se superó el máximo de 5 intentos. Solicite un nuevo código de recuperación.',
            ], 429);
        }

        $codigo = (string) $request->input('codigo');
        if (! Hash::check($codigo, $registro->codigo_hash)) {
            $registro->attempts = $registro->attempts + 1;
            $registro->save();

            if ($registro->attempts >= self::MAX_INTENTOS_OTP) {
                $this->users->eliminarCodigosRecuperacion($usuario);

                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => 'Se superó el máximo de 5 intentos. Solicite un nuevo código de recuperación.',
                ], 429);
            }

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Código de recuperación incorrecto.',
            ], 422);
        }

        DB::transaction(function () use ($usuario, $request): void {
            $this->users->actualizar($usuario, [
                'password' => Hash::make((string) $request->input('password')),
            ]);
            $this->users->eliminarCodigosRecuperacion($usuario);
            $usuario->tokens()->delete();
        });

        $token = $usuario->createToken('nutricampus-api')->plainTextToken;

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Contraseña restablecida correctamente.',
            'token' => $token,
            'usuario' => $this->formatearUsuario($usuario),
        ], 200);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        /** @var User $usuario */
        $usuario = $request->user();
        $nombres = trim((string) $request->input('nombres'));
        $apellidos = trim((string) $request->input('apellidos'));

        $this->users->actualizar($usuario, [
            'name' => $nombres.' '.$apellidos,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
        ]);

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Perfil actualizado correctamente.',
            'usuario' => $this->formatearUsuario($usuario),
        ], 200);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'password_actual' => 'required|string',
            'password' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        /** @var User $usuario */
        $usuario = $request->user();

        if (! Hash::check((string) $request->input('password_actual'), $usuario->password)) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'La contraseña actual es incorrecta.',
            ], 422);
        }

        $this->users->actualizar($usuario, [
            'password' => Hash::make((string) $request->input('password')),
        ]);

        $tokenActualId = $usuario->currentAccessToken()?->id;
        if ($tokenActualId !== null) {
            $usuario->tokens()->where('id', '!=', $tokenActualId)->delete();
        }

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Contraseña actualizada correctamente.',
        ], 200);
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        /** @var User $usuario */
        $usuario = $request->user();

        if (! Hash::check((string) $request->input('password'), $usuario->password)) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Contraseña incorrecta.',
            ], 422);
        }

        $imagenes = $usuario->analisisNutricionales()
            ->whereNotNull('imagen_path')
            ->pluck('imagen_path')
            ->all();

        DB::transaction(function () use ($usuario): void {
            $usuario->tokens()->delete();
            $usuario->delete();
        });

        foreach ($imagenes as $ruta) {
            if (is_string($ruta) && $ruta !== '') {
                Storage::disk('public')->delete($ruta);
            }
        }

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Cuenta eliminada correctamente.',
        ], 200);
    }

    private function generarCodigoOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{id: int, nombres: string, apellidos: string, nombre_completo: string, correo: string, rol: string}
     */
    private function formatearUsuario(User $usuario): array
    {
        $nombres = trim((string) ($usuario->nombres ?? ''));
        $apellidos = trim((string) ($usuario->apellidos ?? ''));

        if ($nombres === '' && trim($usuario->name) !== '') {
            $partes = preg_split('/\s+/', trim($usuario->name)) ?: [];
            $corte = count($partes) >= 4 ? 2 : 1;
            $nombres = implode(' ', array_slice($partes, 0, $corte));
            $apellidos = implode(' ', array_slice($partes, $corte));
        }

        return [
            'id' => $usuario->id,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'nombre_completo' => $usuario->name,
            'correo' => $usuario->email,
            'rol' => $usuario->rol,
        ];
    }
}
