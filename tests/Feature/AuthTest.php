<?php

namespace Tests\Feature;

use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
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
}
