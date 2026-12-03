<?php

namespace App\Services;

use App\Models\InventarioGeneral;
use App\Models\Equipo;
use App\Models\SopladoRegistro;
use App\Models\GarantiaPortatil;
use Carbon\Carbon;

class TrazabilidadService
{
    private const TZ = 'America/Bogota';

    /**
     * Expande y normaliza identificadores de placa/serial generando variantes con/sin prefijos B y BR.
     */
    private function expandirTerminos(array $valores): array
    {
        $resultado = [];
        foreach ($valores as $valor) {
            if ($valor === null) {
                continue;
            }
            $limpio = trim((string) $valor);
            if ($limpio === '') {
                continue;
            }

            $resultado[] = $limpio;
            if (preg_match('/^B([0-9]+)$/i', $limpio, $m)) {
                $resultado[] = $m[1];
                $resultado[] = 'BR' . $m[1];
            } elseif (preg_match('/^BR([0-9]+)$/i', $limpio, $m)) {
                $resultado[] = $m[1];
                $resultado[] = 'B' . $m[1];
            } elseif (ctype_digit($limpio)) {
                $resultado[] = 'B' . $limpio;
                $resultado[] = 'BR' . $limpio;
            }
        }

        return array_values(array_unique($resultado));
    }

    /**
     * Parsea cualquier fecha/timestamp de manera segura en zona America/Bogota.
     */
    private function parsearFechaBogota($fecha, ?Carbon $fallback = null): Carbon
    {
        if ($fecha instanceof Carbon) {
            return $fecha->copy()->setTimezone(self::TZ);
        }

        if (!empty($fecha)) {
            try {
                return Carbon::parse((string) $fecha, self::TZ)->setTimezone(self::TZ);
            } catch (\Throwable $e) {
                // Continuar al fallback
            }
        }

        return $fallback ? $fallback->copy()->setTimezone(self::TZ) : Carbon::now(self::TZ);
    }

    /**
     * Normaliza un valor de traslado descartando vacíos o marcadores sin traslado.
     */
    private function limpiarTraslado(?string $traslado): ?string
    {
        $limpio = trim((string) $traslado);
        if ($limpio === '' || strcasecmp($limpio, 'Sin Traslado') === 0 || strcasecmp($limpio, 'N/A') === 0) {
            return null;
        }
        return $limpio;
    }

    /**
     * Determina si un estado o tipo de gestión corresponde a una Baja.
     */
    private function esEstadoBaja(?string $estado, ?string $tipoGestion = null): bool
    {
        $est = strtoupper(trim((string) $estado));
        $tipo = strtoupper(trim((string) $tipoGestion));

        return $tipo === 'BAJA'
            || in_array($est, ['1', 'BAJA', 'DADO DE BAJA', 'DESCARTE', 'SCRAP'], true)
            || str_contains($est, 'BAJA');
    }

    /**
     * Obtiene el último registro de un equipo en un módulo específico.
     */
    public static function obtenerUltimoRegistro(string $placa, string $modulo)
    {
        $placa = trim($placa);
        if ($modulo === 'soplado') {
            return SopladoRegistro::where('placa_id', $placa)->orWhere('serial', $placa)->orderBy('id', 'desc')->first();
        } elseif ($modulo === 'portatiles') {
            return GarantiaPortatil::where('placa_id_equipo', $placa)->orWhere('serial', $placa)->orderBy('id', 'desc')->first();
        } elseif ($modulo === 'equipos') {
            return Equipo::where('placa_id', $placa)->orWhere('serial', $placa)->orderBy('id', 'desc')->first();
        }
        return null;
    }

