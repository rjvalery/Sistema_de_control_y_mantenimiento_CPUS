<?php

namespace App\Console\Commands;

use App\Enums\EstadoActivo;
use App\Services\MaquinaEstadosService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SincronizarEstadosInventario extends Command
{
    protected $signature = 'inventario:sincronizar-estados {--dry-run : Simula la conciliación sin modificar la base de datos}';

    protected $description = 'Concilia de forma idempotente el estado canónico de todo inventario_general a partir de cpus_registros, portatiles_registros y soplado_registros';

    public function handle(MaquinaEstadosService $maquina): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun
            ? '=== SIMULACIÓN (--dry-run) DE SINCRONIZACIÓN DE ESTADOS ==='
            : '=== EJECUTANDO SINCRONIZACIÓN DE ESTADOS DE INVENTARIO ==='
        );

        $this->line('Construyendo índices en memoria de equipos, portátiles y soplado...');

        $hasLimpieza = Schema::hasColumn('cpus_registros', 'estado_limpieza');
        $hasPasta    = Schema::hasColumn('cpus_registros', 'requiere_pasta_termica');
        $colFechaSop = Schema::hasColumn('soplado_registros', 'fecha_registro')
            ? 'COALESCE(fecha_registro, created_at)'
            : 'created_at';
        $colFechaPort = Schema::hasColumn('portatiles_registros', 'fecha_creacion')
            ? 'COALESCE(created_at, fecha_creacion)'
            : 'created_at';

        // 1. Índice de últimos registros por identificador en Diagnóstico CPU (cpus_registros)
        $colsCpu = ['id', 'placa_id', 'serial', 'nombre_analista', 'estado_actual', 'fecha_creacion'];
        if ($hasLimpieza) $colsCpu[] = 'estado_limpieza';
        if ($hasPasta)    $colsCpu[] = 'requiere_pasta_termica';

        $mapCpu = [];
        foreach (DB::table('cpus_registros')->select($colsCpu)->orderBy('id', 'asc')->cursor() as $row) {
            $evento = [
                'modulo'                 => 'equipos',
                'modulo_label'           => 'Diagnóstico CPU',
                'id'                     => (int) $row->id,
                'ts'                     => $this->parseTimestamp($row->fecha_creacion),
                'fecha'                  => $row->fecha_creacion,
                'analista'               => $row->nombre_analista,
                'estado_actual'          => $row->estado_actual,
                'estado_limpieza'        => $hasLimpieza ? ($row->estado_limpieza ?? null) : null,
                'requiere_pasta_termica' => $hasPasta ? ($row->requiere_pasta_termica ?? null) : null,
            ];
            $this->indexarEvento($mapCpu, [$row->placa_id, $row->serial], $evento);
        }

        // 2. Índice de últimos registros en Portátiles (portatiles_registros)
        $mapPort = [];
        foreach (
            DB::table('portatiles_registros')
                ->selectRaw("id, placa_id_equipo, serial, serial_disco, nombre_analista, estado_actual_equipo, {$colFechaPort} as fecha_evt")
                ->orderBy('id', 'asc')
                ->cursor() as $row
        ) {
            $evento = [
                'modulo'               => 'portatiles',
                'modulo_label'         => 'Diagnóstico Portátiles',
                'id'                   => (int) $row->id,
                'ts'                   => $this->parseTimestamp($row->fecha_evt),
                'fecha'                => $row->fecha_evt,
                'analista'             => $row->nombre_analista,
                'estado_actual_equipo' => $row->estado_actual_equipo,
            ];
            $this->indexarEvento($mapPort, [$row->placa_id_equipo, $row->serial, $row->serial_disco], $evento);
        }

        // 3. Índice de últimos registros en Soplado (soplado_registros)
        $mapSop = [];
        foreach (
            DB::table('soplado_registros')
                ->selectRaw("id, placa_id, serial, nombre_analista, {$colFechaSop} as fecha_evt")
                ->orderBy('id', 'asc')
                ->cursor() as $row
        ) {
            $evento = [
                'modulo'       => 'soplado',
                'modulo_label' => 'soplado',
                'id'           => (int) $row->id,
                'ts'           => $this->parseTimestamp($row->fecha_evt),
                'fecha'        => $row->fecha_evt,
                'analista'     => $row->nombre_analista,
            ];
            $this->indexarEvento($mapSop, [$row->placa_id, $row->serial], $evento);
        }

        $conteoEstados = [];
        foreach (EstadoActivo::cases() as $case) {
            $conteoEstados[$case->value] = 0;
        }

        $totalProcesados = 0;
        $totalActualizados = 0;

        DB::table('inventario_general')
            ->select(['id', 'placa_id', 'serial', 'identificador_1', 'identificador_2', 'estado', 'intervenido', 'fecha_intervencion', 'analista_intervencion', 'modulo_intervencion'])
            ->orderBy('id', 'asc')
            ->chunk(500, function ($rows) use (
                &$mapCpu, &$mapPort, &$mapSop, &$conteoEstados, &$totalProcesados, &$totalActualizados, $maquina, $dryRun
            ) {
                foreach ($rows as $row) {
                    $totalProcesados++;

                    $claves = $this->extraerClaves([$row->placa_id, $row->serial, $row->identificador_1, $row->identificador_2]);

                    $evtCpu  = $this->buscarUltimo($mapCpu, $claves);
                    $evtPort = $this->buscarUltimo($mapPort, $claves);
                    $evtSop  = $this->buscarUltimo($mapSop, $claves);

                    $candidatos = array_values(array_filter([$evtCpu, $evtPort, $evtSop]));
                    $updates = [];

                    if (!empty($candidatos)) {
                        // Elegir la última intervención cronológica (desempate por ID)
                        usort($candidatos, function ($a, $b) {
                            if ($b['ts'] !== $a['ts']) {
                                return $b['ts'] <=> $a['ts'];
                            }
                            return $b['id'] <=> $a['id'];
                        });
                        $ultimo = $candidatos[0];

                        if ($ultimo['modulo'] === 'equipos') {
                            $nuevoEstado = $maquina->resolverEstadoDesdeModulo('equipos', [
                                'estado_actual'          => $ultimo['estado_actual'],
                                'estado_limpieza'        => $ultimo['estado_limpieza'],
                                'requiere_pasta_termica' => $ultimo['requiere_pasta_termica'],
                            ]);
                        } elseif ($ultimo['modulo'] === 'portatiles') {
                            $nuevoEstado = $maquina->resolverEstadoDesdeModulo('portatiles', [
                                'estado_actual_equipo' => $ultimo['estado_actual_equipo'],
                            ]);
                        } else {
                            // Soplado posterior al diagnóstico (o único registro): cierra el ciclo en Funcional
                            $nuevoEstado = EstadoActivo::FUNCIONAL;
                        }

                        if ((string) $row->estado !== $nuevoEstado->value) {
                            $updates['estado'] = $nuevoEstado->value;
                        }
                        if ((int) ($row->intervenido ?? 0) !== 1) {
                            $updates['intervenido'] = 1;
                        }
                        if (empty($row->fecha_intervencion) && !empty($ultimo['fecha'])) {
                            $updates['fecha_intervencion'] = $ultimo['fecha'];
                        }
                        if (empty($row->analista_intervencion) && !empty($ultimo['analista'])) {
                            $updates['analista_intervencion'] = $ultimo['analista'];
                        }
                        if (empty($row->modulo_intervencion)) {
                            $updates['modulo_intervencion'] = $ultimo['modulo_label'];
                        }
                    } else {
                        // Sin registros en módulos operativos
                        $estadoActualNorm = EstadoActivo::normalizar($row->estado);
                        if ($estadoActualNorm === EstadoActivo::BAJA) {
                            $nuevoEstado = EstadoActivo::BAJA;
                            if ((string) $row->estado !== $nuevoEstado->value) {
                                $updates['estado'] = $nuevoEstado->value;
                            }
                        } else {
                            $nuevoEstado = EstadoActivo::PENDIENTE_GESTION;
                            if ((string) $row->estado !== $nuevoEstado->value) {
                                $updates['estado'] = $nuevoEstado->value;
                            }
                            if ((int) ($row->intervenido ?? 0) !== 0) {
                                $updates['intervenido'] = 0;
                            }
                        }
                    }

                    $conteoEstados[$nuevoEstado->value] = ($conteoEstados[$nuevoEstado->value] ?? 0) + 1;

                    if (!empty($updates)) {
                        $totalActualizados++;
                        if (!$dryRun) {
                            DB::table('inventario_general')->where('id', $row->id)->update($updates);
                        }
                    }
                }
            });

        $filasTabla = [];
        foreach ($conteoEstados as $estado => $cantidad) {
            $filasTabla[] = [$estado, number_format($cantidad)];
        }
        $filasTabla[] = ['---', '---'];
        $filasTabla[] = ['TOTAL PROCESADOS', number_format($totalProcesados)];
        $filasTabla[] = [$dryRun ? 'A ACTUALIZAR (simulación)' : 'ACTUALIZADOS', number_format($totalActualizados)];

        $this->table(['Estado Canónico', 'Cantidad'], $filasTabla);

        return self::SUCCESS;
    }

    private function parseTimestamp($valor): int
    {
        if (empty($valor)) {
            return 0;
        }
        try {
            return Carbon::parse((string) $valor, 'America/Bogota')->timestamp;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function extraerClaves(array $valores): array
    {
        $claves = [];
        foreach ($valores as $v) {
            $limpio = strtoupper(trim((string) ($v ?? '')));
            if ($limpio === '' || $limpio === 'SIN-PLACA' || $limpio === 'SIN-SERIAL' || $limpio === 'N/A') {
                continue;
            }
            $claves[] = $limpio;
            if (preg_match('/^B([0-9]+)$/', $limpio, $m)) {
                $claves[] = $m[1];
                $claves[] = 'BR' . $m[1];
            } elseif (preg_match('/^BR([0-9]+)$/', $limpio, $m)) {
                $claves[] = $m[1];
                $claves[] = 'B' . $m[1];
            } elseif (ctype_digit($limpio)) {
                $claves[] = 'B' . $limpio;
                $claves[] = 'BR' . $limpio;
            }
        }
        return array_values(array_unique($claves));
    }

    private function indexarEvento(array &$mapa, array $identificadores, array $evento): void
    {
        foreach ($this->extraerClaves($identificadores) as $k) {
            if (
                !isset($mapa[$k])
                || $evento['ts'] > $mapa[$k]['ts']
                || ($evento['ts'] === $mapa[$k]['ts'] && $evento['id'] > $mapa[$k]['id'])
            ) {
                $mapa[$k] = $evento;
            }
        }
    }

    private function buscarUltimo(array &$mapa, array $claves): ?array
    {
        $mejor = null;
        foreach ($claves as $k) {
            if (!isset($mapa[$k])) {
                continue;
            }
            $cand = $mapa[$k];
            if (
                $mejor === null
                || $cand['ts'] > $mejor['ts']
                || ($cand['ts'] === $mejor['ts'] && $cand['id'] > $mejor['id'])
            ) {
                $mejor = $cand;
            }
        }
        return $mejor;
    }
}
