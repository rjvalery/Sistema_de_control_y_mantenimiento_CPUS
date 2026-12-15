@extends('layouts.app')

@section('title', 'Dashboard Operativo y Control de Equipos')

@section('container_class', 'container-fluid px-0')

@section('styles')
<style>
    .kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 0.85rem;
    }

    /* Píldoras compactas de los 9 Estados Canónicos */
    .state-pill-btn {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 999px;
        padding: 0.42rem 0.85rem;
        transition: all 0.16s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        max-width: 100%;
    }
    .state-pill-btn:hover {
        background-color: #f8fafc;
        border-color: #94a3b8;
        transform: translateY(-1px);
        box-shadow: 0 3px 8px rgba(15, 23, 42, 0.06);
    }

    /* Ítems clicables de leyenda del pastel */
    .legend-module-btn {
        background: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 0.75rem;
        padding: 0.75rem 1rem;
        cursor: pointer;
        transition: all 0.18s ease;
    }
    .legend-module-btn:hover {
        background: #ffffff;
        border-color: #94a3b8;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
    }
    .legend-module-btn.selected.mod-cpu {
        border-color: #2563eb;
        background-color: #eff6ff;
    }
    .legend-module-btn.selected.mod-soplado {
        border-color: #10b981;
        background-color: #ecfdf5;
    }
    .legend-module-btn.selected.mod-portatiles {
        border-color: #f59e0b;
        background-color: #fffbeb;
    }

    .table-historial th {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.75rem 1rem;
        white-space: nowrap;
    }
    .table-historial td {
        font-size: 0.875rem;
        padding: 0.75rem 1rem;
        vertical-align: middle;
    }

    /* Escala responsive de la barra de filtro de fechas y Descargar Bitácora */
    .dash-filter-bar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 0.75rem;
        padding: 0.65rem;
    }
    .dash-filter-bar .dash-date-field {
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }
    .dash-filter-bar .dash-date-label {
        font-size: 0.78rem;
        font-weight: 600;
        color: #64748b;
        margin: 0;
        white-space: nowrap;
        min-width: 44px;
    }

    /* Celular (< 576px): táctil cómodo, sin desbordes */
    @media (max-width: 575.98px) {
        .dash-filter-bar {
            padding: 0.75rem;
        }
        .dash-filter-bar .form-control,
        .dash-filter-bar .btn {
            min-height: 38px;
            font-size: 0.875rem;
        }
    }

    /* Tablet (576px a 991.98px): 2 columnas para fechas y acciones alineadas */
    @media (min-width: 576px) and (max-width: 991.98px) {
        .dash-filter-bar {
            padding: 0.65rem 0.75rem;
        }
        .dash-filter-bar .form-control,
        .dash-filter-bar .btn {
            min-height: 34px;
            font-size: 0.82rem;
        }
    }

    /* Portátil (992px a 1399.98px): barra compacta y equilibrada */
    @media (min-width: 992px) and (max-width: 1399.98px) {
        .dash-filter-bar {
            padding: 0.4rem 0.6rem;
        }
        .dash-filter-bar .dash-date-label {
            min-width: auto;
            font-size: 0.74rem;
        }
        .dash-filter-bar input[type="date"] {
            width: 132px;
            font-size: 0.78rem;
            padding: 0.25rem 0.45rem;
        }
        .dash-filter-bar .btn {
            font-size: 0.78rem;
            padding: 0.28rem 0.65rem;
        }
    }

    /* Monitor amplio (>= 1400px): alineada a la derecha y proporcionada */
    @media (min-width: 1400px) {
        .dash-filter-bar {
            padding: 0.5rem 0.75rem;
            width: auto !important;
        }
        .dash-filter-bar .dash-date-label {
            min-width: auto;
        }
        .dash-filter-bar input[type="date"] {
            min-width: 145px;
            font-size: 0.84rem;
        }
        .dash-filter-bar .btn {
            font-size: 0.84rem;
            padding: 0.34rem 0.85rem;
        }
    }