    /**
     * Busca el traslado más reciente asociado al serial o placa entre los módulos activos.
     */
    public function obtenerUltimoTraslado(array $terminos): string
    {
        $terminos = $this->expandirTerminos($terminos);
        if (empty($terminos)) {
            return '';
        }

        $candidatosTraslado = [];
        $fallbackAntiguo = Carbon::now(self::TZ)->subYears(10);

        $inv = InventarioGeneral::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id', $terminos)
              ->orWhereIn('serial', $terminos)
              ->orWhereIn('identificador_1', $terminos)
              ->orWhereIn('identificador_2', $terminos);
        })->whereNotNull('num_traslado')->where('num_traslado', '!=', '')
          ->orderBy('id', 'desc')->first();
        if ($inv && ($t = $this->limpiarTraslado($inv->num_traslado))) {
            $candidatosTraslado[] = [
                'num' => $t,
                'ts'  => $this->parsearFechaBogota($inv->fecha_intervencion ?? $inv->created_at, $fallbackAntiguo)->timestamp,
            ];
        }

        $eq = Equipo::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
        })->whereNotNull('num_traslado')->where('num_traslado', '!=', '')
          ->orderBy('id', 'desc')->first();
        if ($eq && ($t = $this->limpiarTraslado($eq->num_traslado))) {
            $candidatosTraslado[] = [
                'num' => $t,
                'ts'  => $this->parsearFechaBogota($eq->fecha_creacion ?? $eq->created_at)->timestamp,
            ];
        }

        $so = SopladoRegistro::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
        })->whereNotNull('num_traslado')->where('num_traslado', '!=', '')
          ->orderBy('id', 'desc')->first();
        if ($so && ($t = $this->limpiarTraslado($so->num_traslado))) {
            $candidatosTraslado[] = [
                'num' => $t,
                'ts'  => $this->parsearFechaBogota($so->fecha_registro ?? $so->created_at)->timestamp,
            ];
        }

        $po = GarantiaPortatil::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id_equipo', $terminos)
              ->orWhereIn('serial', $terminos)
              ->orWhereIn('serial_disco', $terminos);
        })->whereNotNull('numero_traslado')->where('numero_traslado', '!=', '')
          ->orderBy('id', 'desc')->first();
        if ($po && ($t = $this->limpiarTraslado($po->numero_traslado))) {
            $candidatosTraslado[] = [
                'num' => $t,
                'ts'  => $this->parsearFechaBogota($po->created_at ?? $po->fecha_creacion)->timestamp,
            ];
        }

        if (empty($candidatosTraslado)) {
            return '';
        }

        usort($candidatosTraslado, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return $candidatosTraslado[0]['num'];
    }

    /**
     * Retorna la información base del equipo y todos sus identificadores equivalentes.
     */
    public function obtenerDatosBase(string $termino): array
    {
        $termino = trim($termino);
        $candidatos = $this->expandirTerminos([$termino]);

        $inventario = InventarioGeneral::where(function ($q) use ($candidatos) {
            $q->whereIn('identificador_1', $candidatos)
              ->orWhereIn('identificador_2', $candidatos)
              ->orWhereIn('placa_id', $candidatos)
              ->orWhereIn('serial', $candidatos)
              ->orWhereIn('ref_principal', $candidatos);
        })->orderBy('id', 'desc')->first();

        // Respaldo con TRIM únicamente (sin comodines LIKE parciales) para limpiar espacios del Excel
        if (!$inventario && !empty($candidatos)) {
            $inventario = InventarioGeneral::where(function ($q) use ($candidatos) {
                foreach ($candidatos as $c) {
                    $q->orWhereRaw('TRIM(placa_id) = ?', [$c])
                      ->orWhereRaw('TRIM(serial) = ?', [$c])
                      ->orWhereRaw('TRIM(identificador_1) = ?', [$c])
                      ->orWhereRaw('TRIM(identificador_2) = ?', [$c])
                      ->orWhereRaw('TRIM(ref_principal) = ?', [$c]);
                }
            })->orderBy('id', 'desc')->first();
        }

        $equipoPrevio = Equipo::where(function ($q) use ($candidatos) {
            $q->whereIn('placa_id', $candidatos)->orWhereIn('serial', $candidatos);
        })->orderBy('id', 'desc')->first();

        $sopladoPrevio = SopladoRegistro::where(function ($q) use ($candidatos) {
            $q->whereIn('placa_id', $candidatos)->orWhereIn('serial', $candidatos);
        })->orderBy('id', 'desc')->first();

        $portatilPrevio = GarantiaPortatil::where(function ($q) use ($candidatos) {
            $q->whereIn('placa_id_equipo', $candidatos)
              ->orWhereIn('serial', $candidatos)
              ->orWhereIn('serial_disco', $candidatos);
        })->orderBy('id', 'desc')->first();

        // Expandir nuevamente con las placas/seriales descubiertos para cubrir variantes B/BR cuando se buscó por serial
        $terminos = $this->expandirTerminos(array_merge($candidatos, [
            $inventario?->placa_id,
            $inventario?->serial,
            $inventario?->identificador_1,
            $inventario?->identificador_2,
            $equipoPrevio?->placa_id,
            $equipoPrevio?->serial,
            $sopladoPrevio?->placa_id,
            $sopladoPrevio?->serial,
            $portatilPrevio?->placa_id_equipo,
            $portatilPrevio?->serial,
            $portatilPrevio?->serial_disco,
        ]));

        if (empty($terminos) && $termino !== '') {
            $terminos = [$termino];
        }

        $ultimoTraslado = $this->obtenerUltimoTraslado($terminos);
        if ($ultimoTraslado === '' && $inventario) {
            $ultimoTraslado = $this->limpiarTraslado($inventario->num_traslado) ?? '';
        }

        $placaBase = $inventario?->placa_id
            ?: ($inventario?->identificador_1
            ?: ($equipoPrevio?->placa_id
            ?: ($sopladoPrevio?->placa_id
            ?: ($portatilPrevio?->placa_id_equipo ?: $termino))));

        $serialBase = $inventario?->serial
            ?: ($inventario?->identificador_2
            ?: ($equipoPrevio?->serial
            ?: ($sopladoPrevio?->serial
            ?: ($portatilPrevio?->serial
            ?: ($portatilPrevio?->serial_disco ?: '')))));

        $ubicacionBase = $equipoPrevio?->ubicacion_destino
            ?: ($inventario?->ubicacion
            ?: trim(($inventario?->zona_origen ?? '') . ' ' . ($inventario?->ubicacion_origen ?? '')));

        return [
            'inventario' => $inventario,
            'terminos'   => $terminos,
            'datosBase'  => [
                'id'           => $inventario ? $inventario->id : ($equipoPrevio?->id ?? 0),
                'placa_id'     => trim((string) $placaBase),
                'serial'       => trim((string) $serialBase),
                'num_traslado' => $ultimoTraslado,
                'tipo_equipo'  => $inventario?->tipo_equipo ?? ($portatilPrevio ? 'Portátil' : 'CPU / Escritorio'),
                'marca'        => $inventario?->marca ?? '',
                'modelo'       => $inventario?->modelo ?? ($inventario?->ref_principal ?? ''),
                'ubicacion'    => trim((string) $ubicacionBase),
                'estado'       => $equipoPrevio?->estado_actual ?? $portatilPrevio?->estado_final_equipo ?? $portatilPrevio?->estado_actual_equipo ?? ($inventario?->estado ?? ''),
            ],
        ];
    }

    /**
     * Aplica las reglas de negocio para determinar alertas en Soplado y Diagnóstico.
     */
    public function evaluarAlertaPorModulo(string $termino, string $modulo): array
    {
        $datos = $this->obtenerDatosBase($termino);
        $inventario = $datos['inventario'];
        $terminos = $datos['terminos'];
        $datosBase = $datos['datosBase'];

        if ($modulo === 'soplado') {
            $hoyBogota = Carbon::today(self::TZ)->toDateString();
            $sopladoHoy = SopladoRegistro::where(function ($q) use ($terminos) {
                $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
            })->whereRaw('DATE(COALESCE(fecha_registro, created_at)) = ?', [$hoyBogota])
              ->orderByDesc('id')
              ->first();

            if ($sopladoHoy) {
                return [
                    'encontrado' => true,
                    'equipo'     => array_merge($datosBase, [
                        'placa_id'              => $sopladoHoy->placa_id ?: $datosBase['placa_id'],
                        'alerta'                => 'amarillo',
                        'mensaje'               => 'Atención: Este equipo ya fue soplado hoy por ' . $sopladoHoy->nombre_analista,
                        'intervenido'           => true,
                        'fecha_intervencion'    => $this->parsearFechaBogota($sopladoHoy->fecha_registro ?? $sopladoHoy->created_at)->format('d/m/Y H:i'),
                        'modulo_intervencion'   => 'Soplado',
                        'analista_intervencion' => $sopladoHoy->nombre_analista,
                    ]),
                ];
            }

            $historialPrevio = '';
            if ($inventario && $inventario->intervenido) {
                $fechaInv = $this->parsearFechaBogota($inventario->fecha_intervencion ?? $inventario->created_at)->format('d/m/Y');
                $historialPrevio = 'Intervención previa en ' . ($inventario->modulo_intervencion ?: 'otro módulo') . ' el ' . $fechaInv . ' por ' . $inventario->analista_intervencion;
            }

            return [
                'encontrado' => true,
                'equipo'     => array_merge($datosBase, [
                    'alerta'           => 'verde',
                    'mensaje'          => 'Equipo apto para soplado.',
                    'historial_previo' => $historialPrevio,
                    'intervenido'      => false,
                ]),
            ];
        }

        if ($modulo === 'diagnostico') {
            $diagnosticoPrevio = Equipo::where(function ($q) use ($terminos) {
                $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
            })->latest('id')->first();

            $portatilPrevio = GarantiaPortatil::where(function ($q) use ($terminos) {
                $q->whereIn('placa_id_equipo', $terminos)
                  ->orWhereIn('serial', $terminos)
                  ->orWhereIn('serial_disco', $terminos);
            })->latest('id')->first();

            if ($diagnosticoPrevio || $portatilPrevio) {
                $fechaDiag = $diagnosticoPrevio ? $this->parsearFechaBogota($diagnosticoPrevio->fecha_creacion ?? $diagnosticoPrevio->created_at) : null;
                $fechaPort = $portatilPrevio ? $this->parsearFechaBogota($portatilPrevio->created_at ?? $portatilPrevio->fecha_creacion) : null;

                if ($portatilPrevio && (!$diagnosticoPrevio || $fechaPort->gt($fechaDiag))) {
                    $fecha = $fechaPort->format('d/m/Y H:i');
                    $falla = $portatilPrevio->diagnostico_laptop_intervenido
                        ?: ($portatilPrevio->porque_solicita_garantia
                        ?: ($portatilPrevio->motivo_baja ?: 'Sin observaciones'));
                    $analista = $portatilPrevio->nombre_analista ?: 'N/A';

                    return [
                        'encontrado' => true,
                        'equipo'     => array_merge($datosBase, [
                            'placa_id'              => $portatilPrevio->placa_id_equipo ?: $datosBase['placa_id'],
                            'serial'                => $portatilPrevio->serial ?: ($portatilPrevio->serial_disco ?: $datosBase['serial']),
                            'num_traslado'          => $datosBase['num_traslado'] ?: ($this->limpiarTraslado($portatilPrevio->numero_traslado) ?? ''),
                            'alerta'                => 'amarillo',
                            'mensaje'               => "Atención: Este equipo (Portátil/Tablet) cuenta con un registro previo realizado por {$analista} el {$fecha}. Comentario / Diagnóstico previo: {$falla}",
                            'comentario_previo'     => $falla,
                            'intervenido'           => true,
                            'fecha_intervencion'    => $fecha,
                            'modulo_intervencion'   => 'Diagnóstico Portátil',
                            'analista_intervencion' => $analista,
                        ]),
                    ];
                }

                $fecha = $fechaDiag->format('d/m/Y H:i');
                $falla = $diagnosticoPrevio->descripcion_novedad
                    ?: ($diagnosticoPrevio->solucion_garantias
                    ?: ($diagnosticoPrevio->novedad_it
                    ?: ($diagnosticoPrevio->motivo_baja ?: 'Sin observaciones')));
                $analista = $diagnosticoPrevio->nombre_analista ?: 'N/A';

                return [
                    'encontrado' => true,
                    'equipo'     => array_merge($datosBase, [
                        'placa_id'              => $diagnosticoPrevio->placa_id ?: $datosBase['placa_id'],
                        'serial'                => $diagnosticoPrevio->serial ?: $datosBase['serial'],
                        'num_traslado'          => $datosBase['num_traslado'] ?: ($this->limpiarTraslado($diagnosticoPrevio->num_traslado) ?? ''),
                        'alerta'                => 'amarillo',
                        'mensaje'               => "Atención: Este equipo ya cuenta con diagnóstico previo realizado por {$analista} el {$fecha}. Motivo / Comentario previo: {$falla}",
                        'comentario_previo'     => $falla,
                        'intervenido'           => true,
                        'fecha_intervencion'    => $fecha,
                        'modulo_intervencion'   => 'Diagnóstico CPU',
                        'analista_intervencion' => $analista,
                    ]),
                ];
            }

            $sopladoPrevio = SopladoRegistro::where(function ($q) use ($terminos) {
                $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
            })->latest('id')->first();

            if ($inventario || $sopladoPrevio) {
                $historialPrevio = '';
                if ($sopladoPrevio) {
                    $fechaSop = $this->parsearFechaBogota($sopladoPrevio->fecha_registro ?? $sopladoPrevio->created_at)->format('d/m/Y');
                    $historialPrevio = "Pasó por Soplado el {$fechaSop} por {$sopladoPrevio->nombre_analista}";
                } elseif ($inventario && $inventario->intervenido) {
                    $fechaInv = $this->parsearFechaBogota($inventario->fecha_intervencion ?? $inventario->created_at)->format('d/m/Y');
                    $historialPrevio = 'Intervención previa en ' . ($inventario->modulo_intervencion ?: 'otro módulo') . " el {$fechaInv} por {$inventario->analista_intervencion}";
                }

                return [
                    'encontrado' => true,
                    'equipo'     => array_merge($datosBase, [
                        'placa_id'         => $datosBase['placa_id'] ?: ($sopladoPrevio->placa_id ?? ''),
                        'serial'           => ($sopladoPrevio ? $sopladoPrevio->serial : null) ?: $datosBase['serial'],
                        'num_traslado'     => $datosBase['num_traslado'] ?: ($this->limpiarTraslado($sopladoPrevio?->num_traslado) ?? ''),
                        'alerta'           => 'verde',
                        'mensaje'          => 'Equipo apto para diagnóstico inicial.',
                        'historial_previo' => $historialPrevio,
                        'intervenido'      => false,
                    ]),
                ];
            }
        }

        return [
            'encontrado' => false,
            'mensaje'    => 'Equipo no registrado previamente ni en cargue masivo.',
        ];
    }

    /**
     * Retorna un array consolidado y ordenado cronológicamente con TODOS los eventos
     * de la máquina para la Hoja de Vida (Inventario, Auditorías, Soplado, CPUs y Portátiles).
     */
    public function obtenerHistorialTimeline(string $termino): array
    {
        $datos = $this->obtenerDatosBase($termino);
        $terminos = $datos['terminos'];

        if (empty($terminos)) {
            return [];
        }

        $timeline = [];

        // 1. Ingresos y Cargues (InventarioGeneral) + Auditorías Administrativas
        $cargues = InventarioGeneral::with(['audits.user'])
            ->where(function ($q) use ($terminos) {
                $q->whereIn('placa_id', $terminos)
                  ->orWhereIn('serial', $terminos)
                  ->orWhereIn('identificador_1', $terminos)
                  ->orWhereIn('identificador_2', $terminos);
            })
            ->orderBy('id', 'asc')
            ->get();

        foreach ($cargues as $c) {
            $fechaIngreso = $this->parsearFechaBogota($c->created_at ?? $c->fecha_intervencion);
            $ubicacionOrigen = trim(implode(' - ', array_filter([
                trim((string) ($c->zona_origen ?? '')),
                trim((string) ($c->ubicacion_origen ?? '')),
            ])));

            $timeline[] = [
                'tipo'          => 'ingreso',
                'modulo'        => 'Cargue / Inventario Base',
                'fecha'         => $fechaIngreso->format('d/m/Y H:i:s'),
                'fecha_iso'     => $fechaIngreso->format('Y-m-d H:i:s'),
                'analista'      => $c->usuario_cargue ?: 'Sistema',
                'traslado'      => $this->limpiarTraslado($c->num_traslado),
                'estado'        => $c->verificado ?: ($c->estado ?: 'Cargado'),
                'evidencia_url' => null,
                'detalles'      => array_filter([
                    'Archivo Origen'   => $c->archivo_origen,
                    'Ubicación Origen' => $ubicacionOrigen,
                    'Estado Cargue'    => $c->verificado ?: $c->estado,
                    'Observaciones'    => $c->observaciones,
                ], fn ($v) => $v !== null && trim((string) $v) !== ''),
                'icono'         => 'fa-box-open',
                'color'         => 'primary',
                'is_baja'       => false,
                '_sort_ts'      => $fechaIngreso->timestamp,
                '_sort_id'      => (int) $c->id,
            ];

            // 1.5. Mapear Auditorías como Eventos Administrativos
            if ($c->audits && $c->audits->isNotEmpty()) {
                foreach ($c->audits as $audit) {
                    $cambios = [];
                    $isBaja = false;

                    if (!empty($audit->new_values) && is_array($audit->new_values)) {
                        foreach ($audit->new_values as $key => $newVal) {
                            $oldVal = $audit->old_values[$key] ?? 'N/A';
                            $cambios[] = ucfirst((string) $key) . " cambió de '{$oldVal}' a '{$newVal}'";

                            if ($key === 'estado' && $this->esEstadoBaja((string) $newVal)) {
                                $isBaja = true;
                            }
                        }
                    }

                    $nombreUsuario = $audit->user ? ($audit->user->name ?? $audit->user->nombre) : 'Sistema';
                    $fechaAudit = $this->parsearFechaBogota($audit->created_at);

                    $timeline[] = [
                        'tipo'          => 'actualizacion_estado',
                        'modulo'        => 'Modificación Administrativa',
                        'fecha'         => $fechaAudit->format('d/m/Y H:i:s'),
                        'fecha_iso'     => $fechaAudit->format('Y-m-d H:i:s'),
                        'analista'      => $nombreUsuario,
                        'traslado'      => $this->limpiarTraslado($c->num_traslado),
                        'estado'        => $isBaja ? 'Baja' : 'Actualizado',
                        'evidencia_url' => null,
                        'detalles'      => [
                            'Acción'  => 'Modificación de datos por ' . $nombreUsuario,
                            'Cambios' => empty($cambios) ? 'No se detectaron cambios.' : implode(' | ', $cambios),
                        ],
                        'icono'         => 'fa-user-pen',
                        'color'         => $isBaja ? 'danger' : 'secondary',
                        'is_baja'       => $isBaja,
                        '_sort_ts'      => $fechaAudit->timestamp,
                        '_sort_id'      => (int) $audit->id,
                    ];
                }
            }
        }

        // 2. Mantenimientos de Soplado (usa fecha_registro real con fallback a created_at)
        $soplados = SopladoRegistro::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
        })->orderBy('id', 'asc')->get();

        foreach ($soplados as $s) {
            $fechaSop = $this->parsearFechaBogota($s->fecha_registro ?? $s->created_at);
            $evidenciaUrl = !empty($s->foto_ruta)
                ? UploadService::routeEvidencia($s->foto_ruta, 'soplado', $fechaSop, $s->placa_id)
                : null;

            $timeline[] = [
                'tipo'          => 'mantenimiento',
                'modulo'        => 'Mantenimiento y Soplado',
                'fecha'         => $fechaSop->format('d/m/Y H:i:s'),
                'fecha_iso'     => $fechaSop->format('Y-m-d H:i:s'),
                'analista'      => $s->nombre_analista ?: 'Sistema',
                'traslado'      => $this->limpiarTraslado($s->num_traslado),
                'estado'        => 'Completado',
                'evidencia_url' => $evidenciaUrl !== '#' ? $evidenciaUrl : null,
                'detalles'      => array_filter([
                    'Energiza'         => $s->energiza,
                    'Da Video'         => $s->da_video,
                    'Detecta Disco'    => $s->detecta_disco,
                    'Ingreso BIOS'     => $s->ingreso_bios,
                    'Pasta Térmica'    => $s->pasta_termica,
                    'Máquina Contenía' => $s->maquina_contenia,
                    'Gel Cucarachas'   => ($s->gel_cucarachas && strcasecmp($s->gel_cucarachas, 'No') !== 0) ? $s->gel_cucarachas : null,
                ], fn ($v) => $v !== null && trim((string) $v) !== ''),
                'icono'         => 'fa-wind',
                'color'         => 'info',
                'is_baja'       => false,
                '_sort_ts'      => $fechaSop->timestamp,
                '_sort_id'      => (int) $s->id,
            ];
        }

        // 3. Diagnósticos e Intervenciones de CPU
        $equipos = Equipo::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id', $terminos)->orWhereIn('serial', $terminos);
        })->orderBy('id', 'asc')->get();

        foreach ($equipos as $e) {
            $fechaEq = $this->parsearFechaBogota($e->fecha_creacion ?? $e->created_at);
            $isBajaEq = $this->esEstadoBaja($e->estado_actual, $e->tipo_gestion);
            $evidenciaUrl = !empty($e->foto_equipo)
                ? UploadService::routeEvidencia($e->foto_equipo, 'diagnostico', $fechaEq, $e->placa_id)
                : null;

            $intervencionTexto = trim((string) ($e->que_va_intervenir ?? ''));
            if ($intervencionTexto !== '' && !empty($e->origen_pieza)) {
                $intervencionTexto .= " ({$e->origen_pieza})";
            }

            $timeline[] = [
                'tipo'          => 'diagnostico',
                'modulo'        => 'Diagnóstico CPU',
                'fecha'         => $fechaEq->format('d/m/Y H:i:s'),
                'fecha_iso'     => $fechaEq->format('Y-m-d H:i:s'),
                'analista'      => $e->nombre_analista ?: 'Sistema',
                'traslado'      => $this->limpiarTraslado($e->num_traslado),
                'estado'        => $e->estado_actual ?: ($e->tipo_gestion ?: 'Registrado'),
                'evidencia_url' => $evidenciaUrl !== '#' ? $evidenciaUrl : null,
                'detalles'      => array_filter([
                    'Tipo Gestión'          => $e->tipo_gestion,
                    'Estado Actual'         => $e->estado_actual,
                    'Intervención / Piezas' => $intervencionTexto,
                    'Novedad / Diagnóstico' => $e->descripcion_novedad,
                    'Solución Garantías'    => $e->solucion_garantias,
                    'Gestión IT'            => $e->novedad_it,
                    'Motivo Baja'           => $e->motivo_baja,
                    'Ubicación Destino'     => $e->ubicacion_destino,
                    'Energiza'              => $e->energiza,
                    'Da Video'              => $e->da_video,
                ], fn ($v) => $v !== null && trim((string) $v) !== ''),
                'icono'         => 'fa-microchip',
                'color'         => $isBajaEq ? 'danger' : 'warning',
                'is_baja'       => $isBajaEq,
                '_sort_ts'      => $fechaEq->timestamp,
                '_sort_id'      => (int) $e->id,
            ];
        }

        // 4. Diagnósticos y Garantías de Portátiles
        $portatiles = GarantiaPortatil::where(function ($q) use ($terminos) {
            $q->whereIn('placa_id_equipo', $terminos)
              ->orWhereIn('serial', $terminos)
              ->orWhereIn('serial_disco', $terminos);
        })->orderBy('id', 'asc')->get();

        foreach ($portatiles as $p) {
            $fechaPort = $this->parsearFechaBogota($p->created_at ?? $p->fecha_creacion);
            $isBajaPort = $this->esEstadoBaja($p->estado_actual_equipo, $p->tipo_gestion)
                || $this->esEstadoBaja($p->estado_final_equipo)
                || !empty($p->motivo_baja);
            $evidenciaUrl = !empty($p->foto_ruta)
                ? UploadService::routeEvidencia($p->foto_ruta, 'portatiles', $fechaPort, $p->placa_id_equipo)
                : null;

            $piezas = trim(implode(' / ', array_filter([
                $p->pieza_intervenida,
                $p->indique_pieza,
            ])));
            if ($piezas !== '' && !empty($p->origen_pieza)) {
                $piezas .= " ({$p->origen_pieza})";
            }
            if (!empty($p->indique_fru)) {
                $piezas = trim($piezas . " [FRU: {$p->indique_fru}]");
            }

            $timeline[] = [
                'tipo'          => 'diagnostico',
                'modulo'        => 'Diagnóstico Portátil',
                'fecha'         => $fechaPort->format('d/m/Y H:i:s'),
                'fecha_iso'     => $fechaPort->format('Y-m-d H:i:s'),
                'analista'      => $p->nombre_analista ?: 'Sistema',
                'traslado'      => $this->limpiarTraslado($p->numero_traslado),
                'estado'        => $p->estado_final_equipo ?: ($p->estado_actual_equipo ?: 'Registrado'),
                'evidencia_url' => $evidenciaUrl !== '#' ? $evidenciaUrl : null,
                'detalles'      => array_filter([
                    'Tipo Gestión'             => $p->tipo_gestion,
                    'Estado Actual'            => $p->estado_actual_equipo,
                    'Estado Final'             => $p->estado_final_equipo,
                    'Diagnóstico / Comentario' => $p->diagnostico_laptop_intervenido,
                    'Garantía'                 => $p->garantia,
                    'Motivo Garantía'          => $p->porque_solicita_garantia,
                    'Ticket'                   => $p->numero_ticket,
                    'Piezas / FRU'             => $piezas,
                    'Serial Disco'             => $p->serial_disco,
                    'Motivo Baja'              => $p->motivo_baja,
                    'Test Lenovo'              => $p->realizo_test_lenovo,
                    'Energiza'                 => $p->energiza,
                    'Da Video'                 => $p->da_video,
                ], fn ($v) => $v !== null && trim((string) $v) !== ''),
                'icono'         => 'fa-laptop-medical',
                'color'         => $isBajaPort ? 'danger' : 'success',
                'is_baja'       => $isBajaPort,
                '_sort_ts'      => $fechaPort->timestamp,
                '_sort_id'      => (int) $p->id,
            ];
        }

        // Ordenar cronológicamente descendente (más reciente primero; desempate por ID desc)
        usort($timeline, function ($a, $b) {
            if ($b['_sort_ts'] !== $a['_sort_ts']) {
                return $b['_sort_ts'] <=> $a['_sort_ts'];
            }
            return $b['_sort_id'] <=> $a['_sort_id'];
        });

        // Limpiar claves internas de ordenamiento antes de serializar a JSON
        $timeline = array_map(function ($item) {
            unset($item['_sort_ts'], $item['_sort_id']);
            return $item;
        }, $timeline);

        return [
            'equipo_base' => $datos['datosBase'],
            'timeline'    => $timeline,
        ];
    }
}
