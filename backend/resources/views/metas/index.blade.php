@extends('layouts.app')

@section('title', 'Metas por Módulo')

@section('container_class', 'container-fluid px-0')

@section('styles')
<style>
    .kpi-card {
        background-color: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
    }
    .meta-mod-icon {
        width: 40px;
        height: 40px;
        border-radius: 0.75rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
    }
</style>
@endsection

@section('content')
@php
    $iconos = [
        'cpu'        => ['icon' => 'fa-desktop', 'bg' => '#eff6ff', 'color' => '#2563eb'],
        'soplado'    => ['icon' => 'fa-wind',    'bg' => '#e0f2fe', 'color' => '#0284c7'],
        'portatiles' => ['icon' => 'fa-laptop',  'bg' => '#f5f3ff', 'color' => '#7c3aed'],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h4 fw-bold text-dark mb-1">
            <i class="fa-solid fa-bullseye text-primary me-2"></i>Configuración de Metas Operativas
        </h1>
        <p class="text-muted small mb-0">
            Define metas diarias por analista, capacidad global, objetivo mensual y umbral de alerta para el semáforo del Dashboard.
        </p>
    </div>
    @if ($ultimaActualizacion)
        <span class="badge bg-white text-secondary border px-3 py-2 shadow-sm">
            <i class="fa-regular fa-clock text-primary me-1"></i>
            Última actualización: <strong>{{ $ultimaActualizacion->format('d/m/Y H:i') }}</strong>
            @if (!empty($actualizadoPor))
                · {{ $actualizadoPor }}
            @endif
        </span>
    @endif
</div>

<form method="POST" action="{{ route('metas.update') }}">
    @csrf

    <div class="row g-3 mb-4">
        @foreach ($metas as $meta)
            @php
                $clave = $meta->modulo;
                $ic = $iconos[$clave] ?? ['icon' => 'fa-bullseye', 'bg' => '#f1f5f9', 'color' => '#334155'];
                $activoVal = old("metas.{$clave}.activo", $meta->activo ? '1' : '0');
                $umbralVal = (int) old("metas.{$clave}.umbral_alerta", $meta->umbral_alerta);
            @endphp

            <div class="col-12 col-lg-4">
                <div class="kpi-card p-3 p-md-4 h-100 shadow-sm d-flex flex-column">
                    {{-- Cabecera de tarjeta --}}
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <span class="meta-mod-icon" style="background-color: {{ $ic['bg'] }}; color: {{ $ic['color'] }};">
                                <i class="fa-solid {{ $ic['icon'] }}"></i>
                            </span>
                            <div>
                                <div class="fw-bold text-dark">{{ $meta->nombre_mostrar }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">Clave: <code>{{ $clave }}</code></div>
                            </div>
                        </div>

                        <div class="btn-group segmented-group" role="group" aria-label="Estado meta {{ $meta->nombre_mostrar }}">
                            <input type="radio"
                                   class="btn-check"
                                   name="metas[{{ $clave }}][activo]"
                                   id="activo_si_{{ $clave }}"
                                   value="1"
                                   autocomplete="off"
                                   {{ (string) $activoVal === '1' ? 'checked' : '' }}>
                            <label class="btn btn-outline-success-soft py-1 px-2 small" for="activo_si_{{ $clave }}">Activa</label>

                            <input type="radio"
                                   class="btn-check"
                                   name="metas[{{ $clave }}][activo]"
                                   id="activo_no_{{ $clave }}"
                                   value="0"
                                   autocomplete="off"
                                   {{ (string) $activoVal === '0' ? 'checked' : '' }}>
                            <label class="btn btn-outline-danger-soft py-1 px-2 small" for="activo_no_{{ $clave }}">Pausada</label>
                        </div>
                    </div>

                    <div class="form-section-title">
                        <i class="fa-solid fa-sliders me-1 text-primary"></i> Parámetros de Cumplimiento
                    </div>

                    <div class="row g-3 flex-grow-1">
                        <div class="col-6">
                            <label for="meta_analista_{{ $clave }}" class="form-label small fw-semibold text-dark mb-1">
                                Meta Diaria / Analista
                            </label>
                            <input type="number"
                                   id="meta_analista_{{ $clave }}"
                                   name="metas[{{ $clave }}][meta_diaria_analista]"
                                   class="form-control"
                                   min="1"
                                   max="50000"
                                   required
                                   value="{{ old("metas.{$clave}.meta_diaria_analista", $meta->meta_diaria_analista) }}">
                        </div>

                        <div class="col-6">
                            <label for="meta_global_{{ $clave }}" class="form-label small fw-semibold text-dark mb-1">
                                Meta Diaria Módulo
                            </label>
                            <input type="number"
                                   id="meta_global_{{ $clave }}"
                                   name="metas[{{ $clave }}][meta_diaria_global]"
                                   class="form-control"
                                   min="1"
                                   max="50000"
                                   required
                                   value="{{ old("metas.{$clave}.meta_diaria_global", $meta->meta_diaria_global) }}">
                        </div>

                        <div class="col-6">
                            <label for="meta_mensual_{{ $clave }}" class="form-label small fw-semibold text-dark mb-1">
                                Meta Mensual
                            </label>
                            <input type="number"
                                   id="meta_mensual_{{ $clave }}"
                                   name="metas[{{ $clave }}][meta_mensual]"
                                   class="form-control"
                                   min="1"
                                   max="50000"
                                   required
                                   value="{{ old("metas.{$clave}.meta_mensual", $meta->meta_mensual) }}">
                        </div>

                        <div class="col-6">
                            <label for="umbral_{{ $clave }}" class="form-label small fw-semibold text-dark mb-1">
                                Umbral Alerta (%)
                            </label>
                            <div class="input-group">
                                <input type="number"
                                       id="umbral_{{ $clave }}"
                                       name="metas[{{ $clave }}][umbral_alerta]"
                                       class="form-control input-umbral"
                                       data-clave="{{ $clave }}"
                                       min="10"
                                       max="99"
                                       required
                                       value="{{ $umbralVal }}">
                                <span class="input-group-text bg-light text-muted">%</span>
                            </div>
                        </div>
                    </div>

                    {{-- Indicador dinámico de semáforo --}}
                    <div class="mt-3 pt-3 border-top">
                        <div class="small text-muted fw-semibold mb-2">Semáforo resultante:</div>
                        <div class="d-flex flex-wrap gap-2" style="font-size: 0.74rem;">
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                <i class="fa-solid fa-circle me-1"></i>&lt; <span id="sem_rojo_{{ $clave }}">{{ $umbralVal }}</span>%
                            </span>
                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle">
                                <i class="fa-solid fa-circle text-warning me-1"></i><span id="sem_ambar_{{ $clave }}">{{ $umbralVal }}</span>% – 99%
                            </span>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <i class="fa-solid fa-circle me-1"></i>&ge; 100%
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm">
            <i class="fa-solid fa-floppy-disk me-2"></i>Guardar Configuración de Metas
        </button>
    </div>
</form>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.input-umbral').forEach(function (input) {
            const actualizarSemaforo = function () {
                const clave = input.dataset.clave;
                let val = parseInt(input.value, 10);
                if (isNaN(val)) val = 80;
                val = Math.max(10, Math.min(99, val));

                const elRojo = document.getElementById('sem_rojo_' + clave);
                const elAmbar = document.getElementById('sem_ambar_' + clave);
                if (elRojo) elRojo.textContent = String(val);
                if (elAmbar) elAmbar.textContent = String(val);
            };
            input.addEventListener('input', actualizarSemaforo);
            actualizarSemaforo();
        });
    });
</script>
@endsection