</style>
@endsection

@section('content')
@php
    // Paleta semántica por módulo (Soplado = Verde #10b981, CPU = Azul #2563eb, Portátiles = Ámbar #f59e0b)
    $paletaModulos = [
        'cpu'        => ['hex' => '#2563eb', 'bg' => 'rgba(37, 99, 235, 0.12)', 'text' => '#2563eb'],
        'soplado'    => ['hex' => '#10b981', 'bg' => 'rgba(16, 185, 129, 0.14)', 'text' => '#059669'],
        'portatiles' => ['hex' => '#f59e0b', 'bg' => 'rgba(245, 158, 11, 0.14)', 'text' => '#d97706'],
    ];

    $lineasActivas = collect($lineas ?? [])
        ->reject(fn($l) => in_array($l['clave'], ['monitores', 'diademas']))
        ->map(function ($l) use ($paletaModulos) {
            $l['color_hex'] = $paletaModulos[$l['clave']]['hex'] ?? '#64748b';
            return $l;
        })
        ->values();

    $lineasConActividad = $lineasActivas
        ->filter(fn($l) => (int) ($l['total'] ?? 0) > 0)
        ->values();

    $estadosList = collect($estadosInventario ?? []);
    $totalInventarioCanonico = $estadosList->sum('cantidad');

    $exportParamsGlobal = array_filter([
        'modulo'      => 'todos',
        'fecha_desde' => request('fecha_desde'),
        'fecha_hasta' => request('fecha_hasta'),
    ], fn($v) => $v !== null && $v !== '');
@endphp

