<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class MetaModulo extends Model
{
    protected $table = 'metas_modulos';

    public const MODULOS_OPERATIVOS = [
        'cpu'        => 'Diagnóstico CPU',
        'soplado'    => 'Soplado',
        'portatiles' => 'Diagnóstico Portátiles',
    ];

    protected $fillable = [
        'modulo',
        'nombre_mostrar',
        'meta_diaria_analista',
        'meta_diaria_global',
        'meta_mensual',
        'umbral_alerta',
        'activo',
        'actualizado_por',
    ];

    protected $casts = [
        'meta_diaria_analista' => 'integer',
        'meta_diaria_global'   => 'integer',
        'meta_mensual'         => 'integer',
        'umbral_alerta'        => 'integer',
        'activo'               => 'boolean',
    ];

    /**
     * Retorna los 3 módulos operativos (cpu, soplado, portatiles) indexados por clave 'modulo',
     * creándolos con valores por defecto si aún no existen en BD.
     */
    public static function obtenerMapaActivas(): Collection
    {
        if (!Schema::hasTable('metas_modulos')) {
            return collect();
        }

        foreach (self::MODULOS_OPERATIVOS as $clave => $nombre) {
            self::firstOrCreate(
                ['modulo' => $clave],
                [
                    'nombre_mostrar'       => $nombre,
                    'meta_diaria_analista' => 15,
                    'meta_diaria_global'   => 60,
                    'meta_mensual'         => 1200,
                    'umbral_alerta'        => 80,
                    'activo'               => true,
                    'actualizado_por'      => 'Sistema',
                ]
            );
        }

        return self::whereIn('modulo', array_keys(self::MODULOS_OPERATIVOS))
            ->get()
            ->keyBy('modulo');
    }
}
