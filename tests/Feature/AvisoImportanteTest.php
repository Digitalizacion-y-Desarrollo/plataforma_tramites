<?php

namespace Tests\Feature;

use App\Models\ConfiguracionGeneral;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AvisoImportanteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Schema::create('configuraciones_generales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('origen_ficha_pago')->default('SISTEMA_EXTERNO');
            $table->string('portada_storage_key')->nullable();
            $table->timestamps();
        });
        Schema::create('auditorias', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_accesos_id')->nullable();
            $table->string('actor_nombre_snapshot')->nullable();
            $table->string('actor_departamento_snapshot')->nullable();
            $table->string('accion');
            $table->string('entidad');
            $table->string('entidad_id')->nullable();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('created_at');
        });
        (require database_path('migrations/2026_12_02_000003_add_aviso_importante_to_configuraciones_generales.php'))->up();
    }

    public function test_aviso_predeterminado_y_configuracion_creada_por_otra_pantalla(): void
    {
        $this->get(route('portal.aviso-privacidad'))->assertOk()->assertSee(ConfiguracionGeneral::AVISO_PREDETERMINADO);
        DB::table('configuraciones_generales')->insert(['id' => (string) Str::uuid(), 'portada_storage_key' => 'portadas/ejemplo.jpg']);
        $this->get(route('portal.aviso-privacidad'))->assertOk()->assertSee(ConfiguracionGeneral::AVISO_PREDETERMINADO);
    }

    public function test_aviso_puede_actualizarse_ocultarse_y_registra_auditoria(): void
    {
        $this->withSession(['accesos' => ['id' => 'admin', 'nombre' => 'Administradora', 'roles' => ['superadmin']]]);
        $this->get(route('avisos-importantes.edit'))->assertOk()->assertSee('Avisos importantes');
        $this->put(route('avisos-importantes.update'), ['aviso_importante' => 'Aviso <script>alert(1)</script>'])
            ->assertRedirect(route('avisos-importantes.edit'));
        $this->assertDatabaseHas('auditorias', ['accion' => 'AVISO_IMPORTANTE_ACTUALIZADO', 'actor_accesos_id' => 'admin']);
        $this->get(route('portal.aviso-privacidad'))->assertOk()->assertSee('Aviso &lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->put(route('avisos-importantes.update'), ['aviso_importante' => ''])->assertRedirect();
        $this->get(route('portal.aviso-privacidad'))->assertOk()->assertDontSee('data-public-notice', false);
    }

    public function test_solo_usuarios_autorizados_pueden_modificar_y_se_valida_longitud(): void
    {
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['colaborador']]]);
        $this->put(route('avisos-importantes.update'), ['aviso_importante' => 'Texto'])->assertForbidden();
        $this->withSession(['accesos' => ['id' => '1', 'roles' => ['superuser']]]);
        $this->put(route('avisos-importantes.update'), ['aviso_importante' => str_repeat('a', 501)])->assertSessionHasErrors('aviso_importante');
        $this->assertDatabaseCount('configuraciones_generales', 0);
    }
}