<div class="container-fluid px-0 px-md-1">

    {{-- CABECERA, FILTRO POR RANGO DE FECHAS Y DESCARGA DE BITÁCORA --}}
    <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-4">
        <div class="flex-shrink-0">
            <h1 class="h4 fw-bold text-dark mb-1">Dashboard Operativo</h1>
            <p class="text-muted small mb-0">
                <i class="far fa-calendar-alt me-1 text-primary"></i>
                Período consultado: <strong class="text-dark">{{ $labelPeriodo }}</strong>
            </p>
        </div>

        <form method="GET" action="{{ route('dashboard') }}" class="dash-filter-bar row g-2 align-items-center shadow-sm w-100 w-xl-auto m-0">
            @if(($modulo ?? 'todos') !== 'todos')
                <input type="hidden" name="modulo" value="{{ $modulo }}">
            @endif

            <div class="col-12 col-sm-6 col-lg-auto dash-date-field">
                <label for="fecha_desde" class="dash-date-label">Desde:</label>
                <input type="date"
                       id="fecha_desde"
                       name="fecha_desde"
                       class="form-control form-control-sm flex-grow-1"
                       value="{{ request('fecha_desde', $fechaDesde ? \Carbon\Carbon::parse($fechaDesde)->format('Y-m-d') : '') }}">
            </div>

            <div class="col-12 col-sm-6 col-lg-auto dash-date-field">
                <label for="fecha_hasta" class="dash-date-label">Hasta:</label>
                <input type="date"
                       id="fecha_hasta"
                       name="fecha_hasta"
                       class="form-control form-control-sm flex-grow-1"
                       value="{{ request('fecha_hasta', $fechaHasta ? \Carbon\Carbon::parse($fechaHasta)->format('Y-m-d') : '') }}">
            </div>

            @php $hayFechas = request()->filled('fecha_desde') || request()->filled('fecha_hasta'); @endphp

            <div class="{{ $hayFechas ? 'col-6' : 'col-12' }} col-sm-auto d-grid d-sm-flex">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold text-nowrap">
                    <i class="fas fa-filter me-1"></i> Filtrar
                </button>
            </div>

            @if($hayFechas)
                <div class="col-6 col-sm-auto d-grid d-sm-flex">
                    <a href="{{ route('dashboard', ($modulo ?? 'todos') !== 'todos' ? ['modulo' => $modulo] : []) }}"
                       class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center justify-content-center"
                       title="Limpiar filtro de fechas">
                        <i class="fas fa-undo me-1 d-sm-none"></i><span class="d-sm-none">Limpiar</span><i class="fas fa-undo d-none d-sm-inline"></i>
                    </a>
                </div>
            @endif

            <div class="col-12 col-sm-auto ms-sm-auto ms-lg-0 d-grid d-sm-flex">
                <a id="btnDescargarExcel"
                   href="{{ route('dashboard.exportar', $exportParamsGlobal) }}"
                   data-base-url="{{ route('dashboard.exportar') }}"
                   data-modulo="todos"
                   class="btn btn-success btn-sm fw-semibold text-nowrap d-inline-flex align-items-center justify-content-center"
                   title="Descargar bitácora consolidada (CPU, Soplado y Portátiles)">
                    <i class="fas fa-file-csv me-1"></i> Descargar Bitácora
                </a>
            </div>
        </form>
    </div>

    {{-- FILA 1: 3 KPIS EJECUTIVOS GLOBALES --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="kpi-card p-3 h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Total Intervenciones</span>
                        <h2 class="h3 fw-bold text-dark mt-1 mb-0">{{ number_format($totalIntervenciones) }}</h2>
                        <small class="text-muted">Registros operativos en el rango</small>
                    </div>
                    <div class="bg-primary bg-opacity-10 text-primary rounded-3 p-2 flex-shrink-0">
                        <i class="fas fa-chart-line fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="kpi-card p-3 h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Efectividad Inventario</span>
                        <h2 class="h3 fw-bold text-success mt-1 mb-0">{{ $statsInventario['porcentaje'] ?? 0 }}%</h2>
                        <small class="text-muted">{{ number_format($statsInventario['total_intervenidos_global'] ?? 0) }} equipos gestionados</small>
                    </div>
                    <div class="bg-success bg-opacity-10 text-success rounded-3 p-2 flex-shrink-0">
                        <i class="fas fa-check-double fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="kpi-card p-3 h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Analistas Activos</span>
                        <h2 class="h3 fw-bold text-dark mt-1 mb-0">{{ $analistasActivosHoy }} <span class="fs-6 text-muted fw-normal">/ {{ $totalAnalistas }}</span></h2>
                        <small class="text-muted">Con actividad en turno actual</small>
                    </div>
                    <div class="bg-info bg-opacity-10 text-info rounded-3 p-2 flex-shrink-0">
                        <i class="fas fa-users fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- FILA 2: ESTADOS CANÓNICOS DEL INVENTARIO EN PÍLDORAS INTERACTIVAS --}}
    @if($estadosList->isNotEmpty())
    <div class="kpi-card p-3 mb-4 shadow-sm">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 pb-2 mb-3 border-bottom">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-2 flex-shrink-0">
                    <i class="fas fa-project-diagram"></i>
                </span>
                <div>
                    <h2 class="h6 fw-bold text-dark mb-0">Estado del Inventario</h2>
                    <small class="text-muted">Toca cualquier estado para auditarlo en Inventario</small>
                </div>
            </div>
            <span class="badge bg-light text-dark border px-3 py-2 rounded-pill align-self-start align-self-sm-center">
                Total inventario: <strong class="text-primary" id="totalEstadosCanonicos">{{ number_format($totalInventarioCanonico) }}</strong>
            </span>
        </div>

        <div class="d-flex flex-wrap gap-2" id="gridEstadosCanonicos">
            @foreach($estadosList as $st)
                @php
                    $colorRaw = (string) ($st['color'] ?? 'secondary');
                    $dotColor = str_starts_with($colorRaw, '#')
                        ? $colorRaw
                        : match($colorRaw) {
                            'sky', 'info'       => '#0284c7',
                            'amber', 'warning'  => '#d97706',
                            'green', 'success'  => '#16a34a',
                            'indigo', 'primary' => '#4f46e5',
                            'red', 'danger'     => '#dc2626',
                            default             => '#64748b',
                        };
                @endphp
                <a href="{{ $st['url'] }}"
                   class="state-pill-btn text-decoration-none"
                   data-estado-canonico="{{ $st['estado'] }}"
                   title="Ver {{ $st['label'] }} en Inventario">
                    <span class="rounded-circle d-inline-block flex-shrink-0" style="width: 8px; height: 8px; background-color: {{ $dotColor }};"></span>
                    <span class="small fw-medium text-secondary">{{ $st['label'] }}</span>
                    <span class="badge bg-light text-dark border rounded-pill fw-bold state-counter">
                        {{ number_format($st['cantidad']) }}
                    </span>
                </a>
            @endforeach
        </div>
    </div>
    @endif

    {{-- FILA 3: GRÁFICO DE PASTEL PROTAGONISTA A ANCHO COMPLETO --}}
    <div class="kpi-card p-3 p-md-4 mb-4 shadow-sm">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
            <div>
                <h2 class="h5 fw-bold text-dark mb-0">Distribución por Línea Técnica</h2>
                <small class="text-muted">Haz clic en cualquier porción del pastel o módulo para desplegar el detalle por analista</small>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if(($modulo ?? 'todos') !== 'todos')
                    @php $colorBadgeActivo = $paletaModulos[$modulo]['hex'] ?? '#2563eb'; @endphp
                    <span class="badge text-white" style="background-color: {{ $colorBadgeActivo }};">
                        Módulo: {{ strtoupper($modulo) }}
                    </span>
                @else
                    <span class="badge bg-light text-secondary border">Todos los módulos</span>
                @endif
                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">
                    Total atendido: <strong class="text-primary">{{ number_format($totalIntervenciones) }}</strong>
                </span>
            </div>
        </div>

        @if($lineasConActividad->isNotEmpty())
            <div class="row align-items-center g-4 py-2">
                <div class="col-12 col-lg-6">
                    <div class="position-relative mx-auto" style="width: 100%; max-width: 340px; height: 270px;">
                        <canvas id="graficoPastelModulos"></canvas>
                    </div>
                </div>
                <div class="col-12 col-lg-6">
                    <div class="d-flex flex-column gap-2">
                        @foreach($lineasConActividad as $l)
                            @php
                                $esSeleccionado = (($modulo ?? 'todos') === $l['clave']);
                                $estilo = $paletaModulos[$l['clave']] ?? ['hex' => '#64748b', 'bg' => '#f1f5f9', 'text' => '#475569'];
                            @endphp
                            <div class="legend-module-btn mod-{{ $l['clave'] }} {{ $esSeleccionado ? 'selected' : '' }}"
                                 onclick="toggleModuloHistorial('{{ $l['clave'] }}')">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <div class="d-flex align-items-center gap-3 min-w-0">
                                        <span class="rounded-circle d-inline-block flex-shrink-0" style="width: 14px; height: 14px; background-color: {{ $estilo['hex'] }};"></span>
                                        <div class="text-truncate">
                                            <div class="fw-bold text-dark text-truncate">{{ $l['nombre'] }}</div>
                                            <small class="text-muted">{{ number_format($l['total']) }} {{ $l['etiqueta_unicos'] }} atendidos</small>
                                        </div>
                                    </div>
                                    <span class="badge rounded-pill fs-6 px-3 py-1 flex-shrink-0" style="background-color: {{ $estilo['bg'] }}; color: {{ $estilo['text'] }};">
                                        {{ $l['participacion'] }}%
                                    </span>
                                </div>
                                @if (!empty($l['meta_activa']) && !empty($l['meta_periodo']))
                                    @php
                                        $semBar = match($l['semaforo'] ?? 'danger') {
                                            'success' => 'bg-success',
                                            'warning' => 'bg-warning',
                                            default   => 'bg-danger',
                                        };
                                    @endphp
                                    <div class="mt-2 pt-2 border-top">
                                        <div class="d-flex justify-content-between align-items-center text-muted mb-1" style="font-size: 0.72rem;">
                                            <span>{{ number_format((int) $l['total']) }} / {{ number_format((int) $l['meta_periodo']) }} meta</span>
                                            <strong class="text-dark">{{ $l['cumplimiento_pct'] }}%</strong>
                                        </div>
                                        <div class="progress" style="height: 5px; background-color: #e2e8f0;">
                                            <div class="progress-bar {{ $semBar }}" role="progressbar" style="width: {{ min(100, (float) $l['cumplimiento_pct']) }}%;"></div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @else
            <div class="text-center py-5 px-3 text-muted bg-light bg-opacity-50 rounded-3 border border-dashed">
                <i class="fas fa-chart-pie fa-2x mb-2 opacity-50 d-block"></i>
                <div class="fw-semibold text-dark mb-1">Sin actividad registrada en este período</div>
                <small>No hay registros en ninguna línea técnica (Diagnóstico CPU, Soplado o Portátiles) para el rango de fechas consultado.</small>
            </div>
        @endif
    </div>

    {{-- FILA 4: PRODUCCIÓN POR ANALISTA BAJO DEMANDA (SOLO CON REGISTROS > 0) --}}
    @if(($modulo ?? 'todos') !== 'todos')
        @php
            $lineaActiva = $lineasActivas->firstWhere('clave', $modulo);
            $listaAnalistas = collect($produccionPorAnalista ?? []);
            $totalModulo = $listaAnalistas->sum('total');
            $colorTema = $paletaModulos[$modulo]['hex'] ?? '#2563eb';
            $bgTema = $paletaModulos[$modulo]['bg'] ?? 'rgba(37, 99, 235, 0.12)';
            $textTema = $paletaModulos[$modulo]['text'] ?? '#2563eb';
        @endphp

        <div id="seccionHistorialModulo" class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-header bg-white py-3 px-3 px-md-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 border-bottom">
                <div>
                    <h3 class="h6 fw-bold text-dark mb-0">
                        Producción por Analista — {{ $lineaActiva['nombre'] ?? strtoupper($modulo) }}
                    </h3>
                    <small class="text-muted">
                        Solo analistas con registros en el período ({{ number_format($totalModulo) }} unidades en total)
                    </small>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" onclick="toggleModuloHistorial('todos')" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-times me-1"></i> Ocultar
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover table-historial mb-0">
                    <thead>
                        <tr>
                            <th>Analista</th>
                            <th class="text-center">Cantidad Realizada</th>
                            <th style="min-width: 180px; width: 30%;">Participación en el Módulo</th>
                            <th class="text-end">Cumplimiento Meta</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($listaAnalistas as $item)
                            @php
                                $pct = $totalModulo > 0 ? round(($item->total / $totalModulo) * 100, 1) : 0;
                                $badgeMeta = match($item->semaforo ?? 'danger') {
                                    'success' => 'bg-success-subtle text-success border border-success-subtle',
                                    'warning' => 'bg-warning-subtle text-dark border border-warning-subtle',
                                    default   => 'bg-danger-subtle text-danger border border-danger-subtle',
                                };
                            @endphp
                            <tr>
                                <td class="fw-semibold text-dark">
                                    <i class="fas fa-user-check me-2" style="color: {{ $textTema }};"></i> {{ $item->analista }}
                                </td>
                                <td class="text-center">
                                    <span class="badge fs-6 fw-bold px-3 py-1" style="background-color: {{ $bgTema }}; color: {{ $textTema }};">
                                        {{ number_format($item->total) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height: 8px;">
                                            <div class="progress-bar" style="width: {{ $pct }}%; background-color: {{ $colorTema }};"></div>
                                        </div>
                                        <span class="small fw-semibold text-muted" style="min-width: 45px;">{{ $pct }}%</span>
                                    </div>
                                </td>
                                <td class="text-end">
                                    @if (!empty($item->meta_activa) && !empty($item->meta_analista))
                                        <span class="badge {{ $badgeMeta }}">
                                            {{ number_format((int) $item->total) }} / {{ number_format((int) $item->meta_analista) }} ({{ $item->cumplimiento_pct }}%)
                                        </span>
                                    @else
                                        <span class="text-muted small">Sin meta</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">
                                    <i class="fas fa-user-slash fa-2x mb-2 d-block opacity-50"></i>
                                    Ningún analista registró unidades en este módulo durante el rango seleccionado.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const moduloActual = @json($modulo ?? 'todos');
    const lineasData = @json($lineasConActividad);

    function toggleModuloHistorial(nuevoModulo) {
        const url = new URL(window.location.href);
        if (nuevoModulo === 'todos' || nuevoModulo === moduloActual) {
            url.searchParams.delete('modulo');
        } else {
            url.searchParams.set('modulo', nuevoModulo);
        }
        url.searchParams.delete('page');
        window.location.href = url.toString();
    }

    function actualizarTarjetasEstadosCanonicos(estados) {
        if (!Array.isArray(estados)) return;
        let sumaTotal = 0;
        estados.forEach(item => {
            const cant = Number(item.cantidad) || 0;
            sumaTotal += cant;
            const pill = document.querySelector(`[data-estado-canonico="${item.estado}"]`);
            if (pill) {
                const counter = pill.querySelector('.state-counter');
                if (counter) counter.textContent = cant.toLocaleString('es-CO');
                if (item.url) pill.setAttribute('href', item.url);
            }
        });
        const totalEl = document.getElementById('totalEstadosCanonicos');
        if (totalEl) totalEl.textContent = sumaTotal.toLocaleString('es-CO');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const ctx = document.getElementById('graficoPastelModulos');
        if (ctx && typeof Chart !== 'undefined' && Array.isArray(lineasData) && lineasData.length > 0) {
            const labels = lineasData.map(l => l.nombre);
            const valores = lineasData.map(l => Number(l.total) || 0);
            const claves = lineasData.map(l => l.clave);
            const colores = lineasData.map(l => l.color_hex || '#64748b');

            new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: valores,
                        backgroundColor: colores,
                        borderWidth: 3,
                        borderColor: '#ffffff',
                        hoverOffset: 10
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    onClick: (_, elements) => {
                        if (elements.length > 0) {
                            const idx = elements[0].index;
                            if (claves[idx]) toggleModuloHistorial(claves[idx]);
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            padding: 10,
                            callbacks: {
                                label: function(context) {
                                    const val = context.parsed || 0;
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0;
                                    return ` ${context.label}: ${val} equipos (${pct}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        const secHist = document.getElementById('seccionHistorialModulo');
        if (secHist) {
            secHist.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        const sincronizarEnlaceExport = () => {
            const btn = document.getElementById('btnDescargarExcel');
            if (!btn || !btn.dataset.baseUrl) return;
            const fDesde = document.getElementById('fecha_desde')?.value?.trim() || '';
            const fHasta = document.getElementById('fecha_hasta')?.value?.trim() || '';
            const url = new URL(btn.dataset.baseUrl, window.location.origin);
            url.searchParams.set('modulo', 'todos');
            if (fDesde) url.searchParams.set('fecha_desde', fDesde);
            if (fHasta) url.searchParams.set('fecha_hasta', fHasta);
            btn.setAttribute('href', url.toString());
        };

        document.getElementById('fecha_desde')?.addEventListener('change', sincronizarEnlaceExport);
        document.getElementById('fecha_hasta')?.addEventListener('change', sincronizarEnlaceExport);
        document.getElementById('btnDescargarExcel')?.addEventListener('click', sincronizarEnlaceExport);
        sincronizarEnlaceExport();
    });
</script>
@endsection
