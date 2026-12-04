<?php

namespace App\Enums;

enum EstadoActivo: string
{
    case PENDIENTE_GESTION  = 'Pendiente Gestion';
    case PENDIENTE_SOPLADO  = 'Pendiente Soplado';
    case PENDIENTE_REPUESTO = 'Pendiente Repuesto';
    case FUNCIONAL          = 'Funcional';
    case REPARADO           = 'Reparado';
    case GARANTIA           = 'Garantia';
    case NOVEDAD            = 'Novedad';
    case DONACION           = 'Donacion';
    case BAJA               = 'Baja';

    /**
     * Normaliza cualquier cadena histórica o de formulario a un estado canónico.
     */
    public static function normalizar(?string $raw): self
    {
        if ($raw === null) {
            return self::PENDIENTE_GESTION;
        }

        $limpio = trim($raw);
        if ($limpio === '') {
            return self::PENDIENTE_GESTION;
        }

        $sinTildes = strtr(mb_strtolower($limpio, 'UTF-8'), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $norm = preg_replace('/\s+/', ' ', $sinTildes);

        if (in_array($norm, ['baja', 'dado de baja', 'baja total', 'descarte', 'scrap', '1', 'obsoleto'], true) || str_contains($norm, 'baja')) {
            return self::BAJA;
        }

        if (in_array($norm, ['pendiente soplado', 'soplado pendiente', 'por soplar'], true)) {
            return self::PENDIENTE_SOPLADO;
        }

        if (in_array($norm, ['pendiente repuesto', 'pendiente de repuesto', 'espera repuesto'], true)) {
            return self::PENDIENTE_REPUESTO;
        }

        if (str_contains($norm, 'garant')) {
            return self::GARANTIA;
        }

        if ($norm === 'reparado' || str_starts_with($norm, 'reparado ')) {
            return self::REPARADO;
        }

        if ($norm === 'novedad') {
            return self::NOVEDAD;
        }

        if ($norm === 'donacion') {
            return self::DONACION;
        }

        if (in_array($norm, ['funcional', 'operativo', 'completado', 'intervenido', 'ok'], true)) {
            return self::FUNCIONAL;
        }

        if (in_array($norm, [
            '0', 'pendiente', 'pendiente gestion', 'pendiente intervencion',
            'pendiente diagnostico', 'sin intervenir', 'nuevo', 'en bodega',
            'disponible', 'cargado', 'verificado',
        ], true)) {
            return self::PENDIENTE_GESTION;
        }

        return self::PENDIENTE_GESTION;
    }

    public function esPendienteOperativo(): bool
    {
        return in_array($this, [
            self::PENDIENTE_GESTION,
            self::PENDIENTE_SOPLADO,
            self::PENDIENTE_REPUESTO,
        ], true);
    }

    public function esPendienteSoplado(): bool
    {
        return $this === self::PENDIENTE_SOPLADO;
    }

    public function esBaja(): bool
    {
        return $this === self::BAJA;
    }

    /**
     * Etiqueta legible en español con ortografía oficial para la UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDIENTE_GESTION  => 'Pendiente Gestión',
            self::PENDIENTE_SOPLADO  => 'Pendiente Soplado',
            self::PENDIENTE_REPUESTO => 'Pendiente Repuesto',
            self::FUNCIONAL          => 'Funcional',
            self::REPARADO           => 'Reparado',
            self::GARANTIA           => 'Garantía',
            self::NOVEDAD            => 'Novedad',
            self::DONACION           => 'Donación',
            self::BAJA               => 'Baja',
        };
    }

    /**
     * Clases Bootstrap 5 oficiales para renderizar el badge del estado.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::PENDIENTE_GESTION  => 'bg-warning-subtle text-dark border border-warning-subtle fw-semibold',
            self::PENDIENTE_SOPLADO  => 'bg-info-subtle text-info-emphasis border border-info-subtle fw-semibold',
            self::PENDIENTE_REPUESTO => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle fw-semibold',
            self::FUNCIONAL          => 'bg-success-subtle text-success border border-success-subtle fw-semibold',
            self::REPARADO           => 'bg-success-subtle text-success border border-success-subtle fw-semibold',
            self::GARANTIA           => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle fw-semibold',
            self::NOVEDAD            => 'bg-secondary-subtle text-dark border border-secondary-subtle fw-semibold',
            self::DONACION           => 'bg-primary-subtle text-primary border border-primary-subtle fw-semibold',
            self::BAJA               => 'bg-danger-subtle text-danger border border-danger-subtle fw-semibold',
        };
    }

    /**
     * Retorna valores UPPER(TRIM(estado)) válidos en BD por categoría operativa.
     */
    public static function valoresDbPorCategoria(string $categoria): array
    {
        return match (strtolower(trim($categoria))) {
            'baja' => ['BAJA', 'DADO DE BAJA', 'BAJA TOTAL', 'DESCARTE', 'SCRAP', '1', 'OBSOLETO'],
            'pendiente_soplado' => ['PENDIENTE SOPLADO', 'SOPLADO PENDIENTE', 'POR SOPLAR'],
            'pendiente_repuesto' => ['PENDIENTE REPUESTO', 'PENDIENTE DE REPUESTO', 'ESPERA REPUESTO'],
            'pendientes_gestion', 'pendiente_intervencion' => [
                'PENDIENTE GESTION', 'PENDIENTE GESTIÓN',
                'PENDIENTE INTERVENCION', 'PENDIENTE INTERVENCIÓN',
                'PENDIENTE', 'PENDIENTE DIAGNOSTICO', 'PENDIENTE DIAGNÓSTICO',
                'SIN INTERVENIR', 'CARGADO', '0',
            ],
            'pendientes_operativos' => array_values(array_unique(array_merge(
                self::valoresDbPorCategoria('pendientes_gestion'),
                self::valoresDbPorCategoria('pendiente_soplado'),
                self::valoresDbPorCategoria('pendiente_repuesto')
            ))),
            'pendientes_baja' => array_values(array_unique(array_merge(
                self::valoresDbPorCategoria('baja'),
                self::valoresDbPorCategoria('pendiente_repuesto'),
                self::valoresDbPorCategoria('pendientes_gestion')
            ))),
            default => [mb_strtoupper($categoria, 'UTF-8')],
        };
    }
}
