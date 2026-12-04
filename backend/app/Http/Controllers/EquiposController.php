<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\InventarioGeneral;
use App\Http\Requests\StoreEquipoRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Exception;
use App\Traits\FiltraPorPeriodoYPermiso;
use App\Services\MaquinaEstadosService;
use App\Services\UploadService;
use DomainException;

class EquiposController extends Controller
{
    use FiltraPorPeriodoYPermiso;

    public function index(Request $request)
    {
        $user = $request->user();

        // Verificación de permiso para consultar la bitácora de CPUs
        if (!$user || (!$user->can('cpus.ver_bitacora') && !$user->hasRole('admin'))) {
            return redirect()->route('dashboard')->with('error', 'No tienes permisos para acceder a la bitácora de Diagnóstico CPU.');
        }

        $datos = $this->obtenerDatosPaginados(
            Equipo::query(),
            $request,
            ['placa_id', 'serial', 'num_traslado', 'nombre_analista', 'estado_actual', 'tipo_gestion', 'ubicacion_destino'],
            'fecha_creacion'
        );

        return view('equipos.index', $datos);
    }

    public function create()
    {
        if (!auth()->user()->can('cpus.registrar') && !auth()->user()->hasRole('admin')) {
            return redirect()->route('dashboard')->with('error', 'No tienes permisos para registrar nuevos diagnósticos de CPU.');
        }

        $analistas = \App\Models\Usuario::where('rol', 'analista')
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();
        return view('equipos.create', compact('analistas'));
    }

    public function store(StoreEquipoRequest $request)
    {
        if (!auth()->user()->can('cpus.registrar') && !auth()->user()->hasRole('admin')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'error'  => 'No tienes permisos para guardar diagnósticos de CPU.',
                ], 403);
            }
            return redirect()->route('dashboard')->with('error', 'No tienes permisos para guardar diagnósticos de CPU.');
        }

        $placaFinal = trim((string)($request->placa_id ?? $request->placa));
        $serialFinal = trim((string)$request->serial);

        // Resolver serial o placa si uno de ellos falta
        if (!empty($placaFinal)) {
            $inv = \App\Models\InventarioGeneral::buscarPorTermino($placaFinal);
            if ($inv) {
                if (empty($serialFinal)) {
                    $serialFinal = $inv->serial ?: ($inv->identificador_2 ?: null);
                }
                // Si el analista ingresó el serial en el campo de placa y existe la placa real en inventario
                if (strcasecmp($inv->serial, $placaFinal) === 0 && !empty($inv->placa_id)) {
                    $placaFinal = $inv->placa_id;
                }
            }
        }

        $nombreArchivo = UploadService::procesarSubidaFisica($request, 'diagnostico', $placaFinal);

        $user = auth()->user();
        $nombreAnalista = ($user && $user->rol === 'analista') 
            ? $user->nombre 
            : ($request->nombre_analista ?: ($user->nombre ?? 'Sistema'));

        $descripcionNovedad = $request->descripcion_novedad ?: $request->descripcion_it;
        $novedadIt = $request->novedad_it ?: $request->descripcion_it;
        $solucionGarantias = $request->solucion_garantias;
        $timestampRegistro = $request->timestamp_registro ?: now()->toDateTimeString();

        $queVaIntervenir = $request->que_va_intervenir ?: $request->input('componentes');
        if (is_array($queVaIntervenir)) {
            $queVaIntervenir = implode(';', array_filter($queVaIntervenir));
        }

        $origenPieza = ($request->tipo_gestion === 'Intervencion') ? $request->origen_pieza : null;

        $maquinaEstados = app(MaquinaEstadosService::class);
        $nuevoEstado = $maquinaEstados->resolverEstadoDesdeModulo('equipos', [
            'estado_actual'          => $request->estado_actual,
            'estado_limpieza'        => $request->estado_limpieza,
            'requiere_pasta_termica' => $request->requiere_pasta_termica,
        ]);

        try {
            DB::transaction(function () use ($request, $nombreArchivo, $nombreAnalista, $descripcionNovedad, $novedadIt, $solucionGarantias, $timestampRegistro, $queVaIntervenir, $placaFinal, $serialFinal, $origenPieza, $maquinaEstados, $nuevoEstado, $user) {
                $equipo = Equipo::create([
                    'timestamp_registro'     => $timestampRegistro,
                    'nombre_analista'        => $nombreAnalista,
                    'num_traslado'           => $request->num_traslado,
                    'placa_id'               => $placaFinal,
                    'serial'                 => $serialFinal ?: null,
                    'tipo_gestion'           => $request->tipo_gestion,
                    'energiza'               => $request->energiza,
                    'da_video'               => $request->da_video,
                    'estado_limpieza'        => $request->estado_limpieza,
                    'requiere_pasta_termica' => $request->requiere_pasta_termica,
                    'estado_actual'          => $request->estado_actual,
                    'que_va_intervenir'      => $queVaIntervenir ?: null,
                    'origen_pieza'           => $origenPieza,
                    'descripcion_novedad'    => $descripcionNovedad ?: null,
                    'novedad_it'             => $novedadIt ?: null,
                    'solucion_garantias'     => $solucionGarantias ?: null,
                    'motivo_baja'            => $request->motivo_baja,
                    'ubicacion_destino'      => $request->ubicacion_destino,
                    'foto_equipo'            => $nombreArchivo,
                    'evidencia'              => $nombreArchivo,
                    'fecha_creacion'         => now()
                ]);

                $maquinaEstados->transicionar($placaFinal, $nuevoEstado, [
                    'modulo_clave' => 'equipos',
                    'modulo'       => 'Diagnóstico CPU',
                    'analista'     => $nombreAnalista,
                    'num_traslado' => $request->num_traslado,
                    'serial'       => $serialFinal,
                    'forzar_admin' => $user && $user->hasRole('admin'),
                ]);
            });

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'status'        => 'success',
                    'message'       => 'Diagnóstico guardado correctamente',
                    'placa_id'      => $placaFinal,
                    'estado_activo' => $nuevoEstado->value,
                ]);
            }
            return redirect()->route('equipos.create')->with('msg', 'Diagnóstico guardado correctamente');

        } catch (DomainException $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $e->getMessage(),
                    'errors'  => ['placa_id' => [$e->getMessage()]],
                ], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        } catch (Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'status' => 'error',
                    'error'  => 'Error al guardar: ' . $e->getMessage(),
                ], 500);
            }
            return back()->withInput()->with('error', 'Error al guardar: ' . $e->getMessage());
        }
    }
}
