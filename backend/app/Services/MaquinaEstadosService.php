<?php

namespace App\Services;

use App\Enums\EstadoActivo;
use App\Models\InventarioGeneral;
use DomainException;

class MaquinaEstadosService
{
    public function __construct(
        protected InventarioService $inventarioService
    ) {}

    /**
     * Obtiene el estado canónico actual del equipo en inventario_general
     * buscando por placa_id, serial, identificador_1 o identificador_2 (ignorando vacíos).
     */
    public function obtenerEstadoActual(string $placaOSerial): ?EstadoActivo
    {
        $registro = $this->buscarUltimoRegistroInventario($placaOSerial);
        if (!$registro) {
            return null;
        }

        $estadoRaw = trim((string) ($registro->estado ?? ''));
        if ($estadoRaw === '' && (int) ($registro->intervenido ?? 0) === 0) {
            return EstadoActivo::PENDIENTE_GESTION;
        }

        return EstadoActivo::normalizar($estadoRaw);
    }

    /**
     * Evalúa el candado estricto de entrada al módulo Soplado.
     * Solo se permite si el estado actual es exactamente Pendiente Soplado.
     */
    public function puedeIngresarASoplado(string $placaOSerial): array
    {
        $estadoActual = $this->obtenerEstadoActual($placaOSerial);

        if ($estadoActual === EstadoActivo::PENDIENTE_SOPLADO) {
            return [
                'permitido'     => true,
                'estado_actual' => EstadoActivo::PENDIENTE_SOPLADO->value,
                'mensaje'       => 'Equipo autorizado para estación de soplado.',
            ];
        }

        $estadoLabel = $estadoActual ? $estadoActual->value : 'Sin diagnóstico previo';

        return [
            'permitido'     => false,
            'estado_actual' => $estadoLabel,
            'mensaje'       => "En diagnóstico no se indicó que este equipo debiera ser soplado o requerir cambio de pasta térmica (Estado actual: {$estadoLabel}).",
        ];
    }

    /**
     * Determina el nuevo EstadoActivo a partir del módulo y los datos enviados.
     */
    public function resolverEstadoDesdeModulo(string $modulo, array $datos, ?EstadoActivo $actual = null): EstadoActivo
    {
        $mod = strtolower(trim($modulo));

        if ($mod === 'equipos' || $mod === 'diagnostico') {
            $estadoActual = trim((string) ($datos['estado_actual'] ?? ''));
            $limpieza     = trim((string) ($datos['estado_limpieza'] ?? ''));
            $pasta        = trim((string) ($datos['requiere_pasta_termica'] ?? ''));

            // Regla de negocio 1: único origen de Pendiente Soplado
            if (
                strcasecmp($estadoActual, 'Funcional') === 0
                && (strcasecmp($limpieza, 'Sucia') === 0 || strcasecmp($pasta, 'Si') === 0)
            ) {
                return EstadoActivo::PENDIENTE_SOPLADO;
            }

            return EstadoActivo::normalizar($estadoActual);
        }

        if ($mod === 'soplado') {
            if ($actual !== EstadoActivo::PENDIENTE_SOPLADO) {
                $estadoLabel = $actual ? $actual->value : 'Sin diagnóstico previo';
                throw new DomainException(
                    "En diagnóstico no se indicó que este equipo debiera ser soplado o requerir cambio de pasta térmica (Estado actual: {$estadoLabel})."
                );
            }

            // Regla de negocio 3: cierre de ciclo en Soplado -> Funcional
            return EstadoActivo::FUNCIONAL;
        }

        if ($mod === 'portatiles') {
            return EstadoActivo::normalizar($datos['estado_actual_equipo'] ?? null);
        }

        return EstadoActivo::normalizar($datos['estado_actual'] ?? $datos['estado'] ?? null);
    }

    /**
     * Ejecuta una transición atómica en inventario_general validando candados de negocio.
     */
    public function transicionar(string $placaOSerial, EstadoActivo $nuevoEstado, array $contexto = []): array
    {
        $termino = trim($placaOSerial);
        $actual  = $this->obtenerEstadoActual($termino);

        $forzarAdmin = !empty($contexto['forzar_admin']);
        $moduloClave = strtolower(trim((string) ($contexto['modulo_clave'] ?? '')));

        // Bloquear salida desde Baja salvo intervención forzada de administrador
        if ($actual === EstadoActivo::BAJA && $nuevoEstado !== EstadoActivo::BAJA && !$forzarAdmin) {
            throw new DomainException(
                'El equipo se encuentra en estado Baja definitiva y no puede transicionar a otro estado sin autorización administrativa.'
            );
        }

        // Candado estricto de entrada a Soplado
        if ($moduloClave === 'soplado' && $actual !== EstadoActivo::PENDIENTE_SOPLADO) {
            $estadoLabel = $actual ? $actual->value : 'Sin diagnóstico previo';
            throw new DomainException(
                "En diagnóstico no se indicó que este equipo debiera ser soplado o requerir cambio de pasta térmica (Estado actual: {$estadoLabel})."
            );
        }

        $this->inventarioService->marcarComoIntervenido(
            $termino,
            (string) ($contexto['modulo'] ?? 'Diagnóstico CPU'),
            (string) ($contexto['analista'] ?? 'Sistema'),
            $contexto['num_traslado'] ?? null,
            $contexto['serial'] ?? null,
            $nuevoEstado->value
        );

        return [
            'placa_id'        => $termino,
            'estado_anterior' => $actual?->value,
            'estado_nuevo'    => $nuevoEstado->value,
        ];
    }

    /**
     * Busca el registro más reciente en inventario_general ignorando cadenas vacías.
     */
    private function buscarUltimoRegistroInventario(string $termino): ?InventarioGeneral
    {
        $limpio = trim($termino);
        if ($limpio === '') {
            return null;
        }

        $candidatos = [$limpio];
        if (preg_match('/^B([0-9]+)$/i', $limpio, $m)) {
            $candidatos[] = $m[1];
            $candidatos[] = 'BR' . $m[1];
        } elseif (preg_match('/^BR([0-9]+)$/i', $limpio, $m)) {
            $candidatos[] = $m[1];
            $candidatos[] = 'B' . $m[1];
        } elseif (ctype_digit($limpio)) {
            $candidatos[] = 'B' . $limpio;
            $candidatos[] = 'BR' . $limpio;
        }
        $candidatos = array_values(array_unique($candidatos));

        return InventarioGeneral::where(function ($q) use ($candidatos) {
            $q->where(function ($sub) use ($candidatos) {
                $sub->whereRaw("NULLIF(TRIM(placa_id), '') IS NOT NULL")->whereIn('placa_id', $candidatos);
            })->orWhere(function ($sub) use ($candidatos) {
                $sub->whereRaw("NULLIF(TRIM(serial), '') IS NOT NULL")->whereIn('serial', $candidatos);
            })->orWhere(function ($sub) use ($candidatos) {
                $sub->whereRaw("NULLIF(TRIM(identificador_1), '') IS NOT NULL")->whereIn('identificador_1', $candidatos);
            })->orWhere(function ($sub) use ($candidatos) {
                $sub->whereRaw("NULLIF(TRIM(identificador_2), '') IS NOT NULL")->whereIn('identificador_2', $candidatos);
            });
        })->orderByDesc('id')->first();
    }
}
