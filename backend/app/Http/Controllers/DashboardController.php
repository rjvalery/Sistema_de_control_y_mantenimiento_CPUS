<?php

namespace App\Http\Controllers;

use App\Models\DiademaLote;
use App\Models\Equipo;
use App\Models\GarantiaPortatil;
use App\Models\InventarioGeneral;
use App\Models\MonitorRegistro;
use App\Models\SopladoRegistro;
use App\Models\Usuario;
use App\Services\BitacoraExportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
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
            'modulo'               => $data['modulo'] ?? 'todos',
            'labelPeriodo'         => $data['labelPeriodo'],
            'fechaDesde'           => $data['fechaDesde'] ?? null,
            'fechaHasta'           => $data['fechaHasta'] ?? null,
            'analista_id'          => $data['analista_id'],
            'nombreAnalista'       => $data['nombreAnalista'],
            'statsInventario'      => $data['statsInventario'],
            'totalIntervenciones'  => $data['totalIntervenciones'],
            'totalEquipos'         => $data['totalEquipos'],
            'totalCPUs'            => $data['totalCPUs'],
            'unicosCPUs'           => $data['unicosCPUs'] ?? 0,
            'totalSoplado'         => $data['totalSoplado'],
            'unicosSoplado'        => $data['unicosSoplado'] ?? 0,
            'totalPortatiles'      => $data['totalPortatiles'],
            'unicosPortatiles'     => $data['unicosPortatiles'] ?? 0,
            'totalMonitores'       => $data['totalMonitores'] ?? 0,
            'unicosMonitores'      => $data['unicosMonitores'] ?? 0,
            'totalDiademas'        => $data['totalDiademas'] ?? 0,
            'lotesDiademas'        => $data['lotesDiademas'] ?? 0,
            'porcEq'               => $data['porcEq'],
            'porcSp'               => $data['porcSp'],
            'porcPt'               => $data['porcPt'],
            'porcMn'               => $data['porcMn'] ?? 0,
            'porcDd'               => $data['porcDd'] ?? 0,
            'totalTraslados'       => $data['totalTraslados'],
            'maquinasIntervenidas' => $items,
            'total_registros'      => $data['total_registros'],
            'total_paginas'        => $data['total_paginas'],
            'pagina_actual'        => $data['pagina_actual'],
            'limite'               => $data['limite'],
            'totalAnalistas'       => $data['totalAnalistas'],
            'analistasActivosHoy'  => $data['analistasActivosHoy'],
            'deltaSemanal'            => $data['deltaSemanal'],
            'totalBaja'               => $data['totalBaja'],
            'totalPendientesGestion'  => $data['totalPendientesGestion'] ?? 0,
            'totalPendientesSoplado'  => $data['totalPendientesSoplado'] ?? 0,
            'totalPendientesRepuesto' => $data['totalPendientesRepuesto'] ?? 0,
            'estadosInventario'       => $data['estadosInventario'] ?? [],
            'totalEstadosInventario'  => $data['totalEstadosInventario'] ?? 0,
            'produccionPorAnalista'   => $data['produccionPorAnalista'] ?? [],
            'lineas'                  => $data['lineas'],
        ];
    }

    /**
     * Exporta en formato CSV compatible con Excel TODA la información ingresada por los analistas
     * en los distintos módulos (Diagnóstico CPU, Soplado, Portátiles, Monitores y Diademas),
     * respetando rango de fechas, período, analista y módulo.
     */
    public function exportarBitacora(Request $request, BitacoraExportService $exportService)
    {
        $user = auth()->user();
        $periodo = strtolower(trim((string) $request->get('periodo', 'dia')));

        $esAdmin = $user && $user->hasRole('admin');
        $tieneGlobales = $esAdmin || ($user && $user->can('dashboard.metricas_globales'));
        $esRestringido = !$tieneGlobales && ($user && ($user->can('dashboard.ver_solo_propio') || $user->hasRole('analista') || $user->rol === 'analista'));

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
        $inicioStr = $inicio ? $inicio->toDateTimeString() : null;
        $finStr = $fin ? $fin->toDateTimeString() : null;

        $paramModulo = strtolower(trim((string) $request->get('modulo', 'todos')));
        $incluirTodos = ($paramModulo === '' || $paramModulo === 'todos');
        $incluirCpu = $incluirTodos || str_contains($paramModulo, 'cpu') || str_contains($paramModulo, 'equipo');
        $incluirSoplado = $incluirTodos || str_contains($paramModulo, 'sopla');
        $incluirPortatiles = $incluirTodos || str_contains($paramModulo, 'portat') || str_contains($paramModulo, 'laptop') || str_contains($paramModulo, 'garant');
        // Monitores y Diademas están en construcción: no se incluyen en la bitácora consolidada ('todos')
        $incluirMonitores = !$incluirTodos && str_contains($paramModulo, 'monitor');
        $incluirDiademas = !$incluirTodos && str_contains($paramModulo, 'diadema');

        $encabezados = [
            'ID REGISTRO',
            'FECHA INTERVENCIÓN',
            'MÓDULO',
            'ANALISTA',
            'TRASLADO',
            'PLACA',
            'SERIAL',
            'MARCA',
            'MODELO',
            'TIPO DE GESTIÓN',
            'ESTADO ACTUAL',
            'ESTADO FINAL',
            'INTERVENCIÓN REALIZADA',
            'PIEZA / COMPONENTE INTERVENIDO',
            'ORIGEN PIEZA',
            'FRU',
            'ENERGIZA',
            'DA VIDEO',
            'DETECTA DISCO',
            'INGRESO BIOS',
            'PASTA TÉRMICA',
            'MÁQUINA CONTENÍA',
            'GEL CUCARACHAS',
            'TEST LENOVO',
            'GARANTÍA',
            'MOTIVO / SOLUCIÓN GARANTÍA',
            'NÚMERO TICKET',
            'SERIAL DISCO',
            'NOVEDAD / DIAGNÓSTICO / OBSERVACIONES',
            'GESTIÓN IT',
            'MOTIVO BAJA',
            'UBICACIÓN DESTINO',
            'EVIDENCIA (FOTO)',
        ];

        if ((!empty($fechaDesde) || !empty($fechaHasta)) && $inicio && $fin) {
            $desdeStr = $inicio->format('Y-m-d');
            $hastaStr = $fin->format('Y-m-d');
            $sufijoArchivo = ($desdeStr === $hastaStr) ? $desdeStr : "{$desdeStr}_a_{$hastaStr}";
        } elseif ($inicio && $fin) {
            $sufijoArchivo = $periodo . '_' . $inicio->format('Y-m-d') . '_a_' . $fin->format('Y-m-d');
        } else {
            $sufijoArchivo = 'Historico_' . Carbon::now('America/Bogota')->format('Y-m-d');
        }

        if (!$incluirTodos) {
            $sufijoArchivo = preg_replace('/[^a-zA-Z0-9_-]/', '', $paramModulo) . '_' . $sufijoArchivo;
        }

        $nombreArchivo = 'Bitacora_Completa_Intervenciones_' . $sufijoArchivo . '.csv';

        $colFechaSoplado = Schema::hasColumn('soplado_registros', 'fecha_registro')
            ? 'COALESCE(fecha_registro, created_at)'
            : 'created_at';
        $colFechaPort = Schema::hasColumn('portatiles_registros', 'fecha_creacion')
            ? 'COALESCE(created_at, fecha_creacion)'
            : 'created_at';

        return $exportService->exportarCsvDesdeCallback($nombreArchivo, $encabezados, function (\Closure $escribirFila) use (
            $filtroAnalistaNombre,
            $inicioStr,
            $finStr,
            $incluirCpu,
            $incluirSoplado,
            $incluirPortatiles,
            $incluirMonitores,
            $incluirDiademas,
            $colFechaSoplado,
            $colFechaPort
        ) {
            // Mapa liviano de inventario (marca/modelo/traslado) precargado una sola vez sin conflictos de collation
            $invMapGlobal = $this->construirMapaInventarioLiviano();

            // 1. MÓDULO DIAGNÓSTICO CPU (cpus_registros)
            if ($incluirCpu) {
                $qCpu = Equipo::query();
                if ($filtroAnalistaNombre) {
                    $qCpu->where('nombre_analista', $filtroAnalistaNombre);
                }
                if ($inicioStr && $finStr) {
                    $qCpu->whereBetween('fecha_creacion', [$inicioStr, $finStr]);
                }
                $qCpu->orderByDesc('id')->chunk(1000, function ($chunk) use ($escribirFila, $invMapGlobal) {
                    foreach ($chunk as $eq) {
                        $inv = $this->buscarEnMapaInventario($invMapGlobal, [$eq->placa_id, $eq->serial]);
                        $placa = $eq->placa_id ?: ($inv?->identificador_1 ?: ($inv?->placa_id ?: 'N/A'));
                        $serial = $eq->serial ?: ($inv?->identificador_2 ?: ($inv?->serial ?: 'N/A'));
                        $traslado = $eq->num_traslado ?: ($inv?->num_traslado ?: 'N/A');

                        $detallePieza = $this->formatearDetalleIntervencion($eq->que_va_intervenir, $eq->origen_pieza);
                        $tipo = trim((string) $eq->tipo_gestion);
                        $estadoAct = trim((string) $eq->estado_actual);

                        $partesResumen = [];
                        if (!empty($detallePieza['texto'])) {
                            $partesResumen[] = "Intervención: {$detallePieza['texto']}";
                        } elseif (in_array(mb_strtolower($tipo, 'UTF-8'), ['intervencion', 'intervención'])) {
                            $partesResumen[] = 'Intervención Técnica' . (!empty($eq->origen_pieza) ? " [Pieza: {$eq->origen_pieza}]" : '');
                        } elseif (strcasecmp($tipo, 'Baja') === 0) {
                            $partesResumen[] = 'Baja' . (!empty($eq->motivo_baja) ? ": {$eq->motivo_baja}" : '');
                        } elseif (in_array(mb_strtolower($tipo, 'UTF-8'), ['diagnostico', 'diagnóstico'])) {
                            $partesResumen[] = 'Diagnóstico: ' . ($estadoAct ?: 'Funcional');
                        } elseif (strcasecmp($tipo, 'Novedad') === 0) {
                            $partesResumen[] = 'Novedad: ' . ($eq->descripcion_novedad ?: ($estadoAct ?: 'Reportada'));
                        } elseif (strcasecmp($tipo, 'IT') === 0) {
                            $partesResumen[] = 'Gestión IT: ' . ($eq->novedad_it ?: 'IT');
                        } elseif ($tipo !== '') {
                            $partesResumen[] = $tipo;
                        } else {
                            $partesResumen[] = 'Diagnóstico CPU';
                        }

                        if ($estadoAct !== '' && !in_array(mb_strtolower($tipo, 'UTF-8'), ['diagnostico', 'diagnóstico', 'baja'])) {
                            $partesResumen[] = "Estado: {$estadoAct}";
                        }
                        if (!empty($eq->ubicacion_destino)) {
                            $partesResumen[] = "Destino: {$eq->ubicacion_destino}";
                        }

                        $escribirFila([
                            'CPU-' . $eq->id,
                            $this->formatearFechaCsv($eq->fecha_creacion),
                            'Diagnóstico CPU',
                            $eq->nombre_analista ?: 'N/A',
                            $traslado,
                            $placa,
                            $serial,
                            $inv?->marca ?: 'N/A',
                            $inv?->modelo ?: 'N/A',
                            $tipo ?: 'Diagnóstico',
                            $estadoAct ?: 'N/A',
                            $estadoAct ?: 'N/A',
                            implode(' | ', $partesResumen),
                            $detallePieza['componente'] ?: 'Sin cambio de pieza',
                            $detallePieza['origen'] ?: 'N/A',
                            'N/A',
                            $eq->energiza ?: 'N/A',
                            $eq->da_video ?: 'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            str_contains(mb_strtoupper($estadoAct, 'UTF-8'), 'GARANT') ? 'Aplica' : 'N/A',
                            $eq->solucion_garantias ?: '',
                            '',
                            '',
                            $eq->descripcion_novedad ?: '',
                            $eq->novedad_it ?: '',
                            $eq->motivo_baja ?: '',
                            $eq->ubicacion_destino ?: '',
                            $eq->foto_equipo ?: '',
                        ]);
                    }
                });
            }

            // 2. MÓDULO MANTENIMIENTO Y SOPLADO (soplado_registros)
            if ($incluirSoplado) {
                $qSoplado = SopladoRegistro::query();
                if ($filtroAnalistaNombre) {
                    $qSoplado->where('nombre_analista', $filtroAnalistaNombre);
                }
                if ($inicioStr && $finStr) {
                    $qSoplado->whereRaw("{$colFechaSoplado} BETWEEN ? AND ?", [$inicioStr, $finStr]);
                }
                $qSoplado->orderByDesc('id')->chunk(1000, function ($chunk) use ($escribirFila, $invMapGlobal) {
                    foreach ($chunk as $s) {
                        $inv = $this->buscarEnMapaInventario($invMapGlobal, [$s->placa_id, $s->serial]);
                        $placa = $s->placa_id ?: ($inv?->identificador_1 ?: ($inv?->placa_id ?: 'N/A'));
                        $serial = $s->serial ?: ($inv?->identificador_2 ?: ($inv?->serial ?: 'N/A'));
                        $traslado = $s->num_traslado ?: ($inv?->num_traslado ?: 'N/A');
                        $fechaSop = $s->fecha_registro ?? $s->created_at;

                        $detallesSop = ['Mantenimiento preventivo, limpieza y soplado'];
                        if (!empty($s->pasta_termica) && strcasecmp((string) $s->pasta_termica, 'Si') === 0) {
                            $detallesSop[] = 'Aplicación de pasta térmica';
                        }
                        if (!empty($s->maquina_contenia)) {
                            $detallesSop[] = "Contenía: {$s->maquina_contenia}";
                        }
                        if (!empty($s->gel_cucarachas) && strcasecmp((string) $s->gel_cucarachas, 'Si') === 0) {
                            $detallesSop[] = 'Aplicación gel cucarachas';
                        }

                        $escribirFila([
                            'SOP-' . $s->id,
                            $this->formatearFechaCsv($fechaSop),
                            'Mantenimiento Soplado',
                            $s->nombre_analista ?: 'N/A',
                            $traslado,
                            $placa,
                            $serial,
                            $inv?->marca ?: 'N/A',
                            $inv?->modelo ?: 'N/A',
                            'Soplado / Mantenimiento Preventivo',
                            'Completado',
                            'Completado',
                            implode(' | ', $detallesSop),
                            (strcasecmp((string) $s->pasta_termica, 'Si') === 0) ? 'Pasta Térmica' : 'Sin cambio de pieza',
                            'N/A',
                            'N/A',
                            $s->energiza ?: 'N/A',
                            $s->da_video ?: 'N/A',
                            $s->detecta_disco ?: 'N/A',
                            $s->ingreso_bios ?: 'N/A',
                            $s->pasta_termica ?: 'N/A',
                            $s->maquina_contenia ?: 'N/A',
                            $s->gel_cucarachas ?: 'N/A',
                            'N/A',
                            'N/A',
                            '',
                            '',
                            '',
                            !empty($s->maquina_contenia) ? "Hallazgo en limpieza: {$s->maquina_contenia}" : '',
                            '',
                            '',
                            '',
                            $s->foto_ruta ?: '',
                        ]);
                    }
                });
            }

            // 3. MÓDULO DIAGNÓSTICO PORTÁTILES (portatiles_registros)
            if ($incluirPortatiles) {
                $qPort = GarantiaPortatil::query();
                if ($filtroAnalistaNombre) {
                    $qPort->where('nombre_analista', $filtroAnalistaNombre);
                }
                if ($inicioStr && $finStr) {
                    $qPort->whereRaw("{$colFechaPort} BETWEEN ? AND ?", [$inicioStr, $finStr]);
                }
                $qPort->orderByDesc('id')->chunk(1000, function ($chunk) use ($escribirFila, $invMapGlobal) {
                    foreach ($chunk as $g) {
                        $inv = $this->buscarEnMapaInventario($invMapGlobal, [$g->placa_id_equipo, $g->serial, $g->serial_disco]);
                        $placa = $g->placa_id_equipo ?: ($inv?->identificador_1 ?: ($inv?->placa_id ?: 'N/A'));
                        $serial = $g->serial ?: ($inv?->identificador_2 ?: ($inv?->serial ?: 'N/A'));
                        $traslado = $g->numero_traslado ?: ($inv?->num_traslado ?: 'N/A');
                        $fechaPort = $g->created_at ?? $g->fecha_creacion;

                        $rawPiezas = trim(implode(' / ', array_filter([$g->pieza_intervenida, $g->indique_pieza])));
                        $detallePiezaG = $this->formatearDetalleIntervencion($rawPiezas, $g->origen_pieza);

                        $partesG = [];
                        if (!empty($detallePiezaG['texto'])) {
                            $partesG[] = "Intervención: {$detallePiezaG['texto']}";
                        }
                        if (!empty($g->tipo_gestion)) {
                            $partesG[] = "Gestión: {$g->tipo_gestion}";
                        }
                        if (!empty($g->indique_fru)) {
                            $partesG[] = "FRU: {$g->indique_fru}";
                        }
                        if (!empty($g->diagnostico_laptop_intervenido)) {
                            $partesG[] = "Diag: {$g->diagnostico_laptop_intervenido}";
                        }
                        if (!empty($g->porque_solicita_garantia)) {
                            $partesG[] = "Garantía: {$g->porque_solicita_garantia}";
                        }
                        if (!empty($g->numero_ticket)) {
                            $partesG[] = "Ticket: {$g->numero_ticket}";
                        }
                        if (!empty($g->motivo_baja)) {
                            $partesG[] = "Baja: {$g->motivo_baja}";
                        }

                        $motivoBajaCompleto = trim(implode(' - ', array_filter([
                            $g->motivo_baja,
                            $g->descripcion_baja ?? null,
                        ])));

                        $escribirFila([
                            'PORT-' . $g->id,
                            $this->formatearFechaCsv($fechaPort),
                            'Diagnóstico Portátiles',
                            $g->nombre_analista ?: 'N/A',
                            $traslado,
                            $placa,
                            $serial,
                            $inv?->marca ?: 'N/A',
                            $inv?->modelo ?: 'N/A',
                            $g->tipo_gestion ?: 'Diagnóstico',
                            $g->estado_actual_equipo ?: 'N/A',
                            $g->estado_final_equipo ?: ($g->estado_actual_equipo ?: 'N/A'),
                            !empty($partesG) ? implode(' | ', $partesG) : 'Diagnóstico Portátil',
                            $detallePiezaG['componente'] ?: ($rawPiezas ?: 'Sin cambio de pieza'),
                            $detallePiezaG['origen'] ?: 'N/A',
                            $g->indique_fru ?: 'N/A',
                            $g->energiza ?: 'N/A',
                            $g->da_video ?: 'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            $g->realizo_test_lenovo ?: 'N/A',
                            $g->garantia ?: 'N/A',
                            $g->porque_solicita_garantia ?: '',
                            $g->numero_ticket ?: '',
                            $g->serial_disco ?: '',
                            $g->diagnostico_laptop_intervenido ?: '',
                            '',
                            $motivoBajaCompleto,
                            '',
                            $g->foto_ruta ?: '',
                        ]);
                    }
                });
            }

            // 4. MÓDULO MONITORES (monitores_registros)
            if ($incluirMonitores && Schema::hasTable('monitores_registros')) {
                $qMon = MonitorRegistro::query();
                if ($filtroAnalistaNombre) {
                    $qMon->where('nombre_analista', $filtroAnalistaNombre);
                }
                if ($inicioStr && $finStr) {
                    $qMon->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$inicioStr, $finStr]);
                }
                $qMon->orderByDesc('id')->chunk(1000, function ($chunk) use ($escribirFila, $invMapGlobal) {
                    foreach ($chunk as $m) {
                        $inv = $this->buscarEnMapaInventario($invMapGlobal, [$m->placa, $m->serial]);
                        $placa = $m->placa ?: ($inv?->identificador_1 ?: ($inv?->placa_id ?: 'N/A'));
                        $serial = $m->serial ?: ($inv?->identificador_2 ?: ($inv?->serial ?: 'N/A'));
                        $traslado = $m->numero_traslado ?: ($inv?->num_traslado ?: 'N/A');

                        $energizaStr = $m->energiza === null ? 'N/A' : ($m->energiza ? 'Si' : 'No');
                        $videoStr = $m->da_video === null ? 'N/A' : ($m->da_video ? 'Si' : 'No');
                        $obsCompleta = trim(implode(' | ', array_filter([$m->motivo_novedad, $m->observaciones])));

                        $escribirFila([
                            'MON-' . $m->id,
                            $this->formatearFechaCsv($m->fecha_ingreso ?? $m->created_at),
                            'Monitores',
                            $m->nombre_analista ?: 'N/A',
                            $traslado,
                            $placa,
                            $serial,
                            $inv?->marca ?: 'N/A',
                            $inv?->modelo ?: 'N/A',
                            ucfirst((string) ($m->tipo_gestion ?: 'Diagnóstico')),
                            ucfirst((string) ($m->estado_actual ?: 'N/A')),
                            ucfirst((string) ($m->estado_actual ?: 'N/A')),
                            'Reacondicionamiento Monitor: ' . ucfirst((string) $m->tipo_gestion) . ($obsCompleta ? " | {$obsCompleta}" : ''),
                            'Sin cambio de pieza',
                            'N/A',
                            'N/A',
                            $energizaStr,
                            $videoStr,
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            'N/A',
                            strcasecmp((string) $m->estado_actual, 'garantia') === 0 ? 'Aplica' : 'N/A',
                            '',
                            '',
                            '',
                            $obsCompleta,
                            '',
                            strcasecmp((string) $m->estado_actual, 'baja') === 0 ? ($m->motivo_novedad ?: 'Baja') : '',
                            '',
                            '',
                        ]);
                    }
                });
            }

            // 5. MÓDULO DIADEMAS POR LOTE (diademas_lotes + diademas_items)
            if ($incluirDiademas && Schema::hasTable('diademas_lotes')) {
                $qDia = DiademaLote::query()->with('items');
                if ($filtroAnalistaNombre) {
                    $qDia->where('nombre_analista', $filtroAnalistaNombre);
                }
                if ($inicioStr && $finStr) {
                    $qDia->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$inicioStr, $finStr]);
                }
                $qDia->orderByDesc('id')->chunk(200, function ($chunk) use ($escribirFila) {
                    foreach ($chunk as $lote) {
                        $fechaLote = $this->formatearFechaCsv($lote->fecha_ingreso ?? $lote->created_at);
                        $resumenLote = "Lote #{$lote->id} ({$lote->total_unidades} uds: {$lote->total_funcionales} F / {$lote->total_garantia} G / {$lote->total_baja} B)";

                        if ($lote->items && $lote->items->isNotEmpty()) {
                            foreach ($lote->items as $item) {
                                $obsItem = trim(implode(' | ', array_filter([$item->motivo, $lote->observaciones])));
                                $escribirFila([
                                    'DIA-' . $lote->id . '-' . $item->id,
                                    $fechaLote,
                                    'Diademas',
                                    $lote->nombre_analista ?: 'N/A',
                                    $lote->numero_traslado ?: 'N/A',
                                    $item->identificador ?: 'N/A',
                                    $item->identificador ?: 'N/A',
                                    $item->marca_modelo ?: 'Diadema',
                                    $item->marca_modelo ?: 'N/A',
                                    'Recepción por Lote',
                                    ucfirst((string) ($item->estado ?: 'N/A')),
                                    ucfirst((string) ($item->estado ?: 'N/A')),
                                    "{$resumenLote}" . ($obsItem ? " | {$obsItem}" : ''),
                                    'Sin cambio de pieza',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    'N/A',
                                    strcasecmp((string) $item->estado, 'garantia') === 0 ? 'Aplica' : 'N/A',
                                    strcasecmp((string) $item->estado, 'garantia') === 0 ? ($item->motivo ?: '') : '',
                                    '',
                                    '',
                                    $obsItem,
                                    '',
                                    strcasecmp((string) $item->estado, 'baja') === 0 ? ($item->motivo ?: 'Baja') : '',
                                    '',
                                    '',
                                ]);
                            }
                        } else {
                            $escribirFila([
                                'DIA-LOTE-' . $lote->id,
                                $fechaLote,
                                'Diademas',
                                $lote->nombre_analista ?: 'N/A',
                                $lote->numero_traslado ?: 'N/A',
                                "Lote #{$lote->id}",
                                $lote->numero_traslado ?: 'N/A',
                                'Diadema',
                                'N/A',
                                'Recepción por Lote',
                                'Completado',
                                'Completado',
                                $resumenLote,
                                'Sin cambio de pieza',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                'N/A',
                                '',
                                '',
                                '',
                                $lote->observaciones ?: '',
                                '',
                                '',
                                '',
                                '',
                            ]);
                        }
                    }
                });
            }
        });
    }

    /**
     * Construye un índice liviano en memoria de inventario_general (marca, modelo, placa, serial, traslado)
     * en una sola lectura secuencial, evitando escaneos repetidos y conflictos de collation en MySQL.
     */
    private function construirMapaInventarioLiviano(): array
    {
        $mapa = [];
        $rows = DB::table('inventario_general')
            ->select(['placa_id', 'serial', 'identificador_1', 'identificador_2', 'marca', 'modelo', 'num_traslado'])
            ->orderBy('id', 'asc')
            ->cursor();

        foreach ($rows as $inv) {
            foreach (['placa_id', 'serial', 'identificador_1', 'identificador_2'] as $campo) {
                $val = strtoupper(trim((string) ($inv->$campo ?? '')));
                if ($val !== '') {
                    $mapa[$val] = $inv;
                }
            }
        }

        return $mapa;
    }

    private function buscarEnMapaInventario(array $mapa, array $valores): ?object
    {
        if (empty($mapa)) {
            return null;
        }
        foreach ($valores as $val) {
            $val = trim((string) $val);
            if ($val === '') {
                continue;
            }
            foreach ($this->expandirVariantesIdentificador($val) as $variante) {
                $key = strtoupper($variante);
                if (isset($mapa[$key])) {
                    return $mapa[$key];
                }
            }
        }
        return null;
    }

    private function expandirVariantesIdentificador(string $valor): array
    {
        $valor = trim($valor);
        if ($valor === '') {
            return [];
        }
        $variantes = [$valor];
        if (preg_match('/^B([0-9]+)$/i', $valor, $m)) {
            $variantes[] = $m[1];
            $variantes[] = 'BR' . $m[1];
        } elseif (preg_match('/^BR([0-9]+)$/i', $valor, $m)) {
            $variantes[] = $m[1];
            $variantes[] = 'B' . $m[1];
        } elseif (ctype_digit($valor)) {
            $variantes[] = 'B' . $valor;
            $variantes[] = 'BR' . $valor;
        }
        return array_values(array_unique($variantes));
    }

    private function formatearFechaCsv($fecha): string
    {
        if (empty($fecha)) {
            return '';
        }
        try {
            $carbon = ($fecha instanceof Carbon) ? $fecha->copy() : Carbon::parse((string) $fecha, 'America/Bogota');
            return $carbon->setTimezone('America/Bogota')->format('d/m/Y H:i:s');
        } catch (\Throwable $e) {
            return (string) $fecha;
        }
    }

    /**
     * Interpreta y desglosa cualquier intervención técnica de hardware (Pila de BIOS, Disco, RAM, ambas cosas, etc.)
     * Retorna un array con ['texto', 'componente', 'origen']
     */
    private function formatearDetalleIntervencion(?string $rawIntervencion, ?string $origenPieza = null): array
    {
        $raw = trim((string) $rawIntervencion);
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
        } elseif ($hasDisco && $hasRam) {
            $componente = 'Disco Duro / SSD y Memoria RAM (Ambas cosas)';
        } elseif ($hasDisco && $hasPila) {
            $componente = 'Disco Duro / SSD y Pila de BIOS';
        } elseif ($hasRam && $hasPila) {
            $componente = 'Memoria RAM y Pila de BIOS';
        } elseif ($hasDisco) {
            $componente = 'Disco Duro / SSD';
        } elseif ($hasRam) {
            $componente = 'Memoria RAM';
        } elseif ($hasPila) {
            $componente = 'Pila de BIOS';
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
