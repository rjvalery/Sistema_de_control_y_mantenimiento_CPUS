@extends('layouts.app')

@section('title', 'Módulo de Inventario General')
@section('container_class', 'container-fluid px-3 px-xl-4 py-2')

@section('styles')
<style>
    .table-inventario-sticky thead th {
        position: sticky;
        top: 0;
        z-index: 2;
    }
    .estado-chip-rapido {
        font-size: 0.78rem;
        font-weight: 600;
        border-radius: 999px;
        padding: 0.32rem 0.75rem;
        transition: all 0.15s ease;
    }
    .estado-chip-rapido:hover {
        transform: translateY(-1px);
    }
    .badge-estado-legible {
        font-size: 0.76rem;
        font-weight: 700;
        letter-spacing: 0.01em;
        padding: 0.35rem 0.65rem;
    }
</style>
@endsection

@section('content')
<div class="row">
    <div class="col-12">

        <!-- ENCABEZADO -->
        <div class="mb-3 pb-2 border-bottom">
            <h1 class="h4 fw-bold text-dark mb-1">
                <i class="fa-solid fa-boxes-stacked text-primary me-2"></i>Inventario General
            </h1>
            <p class="text-muted small mb-0">
                Consulta, filtrado por estado canónico y trazabilidad del parque de equipos.
            </p>
        </div>

        <!-- TABLA DE REGISTROS -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="card-title fw-bold mb-0 text-dark">
                            <i class="fa-solid fa-table-list text-primary me-2"></i>Listado de Equipos
                            <span class="badge bg-primary ms-1">
                                {{ (!empty($filtro) || !empty($estado) || !empty($traslado) || !empty($busqueda)) ? number_format($totalFiltrados) . ' de ' . number_format($totalRegistros) : number_format($totalRegistros) . ' únicos' }}
                            </span>
                        </h5>
                    </div>
                </div>

                @if (!empty($estado))
                    @php
                        $estadoFiltroEnum = \App\Enums\EstadoActivo::tryFrom($estado) ?? \App\Enums\EstadoActivo::normalizar($estado);
                        $badgeFiltro = $estadoFiltroEnum->badgeClass();
                    @endphp
                    <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3">
                        <div class="d-flex align-items-center gap-2 small">
                            <i class="fa-solid fa-filter text-primary"></i>
                            <span class="text-muted">Filtrando por estado canónico:</span>
                            <span class="badge badge-estado-legible {{ $badgeFiltro }}">{{ $estadoLabel ?? $estadoFiltroEnum->label() }}</span>
                            <span class="text-muted">({{ number_format($totalFiltrados) }} equipos únicos)</span>
                        </div>
                        <a href="{{ route('inventario.index') }}" class="btn btn-sm btn-outline-secondary fw-semibold">
                            <i class="fa-solid fa-list me-1"></i>Ver todos
                        </a>
                    </div>
                @endif

                <form method="GET" action="{{ route('inventario.index') }}" class="row g-2 align-items-center border-top pt-3">
                    <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                        <select name="estado" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">Todos los Estados</option>
                            @foreach ($estadosDisponibles ?? \App\Enums\EstadoActivo::cases() as $est)
                                <option value="{{ $est->value }}" {{ (isset($estado) && strcasecmp($estado, $est->value) === 0) ? 'selected' : '' }}>
                                    {{ $est->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                        <select name="filtro" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">Intervención: Todos</option>
                            <option value="agregados" {{ ($filtro === 'agregados') ? 'selected' : '' }}>Ya agregados ({{ number_format((int) ($statsInventario['totalIntervenidos'] ?? 0)) }})</option>
                            <option value="pendientes" {{ ($filtro === 'pendientes') ? 'selected' : '' }}>Pendientes ({{ number_format((int) ($statsInventario['totalPendientes'] ?? 0)) }})</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                        <select name="traslado" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">Todos los traslados</option>
                            <option value="sin_traslado" {{ ($traslado === 'sin_traslado') ? 'selected' : '' }}>Sin Traslado</option>
                            @foreach ($trasladosDisponibles as $t => $count)
                                <option value="{{ $t }}" {{ ($traslado === $t) ? 'selected' : '' }}>Traslado {{ $t }}</option>
                            @endforeach
                            @if (!empty($traslado) && $traslado !== 'sin_traslado' && !array_key_exists($traslado, $trasladosDisponibles))
                                <option value="{{ $traslado }}" selected>Traslado {{ $traslado }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="col-6 col-sm-6 col-md-3 col-lg-1">
                        <select name="limite" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="50" {{ ($limite === 50) ? 'selected' : '' }}>50</option>
                            <option value="100" {{ ($limite === 100) ? 'selected' : '' }}>100</option>
                            <option value="250" {{ ($limite === 250) ? 'selected' : '' }}>250</option>
                            <option value="500" {{ ($limite === 500) ? 'selected' : '' }}>500</option>
                            <option value="1000" {{ ($limite === 1000) ? 'selected' : '' }}>1000</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                            <input type="text" name="buscar" class="form-control form-control-sm" placeholder="Buscar Placa, Serial o Modelo..." value="{{ $busqueda }}">
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn btn-secondary btn-sm flex-fill fw-semibold">
                            <i class="fa-solid fa-filter me-1"></i> Filtrar
                        </button>
                        @if (!empty($busqueda) || !empty($filtro) || !empty($estado) || !empty($traslado) || $limite !== 250)
                            <a href="{{ route('inventario.index') }}" class="btn btn-outline-danger btn-sm" title="Restablecer">
                                <i class="fa-solid fa-xmark"></i>
                            </a>
                        @endif
                    </div>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 65vh; overflow-y: auto; overflow-x: auto;">
                    <table class="table table-hover table-striped align-middle mb-0 text-nowrap table-inventario-sticky">
                        <thead class="table-dark">
                            <tr>
                                <th class="ps-3">ID</th>
                                <th>Traslado</th>
                                <th>Placa</th>
                                <th>Serial</th>
                                <th>Ref. Principal</th>
                                <th>Descripción</th>
                                <th>Ubicación</th>
                                <th>Estatus</th>
                                <th>Intervenido en Sistema</th>
                                <th>Observaciones</th>
                                <th class="text-end pe-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($registros as $r)
                                @php
                                    $estadoEnum = \App\Enums\EstadoActivo::tryFrom((string) $r->estado) ?? \App\Enums\EstadoActivo::normalizar((string) $r->estado);
                                @endphp
                                <tr>
                                    <td class="ps-3 text-muted">{{ $r->id }}</td>
                                    <td>
                                        @if (!empty($r->num_traslado))
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold">
                                                <i class="fa-solid fa-truck-ramp-box me-1"></i>{{ $r->num_traslado }}
                                            </span>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                    <td><strong>{{ $r->identificador_1 ?: ($r->placa_id ?: '—') }}</strong></td>
                                    <td><code>{{ $r->identificador_2 ?: ($r->serial ?: '—') }}</code></td>
                                    <td>{{ $r->ref_principal ?: ($r->modelo ?: '—') }}</td>
                                    <td><span class="badge bg-secondary">{{ $r->descripcion ?: ($r->tipo_equipo ?: '—') }}</span></td>
                                    <td>{{ $r->ubicacion_origen ?: ($r->ubicacion ?: '—') }}</td>
                                    <td>
                                        <span class="badge badge-estado-legible {{ $estadoEnum->badgeClass() }}">
                                            {{ $estadoEnum->label() }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($r->intervenido)
                                            <div>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold">
                                                    <i class="fa-solid fa-circle-check me-1"></i>{{ $r->modulo_intervencion ?: 'Agregado al Sistema' }}
                                                </span>
                                                @if (!empty($r->analista_intervencion))
                                                    <div class="small text-muted mt-1">
                                                        <i class="fa-solid fa-user-check me-1 text-primary"></i>{{ $r->analista_intervencion }}
                                                    </div>
                                                @endif
                                                @if (!empty($r->fecha_intervencion))
                                                    <div class="small text-muted">
                                                        <i class="fa-solid fa-calendar-day me-1"></i>{{ date('d/m/Y H:i', strtotime($r->fecha_intervencion)) }}
                                                    </div>
                                                @endif
                                            </div>
                                        @else
                                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle">
                                                <i class="fa-solid fa-hourglass-start me-1"></i>Pendiente
                                            </span>
                                        @endif
                                    </td>
                                    <td class="small text-muted" style="max-width: 180px; overflow: hidden; text-overflow: ellipsis;">
                                        {{ $r->observaciones ?: '—' }}
                                    </td>
                                    <td class="text-end pe-3">
                                        <a href="{{ route('inventario.show', $r->id) }}" class="btn btn-sm btn-outline-primary" title="Ver Detalles">
                                            <i class="fa-solid fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="text-center text-muted py-5">
                                        <i class="fa-solid fa-magnifying-glass display-6 text-muted mb-3 d-block"></i>
                                        No se encontraron registros de inventario con los criterios seleccionados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($registros->count() > 0)
                <div class="card-footer bg-light py-2 px-3 d-flex flex-wrap justify-content-between align-items-center">
                    <small class="text-muted">
                        Mostrando <strong>{{ number_format($registros->count()) }}</strong> de <strong>{{ number_format($totalFiltrados) }}</strong> registros coincidentes
                    </small>
                    <div class="mt-2 mt-sm-0">
                        {{ $registros->links('pagination::bootstrap-5') }}
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
