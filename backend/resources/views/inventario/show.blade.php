@extends('layouts.app')

@section('title', 'Detalle del Equipo en Inventario')
@section('container_class', 'container-fluid px-3 px-xl-4 py-3')

@section('styles')
<style>
    .badge-estado-legible {
        font-size: 0.82rem;
        font-weight: 700;
        padding: 0.4rem 0.75rem;
    }
    .timeline-item {
        border-left: 3px solid #cbd5e1;
        padding-left: 1rem;
        position: relative;
    }
    .timeline-item::before {
        content: '';
        position: absolute;
        left: -7px;
        top: 0.35rem;
        width: 11px;
        height: 11px;
        border-radius: 50%;
        background-color: #2563eb;
        border: 2px solid #ffffff;
    }
</style>
@endsection

@section('content')
@php
    $estadoEnumShow = $estadoActual ?? (\App\Enums\EstadoActivo::tryFrom((string) $equipo->estado) ?? \App\Enums\EstadoActivo::normalizar((string) $equipo->estado));
@endphp
<div class="row justify-content-center g-4">
    <div class="col-12 col-lg-8">
        {{-- Ficha del activo --}}
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="card-title fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-laptop-code text-primary me-2"></i>Detalle de Equipo en Inventario
                </h5>
                <a href="{{ route('inventario.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fa-solid fa-arrow-left me-1"></i>Volver a Inventario
                </a>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Identificador 1 (Placa)</label>
                        <div class="p-3 bg-light rounded border fw-semibold">{{ $equipo->identificador_1 ?: ($equipo->placa_id ?: '—') }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Identificador 2 (Serial)</label>
                        <div class="p-3 bg-light rounded border"><code>{{ $equipo->identificador_2 ?: ($equipo->serial ?: '—') }}</code></div>
                    </div>
                    <div class="col-md-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Traslado</label>
                        <div class="p-3 bg-light rounded border">{{ $equipo->num_traslado ?: '—' }}</div>
                    </div>
                    <div class="col-md-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Modelo / Referencia</label>
                        <div class="p-3 bg-light rounded border">{{ $equipo->ref_principal ?: ($equipo->modelo ?: '—') }}</div>
                    </div>
                    <div class="col-md-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Ubicación</label>
                        <div class="p-3 bg-light rounded border">{{ $equipo->ubicacion_origen ?: ($equipo->ubicacion ?: '—') }}</div>
                    </div>

                    <div class="col-12">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Estado Canónico Actual (Máquina de Estados)</label>
                        <div class="p-3 bg-light rounded border d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="badge badge-estado-legible {{ $estadoEnumShow->badgeClass() }}">
                                    {{ $estadoEnumShow->label() }}
                                </span>
                                @if ($equipo->intervenido)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="fa-solid fa-circle-check me-1"></i>{{ $equipo->modulo_intervencion ?: 'Intervenido' }}
                                    </span>
                                @endif
                            </div>
                            <div class="small text-muted">
                                @if (!empty($equipo->analista_intervencion))
                                    <i class="fa-solid fa-user-check me-1 text-primary"></i>{{ $equipo->analista_intervencion }}
                                @endif
                                @if (!empty($equipo->fecha_intervencion))
                                    <span class="ms-2"><i class="fa-regular fa-clock me-1"></i>{{ date('d/m/Y H:i', strtotime($equipo->fecha_intervencion)) }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="text-muted small fw-bold text-uppercase mb-1">Observaciones Base</label>
                        <div class="p-3 bg-light rounded border">{{ $equipo->observaciones ?: 'Sin observaciones.' }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Cambio de estado administrativo (solo Admin, vía MaquinaEstadosService) --}}
        @if (!empty($esAdmin))
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-shield-halved text-primary me-2"></i>Transición Administrativa de Estado
                </h6>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="{{ route('inventario.actualizar_estado', $equipo->id) }}" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-12 col-md-6">
                        <label for="nuevo_estado" class="form-label small fw-semibold text-muted mb-1">Nuevo Estado Canónico</label>
                        <select name="nuevo_estado" id="nuevo_estado" class="form-select form-select-sm" required>
                            @foreach ($estadosDisponibles ?? \App\Enums\EstadoActivo::cases() as $estOpt)
                                @if ($estOpt !== \App\Enums\EstadoActivo::PENDIENTE_SOPLADO)
                                    <option value="{{ $estOpt->value }}" {{ $estadoEnumShow === $estOpt ? 'selected' : '' }}>
                                        {{ $estOpt->label() }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                        <div class="form-text small">Pendiente Soplado solo puede asignarse desde Diagnóstico CPU.</div>
                    </div>
                    <div class="col-12 col-md-3">
                        @if ($estadoEnumShow === \App\Enums\EstadoActivo::BAJA)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" id="forzar_admin" name="forzar_admin">
                                <label class="form-check-label small fw-semibold text-danger" for="forzar_admin">
                                    Forzar salida de Baja
                                </label>
                            </div>
                        @endif
                    </div>
                    <div class="col-12 col-md-3 d-grid">
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="fa-solid fa-arrows-rotate me-1"></i>Aplicar Estado
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        {{-- Historial de Trazabilidad e Intervenciones Vinculadas --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-clock-rotate-left text-primary me-2"></i>Historial de Trazabilidad e Intervenciones
                </h6>
                <span class="badge bg-light text-dark border">{{ count($timeline ?? []) }} eventos</span>
            </div>
            <div class="card-body p-4">
                @if (!empty($timeline))
                    <div class="d-flex flex-column gap-3">
                        @foreach ($timeline as $ev)
                            <div class="timeline-item pb-2">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                    <div class="fw-bold text-dark small">
                                        <i class="fa-solid {{ $ev['icono'] ?? 'fa-circle-info' }} text-{{ $ev['color'] ?? 'primary' }} me-1"></i>
                                        {{ $ev['modulo'] ?? 'Evento' }}
                                        @if (!empty($ev['estado']))
                                            <span class="badge bg-light text-dark border ms-1">{{ $ev['estado'] }}</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted">
                                        <i class="fa-regular fa-clock me-1"></i>{{ $ev['fecha'] ?? '' }}
                                        @if (!empty($ev['analista']))
                                            · <strong>{{ $ev['analista'] }}</strong>
                                        @endif
                                    </div>
                                </div>

                                @if (!empty($ev['detalles']) && is_array($ev['detalles']))
                                    <div class="small text-muted d-flex flex-wrap gap-2 mt-1">
                                        @foreach ($ev['detalles'] as $k => $v)
                                            <span class="bg-light border rounded px-2 py-1">
                                                <strong>{{ $k }}:</strong> {{ $v }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif

                                @if (!empty($ev['evidencia_url']))
                                    <div class="mt-2">
                                        <a href="{{ $ev['evidencia_url'] }}" target="_blank" class="btn btn-sm btn-outline-info py-0 px-2">
                                            <i class="fa-solid fa-image me-1"></i>Ver evidencia fotográfica
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center text-muted py-3 small">
                        <i class="fa-solid fa-inbox fa-lg d-block mb-2 opacity-50"></i>
                        No se encontraron intervenciones vinculadas en los módulos operativos para este equipo.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
