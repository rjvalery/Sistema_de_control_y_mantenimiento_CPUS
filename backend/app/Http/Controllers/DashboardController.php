<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\GarantiaPortatil;
use App\Models\InventarioGeneral;
use App\Models\SopladoRegistro;
use App\Models\Usuario;
use App\Services\BitacoraExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Meta de intervenciones por día para cada línea técnica (capacidad de referencia).
     * Se puede sobreescribir con DASHBOARD_META_DIARIA_LINEA en el .env.
     */
    private const META_DIARIA_LINEA = 10;

    /** Días hábiles equivalentes por período para escalar la capacidad. */
    private const DIAS_POR_PERIODO = ['dia' => 1, 'semana' => 5, 'mes' => 22, 'anio' => 260];

    public function index(Request $request, \App\Services\DashboardMetricasService $service)
    {
        $data = $service->resolverDashboard($request);

        if ($request->ajax() || $request->get('ajax') == '1') {
            return response()->json($this->formatearRespuestaJson($data));
        }

        return view('dashboard.index', $data);
    }

    public function metricas(Request $request, \App\Services\DashboardMetricasService $service)
    {
        $data = $service->resolverDashboard($request);

        return response()->json($this->formatearRespuestaJson($data));
    }

    private function formatearRespuestaJson(array $data): array
    {
        $paginator = $data['maquinasIntervenidas'];
        $items = ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator || $paginator instanceof \Illuminate\Contracts\Pagination\Paginator)
            ? $paginator->items()
            : $paginator;

        return [
            'status'               => 'success',
            'periodo'              => $data['periodo'],
            'labelPeriodo'         => $data['labelPeriodo'],
            'fechaDesde'           => $data['fechaDesde'] ?? null,
            'fechaHasta'           => $data['fechaHasta'] ?? null,
            'analista_id'          => $data['analista_id'],
            'nombreAnalista'       => $data['nombreAnalista'],
            'statsInventario'      => $data['statsInventario'],
            'totalIntervenciones'  => $data['totalIntervenciones'],
            'totalEquipos'         => $data['totalEquipos'],
            'totalCPUs'            => $data['totalCPUs'],
            'totalSoplado'         => $data['totalSoplado'],
            'totalPortatiles'      => $data['totalPortatiles'],
            'porcEq'               => $data['porcEq'],
            'porcSp'               => $data['porcSp'],
            'porcPt'               => $data['porcPt'],
            'totalTraslados'       => $data['totalTraslados'],
            'maquinasIntervenidas' => $items,
            'total_registros'      => $data['total_registros'],
            'total_paginas'        => $data['total_paginas'],
            'pagina_actual'        => $data['pagina_actual'],
            'limite'               => $data['limite'],
            'totalAnalistas'       => $data['totalAnalistas'],
            'analistasActivosHoy'  => $data['analistasActivosHoy'],
            'deltaSemanal'         => $data['deltaSemanal'],
            'totalBaja'            => $data['totalBaja'],
            'lineas'               => $data['lineas'],
        ];
    }



    public function exportarBitacora(Request $request, BitacoraExportService $exportService)
    {
        $user = auth()->user();
        $periodo = strtolower(trim($request->get('periodo', 'dia')));
        
        $esAdmin = $user && $user->hasRole('admin');
        $esRestringido = !$esAdmin && ($user && ($user->can('dashboard.ver_solo_propio') || $user->hasRole('analista') || $user->rol === 'analista'));
        
        $nombreUsuario = $user ? ($user->name ?? $user->nombre) : null;
        
        $filtroAnalistaNombre = null;
        if ($esRestringido) {
            $filtroAnalistaNombre = $nombreUsuario;
        } else {
            $paramAnalista = $request->get('analista_id');
            if ($paramAnalista && $paramAnalista !== 'todos') {
                $analistaObj = Usuario::find($paramAnalista);
                if ($analistaObj) {
                    $filtroAnalistaNombre = $analistaObj->name ?? $analistaObj->nombre;
                }
            }
        }

        $fechaDesde = $request->get('fecha_desde');
        $fechaHasta = $request->get('fecha_hasta');

        $service = app(\App\Services\DashboardMetricasService::class);
        [$periodo, $inicio, $fin] = $service->resolverRangoFechas($periodo, $fechaDesde, $fechaHasta);

        $query = InventarioGeneral::query()->with(['garantiasPortatiles', 'equipos', 'soplados'])->where('intervenido', 1);

        if ($filtroAnalistaNombre) {
            $query->where('analista_intervencion', $filtroAnalistaNombre);
        }

        $paramModulo = strtolower(trim((string)$request->get('modulo', '')));
        if ($paramModulo && $paramModulo !== 'todos') {
            if (str_contains($paramModulo, 'cpu')) {
                $query->where(function($q) {
                    $q->where('modulo_intervencion', 'like', '%CPU%')
                      ->orWhere('tipo_equipo', 'like', '%CPU%');
                });
            } elseif (str_contains($paramModulo, 'portat') || str_contains($paramModulo, 'laptop')) {
                $query->where(function($q) {
                    $q->where('modulo_intervencion', 'like', '%Portát%')
                      ->orWhere('modulo_intervencion', 'like', '%Laptop%');
                });
            } elseif (str_contains($paramModulo, 'sopla')) {
                $query->where('modulo_intervencion', 'like', '%sopla%');
            } else {
                $query->where('modulo_intervencion', 'like', "%{$paramModulo}%");
            }
        }

        if ($inicio && $fin) {
            $query->whereRaw('COALESCE(fecha_intervencion, created_at) BETWEEN ? AND ?', [
                $inicio->toDateTimeString(),
                $fin->toDateTimeString()
            ]);
        }

        $query->orderBy('id', 'desc');

        $encabezados = [
            'ID / RADICADO',
            'PLACA',
            'SERIAL',
            'MÓDULO',
            'MARCA',
            'MODELO',
            'FALLA / CONDICIÓN',
            'INTERVENCIÓN REALIZADA',
            'PIEZA / COMPONENTE INTERVENIDO',
            'ORIGEN PIEZA',
            'TRASLADO',
            'ANALISTA',
            'FECHA INTERVENCIÓN'
        ];
        
        if ((!empty($fechaDesde) || !empty($fechaHasta)) && $inicio && $fin) {
            $desdeStr = $inicio->format('Y-m-d');
            $hastaStr = $fin->format('Y-m-d');
            $sufijoArchivo = ($desdeStr === $hastaStr) ? $desdeStr : "{$desdeStr}_a_{$hastaStr}";
        } else {
            $sufijoArchivo = Carbon::now('America/Bogota')->format('Y-m-d');
        }

        $nombreArchivo = 'Bitacora_Maquinas_Intervenidas_' . $sufijoArchivo . '.csv';

        return $exportService->exportarCsvStream($nombreArchivo, $encabezados, $query, function ($row) {
            // 1. Obtener candidatos de búsqueda con y sin prefijos (B, BR, numérico)
            $candidatosBase = array_unique(array_filter([
                $row->placa_id,
                $row->serial,
                $row->identificador_1,
                $row->identificador_2
            ]));
            $candidatos = $candidatosBase;
            foreach ($candidatosBase as $c) {
                $c = trim((string)$c);
                if (preg_match('/^B([0-9]+)$/i', $c, $m)) {
                    $candidatos[] = $m[1];
                    $candidatos[] = 'BR' . $m[1];
                } elseif (preg_match('/^BR([0-9]+)$/i', $c, $m)) {
                    $candidatos[] = $m[1];
                    $candidatos[] = 'B' . $m[1];
                } elseif (ctype_digit($c)) {
                    $candidatos[] = 'B' . $c;
                    $candidatos[] = 'BR' . $c;
                }
            }
            $candidatos = array_values(array_unique(array_filter($candidatos)));

            // 2. Cargar intervenciones en Equipos (CPU), Portátiles y Soplado
            $equipos = $row->equipos ?? collect();
            if ($equipos->isEmpty() && !empty($candidatos)) {
                $equipos = \App\Models\Equipo::where(function($q) use ($candidatos) {
                    $q->whereIn('placa_id', $candidatos)->orWhereIn('serial', $candidatos);
                })->orderBy('id', 'asc')->get();
            }

            $garantias = $row->garantiasPortatiles ?? collect();
            if ($garantias->isEmpty() && !empty($candidatos)) {
                $garantias = \App\Models\GarantiaPortatil::where(function($q) use ($candidatos) {
                    $q->whereIn('placa_id_equipo', $candidatos)
                      ->orWhereIn('serial', $candidatos)
                      ->orWhereIn('serial_disco', $candidatos);
                })->orderBy('id', 'asc')->get();
            }

            $soplados = $row->soplados ?? collect();
            if ($soplados->isEmpty() && !empty($candidatos) && str_contains(strtolower((string)$row->modulo_intervencion), 'sopla')) {
                $soplados = \App\Models\SopladoRegistro::where(function($q) use ($candidatos) {
                    $q->whereIn('placa_id', $candidatos)->orWhereIn('serial', $candidatos);
                })->orderBy('id', 'asc')->get();
            }

            // 3. Determinar fecha real de intervención más reciente
            $fecha = $row->fecha_intervencion;
            if ($equipos->isNotEmpty()) {
                $ultimoEq = $equipos->sortByDesc('id')->first();
                $fecha = $ultimoEq->fecha_creacion ?? $fecha;
            } elseif ($garantias->isNotEmpty()) {
                $ultimaGar = $garantias->sortByDesc('id')->first();
                $fecha = $ultimaGar->created_at ?? $ultimaGar->fecha_creacion ?? $fecha;
            } elseif ($soplados->isNotEmpty()) {
                $ultimoSop = $soplados->sortByDesc('id')->first();
                $fecha = $ultimoSop->created_at ?? $fecha;
            }
            if (!$fecha) {
                $fecha = $row->created_at;
            }

            if ($fecha) {
                if (is_string($fecha)) {
                    $fecha = Carbon::parse($fecha);
                }
                $fechaStr = $fecha->setTimezone('America/Bogota')->format('d/m/Y H:i:s');
            } else {
                $fechaStr = '';
            }

            // 4. Determinar analista de la intervención
            $analistaFinal = $row->analista_intervencion;
            if ($equipos->isNotEmpty() && !empty($equipos->sortByDesc('id')->first()->nombre_analista)) {
                $analistaFinal = $equipos->sortByDesc('id')->first()->nombre_analista;
            } elseif ($garantias->isNotEmpty() && !empty($garantias->sortByDesc('id')->first()->nombre_analista)) {
                $analistaFinal = $garantias->sortByDesc('id')->first()->nombre_analista;
            } elseif ($soplados->isNotEmpty() && !empty($soplados->sortByDesc('id')->first()->nombre_analista)) {
                $analistaFinal = $soplados->sortByDesc('id')->first()->nombre_analista;
            }

            // 5. Determinar módulo atendido
            $moduloFinal = $row->modulo_intervencion;
            if ($equipos->isNotEmpty()) {
                $moduloFinal = 'Diagnóstico CPU';
            } elseif ($garantias->isNotEmpty()) {
                $moduloFinal = 'Diagnóstico Portátiles';
            } elseif ($soplados->isNotEmpty() && (empty($moduloFinal) || strcasecmp($moduloFinal, 'Equipo') === 0)) {
                $moduloFinal = 'Soplado';
            }

            // 6. Usar traslado directo del registro si ya existe
            $traslado = (!empty($row->num_traslado) && $row->num_traslado !== 'Sin Traslado')
                ? $row->num_traslado
                : \App\Models\InventarioGeneral::buscarTrasladoEnSistema($row->identificador_1 ?: ($row->placa_id ?: ''), $row);

            $fallaCondicion = '';
            $intervencionRealizada = '';
            $componentesList = [];
            $origenesList = [];
            $bloquesHistorial = [];

            // A. Procesar intervenciones en Diagnóstico CPU (Equipos)
            if ($equipos->isNotEmpty()) {
                $listaInterv = [];
                foreach ($equipos as $eq) {
                    $partes = [];
                    $tipo = trim((string)$eq->tipo_gestion);
                    $estadoAct = trim((string)$eq->estado_actual);

                    // Formatear hardware intervenido (Pila, Disco, RAM, ambas, etc.)
                    $detallePieza = $this->formatearDetalleIntervencion($eq->que_va_intervenir, $eq->origen_pieza);

                    if (!empty($detallePieza['componente'])) {
                        $componentesList[] = $detallePieza['componente'];
                    }
                    if (!empty($detallePieza['origen'])) {
                        $origenesList[] = $detallePieza['origen'];
                    }

                    if (!empty($detallePieza['texto'])) {
                        $partes[] = "Intervención: {$detallePieza['texto']}";
                        if (!empty($tipo) && !in_array(strtolower($tipo), ['intervencion', 'intervención'])) {
                            $partes[] = "Gestión: {$tipo}";
                        }
                    } elseif (in_array(strtolower($tipo), ['intervencion', 'intervención'])) {
                        $partes[] = "Intervención Técnica" . (!empty($eq->origen_pieza) ? " [Pieza: {$eq->origen_pieza}]" : '');
                    } elseif (strcasecmp($tipo, 'Baja') === 0) {
                        $motivo = !empty($eq->motivo_baja) ? ": {$eq->motivo_baja}" : '';
                        $partes[] = "Baja{$motivo}" . (!empty($eq->serial_disco) ? " [Serial Disco: {$eq->serial_disco}]" : '');
                    } elseif (in_array(strtolower($tipo), ['diagnostico', 'diagnóstico'])) {
                        $partes[] = "Diagnóstico: " . ($estadoAct ?: 'Funcional');
                    } elseif (strcasecmp($tipo, 'Novedad') === 0) {
                        $partes[] = "Novedad: " . ($eq->descripcion_novedad ?: ($estadoAct ?: 'Reportada'));
                    } elseif (strcasecmp($tipo, 'IT') === 0) {
                        $partes[] = "Gestión IT: " . ($eq->novedad_it ?: 'IT');
                    } else {
                        $partes[] = $tipo ?: 'Diagnóstico CPU';
                    }

                    if (!empty($estadoAct) && !in_array(strtolower($tipo), ['diagnostico', 'diagnóstico', 'baja']) && empty($detallePieza['texto'])) {
                        $partes[] = "Estado: {$estadoAct}";
                    }
                    if (!empty($eq->descripcion_novedad) && strcasecmp($tipo, 'Novedad') !== 0) {
                        $partes[] = "Obs: {$eq->descripcion_novedad}";
                    }
                    if (!empty($eq->solucion_garantias)) {
                        $partes[] = "Garantía: {$eq->solucion_garantias}";
                    }
                    if (!empty($eq->novedad_it) && strcasecmp($tipo, 'IT') !== 0) {
                        $partes[] = "IT: {$eq->novedad_it}";
                    }
                    if (!empty($eq->ubicacion_destino)) {
                        $partes[] = "Destino: {$eq->ubicacion_destino}";
                    }

                    $itemStr = implode(' | ', $partes);
                    if ($equipos->count() > 1 && $eq->fecha_creacion) {
                        $itemStr .= ' [' . Carbon::parse($eq->fecha_creacion)->format('d/m/Y') . ']';
                    }
                    $listaInterv[] = $itemStr;
                }

                $bloquesHistorial[] = implode(' // ', $listaInterv);

                $ultimoEquipo = $equipos->sortByDesc('id')->first();
                $estFinal = strtoupper(trim((string)$ultimoEquipo->estado_actual));
                $tipoFinal = strtoupper(trim((string)$ultimoEquipo->tipo_gestion));

                if ($tipoFinal === 'BAJA' || $estFinal === 'BAJA') {
                    $fallaCondicion = 'BAJA' . ($ultimoEquipo->motivo_baja ? " ({$ultimoEquipo->motivo_baja})" : '');
                } elseif (str_contains($estFinal, 'GARANT')) {
                    $fallaCondicion = 'GARANTÍA';
                } elseif (str_contains($estFinal, 'PENDIENTE')) {
                    $fallaCondicion = 'PENDIENTE REPUESTO';
                } elseif ($tipoFinal === 'INTERVENCION' || $tipoFinal === 'INTERVENCIÓN' || !empty($ultimoEquipo->que_va_intervenir)) {
                    $fallaCondicion = 'INTERVENIDO (' . ($estFinal ?: 'FUNCIONAL') . ')';
                } elseif (str_contains($estFinal, 'FUNCIONAL')) {
                    $fallaCondicion = 'FUNCIONAL';
                } elseif ($tipoFinal === 'NOVEDAD') {
                    $fallaCondicion = 'NOVEDAD' . ($ultimoEquipo->descripcion_novedad ? ": {$ultimoEquipo->descripcion_novedad}" : '');
                } elseif (!empty($estFinal)) {
                    $fallaCondicion = $estFinal;
                } else {
                    $fallaCondicion = 'FUNCIONAL';
                }
            }

            // B. Procesar intervenciones en Diagnóstico Portátiles / Garantías
            if ($garantias->isNotEmpty()) {
                $listaPort = [];
                foreach ($garantias as $g) {
                    $pG = [];
                    $tipoG = trim((string)$g->tipo_gestion);

                    $rawPiezas = trim(($g->pieza_intervenida ?? '') . ' ' . ($g->indique_pieza ?? ''));
                    $detallePiezaG = $this->formatearDetalleIntervencion($rawPiezas, $g->origen_pieza);

                    if (!empty($detallePiezaG['componente'])) {
                        $componentesList[] = $detallePiezaG['componente'];
                    }
                    if (!empty($detallePiezaG['origen'])) {
                        $origenesList[] = $detallePiezaG['origen'];
                    }

                    if (!empty($detallePiezaG['texto'])) {
                        $pG[] = "Intervención: {$detallePiezaG['texto']}";
                        if (!empty($tipoG) && !in_array(strtolower($tipoG), ['mantenimiento', 'intervencion'])) {
                            $pG[] = "Gestión: {$tipoG}";
                        }
                    } elseif (!empty($tipoG)) {
                        $pG[] = $tipoG;
                    }

                    if (!empty($g->indique_fru)) {
                        $pG[] = "[FRU: {$g->indique_fru}]";
                    }
                    if (!empty($g->serial_disco)) {
                        $pG[] = "[Serial Disco: {$g->serial_disco}]";
                    }
                    if (!empty($g->diagnostico_laptop_intervenido)) {
                        $pG[] = "Diag: {$g->diagnostico_laptop_intervenido}";
                    }
                    if (!empty($g->porque_solicita_garantia)) {
                        $pG[] = "Garantía: {$g->porque_solicita_garantia}";
                    }
                    if (!empty($g->motivo_baja)) {
                        $pG[] = "Baja: {$g->motivo_baja}";
                    }
                    if (!empty($g->numero_ticket)) {
                        $pG[] = "Ticket: {$g->numero_ticket}";
                    }

                    $itemG = implode(' | ', $pG);
                    if ($garantias->count() > 1 && ($g->created_at || $g->fecha_creacion)) {
                        $itemG .= ' [' . Carbon::parse($g->created_at ?? $g->fecha_creacion)->format('d/m/Y') . ']';
                    }
                    $listaPort[] = $itemG;
                }

                $bloquesHistorial[] = implode(' // ', $listaPort);

                if (empty($fallaCondicion)) {
                    $ultimaG = $garantias->sortByDesc('id')->first();
                    $estActG = strtoupper(trim((string)$ultimaG->estado_actual_equipo));
                    $garG = strtoupper(trim((string)$ultimaG->garantia));
                    $estFinG = strtoupper(trim((string)$ultimaG->estado_final_equipo));

                    if (str_contains($estActG, 'GARANT') || str_contains($garG, 'APLICA') || str_contains($garG, 'GARANT')) {
                        $fallaCondicion = 'GARANTÍA';
                    } elseif (str_contains($estActG, 'BAJA') || str_contains($estFinG, 'BAJA') || !empty($ultimaG->motivo_baja)) {
                        $fallaCondicion = 'BAJA' . ($ultimaG->motivo_baja ? " ({$ultimaG->motivo_baja})" : '');
                    } elseif (str_contains($estActG, 'PENDIENTE') || str_contains($estFinG, 'PENDIENTE')) {
                        $fallaCondicion = 'PENDIENTE REPUESTO';
                    } elseif (str_contains($estActG, 'FUNCIONAL') || str_contains($estFinG, 'FUNCIONAL')) {
                        $fallaCondicion = 'FUNCIONAL';
                    } elseif (!empty($estActG)) {
                        $fallaCondicion = $estActG;
                    } else {
                        $fallaCondicion = 'REVISADO';
                    }
                }
            }

            // C. Procesar mantenimiento en Soplado
            if ($soplados->isNotEmpty()) {
                $listaSop = [];
                foreach ($soplados as $s) {
                    $txtSop = 'Mantenimiento preventivo, limpieza y soplado';
                    if (!empty($s->maquina_contenia) && strcasecmp($s->maquina_contenia, 'Normal') !== 0) {
                        $txtSop .= " ({$s->maquina_contenia})";
                    }
                    if (!empty($s->observaciones)) {
                        $txtSop .= " | Obs: {$s->observaciones}";
                    }
                    if ($soplados->count() > 1 && $s->created_at) {
                        $txtSop .= ' [' . Carbon::parse($s->created_at)->format('d/m/Y') . ']';
                    }
                    $listaSop[] = $txtSop;
                }
                $bloquesHistorial[] = implode(' // ', $listaSop);

                if (empty($fallaCondicion)) {
                    $fallaCondicion = 'COMPLETADO';
                }
            }

            // D. Consolidar intervención realizada
            if (!empty($bloquesHistorial)) {
                $intervencionRealizada = implode(' // ', array_unique($bloquesHistorial));
            }

            // E. Fallback si no hubo registros en bitácoras específicas
            if (empty($fallaCondicion)) {
                $fallaCondicion = $row->observaciones ?? ($row->estado ?? 'N/A');
                $estadoRaw = strtoupper(trim((string)$row->estado));
                if (in_array($estadoRaw, ['BAJA', 'DADO DE BAJA', 'DESCARTE', 'SCRAP'])) {
                    $fallaCondicion = 'BAJA';
                } elseif (in_array($estadoRaw, ['1', 'INTERVENIDO', 'CARGADO'])) {
                    $fallaCondicion = 'INTERVENIDO';
                }
            }

            if (empty($intervencionRealizada)) {
                $intervencionRealizada = $row->observaciones ?: 'Intervención registrada en sistema';
            }

            // F. Consolidar piezas y orígenes intervenidos para columnas dedicadas
            $componentesUnicos = array_values(array_unique(array_filter($componentesList)));
            $origenesUnicos = array_values(array_unique(array_filter($origenesList)));

            $piezaComponenteIntervenido = !empty($componentesUnicos) ? implode(' // ', $componentesUnicos) : 'Sin cambio de pieza';
            $origenPiezaFinal = !empty($origenesUnicos) ? implode(' // ', $origenesUnicos) : 'N/A';

            return [
                $row->id,
                $row->identificador_1 ?: ($row->placa_id ?: 'N/A'),
                $row->identificador_2 ?: ($row->serial ?: 'N/A'),
                $moduloFinal ?: ($row->modulo_intervencion ?: 'N/A'),
                $row->marca ?: 'N/A',
                $row->modelo ?: 'N/A',
                $fallaCondicion,
                $intervencionRealizada,
                $piezaComponenteIntervenido,
                $origenPiezaFinal,
                $traslado ?: ($row->num_traslado ?: 'N/A'),
                $analistaFinal ?: ($row->analista_intervencion ?: 'N/A'),
                $fechaStr
            ];
        });
    }

    /**
     * Interpreta y desglosa cualquier intervención técnica de hardware (Pila de BIOS, Disco, RAM, ambas cosas, etc.)
     * Retorna un array con ['texto', 'componente', 'origen']
     */
    private function formatearDetalleIntervencion(?string $rawIntervencion, ?string $origenPieza = null): array
    {
        $raw = trim((string)$rawIntervencion);
        if ($raw === '') {
            return [
                'texto'      => '',
                'componente' => '',
                'origen'     => $origenPieza ? trim($origenPieza) : ''
            ];
        }

        $lower = mb_strtolower($raw, 'UTF-8');

        $hasPila = str_contains($lower, 'pila') || str_contains($lower, 'bios') || str_contains($lower, 'cmos') || str_contains($lower, 'cr2032');
        $hasDisco = str_contains($lower, 'disco') || str_contains($lower, 'ssd') || str_contains($lower, 'hdd') || str_contains($lower, 'm.2') || str_contains($lower, 'nvme') || str_contains($lower, 'solido');
        $hasRam = str_contains($lower, 'ram') || str_contains($lower, 'memoria') || str_contains($lower, 'ddr');

        $componente = '';
        $accion = 'Cambio de ';

        if ($hasDisco && $hasRam && $hasPila) {
            $componente = 'Disco Duro / SSD, Memoria RAM y Pila de BIOS';
            $accion = 'Cambio de ';
        } elseif ($hasDisco && $hasRam) {
            $componente = 'Disco Duro / SSD y Memoria RAM (Ambas cosas)';
            $accion = 'Cambio de ';
        } elseif ($hasDisco && $hasPila) {
            $componente = 'Disco Duro / SSD y Pila de BIOS';
            $accion = 'Cambio de ';
        } elseif ($hasRam && $hasPila) {
            $componente = 'Memoria RAM y Pila de BIOS';
            $accion = 'Cambio de ';
        } elseif ($hasDisco) {
            $componente = 'Disco Duro / SSD';
            $accion = 'Cambio de ';
        } elseif ($hasRam) {
            $componente = 'Memoria RAM';
            $accion = 'Cambio de ';
        } elseif ($hasPila) {
            $componente = 'Pila de BIOS';
            $accion = 'Cambio de ';
        } else {
            $limpio = str_replace([';', '|', '_'], ', ', $raw);
            $componente = trim(preg_replace('/\s+/', ' ', $limpio));
            $accion = 'Intervención en ';
        }

        $texto = $accion . $componente;
        if (!empty($origenPieza) && trim($origenPieza) !== '') {
            $texto .= ' [Pieza: ' . trim($origenPieza) . ']';
        }

        return [
            'texto'      => $texto,
            'componente' => $componente,
            'origen'     => $origenPieza ? trim($origenPieza) : ''
        ];
    }
}

