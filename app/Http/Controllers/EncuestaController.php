<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EncuestaController extends Controller
{
    private const PREGUNTAS = [
        'satisfaccion_general' => 'En general, ¿qué tan satisfecho/a estás con la experiencia de realizar tu trámite?',
        'claridad_requisitos' => '¿Qué tan claras fueron las instrucciones y los requisitos?',
        'facilidad_solicitud' => '¿Qué tan sencillo fue completar y enviar la solicitud?',
        'tiempo_atencion' => '¿Qué tan satisfecho/a estás con el tiempo de atención?',
        'claridad_seguimiento' => '¿Qué tan clara fue la información recibida sobre el avance de tu solicitud?',
        'problema' => '¿Tuviste algún problema durante el trámite?',
        'tipo_problema' => '¿En qué parte del proceso tuviste el principal problema?',
        'otro_problema' => '¿Qué problema tuviste?',
        'mejoras' => '¿Qué podríamos mejorar?',
        'claridad_pago' => '¿Qué tan claras fueron las instrucciones de pago?',
        'claridad_correccion' => '¿Qué tan claras fueron las indicaciones para corregir tu solicitud?',
    ];

    public function show(string $token)
    {
        $invitacion = $this->invitacion($token);
        $solicitud = DB::table('solicitudes')->where('id', $invitacion->solicitud_id)->first();
        abort_unless($solicitud, 404);

        return response()->view('encuestas.show', [
            'token' => $token,
            'preguntas' => self::PREGUNTAS,
            'tienePago' => $solicitud->flujo_pago && $solicitud->flujo_pago !== 'SIN_PAGO',
            'tieneCorreccion' => DB::table('solicitud_correcciones')->where('solicitud_id', $solicitud->id)->exists(),
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $token)
    {
        $invitacion = $this->invitacion($token);
        $solicitud = DB::table('solicitudes')->where('id', $invitacion->solicitud_id)->first();
        abort_unless($solicitud, 404);
        $tienePago = $solicitud->flujo_pago && $solicitud->flujo_pago !== 'SIN_PAGO';
        $tieneCorreccion = DB::table('solicitud_correcciones')->where('solicitud_id', $solicitud->id)->exists();
        $escala = ['required', Rule::in(['1', '2', '3', '4', '5'])];
        $escalaOpcional = ['required', Rule::in(['1', '2', '3', '4', '5', 'NO_APLICA'])];
        $datos = $request->validate([
            'satisfaccion_general' => $escala,
            'claridad_requisitos' => $escala,
            'facilidad_solicitud' => $escala,
            'tiempo_atencion' => $escalaOpcional,
            'claridad_seguimiento' => $escalaOpcional,
            'problema' => ['required', Rule::in(['SI', 'NO'])],
            'tipo_problema' => ['exclude_unless:problema,SI', 'required', Rule::in(['REQUISITOS', 'LLENADO', 'DOCUMENTOS', 'PAGO', 'SEGUIMIENTO', 'OTRO'])],
            'otro_problema' => ['exclude_unless:tipo_problema,OTRO', 'nullable', 'string', 'max:2000'],
            'mejoras' => ['nullable', 'string', 'max:2000'],
            'claridad_pago' => $tienePago ? $escalaOpcional : ['exclude'],
            'claridad_correccion' => $tieneCorreccion ? $escalaOpcional : ['exclude'],
        ]);

        DB::transaction(function () use ($invitacion, $datos) {
            // Lock the parent so separate invitations cannot produce two submissions.
            DB::table('solicitudes')->where('id', $invitacion->solicitud_id)->lockForUpdate()->first();
            $actual = DB::table('encuesta_invitaciones')->where('id', $invitacion->id)->lockForUpdate()->first();
            abort_if(! $actual || $actual->respondida_at || now()->greaterThanOrEqualTo($actual->expira_at), 410);
            abort_if(DB::table('encuestas_respondidas')->where('solicitud_id', $invitacion->solicitud_id)->exists(), 410);

            $id = (string) Str::uuid();
            DB::table('encuestas_respondidas')->insert(['id' => $id, 'solicitud_id' => $invitacion->solicitud_id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($datos as $clave => $valor) {
                if ($valor === null || $valor === '') {
                    continue;
                }
                $texto = in_array($clave, ['mejoras', 'otro_problema'], true);
                $numerico = ! $texto && in_array((string) $valor, ['1', '2', '3', '4', '5'], true);
                DB::table('encuesta_respuestas')->insert([
                    'id' => (string) Str::uuid(),
                    'encuesta_respondida_id' => $id,
                    'pregunta_clave' => strtoupper($clave),
                    'pregunta_texto' => self::PREGUNTAS[$clave],
                    'valor_numerico' => $numerico ? $valor : null,
                    'valor_opcion' => ! $numerico && ! $texto ? $valor : null,
                    'valor_texto' => $texto ? $valor : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('encuesta_invitaciones')->where('id', $actual->id)->update(['respondida_at' => now(), 'updated_at' => now()]);
        });

        return redirect()->route('encuestas.gracias')->with('success', 'Tu encuesta se registró correctamente.');
    }

    public function gracias()
    {
        return response()->view('encuestas.gracias')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function invitacion(string $token): object
    {
        abort_unless((bool) preg_match('/\A[a-f0-9]{64}\z/', $token), 404);
        $invitacion = DB::table('encuesta_invitaciones')->where('token_hash', hash('sha256', $token))->first();
        abort_unless($invitacion, 404);
        abort_if($invitacion->respondida_at || now()->greaterThanOrEqualTo($invitacion->expira_at), 410);
        abort_if(DB::table('encuestas_respondidas')->where('solicitud_id', $invitacion->solicitud_id)->exists(), 410);

        return $invitacion;
    }
}
