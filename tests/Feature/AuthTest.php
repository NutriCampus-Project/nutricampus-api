<?php

namespace Tests\Feature;

use App\Mail\CodigoRecuperacionMail;
use App\Mail\CodigoVerificacionMail;
use App\Models\AnalisisNutricional;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.nutricampus.encargado_code', 'UNAP-ADMIN-2026');
    }

    public function test_registro_exitoso_con_dominios_institucionales_y_envio_otp(): void
    {
        Mail::fake();

        $resEst = $this->postJson('/api/register', [
            'nombres' => 'Juan Carlos',
            'apellidos' => 'Quispe Mamani',
            'correo' => 'jquispe@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveSegura123',
        ]);

        $resEst->assertStatus(201)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('verificacion_pendiente', true)
            ->assertJsonPath('usuario.correo', 'jquispe@est.unap.edu.pe')
            ->assertJsonPath('usuario.rol', 'Estudiante');

        $resDoc = $this->postJson('/api/register', [
            'nombres' => 'Maria',
            'apellidos' => 'Lopez',
            'correo' => 'mlopez@unap.edu.pe',
            'rol' => 'Docente',
            'password' => 'ClaveSegura123',
        ]);
        $resDoc->assertStatus(201)->assertJsonPath('usuario.rol', 'Docente');

        $resEpg = $this->postJson('/api/register', [
            'nombres' => 'Pedro',
            'apellidos' => 'Condori',
            'correo' => 'pcondori@epg.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveSegura123',
        ]);
        $resEpg->assertStatus(201)->assertJsonPath('usuario.rol', 'Estudiante');

        Mail::assertSent(CodigoVerificacionMail::class, 3);
    }

    public function test_rechaza_correo_no_institucional_y_rol_invalido_para_est_unap(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'nombres' => 'Usuario',
            'apellidos' => 'Externo',
            'correo' => 'usuario@gmail.com',
            'rol' => 'Estudiante',
            'password' => 'ClaveSegura123',
        ])->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR');

        $this->postJson('/api/register', [
            'nombres' => 'Alumno',
            'apellidos' => 'Atrevido',
            'correo' => 'alumno@est.unap.edu.pe',
            'rol' => 'Docente',
            'password' => 'ClaveSegura123',
        ])->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR');

        Mail::assertNothingSent();
    }

    public function test_protege_registro_encargado_con_codigo_secreto(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'nombres' => 'Julissa',
            'apellidos' => 'Mestas',
            'correo' => 'jmestas@unap.edu.pe',
            'rol' => 'Encargado',
            'password' => 'ClaveSegura123',
        ])->assertStatus(403)
            ->assertJsonPath('estado', 'ERROR');

        $this->postJson('/api/register', [
            'nombres' => 'Julissa',
            'apellidos' => 'Mestas',
            'correo' => 'jmestas@unap.edu.pe',
            'rol' => 'Encargado',
            'codigo_encargado' => 'UNAP-ADMIN-2026',
            'password' => 'ClaveSegura123',
        ])->assertStatus(201)
            ->assertJsonPath('usuario.rol', 'Encargado');
    }

    public function test_reintento_registro_no_verificado_y_rollback_si_falla_smtp(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'nombres' => 'Ana',
            'apellidos' => 'Flores',
            'correo' => 'aflores@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveInicial123',
        ])->assertStatus(201);

        $this->postJson('/api/register', [
            'nombres' => 'Ana Maria',
            'apellidos' => 'Flores',
            'correo' => 'aflores@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveNueva123',
        ])->assertStatus(201);

        $this->assertDatabaseCount('users', 1);
        $usuario = User::where('email', 'aflores@est.unap.edu.pe')->firstOrFail();
        $this->assertSame('Ana Maria Flores', $usuario->name);
        $this->assertTrue(Hash::check('ClaveNueva123', $usuario->password));

        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP connection failed'));

        $this->postJson('/api/register', [
            'nombres' => 'Luis',
            'apellidos' => 'Ramos',
            'correo' => 'lramos@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveSegura123',
        ])->assertStatus(503)
            ->assertJsonPath('estado', 'ERROR');

        $this->assertDatabaseMissing('users', ['email' => 'lramos@est.unap.edu.pe']);
    }

    public function test_flujo_completo_otp_bloqueo_login_antes_de_verificar_y_logout(): void
    {
        Mail::fake();
        $codigoCapturado = null;

        $this->postJson('/api/register', [
            'nombres' => 'Carlos',
            'apellidos' => 'Vargas',
            'correo' => 'cvargas@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveSegura123',
        ])->assertStatus(201);

        Mail::assertSent(CodigoVerificacionMail::class, function (CodigoVerificacionMail $mail) use (&$codigoCapturado): bool {
            $codigoCapturado = $mail->codigo;

            return $mail->hasTo('cvargas@est.unap.edu.pe') && strlen($mail->codigo) === 6;
        });

        $this->postJson('/api/login', [
            'correo' => 'cvargas@est.unap.edu.pe',
            'password' => 'ClaveSegura123',
        ])->assertStatus(403)
            ->assertJsonPath('verificacion_pendiente', true);

        $this->postJson('/api/verify-email', [
            'correo' => 'cvargas@est.unap.edu.pe',
            'codigo' => '000000',
        ])->assertStatus(422);

        $verificacion = $this->postJson('/api/verify-email', [
            'correo' => 'cvargas@est.unap.edu.pe',
            'codigo' => $codigoCapturado,
        ]);

        $verificacion->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonStructure(['estado', 'mensaje', 'token', 'usuario' => ['id', 'nombre_completo', 'correo', 'rol']]);

        $this->postJson('/api/login', [
            'email' => 'cvargas@est.unap.edu.pe',
            'password' => 'ClaveIncorrecta',
        ])->assertStatus(401)
            ->assertJsonPath('estado', 'ERROR');

        $login = $this->postJson('/api/login', [
            'correo' => 'cvargas@est.unap.edu.pe',
            'password' => 'ClaveSegura123',
        ]);
        $login->assertStatus(200);
        $token = $login->json('token');

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('usuario.correo', 'cvargas@est.unap.edu.pe')
            ->assertJsonPath('usuario.rol', 'Estudiante');

        $this->withToken($token)->postJson('/api/logout')
            ->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(401)
            ->assertJsonPath('estado', 'ERROR');
    }

    public function test_otp_bloquea_tras_5_intentos_y_resend_code_emite_nuevo_codigo(): void
    {
        Mail::fake();
        RateLimiter::clear('resend-code');

        $this->postJson('/api/register', [
            'nombres' => 'Rosa',
            'apellidos' => 'Paredes',
            'correo' => 'rparedes@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => 'ClaveSegura123',
        ])->assertStatus(201);

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/verify-email', [
                'correo' => 'rparedes@est.unap.edu.pe',
                'codigo' => '999999',
            ])->assertStatus(422);
        }

        $this->postJson('/api/verify-email', [
            'correo' => 'rparedes@est.unap.edu.pe',
            'codigo' => '999999',
        ])->assertStatus(429);

        $nuevoCodigo = null;
        $this->postJson('/api/resend-code', [
            'correo' => 'rparedes@est.unap.edu.pe',
        ])->assertStatus(200)
            ->assertJsonPath('verificacion_pendiente', true);

        Mail::assertSent(CodigoVerificacionMail::class, function (CodigoVerificacionMail $mail) use (&$nuevoCodigo): bool {
            $nuevoCodigo = $mail->codigo;

            return $mail->hasTo('rparedes@est.unap.edu.pe');
        });

        $this->postJson('/api/verify-email', [
            'correo' => 'rparedes@est.unap.edu.pe',
            'codigo' => $nuevoCodigo,
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK');
    }

    public function test_rutas_protegidas_y_404_api_siempre_devuelven_json(): void
    {
        $this->getJson('/api/me')
            ->assertStatus(401)
            ->assertJsonPath('estado', 'ERROR');

        $this->get('/api/ruta-inexistente')
            ->assertStatus(404)
            ->assertHeader('content-type', 'application/json')
            ->assertJsonPath('estado', 'ERROR');
    }

    public function test_recuperar_y_restablecer_contrasena_con_otp(): void
    {
        Mail::fake();

        $usuario = User::factory()->create([
            'name' => 'Walter Quispe',
            'nombres' => 'Walter',
            'apellidos' => 'Quispe',
            'email' => 'wquispe@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => Hash::make('ClaveAntigua123'),
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/forgot-password', [
            'correo' => 'wquispe@est.unap.edu.pe',
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        $codigoRecuperacion = null;
        Mail::assertSent(CodigoRecuperacionMail::class, function (CodigoRecuperacionMail $mail) use (&$codigoRecuperacion): bool {
            $codigoRecuperacion = $mail->codigo;

            return $mail->hasTo('wquispe@est.unap.edu.pe') && strlen($mail->codigo) === 6;
        });

        // Codigo invalido -> 422
        $this->postJson('/api/reset-password', [
            'correo' => 'wquispe@est.unap.edu.pe',
            'codigo' => '000000',
            'password' => 'ClaveNueva123',
        ])->assertStatus(422)
            ->assertJsonPath('estado', 'ERROR');

        // Codigo correcto -> 200 + token Sanctum
        $reset = $this->postJson('/api/reset-password', [
            'correo' => 'wquispe@est.unap.edu.pe',
            'codigo' => $codigoRecuperacion,
            'password' => 'ClaveNueva123',
        ]);
        $reset->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonStructure(['estado', 'mensaje', 'token', 'usuario']);

        // Clave antigua rechazada, clave nueva aceptada
        $this->postJson('/api/login', [
            'correo' => 'wquispe@est.unap.edu.pe',
            'password' => 'ClaveAntigua123',
        ])->assertStatus(401);

        $this->postJson('/api/login', [
            'correo' => 'wquispe@est.unap.edu.pe',
            'password' => 'ClaveNueva123',
        ])->assertStatus(200);

        // Solicitar nuevo codigo y probar bloqueo tras 5 intentos fallidos
        $this->postJson('/api/forgot-password', [
            'correo' => 'wquispe@est.unap.edu.pe',
        ])->assertStatus(200);

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/reset-password', [
                'correo' => 'wquispe@est.unap.edu.pe',
                'codigo' => '999999',
                'password' => 'OtraClave123',
            ])->assertStatus(422);
        }

        $this->postJson('/api/reset-password', [
            'correo' => 'wquispe@est.unap.edu.pe',
            'codigo' => '999999',
            'password' => 'OtraClave123',
        ])->assertStatus(429);
    }

    public function test_editar_perfil_cambiar_contrasena_y_eliminar_cuenta(): void
    {
        Storage::fake('public');

        $usuario = User::factory()->create([
            'name' => 'Maria Lopez',
            'nombres' => 'Maria',
            'apellidos' => 'Lopez',
            'email' => 'mlopez@est.unap.edu.pe',
            'rol' => 'Estudiante',
            'password' => Hash::make('ClaveOriginal123'),
            'email_verified_at' => now(),
        ]);

        $token = $usuario->createToken('test')->plainTextToken;

        // Editar perfil
        $this->withToken($token)->putJson('/api/me', [
            'nombres' => 'Maria Fernanda',
            'apellidos' => 'Lopez Condori',
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK')
            ->assertJsonPath('usuario.nombres', 'Maria Fernanda')
            ->assertJsonPath('usuario.apellidos', 'Lopez Condori')
            ->assertJsonPath('usuario.nombre_completo', 'Maria Fernanda Lopez Condori');

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('usuario.nombres', 'Maria Fernanda')
            ->assertJsonPath('usuario.apellidos', 'Lopez Condori');

        // Cambiar contrasena (actual incorrecta -> 422)
        $this->withToken($token)->putJson('/api/me/password', [
            'password_actual' => 'Incorrecta123',
            'password' => 'NuevaClave123',
        ])->assertStatus(422);

        // Cambiar contrasena exitoso -> 200 y sesion sigue activa
        $this->withToken($token)->putJson('/api/me/password', [
            'password_actual' => 'ClaveOriginal123',
            'password' => 'NuevaClave123',
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        $this->withToken($token)->getJson('/api/me')->assertStatus(200);

        $this->postJson('/api/login', [
            'correo' => 'mlopez@est.unap.edu.pe',
            'password' => 'NuevaClave123',
        ])->assertStatus(200);

        // Crear analisis con imagen para confirmar que DELETE /api/me borra cuenta e imagen
        $rutaImagen = "escaneos/{$usuario->id}/plato_demo.png";
        Storage::disk('public')->put($rutaImagen, 'fake-image-bytes');

        AnalisisNutricional::create([
            'user_id' => $usuario->id,
            'archivo' => 'plato_demo.png',
            'imagen_path' => $rutaImagen,
            'tamano_kb' => 120,
            'proveedor' => 'motor-vision-unap',
            'confianza' => 0.95,
            'calorias_kcal' => 500,
            'proteinas_g' => 30,
            'carbohidratos_g' => 55,
            'evaluacion_nutricional' => ['nivel_calorico' => 'ADECUADO', 'alertas' => [], 'recomendacion' => 'Ok'],
        ]);

        // Eliminar cuenta con password incorrecto -> 422
        $this->withToken($token)->deleteJson('/api/me', [
            'password' => 'ClaveErronea',
        ])->assertStatus(422);

        // Eliminar cuenta correcto -> 200 y limpia BD + imagen
        $this->withToken($token)->deleteJson('/api/me', [
            'password' => 'NuevaClave123',
        ])->assertStatus(200)
            ->assertJsonPath('estado', 'OK');

        $this->assertDatabaseMissing('users', ['id' => $usuario->id]);
        $this->assertDatabaseCount('analisis_nutricionales', 0);
        Storage::disk('public')->assertMissing($rutaImagen);
    }
}
