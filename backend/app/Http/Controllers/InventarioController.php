<?php

namespace App\Http\Controllers;

use App\Enums\EstadoActivo;
use App\Models\InventarioGeneral;
use App\Models\Equipo;
use App\Models\SopladoRegistro;
use App\Models\GarantiaPortatil;
use App\Services\MaquinaEstadosService;
use App\Services\TrazabilidadService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class InventarioController extends Controller
{
    protected TrazabilidadService $trazabilidadService;

    public function __construct(TrazabilidadService $trazabilidadService)
    {
        $this->trazabilidadService = $trazabilidadService;
    }

    public function index(Request $request)
    {
        if (!in_array(Auth::user()->rol, ['admin', 'analista'])) {
            return redirect()->route('login')->with('error', 'Acceso denegado.');
        }

        $busqueda = trim((string) $request->query('buscar'));
        $filtro   = trim((string) $request->query('filtro'));
        $estado   = trim((string) $request->query('estado'));
        $traslado = trim((string) $request->query('traslado'));
        $limite   = (int) ($request->query('limite') ?? 250);
        
        if ($limite <= 0 || $limite > 1000) {
            $limite = 250;
        }

        $subUltimoPorEquipo = function ($q) {
            $q->select(DB::raw('MAX(id)'))
              ->from('inventario_general')
              ->groupBy(DB::raw("COALESCE(NULLIF(TRIM(serial), ''), NULLIF(TRIM(placa_id), ''), id)"));
        };

        $query = InventarioGeneral::query()->whereIn('id', $subUltimoPorEquipo);

        if ($busqueda) {
            $query->where(function($q) use ($busqueda) {
                $q->where('identificador_1', 'like', "%{$busqueda}%")
                  ->orWhere('identificador_2', 'like', "%{$busqueda}%")
                  ->orWhere('placa_id', 'like', "%{$busqueda}%")
                  ->orWhere('serial', 'like', "%{$busqueda}%")
                  ->orWhere('ref_principal', 'like', "%{$busqueda}%")
                  ->orWhere('marca', 'like', "%{$busqueda}%")
                  ->orWhere('modelo', 'like', "%{$busqueda}%")
                  ->orWhere('descripcion', 'like', "%{$busqueda}%");
            });
        }

        if ($filtro === 'agregados') {
            $query->where('intervenido', 1);
        } elseif ($filtro === 'pendientes') {
            $query->where('intervenido', 0);
        }

        $estadoLabel = null;
        if ($estado !== '') {
            $estadoNorm = strtolower($estado);
            if ($estadoNorm === 'pendientes_baja') {
                $estadoLabel = 'Pendientes / Baja';
                $valsPendBaja = EstadoActivo::valoresDbPorCategoria('pendientes_baja');
                $query->where(function ($q) use ($valsPendBaja) {
                    $q->where(function ($p) {
                        $p->where('intervenido', 0)->orWhereNull('intervenido');
                    })->orWhereIn(DB::raw('UPPER(TRIM(estado))'), $valsPendBaja);
                });
            } else {
                $estadoCanonico = EstadoActivo::tryFrom($estado) ?? EstadoActivo::normalizar($estado);
                $estadoLabel = $estadoCanonico->label();

                if ($estadoCanonico === EstadoActivo::PENDIENTE_GESTION) {
                    $valsGestion = EstadoActivo::valoresDbPorCategoria('pendientes_gestion');
                    $query->where(function ($q) use ($valsGestion) {
                        $q->whereIn(DB::raw('UPPER(TRIM(estado))'), $valsGestion)
                          ->orWhereNull('estado')
                          ->orWhereRaw("TRIM(estado) = ''");
                    });
                } elseif ($estadoCanonico === EstadoActivo::PENDIENTE_SOPLADO) {
                    $query->whereIn(DB::raw('UPPER(TRIM(estado))'), EstadoActivo::valoresDbPorCategoria('pendiente_soplado'));
                } elseif ($estadoCanonico === EstadoActivo::PENDIENTE_REPUESTO) {
                    $query->whereIn(DB::raw('UPPER(TRIM(estado))'), EstadoActivo::valoresDbPorCategoria('pendiente_repuesto'));
                } elseif ($estadoCanonico === EstadoActivo::BAJA) {
                    $query->whereIn(DB::raw('UPPER(TRIM(estado))'), EstadoActivo::valoresDbPorCategoria('baja'));
                } else {
                    $query->whereRaw('UPPER(TRIM(estado)) = ?', [mb_strtoupper($estadoCanonico->value, 'UTF-8')]);
                }
            }
        }

        if ($traslado) {
            if ($traslado === 'sin_traslado') {
                $query->where(function($q) {
                    $q->whereNull('num_traslado')->orWhere('num_traslado', '');
                });
            } else {
                $query->where('num_traslado', $traslado);
            }
        }

        $registros = $query->orderBy('id', 'desc')->paginate($limite)->appends($request->query());

        $totalCargados = InventarioGeneral::whereIn('id', $subUltimoPorEquipo)->count();
        $totalIntervenidos = InventarioGeneral::whereIn('id', $subUltimoPorEquipo)->where('intervenido', 1)->count();
        $totalPendientes = InventarioGeneral::whereIn('id', $subUltimoPorEquipo)->where(function ($q) {
            $q->where('intervenido', 0)->orWhereNull('intervenido');
        })->count();

        $statsInventario = [
            'totalCargados' => $totalCargados,
            'totalIntervenidos' => $totalIntervenidos,
            'totalPendientes' => $totalPendientes,
            'porcentajeAgregadas' => $totalCargados > 0 ? round(($totalIntervenidos / $totalCargados) * 100, 1) : 0,
        ];

        $trasladosDisponibles = InventarioGeneral::select('num_traslado', DB::raw('count(*) as total'))
            ->whereNotNull('num_traslado')
            ->where('num_traslado', '!=', '')
            ->groupBy('num_traslado')
            ->orderBy('num_traslado', 'asc')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->num_traslado => $item->total];
            })->toArray();

        return view('inventario.index', [
            'registros'            => $registros,
            'totalRegistros'       => $statsInventario['totalCargados'],
            'statsInventario'      => $statsInventario,
            'busqueda'             => $busqueda,
            'filtro'               => $filtro,
            'estado'               => $estado,
            'estadoLabel'          => $estadoLabel,
            'estadosDisponibles'   => EstadoActivo::cases(),
            'traslado'             => $traslado,
            'limite'               => $limite,
            'trasladosDisponibles' => $trasladosDisponibles,
            'totalFiltrados'       => $registros->total(),
            'esAdmin'              => Auth::user()->rol === 'admin',
        ]);
    }

    public function show($id)
    {
        if (!in_array(Auth::user()->rol, ['admin', 'analista'])) {
            return redirect()->route('login')->with('error', 'Acceso denegado.');
        }

        $equipo = InventarioGeneral::findOrFail($id);
        $estadoActual = EstadoActivo::tryFrom((string) $equipo->estado) ?? EstadoActivo::normalizar((string) $equipo->estado);

        $termino = trim((string) ($equipo->placa_id ?: ($equipo->identificador_1 ?: ($equipo->serial ?: $equipo->identificador_2))));
        $trazabilidad = $termino !== '' ? $this->trazabilidadService->obtenerHistorialTimeline($termino) : [];
        $timeline = $trazabilidad['timeline'] ?? [];

        return view('inventario.show', [
            'equipo'             => $equipo,
            'estadoActual'       => $estadoActual,
            'timeline'           => $timeline,
            'estadosDisponibles' => EstadoActivo::cases(),
            'esAdmin'            => Auth::user()->rol === 'admin',
        ]);
    }

    /**
     * Cambio de estado administrativo gobernado estrictamente por MaquinaEstadosService.
     */
    public function actualizarEstado(Request $request, $id, MaquinaEstadosService $maquinaEstados)
    {
        $user = Auth::user();
        if (!$user || $user->rol !== 'admin') {
            $msg = 'Solo los administradores pueden ejecutar cambios de estado manuales desde Inventario.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => $msg], 403);
            }
            return redirect()->route('inventario.show', $id)->with('error', $msg);
        }

        $request->validate([
            'nuevo_estado' => ['required', 'string', 'max:60'],
            'forzar_admin' => ['nullable', 'boolean'],
        ]);

        $equipo = InventarioGeneral::findOrFail($id);
        $nuevoEstado = EstadoActivo::tryFrom(trim((string) $request->input('nuevo_estado')));

        if (!$nuevoEstado) {
            $msg = 'El estado seleccionado no corresponde a un estado canónico válido.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => $msg], 422);
            }
            return redirect()->route('inventario.show', $id)->with('error', $msg);
        }

        // Regla de negocio: Pendiente Soplado solo se origina desde Diagnóstico CPU
        if ($nuevoEstado === EstadoActivo::PENDIENTE_SOPLADO) {
            $msg = 'El estado Pendiente Soplado solo puede asignarse desde Diagnóstico CPU (equipo Funcional con limpieza Sucia o cambio de pasta térmica).';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => $msg], 422);
            }
            return redirect()->route('inventario.show', $id)->with('error', $msg);
        }

        $identificador = trim((string) ($equipo->placa_id ?: ($equipo->identificador_1 ?: ($equipo->serial ?: $equipo->identificador_2))));

        try {
            $maquinaEstados->transicionar($identificador, $nuevoEstado, [
                'modulo_clave' => 'inventario_admin',
                'modulo'       => 'Ajuste Inventario',
                'analista'     => $user->nombre ?? 'Administrador',
                'num_traslado' => $equipo->num_traslado,
                'serial'       => $equipo->serial ?: $equipo->identificador_2,
                'forzar_admin' => (bool) $request->boolean('forzar_admin'),
            ]);

            $msg = "Estado actualizado correctamente a {$nuevoEstado->label()}.";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['status' => 'success', 'message' => $msg, 'estado' => $nuevoEstado->value]);
            }
            return redirect()->route('inventario.show', $id)->with('msg', $msg);
        } catch (DomainException $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
            }
            return redirect()->route('inventario.show', $id)->with('error', $e->getMessage());
        }
    }

    public function sincronizar(Request $request)
    {
        if (!Auth::user()->hasRole('admin') && !Auth::user()->hasPermission('inventario.ver')) {
            abort(403, 'No tienes permiso para sincronizar el inventario.');
        }

        $traslado = trim($request->query('traslado'));
        
        $inventarioService = app(\App\Services\InventarioService::class);
        $resultados = $inventarioService->conciliarInventarioCompleto(!empty($traslado) ? $traslado : null);

        $msg = "Sincronización y Conciliación completada con éxito. ";
        $msg .= "Se actualizaron {$resultados['intervenidos_actualizados']} máquinas intervenidas y se recuperaron {$resultados['traslados_recuperados']} números de traslado.";

        return redirect()->route('inventario.index', $traslado ? ['traslado' => $traslado] : [])
                         ->with('msg', $msg);
    }

    /**
     * Endpoint API para consultar y sincronizar datos de un equipo en tiempo real al tipear la placa o serial.
     */
    public function buscarEquipo(Request $request)
    {
        $termino = trim($request->input('query') ?? $request->input('termino'));
        $modulo = $request->input('modulo', 'diagnostico');

        if ($termino === '' || strlen($termino) < 3) {
            return response()->json([
                'encontrado' => false,
                'mensaje'    => 'Término de búsqueda muy corto (mínimo 3 caracteres).',
            ]);
        }

        $resultado = $this->trazabilidadService->evaluarAlertaPorModulo($termino, $modulo);

        if (strtolower((string) $modulo) === 'soplado') {
            $verificacionSoplado = app(MaquinaEstadosService::class)->puedeIngresarASoplado($termino);
            $resultado['estado_actual']   = $verificacionSoplado['estado_actual'];
            $resultado['puede_soplar']    = $verificacionSoplado['permitido'];
            $resultado['mensaje_soplado'] = $verificacionSoplado['mensaje'];
        }

        return response()->json($resultado);
    }
}
