<?php

namespace App\Http\Controllers;

use App\Integrations\TesoreriaClient;
use App\Jobs\RegistrarContribuyenteTesoreria;
use App\Mail\SolicitudEnviadaMail;
use App\Mail\TokenConsultaMail;
use App\Mail\TokenExpedienteMail;
use App\Models\Auditoria;
use App\Models\CanalAyuda;
use App\Models\EstadoSolicitud;
use App\Models\Expediente;
use App\Models\ServicioInteres;
use App\Models\Solicitud;
use App\Models\SolicitudDocumentoEmitido;
use App\Models\SolicitudPago;
use App\Models\Tramite;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicoController extends Controller
{
    public function index(Request $request): View
    {
        $tramites = $this->tramitesPublicados();
        $servicios = Schema::hasTable('servicios_interes') ? ServicioInteres::query()->orderBy('titulo')->get() : collect();
        $consultaPendiente = $request->session()->get('consulta_pendiente');
        if (! is_array($consultaPendiente) || ! isset($consultaPendiente['curp'], $consultaPendiente['email'], $consultaPendiente['expira']) || now()->timestamp >= $consultaPendiente['expira']) {
            if (is_array($consultaPendiente) && isset($consultaPendiente['expira']) && now()->timestamp >= $consultaPendiente['expira']) {
                $request->session()->flash('consulta_aviso', 'El código venció. Inicia una nueva consulta.');
            }
            $request->session()->forget('consulta_pendiente');
            $consultaPendiente = null;
        }

        return view('publico.index', compact('tramites', 'servicios', 'consultaPendiente'));
    }

    public function avisoPrivacidad(): View
    {
        return view('publico.aviso-privacidad');
    }

    public function tramites(Request $request): View
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'modalidad' => ['nullable', 'array'],
            'modalidad.*' => ['string', 'max:20'],
            'dependencia' => ['nullable', 'string', 'max:100'],
        ]);
        $tramites = $this->tramitesPublicados();
        if ($tramites->isNotEmpty()) {
            $tramites->load('categoria');
        }
        $tramites = $tramites->map(function ($tramite) {
            return (object) [
                'tramite' => $tramite,
                'modalidad' => $this->modalidadEtiqueta($tramite),
                'dependencia_clave' => $this->claveDependencia($tramite),
                'dependencia_nombre' => $this->etiquetaDependencia($tramite->departamento_nombre_snapshot),
            ];
        });

        $dependencias = $tramites
            ->map(fn ($carta) => ['clave' => $carta->dependencia_clave, 'nombre' => $carta->dependencia_nombre])
            ->unique('clave')
            ->sortBy('nombre')
            ->values();

        $modalidadesDisponibles = $tramites->pluck('modalidad')->filter()->unique()->sort()->values();
        $termino = trim($filtros['q'] ?? '');
        if ($termino !== '') {
            $termino = mb_strtolower($termino, 'UTF-8');
            $tramites = $tramites->filter(function ($carta) use ($termino) {
                $tramite = $carta->tramite;

                return str_contains(mb_strtolower($tramite->nombre, 'UTF-8'), $termino)
                    || str_contains(mb_strtolower((string) $tramite->descripcion, 'UTF-8'), $termino)
                    || ($tramite->categoria?->activa && str_contains(mb_strtolower($tramite->categoria->nombre, 'UTF-8'), $termino))
                    || str_contains(mb_strtolower($carta->dependencia_nombre, 'UTF-8'), $termino);
            });
        }
        $seleccion = array_values(array_intersect($modalidadesDisponibles->all(), $filtros['modalidad'] ?? []));
        if ($seleccion !== []) {
            $tramites = $tramites->filter(fn ($carta) => in_array($carta->modalidad, $seleccion, true));
        }
        $totalSinFiltroDependencia = $tramites->count();
        $conteosDependencias = $tramites->countBy('dependencia_clave');
        $dependencias = $dependencias->map(fn (array $dependencia) => [
            ...$dependencia,
            'total' => (int) $conteosDependencias->get($dependencia['clave'], 0),
        ]);
        $claveDependencia = (string) ($filtros['dependencia'] ?? '');
        $dependenciaSeleccionada = $dependencias->contains('clave', $claveDependencia) ? $claveDependencia : '';
        if ($dependenciaSeleccionada !== '') {
            $tramites = $tramites->filter(fn ($carta) => $carta->dependencia_clave === $dependenciaSeleccionada);
        }

        $grupos = $tramites
            ->groupBy('dependencia_clave')
            ->map(fn ($cartas) => [
                'nombre' => $cartas->first()->dependencia_nombre,
                'tramites' => $cartas->pluck('tramite')->values(),
                'categorias' => $cartas->pluck('tramite')
                    ->groupBy(fn ($tramite) => $tramite->categoria?->activa ? $tramite->categoria->id : 'otros')
                    ->map(function ($tramites) {
                        $categoria = $tramites->first()->categoria;
                        $categoria = $categoria?->activa ? $categoria : null;

                        return [
                            'nombre' => $categoria?->nombre ?? 'Otros trámites',
                            'descripcion' => $categoria?->descripcion,
                            'orden' => $categoria?->orden ?? PHP_INT_MAX,
                            'tramites' => $tramites->sortBy([['orden_categoria', 'asc'], ['nombre', 'asc']])->values(),
                        ];
                    })->sortBy([['orden', 'asc'], ['nombre', 'asc']])->values(),
            ])
            ->sortBy('nombre')
            ->values();

        return view('publico.tramites.index', [
            'grupos' => $grupos,
            'dependencias' => $dependencias,
            'modalidades' => $modalidadesDisponibles,
            'filtros' => ['q' => $termino, 'modalidad' => $seleccion, 'dependencia' => $dependenciaSeleccionada],
            'total' => $tramites->count(),
            'totalSinFiltroDependencia' => $totalSinFiltroDependencia,
            'canalesAyuda' => Schema::hasTable('canales_ayuda') ? CanalAyuda::query()->first() : null,
        ]);
    }

    public function detalle(Tramite $tramite): View
    {
        abort_unless($this->esTramitePublicado($tramite), 404);

        $tramite->load('direcciones');
        $formularioVersion = $this->formularioActivo($tramite);

        return view('publico.tramites.detalle', compact('tramite', 'formularioVersion'));
    }

    public function iniciar(Tramite $tramite): View
    {
        abort_unless($this->esTramitePublicado($tramite), 404);

        $confirmacion = session('solicitud_enviada');
        if ($confirmacion && (string) $confirmacion['tramite_id'] === (string) $tramite->id) {
            return view('publico.tramites.solicitud-enviada', ['folio' => $confirmacion['folio']]);
        }

        $formularioVersion = $this->formularioActivo($tramite);
        abort_unless($formularioVersion, 404);

        try {
            $tesoreria = app(TesoreriaClient::class);
            $regimenesFiscales = [
                'FISICA' => $tesoreria->regimenesFiscales('FISICA'),
                'MORAL' => $tesoreria->regimenesFiscales('MORAL'),
            ];
        } catch (\Throwable $exception) {
            Log::error('No fue posible obtener los regímenes fiscales de Tesorería.', ['exception' => $exception]);
            $regimenesFiscales = ['FISICA' => [], 'MORAL' => []];
        }

        return view('publico.tramites.formulario', compact('tramite', 'formularioVersion', 'regimenesFiscales'));
    }

    public function verificarExpediente(Request $request)
    {
        $datos = $request->validate([
            'curp' => ['required', 'string', 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i'],
            'tipo_persona' => ['required', 'in:FISICA,MORAL'],
        ]);

        $expediente = Expediente::query()
            ->where('curp_consulta', Str::upper(trim($datos['curp'])))
            ->where('tipo_persona', $datos['tipo_persona'])
            ->latest('updated_at')
            ->first();

        if ($expediente && filled($expediente->id_externo)) {
            try {
                $datosTesoreria = app(TesoreriaClient::class)->contribuyente($expediente->id_externo);
                $expediente->update($this->datosExpedienteDesdeTesoreria($datosTesoreria, $datos, $expediente->id_externo));
            } catch (\Throwable $exception) {
                Log::warning('No fue posible actualizar los datos del contribuyente desde Tesorería.', ['exception' => $exception]);

                return response()->json(['message' => 'No fue posible validar tus datos con Tesorería. Intenta nuevamente.'], 503);
            }
        }

        if (! $expediente || blank($expediente->id_externo)) {
            try {
                $resultado = app(TesoreriaClient::class)->buscarPorCurp(Str::upper(trim($datos['curp'])));
                if ($resultado) {
                    $idExterno = (string) $resultado['contribuyente_id'];
                    $datosTesoreria = app(TesoreriaClient::class)->contribuyente($idExterno);
                    $datosExpediente = $this->datosExpedienteDesdeTesoreria($datosTesoreria, $datos, $idExterno);

                    if ($expediente) {
                        $expediente->update($datosExpediente);
                    } else {
                        $expediente = Expediente::query()->create(['id' => (string) Str::uuid()] + $datosExpediente);
                    }
                }
            } catch (\Throwable $exception) {
                Log::warning('No fue posible consultar el contribuyente en Tesorería.', ['exception' => $exception]);

                return response()->json(['message' => 'No fue posible validar tus datos con Tesorería. Intenta nuevamente.'], 503);
            }
        }

        if (! $expediente) {
            return response()->json(['existe' => false]);
        }

        return response()->json([
            'existe' => true,
            'nombre' => $this->nombreExpedienteEnmascarado($expediente),
        ]);
    }

    public function solicitarTokenExpediente(Request $request)
    {
        $datos = $request->validate([
            'curp' => ['required', 'string', 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i'],
            'tipo_persona' => ['required', 'in:FISICA,MORAL'],
        ]);
        $curp = Str::upper(trim($datos['curp']));
        $expediente = Expediente::query()->where('curp_consulta', $curp)
            ->where('tipo_persona', $datos['tipo_persona'])->latest('updated_at')->first();

        abort_unless($expediente, 404);

        $token = (string) random_int(100000, 999999);
        $tokenId = (string) Str::uuid();
        DB::transaction(function () use ($expediente, $token, $tokenId): void {
            DB::table('token_consultas')->where('curp', $expediente->curp_consulta)
                ->where('email_destino', Str::lower($expediente->email_contacto))
                ->where('proposito', 'EXPEDIENTE')
                ->where('utilizado', false)
                ->update(['utilizado' => true, 'updated_at' => now()]);
            DB::table('token_consultas')->insert([
                'id' => $tokenId,
                'curp' => $expediente->curp_consulta,
                'email_destino' => Str::lower($expediente->email_contacto),
                'proposito' => 'EXPEDIENTE',
                'token_hash' => hash_hmac('sha256', $token, (string) config('app.key')),
                'fecha_expiracion' => now()->addMinutes(15),
                'intentos' => 0,
                'utilizado' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            Mail::to($expediente->email_contacto)->send(new TokenExpedienteMail($token));
        } catch (\Throwable $exception) {
            DB::table('token_consultas')->where('id', $tokenId)->update(['utilizado' => true, 'updated_at' => now()]);
            Log::error('No se pudo enviar el token de expediente.', ['token_consulta_id' => $tokenId, 'exception' => $exception]);

            return response()->json(['message' => 'No fue posible enviar el código. Intenta nuevamente más tarde.'], 503);
        }

        $request->session()->put('expediente_token_pendiente', [
            'id' => $expediente->id,
            'curp' => $expediente->curp_consulta,
            'email' => Str::lower($expediente->email_contacto),
            'tipo_persona' => $expediente->tipo_persona,
            'expira' => now()->addMinutes(15)->timestamp,
        ]);

        return response()->json(['message' => 'Te enviamos un código de verificación al correo registrado.']);
    }

    public function sincronizarExpedienteTesoreria(Request $request)
    {
        $datos = $request->validate([
            'curp_consulta' => ['required', 'string', 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i'],
            'tipo_persona' => ['required', 'in:FISICA,MORAL'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-Z&Ñ]{3,4}[0-9]{6}[A-Z0-9]{3}$/i'],
            'email_contacto' => ['required', 'email', 'max:200'],
            'telefono_contacto' => ['nullable', 'string', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'nombres_solicitante' => ['nullable', 'string', 'min:2', 'max:100'],
            'apellido_paterno_solicitante' => ['nullable', 'string', 'min:2', 'max:100'],
            'apellido_materno_solicitante' => ['nullable', 'string', 'min:2', 'max:100'],
            'razon_social' => ['nullable', 'string', 'min:2', 'max:200'],
            'calle' => ['required', 'string', 'min:2', 'max:200'],
            'numero_exterior' => ['required', 'string', 'min:1', 'max:30'],
            'colonia' => ['required', 'string', 'min:2', 'max:200'],
            'codigo_postal' => ['required', 'string', 'regex:/^[0-9]{5}$/'],
            'municipio_id' => ['required', 'integer', 'in:715'],
            'regimen_fiscal_externo_id' => ['required', 'integer', 'min:1'],
        ]);

        if ($datos['tipo_persona'] === 'FISICA') {
            $datos = array_merge($datos, $request->validate([
                'nombres_solicitante' => ['required', 'string', 'min:2', 'max:100'],
                'apellido_paterno_solicitante' => ['required', 'string', 'min:2', 'max:100'],
                'apellido_materno_solicitante' => ['required', 'string', 'min:2', 'max:100'],
                'telefono_contacto' => ['required', 'string', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            ]));
            $datos['razon_social'] = null;
            $datos['rfc'] = null;
        } else {
            $datos = array_merge($datos, $request->validate([
                'razon_social' => ['required', 'string', 'min:2', 'max:200'],
                'rfc' => ['required', 'string', 'regex:/^[A-Z&Ñ]{3,4}[0-9]{6}[A-Z0-9]{3}$/i'],
            ]));
            $datos['nombres_solicitante'] = null;
            $datos['apellido_paterno_solicitante'] = null;
            $datos['apellido_materno_solicitante'] = null;
            $datos['telefono_contacto'] = null;
        }

        $datos['curp_consulta'] = Str::upper(trim($datos['curp_consulta']));
        $datos['rfc'] = filled($datos['rfc']) ? Str::upper(trim($datos['rfc'])) : null;
        $expediente = Expediente::query()
            ->where('curp_consulta', $datos['curp_consulta'])
            ->where('tipo_persona', $datos['tipo_persona'])
            ->firstOrFail();
        $verificado = $request->session()->get('expediente_verificado');
        abort_unless(is_array($verificado)
            && ($verificado['id'] ?? null) === $expediente->id
            && now()->timestamp < ($verificado['expira'] ?? 0), 403);

        DB::transaction(fn () => $this->sincronizarExpediente($request, $datos));
        $expediente->refresh();
        if (blank($expediente->id_externo)) {
            return response()->json(['sincronizado' => false]);
        }

        try {
            app(TesoreriaClient::class)->actualizarContribuyente($expediente);

            return response()->json(['sincronizado' => true]);
        } catch (\Throwable $exception) {
            Log::warning('No fue posible actualizar el contribuyente en Tesorería; se reintentará.', [
                'expediente_id' => $expediente->id,
                'exception' => $exception,
            ]);
            RegistrarContribuyenteTesoreria::dispatch($expediente->id);

            return response()->json(['sincronizado' => false]);
        }
    }

    public function verificarTokenExpediente(Request $request)
    {
        $datos = $request->validate(['token' => ['required', 'digits:6']]);
        $pendiente = $request->session()->get('expediente_token_pendiente');
        if (! is_array($pendiente) || ! isset($pendiente['id'], $pendiente['curp'], $pendiente['email'], $pendiente['tipo_persona'], $pendiente['expira']) || now()->timestamp >= $pendiente['expira']) {
            $request->session()->forget('expediente_token_pendiente');

            return response()->json(['message' => 'El código venció. Solicita uno nuevo.'], 422);
        }

        $resultado = DB::transaction(function () use ($pendiente, $datos) {
            $registro = DB::table('token_consultas')->where('curp', $pendiente['curp'])
                ->where('email_destino', $pendiente['email'])->where('proposito', 'EXPEDIENTE')
                ->where('utilizado', false)->latest('created_at')->lockForUpdate()->first();
            if (! $registro || now()->greaterThanOrEqualTo($registro->fecha_expiracion) || $registro->intentos >= 5) {
                return null;
            }
            if (! hash_equals($registro->token_hash, hash_hmac('sha256', $datos['token'], (string) config('app.key')))) {
                $intentos = $registro->intentos + 1;
                DB::table('token_consultas')->where('id', $registro->id)->update(['intentos' => $intentos, 'utilizado' => $intentos >= 5, 'updated_at' => now()]);

                return null;
            }
            DB::table('token_consultas')->where('id', $registro->id)->update(['utilizado' => true, 'fecha_utilizacion' => now(), 'updated_at' => now()]);

            return Expediente::query()->find($pendiente['id']);
        });

        if (! $resultado) {
            return response()->json(['message' => 'El código es inválido, venció o alcanzó el límite de intentos.'], 422);
        }

        $datosExpediente = $resultado->only(['email_contacto', 'telefono_contacto', 'nombres_solicitante', 'apellido_paterno_solicitante', 'apellido_materno_solicitante', 'razon_social', 'rfc', 'calle', 'numero_exterior', 'colonia', 'codigo_postal', 'regimen_fiscal_externo_id']);
        $request->session()->forget('expediente_token_pendiente');
        $request->session()->put('expediente_verificado', [
            'id' => $resultado->id,
            'curp' => $resultado->curp_consulta,
            'tipo_persona' => $resultado->tipo_persona,
            'expira' => now()->addMinutes(30)->timestamp,
        ]);

        return response()->json(['datos' => $datosExpediente]);
    }

    public function storeSolicitud(Request $request, Tramite $tramite)
    {
        abort_unless($this->esTramitePublicado($tramite), 404);
        $formularioVersion = $this->formularioActivo($tramite);
        abort_unless($formularioVersion, 404);
        $base = $request->validate([
            'formulario_version_id' => ['required', 'uuid'],
            'tipo_persona' => ['required', 'in:FISICA,MORAL'],
            'curp_consulta' => ['required', 'string', 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-Z&Ñ]{3,4}[0-9]{6}[A-Z0-9]{3}$/i'],
            'email_contacto' => ['required', 'email', 'max:200'],
            'calle' => ['required', 'string', 'min:2', 'max:200'],
            'numero_exterior' => ['required', 'string', 'min:1', 'max:30'],
            'colonia' => ['required', 'string', 'min:2', 'max:200'],
            'codigo_postal' => ['required', 'string', 'regex:/^[0-9]{5}$/'],
            'municipio_id' => ['required', 'integer', 'in:715'],
            'nombres_solicitante' => ['nullable', 'string', 'min:2', 'max:100'],
            'apellido_paterno_solicitante' => ['nullable', 'string', 'min:2', 'max:100'],
            'apellido_materno_solicitante' => ['nullable', 'string', 'min:2', 'max:100'],
            'telefono_contacto' => ['nullable', 'string', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'razon_social' => ['nullable', 'string', 'min:2', 'max:200'],
            'regimen_fiscal_externo_id' => ['required', 'integer', 'min:1'],
            'acepto_aviso_privacidad' => ['accepted'],
        ]);

        if ($base['tipo_persona'] === 'FISICA') {
            $base = array_merge($base, $request->validate([
                'nombres_solicitante' => ['required', 'string', 'min:2', 'max:100'],
                'apellido_paterno_solicitante' => ['required', 'string', 'min:2', 'max:100'],
                'apellido_materno_solicitante' => ['required', 'string', 'min:2', 'max:100'],
                'telefono_contacto' => ['required', 'string', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            ]));
            $base['razon_social'] = null;
        } else {
            $base = array_merge($base, $request->validate([
                'razon_social' => ['required', 'string', 'min:2', 'max:200'],
                'rfc' => ['required', 'string', 'regex:/^[A-Z&Ñ]{3,4}[0-9]{6}[A-Z0-9]{3}$/i'],
            ]));
            $base['nombres_solicitante'] = null;
            $base['apellido_paterno_solicitante'] = null;
            $base['apellido_materno_solicitante'] = null;
            $base['telefono_contacto'] = null;
        }

        if ($base['formulario_version_id'] !== $formularioVersion->id) {
            return back()
                ->withInput()
                ->withErrors(['formulario_version_id' => 'El formulario cambió mientras lo llenabas. Recarga la página para continuar con la versión vigente.']);
        }

        $curp = Str::upper(trim($base['curp_consulta']));
        $expedienteExistente = Expediente::query()->where('curp_consulta', $curp)->where('tipo_persona', $base['tipo_persona'])->first();
        if ($expedienteExistente) {
            $verificado = $request->session()->get('expediente_verificado');
            $esVerificacionVigente = is_array($verificado)
                && ($verificado['id'] ?? null) === $expedienteExistente->id
                && ($verificado['curp'] ?? null) === $curp
                && ($verificado['tipo_persona'] ?? null) === $base['tipo_persona']
                && now()->timestamp < ($verificado['expira'] ?? 0);
            if (! $esVerificacionVigente) {
                return back()->withInput()->withErrors(['curp_consulta' => 'Confirma tu identidad con el código enviado al correo registrado para continuar.']);
            }
        }

        $solicitudActiva = Solicitud::query()
            ->where('tramite_id', $tramite->id)
            ->where('curp_consulta', Str::upper($base['curp_consulta']))
            ->whereHas('estado', fn ($consulta) => $consulta->whereNotIn('clave', ['APROBADA', 'RECHAZADA']))
            ->exists();

        if ($solicitudActiva) {
            return back()
                ->withInput()
                ->with('solicitud_activa', [
                    'consulta_url' => route('portal.publico').'#consulta',
                ]);
        }

        $campos = $formularioVersion->secciones->where('activo', true)->flatMap(fn ($seccion) => $seccion->campos->where('activo', true))->keyBy('id');
        $respuestas = $request->input('respuestas', []);
        foreach ($campos as $campo) {
            if ($campo->tipo === 'DATE' && data_get($campo->configuracion, 'fecha_actual_bloqueada')) {
                $respuestas[$campo->id] = now()->toDateString();
            }
            if (! array_key_exists($campo->id, $respuestas) && $request->has($campo->clave)) {
                $respuestas[$campo->id] = $request->input($campo->clave);
            }
        }
        foreach ($campos->where('tipo', 'DATE') as $campo) {
            $fecha = $respuestas[$campo->id] ?? null;
            if (filled($fecha) && ! data_get($campo->configuracion, 'fecha_actual_bloqueada')) {
                $respuestas[$campo->id] = $this->fechaMexicoAiso((string) $fecha) ?? $fecha;
            }
        }
        $errores = [];
        foreach ($campos as $campo) {
            if ($campo->tipo === 'DEPENDIENTES') {
                $dependientes = $respuestas[$campo->id] ?? [];
                if (! is_array($dependientes) || count($dependientes) < 1 || count($dependientes) > 10) {
                    $errores['respuestas.'.$campo->id] = 'Agrega de uno a diez dependientes.';
                    continue;
                }
                foreach ($dependientes as $indice => $dependiente) {
                    $tipo = $dependiente['tipo'] ?? null;
                    $validacion = validator($dependiente, [
                        'nombres' => ['required', 'string', 'max:100'], 'apellido_paterno' => ['required', 'string', 'max:100'],
                        'apellido_materno' => ['nullable', 'string', 'max:100'], 'fecha_nacimiento' => ['required', 'date', 'before_or_equal:today'],
                        'tipo' => ['required', 'in:CONYUGE,MENOR,MAYOR'],
                        'testigo_1_nombre' => [$tipo === 'MAYOR' ? 'required' : 'nullable', 'string', 'max:200'],
                        'testigo_2_nombre' => [$tipo === 'MAYOR' ? 'required' : 'nullable', 'string', 'max:200'],
                    ]);
                    $documentos = ['acta_nacimiento', 'identificacion', 'comprobante_domicilio'];
                    if ($tipo === 'CONYUGE') $documentos[] = 'acta_matrimonio';
                    if ($tipo === 'MENOR') $documentos = array_merge($documentos, ['documentacion_padre', 'documentacion_madre', 'documentacion_testigo']);
                    if ($tipo === 'MAYOR') $documentos = array_merge($documentos, ['credencial_testigo_1', 'comprobante_testigo_1', 'credencial_testigo_2', 'comprobante_testigo_2']);
                    foreach ($documentos as $documento) {
                        $archivo = data_get($request->file('respuestas.'.$campo->id, []), $indice.'.'.$documento);
                        if (! $archivo || ! $archivo->isValid() || ! in_array($archivo->getClientOriginalExtension(), ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], true) || $archivo->getSize() > 10485760) $validacion->errors()->add('documentos', 'Documentos incompletos.');
                    }
                    if ($validacion->fails()) { $errores['respuestas.'.$campo->id] = 'Revisa los datos y documentos del dependiente '.($indice + 1).'.'; break; }
                }
                continue;
            }
            $requerido = $this->esVisible($campo, $respuestas) && $this->esRequerido($campo, $respuestas);
            $reglas = [$requerido ? 'required' : 'nullable'];
            $valor = $campo->tipo === 'FILE' ? $request->file('respuestas.'.$campo->id) : ($respuestas[$campo->id] ?? null);
            if ($campo->tipo === 'DATE' && filled($valor) && ! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string) $valor)) {
                $errores['respuestas.'.$campo->id] = 'Ingresa una fecha válida con el formato dd/mm/aaaa.';

                continue;
            }
            if ($campo->tipo === 'FILE') {
                $reglas = [$requerido ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'];
            }
            if ($campo->tipo === 'ESTADO') {
                $reglas[] = 'in:'.implode(',', array_keys(config('formulario.entidades_federativas')));
            }
            if (in_array($campo->tipo, ['DOMICILIO', 'DOMICILIO_FUERA_NEZA', 'DOMICILIO_USA'], true)) {
                $reglas[] = 'array';
            }
            if ($campo->tipo === 'EMAIL') {
                $reglas[] = 'email:rfc,dns';
            }
            if ($campo->tipo === 'NUMBER') {
                $reglas[] = 'numeric';
            }
            if ($campo->tipo === 'DATE') {
                $reglas[] = 'date_format:Y-m-d';
            }
            if ($campo->tipo === 'MAPA') {
                $reglas = [$requerido ? 'required' : 'nullable', 'array'];
                $reglasValor = [
                    'valor' => $reglas,
                    'valor.latitud' => [$requerido ? 'required' : 'nullable', 'numeric', 'between:-90,90'],
                    'valor.longitud' => [$requerido ? 'required' : 'nullable', 'numeric', 'between:-180,180'],
                ];
            }
            if ($campo->tipo === 'CURP') {
                $reglas[] = 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i';
            }
            $reglasValor = ['valor' => $reglas];
            if ($campo->tipo === 'MULTISELECT') {
                $reglasValor['valor'] = [$requerido ? 'required' : 'nullable', 'array'];
                $reglasValor['valor.*'] = ['in:'.$campo->opciones->where('activo', true)->pluck('valor')->implode(',')];
            } elseif (in_array($campo->tipo, ['SELECT', 'RADIO'], true)) {
                $reglasValor['valor'][] = 'in:'.$campo->opciones->where('activo', true)->pluck('valor')->implode(',');
            }
            $validacion = validator(['valor' => $valor], $reglasValor);
            if ($validacion->fails()) {
                $errores['respuestas.'.$campo->id] = $validacion->errors()->first('valor');
            }
            if (in_array($campo->tipo, ['DOMICILIO', 'DOMICILIO_FUERA_NEZA'], true) && is_array($valor) && filled(trim((string) ($valor['numero'] ?? '')))
                && ! preg_match('/^[0-9]{1,50}$/', trim((string) $valor['numero']))) {
                $errores['respuestas.'.$campo->id] = 'El número exterior debe contener solo dígitos.';
            }
            if ($campo->tipo === 'DOMICILIO' && is_array($valor) && ! $this->domicilioValido($valor)) {
                $errores['respuestas.'.$campo->id] = 'Selecciona una colonia y una calle válidas de la lista disponible.';
            }
            if ($campo->tipo === 'DOMICILIO_FUERA_NEZA' && is_array($valor)) {
                $valor = array_intersect_key($valor, config('formulario.campos_domicilio_fuera_neza'));
                $respuestas[$campo->id] = $valor;
                $mensajeDomicilio = $this->validarDomicilioFueraNeza($valor, $requerido);
                if ($mensajeDomicilio) {
                    $errores['respuestas.'.$campo->id] = $mensajeDomicilio;
                }
            }
            if ($campo->tipo === 'DOMICILIO_USA' && is_array($valor)) {
                $valor['pais'] = 'US';
                $respuestas[$campo->id] = $valor;
                $mensajeDomicilio = $this->validarDomicilioUsa($valor, $requerido);
                if ($mensajeDomicilio) {
                    $errores['respuestas.'.$campo->id] = $mensajeDomicilio;
                }
            }
        }
        if ($errores) {
            return back()->withErrors($errores)->withInput();
        }

        [$solicitudId, $notificacionId] = DB::transaction(function () use ($request, $tramite, $formularioVersion, $campos, $respuestas, $base) {
            $estadoId = DB::table('solicitud_estados')->where('clave', 'ENVIADA')->where('activo', true)->value('id');
            abort_unless($estadoId, 500);
            $notificacionPendienteId = DB::table('notificacion_estados')->where('clave', 'PENDIENTE')->where('activo', true)->value('id');
            abort_unless($notificacionPendienteId, 500);
            $id = (string) Str::uuid();
            do {
                $folio = 'SOL-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            } while (DB::table('solicitudes')->where('folio', $folio)->exists());
            $nombres = trim((string) ($base['nombres_solicitante'] ?? ''));
            $paterno = trim((string) ($base['apellido_paterno_solicitante'] ?? ''));
            $materno = trim((string) ($base['apellido_materno_solicitante'] ?? ''));
            $nombreSnapshot = $base['tipo_persona'] === 'FISICA'
                ? implode(' ', array_filter([$nombres, $paterno, $materno], fn ($valor) => filled($valor)))
                : trim((string) $base['razon_social']);
            $datosExpediente = [
                'curp_consulta' => Str::upper($base['curp_consulta']),
                'rfc' => filled($base['rfc'] ?? null) ? Str::upper(trim($base['rfc'])) : null,
                'tipo_persona' => $base['tipo_persona'],
                'email_contacto' => Str::lower(trim($base['email_contacto'])),
                'telefono_contacto' => filled($base['telefono_contacto'] ?? null) ? trim($base['telefono_contacto']) : null,
                'nombres_solicitante' => filled($nombres) ? $nombres : null,
                'apellido_paterno_solicitante' => filled($paterno) ? $paterno : null,
                'apellido_materno_solicitante' => filled($materno) ? $materno : null,
                'razon_social' => filled($base['razon_social'] ?? null) ? trim($base['razon_social']) : null,
                'calle' => trim($base['calle']),
                'numero_exterior' => trim($base['numero_exterior']),
                'colonia' => trim($base['colonia']),
                'codigo_postal' => trim($base['codigo_postal']),
                'municipio_id' => $base['municipio_id'],
                'regimen_fiscal_externo_id' => $base['regimen_fiscal_externo_id'],
            ];
            $expedienteId = $this->sincronizarExpediente($request, $datosExpediente);
            DB::table('solicitudes')->insert(['id' => $id, 'expediente_id' => $expedienteId, 'folio' => $folio, 'tramite_id' => $tramite->id, 'departamento_accesos_id_snapshot' => $tramite->departamento_accesos_id, 'departamento_nombre_snapshot' => $tramite->departamento_nombre_snapshot, 'formulario_version_id' => $formularioVersion->id, 'solicitud_estado_id' => $estadoId, 'curp_consulta' => $datosExpediente['curp_consulta'], 'rfc' => $datosExpediente['rfc'], 'email_contacto' => $datosExpediente['email_contacto'], 'telefono_contacto' => $datosExpediente['telefono_contacto'], 'nombre_solicitante_snapshot' => $nombreSnapshot, 'nombres_solicitante' => $datosExpediente['nombres_solicitante'], 'apellido_paterno_solicitante' => $datosExpediente['apellido_paterno_solicitante'], 'apellido_materno_solicitante' => $datosExpediente['apellido_materno_solicitante'], 'tipo_persona' => $datosExpediente['tipo_persona'], 'razon_social' => $datosExpediente['razon_social'], 'calle' => $datosExpediente['calle'], 'numero_exterior' => $datosExpediente['numero_exterior'], 'colonia' => $datosExpediente['colonia'], 'codigo_postal' => $datosExpediente['codigo_postal'], 'municipio_id' => $datosExpediente['municipio_id'], 'regimen_fiscal_externo_id' => $datosExpediente['regimen_fiscal_externo_id'], 'flujo_pago' => $tramite->flujo_pago ?? 'SIN_PAGO', 'importe_pago' => $tramite->flujo_pago === 'SIN_PAGO' ? null : $tramite->costo_pago, 'pago_vigencia_dias' => $tramite->flujo_pago === 'SIN_PAGO' ? null : $tramite->pago_vigencia_dias, 'fecha_envio' => now(), 'aviso_privacidad_aceptado_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($campos as $campo) {
                $valor = $respuestas[$campo->id] ?? null;
                if ($campo->tipo === 'DEPENDIENTES') {
                    $valor = $this->guardarDependientes($id, $valor, $request->file('respuestas.'.$campo->id, []));
                }
                if ($campo->tipo === 'FILE' && request()->hasFile('respuestas.'.$campo->id)) {
                    $archivo = request()->file('respuestas.'.$campo->id);
                    $valor = ['nombre_original' => $archivo->getClientOriginalName(), 'storage_key' => $archivo->store('solicitudes/'.$id, 'local'), 'mime_type' => $archivo->getMimeType(), 'tamano_bytes' => $archivo->getSize()];
                }
                if (filled($valor)) {
                    DB::table('solicitud_respuestas')->insert(['id' => (string) Str::uuid(), 'solicitud_id' => $id, 'campo_id' => $campo->id, 'valor' => json_encode($valor), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('solicitud_historial_estados')->insert(['id' => (string) Str::uuid(), 'solicitud_id' => $id, 'estado_nuevo_id' => $estadoId, 'comentario' => 'Solicitud enviada por la ciudadanía.', 'actor_tipo' => 'CIUDADANO', 'fecha' => now()]);
            $notificacionId = (string) Str::uuid();
            DB::table('notificacion_emails')->insert([
                'id' => $notificacionId,
                'solicitud_id' => $id,
                'notificacion_estado_id' => $notificacionPendienteId,
                'destinatario' => Str::lower(trim($base['email_contacto'])),
                'tipo' => 'SOLICITUD_ENVIADA',
                'asunto' => 'Solicitud enviada correctamente · Folio '.$folio,
                'intentos' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$id, $notificacionId];
        });
        $solicitud = Solicitud::query()->with('tramite')->findOrFail($solicitudId);
        $expediente = Expediente::query()->find($solicitud->expediente_id);
        if ($expediente) {
            RegistrarContribuyenteTesoreria::dispatch($expediente->id);
        }
        $request->session()->forget('expediente_verificado');
        $this->enviarConfirmacionSolicitud($solicitud, $notificacionId);

        return redirect()->route('portal.tramites.iniciar', $tramite)->with('solicitud_enviada', [
            'tramite_id' => $tramite->id,
            'folio' => $solicitud->folio,
        ]);
    }

    private function fechaMexicoAiso(string $fecha): ?string
    {
        try {
            $fechaConvertida = Carbon::createFromFormat('!d/m/Y', trim($fecha));

            return $fechaConvertida->format('d/m/Y') === trim($fecha)
                ? $fechaConvertida->toDateString()
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function guardarDependientes(string $solicitudId, array $dependientes, array $archivos): array
    {
        return collect($dependientes)->values()->map(function (array $dependiente, int $indice) use ($solicitudId, $archivos): array {
            $registro = collect($dependiente)->only(['nombres', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'tipo', 'testigo_1_nombre', 'testigo_2_nombre'])->all();
            $registro['documentos'] = collect($archivos[$indice] ?? [])->filter()->map(fn ($archivo) => ['nombre_original' => $archivo->getClientOriginalName(), 'storage_key' => $archivo->store('solicitudes/'.$solicitudId.'/dependientes/'.($indice + 1), 'local'), 'mime_type' => $archivo->getMimeType(), 'tamano_bytes' => $archivo->getSize(), 'hash_archivo' => hash_file('sha256', $archivo->getRealPath())])->all();
            return $registro;
        })->all();
    }

    public function solicitarToken(Request $request)
    {
        $datos = $request->validate([
            'curp' => ['required', 'string', 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i'],
            'email_contacto' => ['required', 'email', 'max:200'],
        ]);
        $curp = Str::upper(trim($datos['curp']));
        $email = Str::lower(trim($datos['email_contacto']));
        $solicitud = Solicitud::query()->where('curp_consulta', $curp)->where('email_contacto', $email)->latest('created_at')->first();
        $aviso = 'Si los datos corresponden a una solicitud, recibirás un código en ese correo. Revisa también la carpeta de spam.';
        $request->session()->put('consulta_pendiente', [
            'curp' => $curp, 'email' => $email,
            'expira' => now()->addMinutes(15)->timestamp,
        ]);
        if (! $solicitud) {
            return redirect(route('portal.publico').'#consulta')->with('consulta_aviso', $aviso);
        }

        $token = (string) random_int(100000, 999999);
        $tokenId = (string) Str::uuid();
        $notificacionId = (string) Str::uuid();
        DB::transaction(function () use ($curp, $email, $token, $tokenId, $notificacionId, $solicitud): void {
            DB::table('token_consultas')->where('curp', $curp)->where('email_destino', $email)
                ->where('utilizado', false)->update(['utilizado' => true, 'updated_at' => now()]);
            DB::table('token_consultas')->insert([
                'id' => $tokenId, 'curp' => $curp, 'email_destino' => $email,
                'token_hash' => hash_hmac('sha256', $token, (string) config('app.key')),
                'fecha_expiracion' => now()->addMinutes(15), 'intentos' => 0, 'utilizado' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('notificacion_emails')->insert([
                'id' => $notificacionId, 'solicitud_id' => $solicitud->id,
                'notificacion_estado_id' => DB::table('notificacion_estados')->where('clave', 'PENDIENTE')->value('id'),
                'destinatario' => $email, 'tipo' => 'TOKEN_CONSULTA',
                'asunto' => 'Código temporal para consultar tus trámites', 'intentos' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        try {
            Mail::to($email)->send(new TokenConsultaMail($token));
            DB::table('notificacion_emails')->where('id', $notificacionId)->update([
                'notificacion_estado_id' => DB::table('notificacion_estados')->where('clave', 'ENVIADO')->value('id'),
                'intentos' => 1, 'fecha_envio' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            DB::table('token_consultas')->where('id', $tokenId)->update(['utilizado' => true, 'updated_at' => now()]);
            DB::table('notificacion_emails')->where('id', $notificacionId)->update([
                'notificacion_estado_id' => DB::table('notificacion_estados')->where('clave', 'ERROR')->value('id'),
                'intentos' => 1, 'error' => Str::limit($exception->getMessage(), 65535, ''), 'updated_at' => now(),
            ]);
            Log::error('No se pudo enviar el token de consulta.', ['token_consulta_id' => $tokenId, 'exception' => $exception]);

            return redirect(route('portal.publico').'#consulta')->with('consulta_aviso', $aviso);
        }

        return redirect(route('portal.publico').'#consulta')->with('consulta_aviso', $aviso);
    }

    public function verificarToken(Request $request)
    {
        $datos = $request->validate([
            'token' => ['required', 'digits:6'],
            'curp' => ['nullable', 'string', 'regex:/^[A-Z]{4}[0-9]{6}[A-Z]{6}[A-Z0-9][0-9]$/i', 'required_with:email_contacto'],
            'email_contacto' => ['nullable', 'email', 'max:200', 'required_with:curp'],
        ]);

        $pendiente = $request->session()->get('consulta_pendiente');
        $identidadProporcionada = filled($datos['curp'] ?? null) && filled($datos['email_contacto'] ?? null);

        if ($identidadProporcionada) {
            $pendiente = [
                'curp' => Str::upper(trim($datos['curp'])),
                'email' => Str::lower(trim($datos['email_contacto'])),
                'expira' => now()->addMinutes(30)->timestamp,
            ];
        }

        if (! is_array($pendiente) || ! isset($pendiente['curp'], $pendiente['email'], $pendiente['expira']) || now()->timestamp >= $pendiente['expira']) {
            if (! $identidadProporcionada && is_array($pendiente) && isset($pendiente['curp'], $pendiente['email'])) {
                DB::table('token_consultas')
                    ->where('curp', $pendiente['curp'])
                    ->where('email_destino', $pendiente['email'])
                    ->where('utilizado', false)
                    ->update(['utilizado' => true, 'updated_at' => now()]);
            }

            $request->session()->forget('consulta_pendiente');

            if (! $identidadProporcionada) {
                return redirect(route('portal.publico').'#consulta')
                    ->with('consulta_aviso', 'El código venció. Ingresa tus datos y solicita uno nuevo, o usa otro código vigente en este dispositivo.');
            }
        }

        $valido = DB::transaction(function () use ($pendiente, $datos) {
            $registro = DB::table('token_consultas')->where('curp', $pendiente['curp'])
                ->where('email_destino', $pendiente['email'])->where('utilizado', false)
                ->latest('created_at')->lockForUpdate()->first();
            if (! $registro || now()->greaterThanOrEqualTo($registro->fecha_expiracion) || $registro->intentos >= 5) {
                return false;
            }
            if (! hash_equals($registro->token_hash, hash_hmac('sha256', $datos['token'], (string) config('app.key')))) {
                $intentos = $registro->intentos + 1;
                DB::table('token_consultas')->where('id', $registro->id)->update(['intentos' => $intentos, 'utilizado' => $intentos >= 5, 'updated_at' => now()]);

                return false;
            }
            DB::table('token_consultas')->where('id', $registro->id)->update(['utilizado' => true, 'fecha_utilizacion' => now(), 'updated_at' => now()]);

            return true;
        });

        if (! $valido) {
            return redirect(route('portal.publico').'#consulta')
                ->withInput()
                ->withErrors(['token' => 'El código es inválido, venció o alcanzó el límite de intentos.']);
        }

        $request->session()->regenerate();
        $request->session()->forget('consulta_pendiente');
        $request->session()->put('consulta_ciudadana', [
            'curp' => $pendiente['curp'], 'email' => $pendiente['email'], 'expira' => now()->addMinutes(30)->timestamp,
        ]);

        return redirect()->route('consulta.solicitudes');
    }

    public function solicitudesConsulta(Request $request): View
    {
        $acceso = $this->accesoCiudadano($request);
        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'estado' => ['nullable', 'string', 'max:50']]);
        $filtros['q'] = trim($filtros['q'] ?? '');
        $consulta = Solicitud::query()->where('curp_consulta', $acceso['curp'])->where('email_contacto', $acceso['email']);
        $nombre = (clone $consulta)->whereNotNull('nombre_solicitante_snapshot')->latest('fecha_envio')->value('nombre_solicitante_snapshot') ?: 'Persona solicitante';
        $total = (clone $consulta)->count();
        $estados = EstadoSolicitud::withTrashed()->whereIn('id', (clone $consulta)->select('solicitud_estado_id'))
            ->orderBy('orden')->get(['id', 'clave', 'nombre']);
        validator($filtros, ['estado' => ['nullable', Rule::in($estados->pluck('clave')->all())]])->validate();
        if ($filtros['q'] !== '') {
            $consulta->where(function ($query) use ($filtros) {
                $query->where('folio', 'like', '%'.$filtros['q'].'%')
                    ->orWhereHas('tramite', fn ($tramite) => $tramite->withTrashed()->where('nombre', 'like', '%'.$filtros['q'].'%'));
            });
        }
        if (filled($filtros['estado'] ?? null)) {
            $consulta->where('solicitud_estado_id', $estados->firstWhere('clave', $filtros['estado'])->id);
        }
        $solicitudes = $consulta->with([
            'tramite' => fn ($tramite) => $tramite->withTrashed()->select('id', 'nombre'),
            'estado' => fn ($estado) => $estado->withTrashed()->select('id', 'clave', 'nombre'),
        ])
            ->latest('fecha_envio')->paginate(10)->withQueryString();

        return view('publico.consulta-solicitudes', compact('solicitudes', 'nombre', 'acceso', 'filtros', 'estados', 'total'));
    }

    public function detalleSolicitudConsulta(Request $request, Solicitud $solicitud): View
    {
        $acceso = $this->accesoCiudadano($request);
        abort_unless($solicitud->curp_consulta === $acceso['curp'] && Str::lower($solicitud->email_contacto) === $acceso['email'], 404);
        $solicitud->load([
            'tramite' => fn ($tramite) => $tramite->withTrashed()->select('id', 'nombre'),
            'estado' => fn ($estado) => $estado->withTrashed()->select('id', 'clave', 'nombre'),
            'documentoEmitido',
        ]);
        $pago = null;
        if (Schema::hasTable('solicitud_pagos')) {
            $solicitud->load('pago');
            $pago = $solicitud->pago;
            if ($pago && Schema::hasTable('solicitud_pago_fichas')) {
                $pago->load('fichaVigente');
            } elseif ($pago) {
                $pago->setRelation('fichaVigente', null);
            }
        }
        $historial = DB::table('solicitud_historial_estados as historial')
            ->join('solicitud_estados as estado', 'estado.id', '=', 'historial.estado_nuevo_id')
            ->where('historial.solicitud_id', $solicitud->id)
            ->orderBy('historial.fecha')->get(['estado.nombre as estado', 'historial.fecha']);
        $observaciones = DB::table('solicitud_observaciones')->where('solicitud_id', $solicitud->id)
            ->where('visible_ciudadano', true)->orderBy('created_at')
            ->get(['id', 'respuesta_a_id', 'texto', 'actor_tipo', 'actor_nombre_snapshot', 'created_at']);
        $comentarioPendiente = DB::table('solicitud_observaciones as observacion')
            ->where('observacion.solicitud_id', $solicitud->id)
            ->where('observacion.visible_ciudadano', true)
            ->where('observacion.actor_tipo', 'SERVIDOR_PUBLICO')
            ->whereNotExists(function ($consulta): void {
                $consulta->selectRaw('1')
                    ->from('solicitud_observaciones as respuesta')
                    ->whereColumn('respuesta.respuesta_a_id', 'observacion.id');
            })
            ->orderByDesc('observacion.created_at')
            ->first(['observacion.id']);
        $puedeResponderComentario = $comentarioPendiente !== null;
        $instruccionesAprobacion = Schema::hasTable('solicitud_aprobaciones')
            ? DB::table('solicitud_aprobaciones')->where('solicitud_id', $solicitud->id)->value('instrucciones')
            : null;

        return view('publico.solicitudes.detalle', compact('solicitud', 'historial', 'observaciones', 'pago', 'puedeResponderComentario', 'instruccionesAprobacion'));
    }

    public function responderComentario(Request $request, Solicitud $solicitud): RedirectResponse
    {
        $acceso = $this->accesoCiudadano($request);
        abort_unless($solicitud->curp_consulta === $acceso['curp'] && Str::lower($solicitud->email_contacto) === $acceso['email'], 404);
        $datos = $request->validate(['comentario' => ['required', 'string', 'max:5000']]);
        $texto = trim($datos['comentario']);

        if ($texto === '') {
            return back()->withErrors(['comentario' => 'Escribe un mensaje antes de enviarlo.'])->withInput();
        }

        DB::transaction(function () use ($request, $solicitud, $texto): void {
            $comentarioServidor = DB::table('solicitud_observaciones as observacion')
                ->where('observacion.solicitud_id', $solicitud->id)
                ->where('observacion.visible_ciudadano', true)
                ->where('observacion.actor_tipo', 'SERVIDOR_PUBLICO')
                ->whereNotExists(function ($consulta): void {
                    $consulta->selectRaw('1')
                        ->from('solicitud_observaciones as respuesta')
                        ->whereColumn('respuesta.respuesta_a_id', 'observacion.id');
                })
                ->orderByDesc('observacion.created_at')
                ->lockForUpdate()
                ->first(['observacion.id']);

            abort_unless($comentarioServidor, 422, 'No hay un comentario del área responsable pendiente de respuesta.');

            DB::table('solicitud_observaciones')->insert([
                'id' => (string) Str::uuid(),
                'solicitud_id' => $solicitud->id,
                'respuesta_a_id' => $comentarioServidor->id,
                'texto' => $texto,
                'tipo' => 'RESPUESTA_CIUDADANO',
                'visible_ciudadano' => true,
                'actor_tipo' => 'CIUDADANO',
                'actor_nombre_snapshot' => $solicitud->nombre_solicitante_snapshot ?: 'Ciudadanía',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Schema::hasTable('auditorias')) {
                DB::table('auditorias')->insert([
                    'id' => (string) Str::uuid(),
                    'actor_accesos_id' => null,
                    'actor_nombre_snapshot' => $solicitud->nombre_solicitante_snapshot ?: 'Ciudadanía',
                    'accion' => 'COMENTARIO_CIUDADANO_ENVIADO',
                    'entidad' => 'SOLICITUD_OBSERVACION',
                    'entidad_id' => $comentarioServidor->id,
                    'datos_anteriores' => null,
                    'datos_nuevos' => json_encode(['solicitud_id' => $solicitud->id, 'respuesta_a_id' => $comentarioServidor->id]),
                    'ip' => $request->ip(),
                    'created_at' => now(),
                ]);
            }
        });

        return redirect()->route('consulta.solicitudes.detalle', $solicitud)->with('success', 'Tu respuesta fue enviada al área responsable.');
    }

    public function cerrarConsulta(Request $request)
    {
        $request->session()->forget(['consulta_ciudadana', 'consulta_pendiente']);
        $request->session()->regenerateToken();

        return redirect(route('portal.publico').'#consulta')->with('consulta_aviso', 'La consulta se cerró correctamente.');
    }

    public function cancelarConsultaPendiente(Request $request)
    {
        $request->session()->forget('consulta_pendiente');

        return redirect(route('portal.publico').'#consulta');
    }

    public function descargarDocumentoEmitido(Request $request, SolicitudDocumentoEmitido $documento)
    {
        $acceso = $this->accesoCiudadano($request);
        abort_unless($acceso['curp'] === $documento->solicitud->curp_consulta && $acceso['email'] === Str::lower($documento->solicitud->email_contacto), 404);
        abort_unless($documento->solicitud->estado?->clave === 'APROBADA', 404);
        abort_unless(Storage::disk('local')->exists($documento->storage_key), 404);
        abort_if($documento->fecha_expiracion !== null && now()->greaterThan($documento->fecha_expiracion), 410, 'El documento ya no está disponible por vencimiento de la descarga.');

        return Storage::disk('local')->download($documento->storage_key, $documento->nombre_original);
    }

    public function descargarReferenciaPago(Request $request, SolicitudPago $pago)
    {
        $acceso = $this->accesoCiudadano($request);
        $pago->load(['solicitud.estado']);
        if (Schema::hasTable('solicitud_pago_fichas')) {
            $pago->load('fichaVigente');
        }

        abort_unless($acceso['curp'] === $pago->solicitud->curp_consulta && $acceso['email'] === Str::lower($pago->solicitud->email_contacto), 404);
        abort_unless($pago->solicitud->estado?->clave === 'EN_ESPERA_DE_PAGO', 404);
        if ($pago->vencido()) {
            return redirect()->route('consulta.solicitudes.detalle', $pago->solicitud)
                ->withErrors(['pago' => 'La referencia de pago venció. Solicita al área responsable una nueva referencia para continuar.']);
        }
        $ficha = $pago->relationLoaded('fichaVigente') ? $pago->getRelation('fichaVigente') : null;
        $storageKey = $ficha?->storage_key ?? $pago->pdf_storage_key;
        $nombreOriginal = $ficha?->nombre_original ?? $pago->pdf_nombre_original;
        abort_unless($storageKey && $nombreOriginal && Storage::disk('local')->exists($storageKey), 404);

        return Storage::disk('local')->download($storageKey, $nombreOriginal);
    }

    public function subirComprobantePago(Request $request, SolicitudPago $pago): RedirectResponse
    {
        $acceso = $this->accesoCiudadano($request);
        $pago->load(['solicitud.estado']);

        abort_unless($acceso['curp'] === $pago->solicitud->curp_consulta && $acceso['email'] === Str::lower($pago->solicitud->email_contacto), 404);
        abort_unless($pago->solicitud->estado?->clave === 'EN_ESPERA_DE_PAGO', 422, 'La solicitud no está en espera de pago.');
        abort_if($pago->vencido(), 422, 'La referencia de pago ya venció.');
        abort_if($pago->fecha_pago_validado !== null, 422, 'El pago ya fue validado.');

        $request->validate([
            'comprobante' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'comprobante.required' => 'Selecciona tu comprobante de pago.',
            'comprobante.file' => 'El comprobante no se pudo cargar. Intenta nuevamente.',
            'comprobante.mimes' => 'El comprobante debe ser un archivo PDF, JPG o PNG.',
            'comprobante.max' => 'El comprobante no debe superar los 10 MB.',
        ]);

        $archivo = $request->file('comprobante');
        $ruta = $archivo->store('solicitudes/'.$pago->solicitud_id.'/pagos/comprobantes', 'local');
        $anterior = $pago->comprobante_storage_key;

        $pago->update([
            'comprobante_nombre_original' => $archivo->getClientOriginalName(),
            'comprobante_storage_key' => $ruta,
            'comprobante_mime_type' => $archivo->getMimeType(),
            'comprobante_tamano_bytes' => $archivo->getSize(),
            'comprobante_hash_archivo' => hash_file('sha256', $archivo->getRealPath()),
            'fecha_comprobante' => now(),
        ]);

        if ($anterior && $anterior !== $ruta && Storage::disk('local')->exists($anterior)) {
            Storage::disk('local')->delete($anterior);
        }

        return back()->with('success', 'Tu comprobante de pago se cargó correctamente. El área responsable lo validará.');
    }

    private function accesoCiudadano(Request $request): array
    {
        $acceso = $request->session()->get('consulta_ciudadana');
        if (! is_array($acceso) || ! isset($acceso['curp'], $acceso['email'], $acceso['expira']) || now()->timestamp >= $acceso['expira']) {
            $request->session()->forget('consulta_ciudadana');
            throw new HttpResponseException(redirect(route('portal.publico').'#consulta')->with('consulta_aviso', 'Tu acceso temporal terminó. Inicia una nueva consulta.'));
        }

        return $acceso;
    }

    private function nombreExpedienteEnmascarado(Expediente $expediente): string
    {
        $partes = $expediente->tipo_persona === 'MORAL'
            ? [$expediente->razon_social]
            : [$expediente->nombres_solicitante, $expediente->apellido_paterno_solicitante, $expediente->apellido_materno_solicitante];

        $enmascaradas = collect($partes)
            ->filter(fn ($parte) => filled($parte))
            ->map(function (string $parte): string {
                return collect(preg_split('/\s+/u', trim($parte)))
                    ->filter()
                    ->map(fn (string $palabra) => mb_substr($palabra, 0, 1).'*****')
                    ->implode(' ');
            })
            ->implode(' ');

        return $enmascaradas !== '' ? $enmascaradas : 'Persona registrada';
    }

    private function sincronizarExpediente(Request $request, array $datos): string
    {
        $campos = [
            'email_contacto',
            'rfc',
            'telefono_contacto',
            'nombres_solicitante',
            'apellido_paterno_solicitante',
            'apellido_materno_solicitante',
            'razon_social',
            'calle',
            'numero_exterior',
            'colonia',
            'codigo_postal',
            'municipio_id',
            'regimen_fiscal_externo_id',
        ];
        $expediente = Expediente::query()
            ->where('curp_consulta', $datos['curp_consulta'])
            ->where('tipo_persona', $datos['tipo_persona'])
            ->lockForUpdate()
            ->first();

        if (! $expediente) {
            $expediente = Expediente::query()->create(['id' => (string) Str::uuid()] + $datos);
            Auditoria::registrar($request, 'EXPEDIENTE_CREADO', 'EXPEDIENTE', $expediente->id, null, $expediente->only(array_merge(['curp_consulta', 'tipo_persona'], $campos)));

            return $expediente->id;
        }

        $anteriores = $expediente->only($campos);
        $nuevos = array_intersect_key($datos, array_flip($campos));
        $cambiosAnteriores = [];
        $cambiosNuevos = [];
        foreach ($nuevos as $campo => $valor) {
            if ($anteriores[$campo] != $valor) {
                $cambiosAnteriores[$campo] = $anteriores[$campo];
                $cambiosNuevos[$campo] = $valor;
            }
        }

        if ($cambiosNuevos) {
            $expediente->update($cambiosNuevos);
            Auditoria::registrar($request, 'EXPEDIENTE_ACTUALIZADO', 'EXPEDIENTE', $expediente->id, $cambiosAnteriores, $cambiosNuevos);
        }

        return $expediente->id;
    }

    private function datosExpedienteDesdeTesoreria(array $datos, array $consulta, string $idExterno): array
    {
        return [
            'curp_consulta' => Str::upper(trim($consulta['curp'])),
            'tipo_persona' => $consulta['tipo_persona'],
            'id_externo' => $idExterno,
            'rfc' => $datos['rfc'] ?? null,
            'email_contacto' => $datos['correo'] ?? $datos['email'] ?? '',
            'telefono_contacto' => $datos['telefono'] ?? $datos['celular'] ?? null,
            'nombres_solicitante' => $datos['nombre'] ?? null,
            'apellido_paterno_solicitante' => $datos['apellidoPaterno'] ?? $datos['apellido_paterno'] ?? $datos['ape_pat'] ?? null,
            'apellido_materno_solicitante' => $datos['apellidoMaterno'] ?? $datos['apellido_materno'] ?? $datos['ape_mat'] ?? null,
            'razon_social' => $datos['razonSocial'] ?? $datos['razon_social'] ?? $datos['razon'] ?? null,
            'calle' => $datos['calle'] ?? '',
            'numero_exterior' => $datos['numeroExterior'] ?? $datos['numero_exterior'] ?? $datos['num_e'] ?? '',
            'colonia' => $datos['colonia'] ?? '',
            'codigo_postal' => $datos['codigoPostal'] ?? $datos['codigo_postal'] ?? $datos['cp'] ?? '',
            'municipio_id' => 715,
            'regimen_fiscal_externo_id' => $datos['regimenFiscalId'] ?? $datos['regimen_fiscal_id'] ?? $datos['tax_regime_id'] ?? null,
        ];
    }

    private function modalidadEtiqueta(Tramite $tramite): string
    {
        return match (collect($tramite->modalidades ?? [])->unique()->values()->count()) {
            0 => '',
            1 => collect($tramite->modalidades ?? [])->first() === 'EN_LINEA' ? 'En línea' : 'Presencial',
            default => 'Mixto',
        };
    }

    private function claveDependencia(Tramite $tramite): string
    {
        $clave = trim((string) $tramite->departamento_accesos_id);

        return $clave !== '' ? $clave : 'sin-dependencia';
    }

    private function etiquetaDependencia(?string $nombre): string
    {
        $nombre = trim((string) $nombre);

        if ($nombre === '') {
            return 'Sin dependencia asignada';
        }

        $conectores = ['de', 'del', 'la', 'las', 'los', 'y', 'e', 'el'];
        $palabras = preg_split('/\s+/u', mb_strtolower($nombre, 'UTF-8')) ?: [];

        foreach ($palabras as $indice => $palabra) {
            if ($indice > 0 && in_array($palabra, $conectores, true)) {
                continue;
            }

            $palabras[$indice] = mb_strtoupper(mb_substr($palabra, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($palabra, 1, null, 'UTF-8');
        }

        return implode(' ', $palabras);
    }

    private function validarDomicilioFueraNeza(array $domicilio, bool $requerido): ?string
    {
        $reglas = ['valor' => [$requerido ? 'required' : 'nullable', 'array']];
        $mensajes = [
            'valor.required' => 'Captura el domicilio completo.',
            'valor.array' => 'El domicilio debe enviarse como un arreglo de datos.',
        ];

        foreach (config('formulario.campos_domicilio_fuera_neza') as $clave => $subcampo) {
            $reglas['valor.'.$clave] = [$requerido ? 'required' : 'nullable', 'string', 'max:'.$subcampo['maxlength']];
            $mensajes['valor.'.$clave.'.required'] = 'Ingresa '.mb_strtolower($subcampo['etiqueta'], 'UTF-8').'.';
            $mensajes['valor.'.$clave.'.max'] = 'El campo '.$subcampo['etiqueta'].' no debe exceder '.$subcampo['maxlength'].' caracteres.';
        }
        $reglas['valor.codigo_postal'] = [$requerido ? 'required' : 'nullable', 'string', 'regex:/^[0-9]{5}$/'];
        $mensajes['valor.codigo_postal.regex'] = 'El código postal debe tener exactamente cinco dígitos.';

        $validacion = validator(['valor' => $domicilio], $reglas, $mensajes);

        return $validacion->fails() ? $validacion->errors()->first() : null;
    }

    private function validarDomicilioUsa(array $domicilio, bool $requerido): ?string
    {
        $reglas = ['valor' => [$requerido ? 'required' : 'nullable', 'array']];
        $mensajes = [
            'valor.required' => 'Captura el domicilio completo.',
            'valor.array' => 'El domicilio debe enviarse como un arreglo de datos.',
        ];

        foreach (config('formulario.campos_domicilio_usa') as $clave => $subcampo) {
            $requeridoSubcampo = $requerido && ($subcampo['requerido'] ?? true);
            $regla = [$requeridoSubcampo ? 'required' : 'nullable', 'string'];
            $mensajes['valor.'.$clave.'.required'] = 'Ingresa '.mb_strtolower($subcampo['etiqueta'], 'UTF-8').'.';

            if ($clave === 'estado') {
                $regla[] = Rule::in(array_keys(config('formulario.estados_usa')));
                $mensajes['valor.estado.in'] = 'Selecciona un estado válido de Estados Unidos.';
            } elseif ($clave === 'codigo_postal') {
                $regla[] = 'regex:/^[0-9]{5}(-[0-9]{4})?$/';
                $mensajes['valor.codigo_postal.regex'] = 'El código postal debe tener cinco dígitos o el formato ZIP+4.';
            } else {
                $regla[] = 'max:'.$subcampo['maxlength'];
                $mensajes['valor.'.$clave.'.max'] = 'El campo '.$subcampo['etiqueta'].' no debe exceder '.$subcampo['maxlength'].' caracteres.';
            }

            $reglas['valor.'.$clave] = $regla;
        }
        $reglas['valor.pais'] = ['required', 'in:US'];
        $mensajes['valor.pais.required'] = 'El país es obligatorio.';
        $mensajes['valor.pais.in'] = 'El país debe ser Estados Unidos.';

        $validacion = validator(['valor' => $domicilio], $reglas, $mensajes);

        return $validacion->fails() ? $validacion->errors()->first() : null;
    }

    private function domicilioValido(array $domicilio): bool
    {
        $coloniaIngresada = mb_strtoupper(trim((string) ($domicilio['colonia'] ?? '')), 'UTF-8');
        $calleIngresada = mb_strtoupper(trim((string) ($domicilio['calle'] ?? '')), 'UTF-8');
        $codigoPostal = trim((string) ($domicilio['codigo_postal'] ?? ''));
        if ($coloniaIngresada === '' || $calleIngresada === '' || ! preg_match('/^\d{5}$/', $codigoPostal)) {
            return false;
        }

        $rutaCapa = public_path('data/capa.json');
        $capa = cache()->rememberForever('domicilios.capa.'.(is_file($rutaCapa) ? md5_file($rutaCapa) : 'ausente'), function () use ($rutaCapa): array {
            $contenido = @file_get_contents($rutaCapa);
            $datos = $contenido ? json_decode($contenido, true) : null;

            return is_array($datos['porColonia'] ?? null) ? $datos['porColonia'] : [];
        });
        $nombreColonia = collect(array_keys($capa))->first(fn (string $nombre) => mb_strtoupper(trim($nombre), 'UTF-8') === $coloniaIngresada);
        if (! $nombreColonia) {
            return false;
        }

        $datosColonia = $capa[$nombreColonia];
        $calleValida = collect($datosColonia['calles'] ?? [])->contains(fn (string $calle) => mb_strtoupper(trim($calle), 'UTF-8') === $calleIngresada);

        return $calleValida && in_array($codigoPostal, $datosColonia['codigosPostales'] ?? [], true);
    }

    private function formularioActivo(Tramite $tramite)
    {
        $consulta = $tramite->formulariosVersiones()
            ->wherePivot('activo', true)
            ->whereHas('formulario');

        if (Schema::hasTable('formulario_estados') && DB::table('formulario_estados')->where('clave', 'PUBLICADO')->exists()) {
            $consulta->whereHas('estado', fn ($estado) => $estado->where('clave', 'PUBLICADO'));
        }

        return $consulta
            ->with(['formulario', 'secciones.campos.opciones', 'secciones.campos.gruposCampos.condicionesDestino.campoOrigen.opciones', 'secciones.campos.condicionesDestino.campoOrigen.opciones'])
            ->orderByDesc('numero_version')
            ->first();
    }

    private function tramitesPublicados()
    {
        if (! Schema::hasTable('tramite_estados')) {
            return collect();
        }

        $consulta = Tramite::query()
            ->where('activo', true)
            ->orderBy('nombre');

        if (DB::table('tramite_estados')->where('clave', 'PUBLICADO')->exists()) {
            $consulta->whereHas('estado', fn ($estado) => $estado->where('clave', 'PUBLICADO'));
        }

        return $consulta->get();
    }

    private function esTramitePublicado(Tramite $tramite): bool
    {
        if (! $tramite->activo) {
            return false;
        }

        if (! Schema::hasTable('tramite_estados') || ! DB::table('tramite_estados')->where('clave', 'PUBLICADO')->exists()) {
            return true;
        }

        $tramite->loadMissing('estado');

        return $tramite->estado?->clave === 'PUBLICADO';
    }

    private function esRequerido($campo, array $respuestas): bool
    {
        $requerido = $campo->requerido;
        foreach ($this->condiciones($campo) as $condicion) {
            $valor = $respuestas[$condicion->campo_origen_id] ?? null;
            $coincide = $this->coincideCondicion($condicion, $valor);
            if ($coincide && $condicion->accion === 'REQUIRE') {
                $requerido = true;
            }
            if ($coincide && $condicion->accion === 'OPTIONAL') {
                $requerido = false;
            }
        }

        return $requerido;
    }

    private function esVisible($campo, array $respuestas): bool
    {
        $mostrar = [];
        $ocultar = [];
        foreach ($this->condiciones($campo) as $condicion) {
            $coincide = $this->coincideCondicion($condicion, $respuestas[$condicion->campo_origen_id] ?? null);
            if ($condicion->accion === 'SHOW') {
                $mostrar[] = $coincide;
            }
            if ($condicion->accion === 'HIDE') {
                $ocultar[] = $coincide;
            }
        }

        return ($mostrar === [] || ! in_array(false, $mostrar, true)) && ! in_array(true, $ocultar, true);
    }

    private function coincideCondicion($condicion, mixed $valor): bool
    {
        $comparacion = data_get($condicion->valor_comparacion, 'valor');
        $valorVisible = $condicion->campoOrigen?->opciones->firstWhere('valor', $valor)?->etiqueta ?? $valor;

        return match ($condicion->operador) {
            'EQUALS' => (string) $valorVisible === (string) $comparacion,
            'NOT_EQUALS' => (string) $valorVisible !== (string) $comparacion,
            'CONTAINS' => str_contains((string) $valorVisible, (string) $comparacion),
            'GREATER_THAN' => (float) $valorVisible > (float) $comparacion,
            'LESS_THAN' => (float) $valorVisible < (float) $comparacion,
            'IS_EMPTY' => blank($valorVisible), 'IS_NOT_EMPTY' => filled($valorVisible), default => false,
        };
    }

    private function condiciones($campo): array
    {
        return array_merge(
            $campo->condicionesDestino->all(),
            $campo->gruposCampos->flatMap(fn ($grupo) => $grupo->condicionesDestino)->all(),
        );
    }

    private function enviarConfirmacionSolicitud(Solicitud $solicitud, string $notificacionId): void
    {
        try {
            Mail::to($solicitud->email_contacto)->send(new SolicitudEnviadaMail($solicitud));

            DB::table('notificacion_emails')
                ->where('id', $notificacionId)
                ->update([
                    'notificacion_estado_id' => DB::table('notificacion_estados')->where('clave', 'ENVIADO')->value('id'),
                    'intentos' => 1,
                    'fecha_envio' => now(),
                    'updated_at' => now(),
                ]);
        } catch (\Throwable $exception) {
            DB::table('notificacion_emails')
                ->where('id', $notificacionId)
                ->update([
                    'notificacion_estado_id' => DB::table('notificacion_estados')->where('clave', 'ERROR')->value('id'),
                    'intentos' => 1,
                    'error' => Str::limit($exception->getMessage(), 65535, ''),
                    'updated_at' => now(),
                ]);

            Log::error('No se pudo enviar la confirmación de solicitud.', [
                'solicitud_id' => $solicitud->id,
                'notificacion_id' => $notificacionId,
                'exception' => $exception,
            ]);
        }
    }
}
