<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EncuestaTest extends TestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Schema::create('solicitudes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('flujo_pago')->nullable();
        });
        Schema::create('solicitud_correcciones', function (Blueprint $table) {
            $table->uuid('solicitud_id');
        });
        foreach (['2026_12_14_000002_create_encuesta_respuestas_tables.php', '2026_12_14_000003_create_encuesta_invitaciones_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $this->token = str_repeat('a', 64);
        DB::table('solicitudes')->insert(['id' => 'solicitud-1', 'flujo_pago' => 'SIN_PAGO']);
        DB::table('encuesta_invitaciones')->insert([
            'id' => 'invitacion-1', 'solicitud_id' => 'solicitud-1',
            'token_hash' => hash('sha256', $this->token), 'expira_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_form_and_single_submission(): void
    {
        $this->get(route('encuestas.show', $this->token))->assertOk()->assertSee('no son anónimas')->assertDontSee('instrucciones de pago');
        $this->post(route('encuestas.store', $this->token), $this->datos())
            ->assertRedirect(route('encuestas.gracias'));
        $this->assertDatabaseHas('encuesta_respuestas', ['pregunta_clave' => 'SATISFACCION_GENERAL', 'valor_numerico' => 5]);
        $this->assertDatabaseHas('encuesta_respuestas', ['pregunta_clave' => 'TIEMPO_ATENCION', 'valor_opcion' => 'NO_APLICA']);
        $this->assertDatabaseCount('encuestas_respondidas', 1);
        $this->post(route('encuestas.store', $this->token), $this->datos())->assertStatus(410);
    }

    public function test_invalid_expired_and_conditional_responses(): void
    {
        $this->get(route('encuestas.show', str_repeat('b', 64)))->assertNotFound();
        $this->post(route('encuestas.store', $this->token), $this->datos(['problema' => 'SI', 'tipo_problema' => null]))
            ->assertSessionHasErrors('tipo_problema');
        $this->assertDatabaseCount('encuestas_respondidas', 0);
        DB::table('encuesta_invitaciones')->update(['expira_at' => now()->subSecond()]);
        $this->get(route('encuestas.show', $this->token))->assertStatus(410);
    }

    public function test_conditional_questions_are_validated_on_server(): void
    {
        DB::table('solicitudes')->update(['flujo_pago' => 'ANTES']);
        DB::table('solicitud_correcciones')->insert(['solicitud_id' => 'solicitud-1']);
        $this->get(route('encuestas.show', $this->token))->assertOk()->assertSee('instrucciones de pago')->assertSee('indicaciones para corregir');
        $this->post(route('encuestas.store', $this->token), $this->datos())->assertSessionHasErrors(['claridad_pago', 'claridad_correccion']);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace([
            'satisfaccion_general' => '5', 'claridad_requisitos' => '4', 'facilidad_solicitud' => '3',
            'tiempo_atencion' => 'NO_APLICA', 'claridad_seguimiento' => '4', 'problema' => 'NO',
        ], $cambios);
    }
}
