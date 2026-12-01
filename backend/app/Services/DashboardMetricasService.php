<?php

namespace App\Services;

use App\Models\DiademaLote;
use App\Models\Equipo;
use App\Models\GarantiaPortatil;
use App\Models\InventarioGeneral;
use App\Models\MonitorRegistro;
use App\Models\SopladoRegistro;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardMetricasService
{
    private const META_DIARIA_LINEA = 10;
    private const DIAS_POR_PERIODO = ['dia' => 1, 'semana' => 5, 'mes' => 22, 'anio' => 260];

    public function resolverDashboard(Request $request): array
    {
        $user = $request->user();
        $periodo = strtolower(trim((string) $request->get('periodo', 'dia')));
        $moduloFiltro = strtolower(trim((string) $request->get('modulo', 'todos')));
        if (!in_array($moduloFiltro, ['todos', 'cpu', 'soplado', 'portatiles', 'monitores', 'diademas'], true)) {
            $moduloFiltro = 'todos';
        }
        $page = max(1, (int) $request->get('page', 1));

        $esAdmin = $user && $user->hasRole('admin');
        $tieneGlobales = $esAdmin || ($user && $user->can('dashboard.metricas_globales'));
        $esRestringido = !$tieneGlobales && ($user && ($user->can('dashboard.ver_solo_propio') || $user->hasRole('analista') || $user->rol === 'analista'));

        $nombreUsuario = $user ? ($user->name ?? $user->nombre) : null;
        $idUsuario = $user ? $user->id : null;

        $filtroAnalistaNombre = null;
        $analistaIdFiltro = null;
        $analistasDisponibles = collect();

        if ($esRestringido) {
            $filtroAnalistaNombre = $nombreUsuario;
            $analistaIdFiltro = $idUsuario;
        } else {
            $analistasDisponibles = Usuario::where('rol', 'analista')->where('activo', true)->orderBy('nombre')->get();
            $paramAnalista = $request->get('analista_id');
            if ($paramAnalista && $paramAnalista !== 'todos') {
                $analistaObj = Usuario::find($paramAnalista);
                if ($analistaObj) {
                    $filtroAnalistaNombre = $analistaObj->name ?? $analistaObj->nombre;
                    $analistaIdFiltro = $analistaObj->id;
                }
            }
        }

        $fechaDesdeParam = $request->get('fecha_desde');
        $fechaHastaParam = $request->get('fecha_hasta');

        [$periodoStr, $inicio, $fin, $labelPeriodo] = $this->resolverRangoFechas(
            $periodo,
            $fechaDesdeParam,
            $fechaHastaParam
        );

        // Auto-saneamiento removido para evitar overhead (UPDATE en GET).
        // Se ejecuta por comando Artisan (SanearFechasInventario).

        $kpis = $this->calcularKpis($inicio, $fin, $filtroAnalistaNombre, $esRestringido, $nombreUsuario);
        $matriz = $this->obtenerMatrizIntervenciones($inicio, $fin, $filtroAnalistaNombre, $esRestringido, $nombreUsuario, $page, $user, $moduloFiltro);
        $deltaSemanal = $this->obtenerDeltaSemanal($filtroAnalistaNombre);

        // Capacidad y participación por línea técnica (5 módulos)
        $metaDiaria = (int) env('DASHBOARD_META_DIARIA_LINEA', self::META_DIARIA_LINEA);
        $diasPeriodo = self::DIAS_POR_PERIODO[$periodoStr] ?? null;
        $totalGlobalInterv = max(1, (int) $kpis['totalIntervenciones']);
        $construirLinea = function (
            string $clave,
            string $nombre,
            string $icono,
            int $total,
            int $unicos,
            string $etiquetaUnicos,
            string $rutaBitacora
        ) use ($metaDiaria, $diasPeriodo, $totalGlobalInterv, $kpis) {
            $capacidad = $diasPeriodo ? $metaDiaria * $diasPeriodo : max($total, 1);
            $participacion = $kpis['totalIntervenciones'] > 0
                ? round(($total / $totalGlobalInterv) * 100, 1)
                : 0.0;

            return [
                'clave'           => $clave,
                'nombre'          => $nombre,
                'icono'           => $icono,
                'total'           => $total,
                'unicos'          => $unicos,
                'etiqueta_unicos' => $etiquetaUnicos,
                'participacion'   => $participacion,
                'capacidad'       => $capacidad,
                'pct'             => (int) min(100, round(($total / max($capacidad, 1)) * 100)),
                'ruta'            => $rutaBitacora,
            ];
        };

        $lineas = [
            $construirLinea('cpu', 'Diagnóstico CPU', 'fa-desktop', $kpis['totalCPUs'], $kpis['unicosCPUs'], 'equipos únicos', 'equipos.index'),
            $construirLinea('soplado', 'Mantenimiento Soplado', 'fa-wind', $kpis['totalSoplado'], $kpis['unicosSoplado'], 'equipos únicos', 'soplado.index'),
            $construirLinea('portatiles', 'Portátiles', 'fa-laptop', $kpis['totalPortatiles'], $kpis['unicosPortatiles'], 'equipos únicos', 'portatiles.index'),
            $construirLinea('monitores', 'Monitores', 'fa-tv', $kpis['totalMonitores'], $kpis['unicosMonitores'], 'equipos únicos', 'monitores.index'),
            $construirLinea('diademas', 'Diademas', 'fa-headset', $kpis['totalDiademas'], $kpis['lotesDiademas'], 'lotes', 'diademas.index'),
        ];

        return array_merge([
            'periodo'              => $periodoStr,
            'modulo'               => $moduloFiltro,
            'labelPeriodo'         => $labelPeriodo,
            'fechaDesde'           => $inicio ? $inicio->toDateTimeString() : null,
            'fechaHasta'           => $fin ? $fin->toDateTimeString() : null,
            'rangoPersonalizado'   => (!empty(trim((string) $fechaDesdeParam)) || !empty(trim((string) $fechaHastaParam))),
            'esRestringido'        => $esRestringido,
            'analista_id'          => $analistaIdFiltro,
            'nombreAnalista'       => $filtroAnalistaNombre,
            'analistas'            => $analistasDisponibles,
            'deltaSemanal'         => $deltaSemanal,
            'lineas'               => $lineas,
        ], $kpis, $matriz);
    }

    private function columnaFechaSoplado(): string
    {
        return Schema::hasColumn('soplado_registros', 'fecha_registro')
            ? 'COALESCE(fecha_registro, created_at)'
            : 'created_at';
    }

    private function columnaFechaPortatiles(): string
    {
        return Schema::hasColumn('garantias_portatiles', 'fecha_creacion')
            ? 'COALESCE(created_at, fecha_creacion)'
            : 'created_at';
    }

    public function calcularKpis($inicio, $fin, $filtroAnalistaNombre, $esRestringido, $nombreUsuario): array
    {
        $analistaFiltro = $esRestringido ? $nombreUsuario : $filtroAnalistaNombre;
        $inicioStr = $inicio ? $inicio->toDateTimeString() : null;
        $finStr = $fin ? $fin->toDateTimeString() : null;

        // 1. Equipos (Diagnóstico CPU)
        $qCPUs = Equipo::query();
        if ($analistaFiltro) { $qCPUs->where('nombre_analista', $analistaFiltro); }
        if ($inicioStr && $finStr) { $qCPUs->whereBetween('fecha_creacion', [$inicioStr, $finStr]); }
        $totalCPUs = (clone $qCPUs)->count();
        $unicosCPUs = (clone $qCPUs)->selectRaw("COUNT(DISTINCT COALESCE(NULLIF(TRIM(placa_id), ''), NULLIF(TRIM(serial), ''), id)) as total")->value('total') ?? 0;

        // 2. Soplado (usa fecha_registro real con fallback a created_at)
        $colFechaSoplado = $this->columnaFechaSoplado();
        $qSoplado = SopladoRegistro::query();
        if ($analistaFiltro) { $qSoplado->where('nombre_analista', $analistaFiltro); }
        if ($inicioStr && $finStr) { $qSoplado->whereRaw("{$colFechaSoplado} BETWEEN ? AND ?", [$inicioStr, $finStr]); }
        $totalSoplado = (clone $qSoplado)->count();
        $unicosSoplado = (clone $qSoplado)->selectRaw("COUNT(DISTINCT COALESCE(NULLIF(TRIM(placa_id), ''), NULLIF(TRIM(serial), ''), id)) as total")->value('total') ?? 0;

        // 3. Portátiles
        $colFechaPort = $this->columnaFechaPortatiles();
        $qPortatiles = GarantiaPortatil::query();
        if ($analistaFiltro) { $qPortatiles->where('nombre_analista', $analistaFiltro); }
        if ($inicioStr && $finStr) { $qPortatiles->whereRaw("{$colFechaPort} BETWEEN ? AND ?", [$inicioStr, $finStr]); }
        $totalPortatiles = (clone $qPortatiles)->count();
        $unicosPortatiles = (clone $qPortatiles)->selectRaw("COUNT(DISTINCT COALESCE(NULLIF(TRIM(placa_id_equipo), ''), NULLIF(TRIM(serial), ''), id)) as total")->value('total') ?? 0;

        // 4. Monitores
        $totalMonitores = 0;
        $unicosMonitores = 0;
        if (Schema::hasTable('monitores_registros')) {
            $qMonitores = MonitorRegistro::query();
            if ($analistaFiltro) { $qMonitores->where('nombre_analista', $analistaFiltro); }
            if ($inicioStr && $finStr) { $qMonitores->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$inicioStr, $finStr]); }
            $totalMonitores = (clone $qMonitores)->count();
            $unicosMonitores = (clone $qMonitores)->selectRaw("COUNT(DISTINCT COALESCE(NULLIF(TRIM(serial), ''), NULLIF(TRIM(placa), ''), id)) as total")->value('total') ?? 0;
        }

        // 5. Diademas (total de unidades y cantidad de lotes)
        $totalDiademas = 0;
        $lotesDiademas = 0;
        if (Schema::hasTable('diademas_lotes')) {
            $qDiademas = DiademaLote::query();
            if ($analistaFiltro) { $qDiademas->where('nombre_analista', $analistaFiltro); }
            if ($inicioStr && $finStr) { $qDiademas->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$inicioStr, $finStr]); }
            $lotesDiademas = (clone $qDiademas)->count();
            $totalDiademas = (int) ((clone $qDiademas)->sum('total_unidades') ?? 0);
        }

        $totalIntervenciones = $totalCPUs + $totalSoplado + $totalPortatiles + $totalMonitores + $totalDiademas;

        // Tarjetas Inventario
        $cargadosQuery = InventarioGeneral::query();
        $cargadosGlobalQuery = InventarioGeneral::query();
        $intervenidosQuery = InventarioGeneral::where('intervenido', 1);
        $intervenidosGlobalQuery = InventarioGeneral::where('intervenido', 1);

        if ($inicioStr && $finStr) {
            $intervenidosQuery->whereRaw('COALESCE(fecha_intervencion, created_at) BETWEEN ? AND ?', [$inicioStr, $finStr]);
            $cargadosQuery->whereBetween('created_at', [$inicioStr, $finStr]);
        }

        if ($analistaFiltro) {
            $cargadosQuery->where(function ($q) use ($analistaFiltro) {
                $q->where('analista_intervencion', $analistaFiltro)->orWhere('usuario_cargue', $analistaFiltro);
            });
            $cargadosGlobalQuery->where(function ($q) use ($analistaFiltro) {
                $q->where('analista_intervencion', $analistaFiltro)->orWhere('usuario_cargue', $analistaFiltro);
            });
            $intervenidosQuery->where('analista_intervencion', $analistaFiltro);
            $intervenidosGlobalQuery->where('analista_intervencion', $analistaFiltro);
        }

        $totalCargados = $cargadosQuery->count();
        $totalCargadosGlobal = $cargadosGlobalQuery->count();
        $totalIntervenidos = $intervenidosQuery->count();
        $totalIntervenidosGlobal = $intervenidosGlobalQuery->count();

        $qPendBaja = InventarioGeneral::query()->where(function ($q) {
            $q->where(function ($p) {
                $p->where('intervenido', 0)->orWhereNull('intervenido');
            })->orWhereIn(DB::raw('UPPER(TRIM(estado))'), ['BAJA', 'DADO DE BAJA', 'DESCARTE', 'SCRAP', '1']);
        });
        if ($analistaFiltro) {
            $qPendBaja->where(function ($q) use ($analistaFiltro) {
                $q->where('analista_intervencion', $analistaFiltro)->orWhere('usuario_cargue', $analistaFiltro);
            });
        }
        $totalPendientesBaja = $qPendBaja->count();

        $trasladosQuery = InventarioGeneral::whereNotNull('num_traslado')->where('num_traslado', '!=', '');
        if ($analistaFiltro) {
            $trasladosQuery->where('analista_intervencion', $analistaFiltro);
        }
        $totalTraslados = $trasladosQuery->distinct('num_traslado')->count('num_traslado');

        $qBaja = InventarioGeneral::query()
            ->whereIn(DB::raw('UPPER(TRIM(estado))'), ['BAJA', 'DADO DE BAJA', 'DESCARTE', 'SCRAP', '1']);

        if ($analistaFiltro) {
            $qBaja->where('analista_intervencion', $analistaFiltro);
        }

        if ($inicioStr && $finStr) {
            $qBaja->whereRaw('COALESCE(fecha_intervencion, created_at) BETWEEN ? AND ?', [$inicioStr, $finStr]);
        }

        $qBaja->whereIn('id', function ($query) {
            $query->select(DB::raw('MAX(id)'))
                  ->from('inventario_general')
                  ->groupBy(DB::raw('COALESCE(serial, placa_id)'));
        });

        $totalBaja = $qBaja->count();

        // Analistas activos hoy en todos los módulos (collation-safe)
        $hoyBogota = Carbon::now('America/Bogota');
        $hoyIni = $hoyBogota->copy()->startOfDay()->toDateTimeString();
        $hoyFin = $hoyBogota->copy()->endOfDay()->toDateTimeString();

        $analistaExpr = function (string $col): string {
            if (DB::connection()->getDriverName() === 'mysql') {
                return "CONVERT(LOWER(TRIM({$col})) USING utf8mb4) COLLATE utf8mb4_unicode_ci as analista";
            }
            return "LOWER(TRIM({$col})) as analista";
        };

        $qEquiposHoy = DB::table('equipos')
            ->selectRaw($analistaExpr('nombre_analista'))
            ->whereBetween('fecha_creacion', [$hoyIni, $hoyFin])
            ->whereNotNull('nombre_analista')
            ->where('nombre_analista', '!=', '');

        $qSopladoHoy = DB::table('soplado_registros')
            ->selectRaw($analistaExpr('nombre_analista'))
            ->whereRaw("{$colFechaSoplado} BETWEEN ? AND ?", [$hoyIni, $hoyFin])
            ->whereNotNull('nombre_analista')
            ->where('nombre_analista', '!=', '');

        $qPortatilesHoy = DB::table('garantias_portatiles')
            ->selectRaw($analistaExpr('nombre_analista'))
            ->whereRaw("{$colFechaPort} BETWEEN ? AND ?", [$hoyIni, $hoyFin])
            ->whereNotNull('nombre_analista')
            ->where('nombre_analista', '!=', '');

        $qInventarioHoy = DB::table('inventario_general')
            ->selectRaw($analistaExpr('analista_intervencion'))
            ->where('intervenido', 1)
            ->whereRaw('COALESCE(fecha_intervencion, created_at) BETWEEN ? AND ?', [$hoyIni, $hoyFin])
            ->whereNotNull('analista_intervencion')
            ->where('analista_intervencion', '!=', '');

        if ($esRestringido) {
            $qEquiposHoy->where('nombre_analista', $nombreUsuario);
            $qSopladoHoy->where('nombre_analista', $nombreUsuario);
            $qPortatilesHoy->where('nombre_analista', $nombreUsuario);
            $qInventarioHoy->where('analista_intervencion', $nombreUsuario);
        }

        $subquery = $qEquiposHoy->union($qSopladoHoy)->union($qPortatilesHoy)->union($qInventarioHoy);

        if (Schema::hasTable('monitores_registros')) {
            $qMonHoy = DB::table('monitores_registros')
                ->selectRaw($analistaExpr('nombre_analista'))
                ->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$hoyIni, $hoyFin])
                ->whereNotNull('nombre_analista')
                ->where('nombre_analista', '!=', '');
            if ($esRestringido) { $qMonHoy->where('nombre_analista', $nombreUsuario); }
            $subquery = $subquery->union($qMonHoy);
        }

        if (Schema::hasTable('diademas_lotes')) {
            $qDiaHoy = DB::table('diademas_lotes')
                ->selectRaw($analistaExpr('nombre_analista'))
                ->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$hoyIni, $hoyFin])
                ->whereNotNull('nombre_analista')
                ->where('nombre_analista', '!=', '');
            if ($esRestringido) { $qDiaHoy->where('nombre_analista', $nombreUsuario); }
            $subquery = $subquery->union($qDiaHoy);
        }

        $analistasActivosHoy = DB::query()->fromSub($subquery, 'analistas')->count();

        return [
            'totalEquipos'         => $totalCPUs,
            'totalCPUs'            => $totalCPUs,
            'unicosCPUs'           => (int) $unicosCPUs,
            'totalSoplado'         => $totalSoplado,
            'unicosSoplado'        => (int) $unicosSoplado,
            'totalPortatiles'      => $totalPortatiles,
            'unicosPortatiles'     => (int) $unicosPortatiles,
            'totalMonitores'       => $totalMonitores,
            'unicosMonitores'      => (int) $unicosMonitores,
            'totalDiademas'        => $totalDiademas,
            'lotesDiademas'        => $lotesDiademas,
            'totalIntervenciones'  => $totalIntervenciones,
            'porcEq'               => $totalIntervenciones > 0 ? round(($totalCPUs / $totalIntervenciones) * 100, 1) : 0,
            'porcSp'               => $totalIntervenciones > 0 ? round(($totalSoplado / $totalIntervenciones) * 100, 1) : 0,
            'porcPt'               => $totalIntervenciones > 0 ? round(($totalPortatiles / $totalIntervenciones) * 100, 1) : 0,
            'porcMn'               => $totalIntervenciones > 0 ? round(($totalMonitores / $totalIntervenciones) * 100, 1) : 0,
            'porcDd'               => $totalIntervenciones > 0 ? round(($totalDiademas / $totalIntervenciones) * 100, 1) : 0,
            'totalTraslados'       => $totalTraslados,
            'totalAnalistas'       => Usuario::where('rol', 'analista')->where('activo', true)->count(),
            'analistasActivosHoy'  => $analistasActivosHoy,
            'totalBaja'            => $totalBaja,
            'statsInventario'      => [
                'total_cargados'            => $totalCargados,
                'total_cargados_global'     => $totalCargadosGlobal,
                'total_intervenidos'        => $totalIntervenidos,
                'total_intervenidos_global' => $totalIntervenidosGlobal,
                'pendientes'                => $totalPendientesBaja,
                'porcentaje'                => $totalCargadosGlobal > 0 ? min(100, round(($totalIntervenidosGlobal / $totalCargadosGlobal) * 100, 1)) : 0,
                'porcentaje_periodo'        => $totalCargadosGlobal > 0 ? min(100, round(($totalIntervenidos / $totalCargadosGlobal) * 100, 1)) : 0,
            ],
        ];
    }

    public function obtenerDeltaSemanal($filtroAnalistaNombre): float
    {
        $hoyBogota = Carbon::now('America/Bogota');
        $colFechaSoplado = $this->columnaFechaSoplado();
        $colFechaPort = $this->columnaFechaPortatiles();

        $contarSemana = function (Carbon $desde, Carbon $hasta) use ($filtroAnalistaNombre, $colFechaSoplado, $colFechaPort) {
            $desdeStr = $desde->toDateTimeString();
            $hastaStr = $hasta->toDateTimeString();

            $contarRegistros = function ($query, string $expresionFecha) use ($desdeStr, $hastaStr, $filtroAnalistaNombre) {
                $query->whereRaw("{$expresionFecha} BETWEEN ? AND ?", [$desdeStr, $hastaStr]);
                if ($filtroAnalistaNombre) {
                    $query->where('nombre_analista', $filtroAnalistaNombre);
                }

                return $query->count();
            };

            $total = $contarRegistros(Equipo::query(), 'fecha_creacion')
                + $contarRegistros(SopladoRegistro::query(), $colFechaSoplado)
                + $contarRegistros(GarantiaPortatil::query(), $colFechaPort);

            if (Schema::hasTable('monitores_registros')) {
                $total += $contarRegistros(MonitorRegistro::query(), 'COALESCE(fecha_ingreso, created_at)');
            }

            if (Schema::hasTable('diademas_lotes')) {
                $qDia = DiademaLote::query()->whereRaw('COALESCE(fecha_ingreso, created_at) BETWEEN ? AND ?', [$desdeStr, $hastaStr]);
                if ($filtroAnalistaNombre) {
                    $qDia->where('nombre_analista', $filtroAnalistaNombre);
                }
                $total += (int) ($qDia->sum('total_unidades') ?? 0);
            }

            return $total;
        };

        $semanaActual = $contarSemana($hoyBogota->copy()->startOfWeek(), $hoyBogota->copy()->endOfWeek());
        $semanaPrevia = $contarSemana($hoyBogota->copy()->subWeek()->startOfWeek(), $hoyBogota->copy()->subWeek()->endOfWeek());

        return $semanaPrevia > 0 ? round((($semanaActual - $semanaPrevia) / $semanaPrevia) * 100, 1) : ($semanaActual > 0 ? 100.0 : 0.0);
    }

    public function obtenerMatrizIntervenciones($inicio, $fin, $filtroAnalistaNombre, $esRestringido, $nombreUsuario, $page, $user, string $moduloFiltro = 'todos'): array
    {
        $texto = function (string $expresion): string {
            if (DB::connection()->getDriverName() === 'mysql') {
                return "CONVERT({$expresion} USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            }

            return "CAST({$expresion} AS TEXT)";
        };

        $colFechaSoplado = $this->columnaFechaSoplado();
        $colFechaPort = $this->columnaFechaPortatiles();

        $fuentes = [];

        if ($moduloFiltro === 'todos' || $moduloFiltro === 'cpu') {
            $fuentes[] = DB::table('equipos')->selectRaw("
                id,
                {$texto("'cpu'")} AS origen,
                {$texto('nombre_analista')} AS analista_intervencion,
                {$texto('num_traslado')} AS num_traslado,
                {$texto('placa_id')} AS placa_id,
                {$texto('serial')} AS serial,
                {$texto('placa_id')} AS identificador_1,
                {$texto('serial')} AS identificador_2,
                {$texto("'CPU'")} AS tipo_equipo,
                {$texto("'Diagnóstico CPU'")} AS modulo_intervencion,
                {$texto('estado_actual')} AS estado,
                fecha_creacion AS fecha_intervencion
            ");
        }

        if ($moduloFiltro === 'todos' || $moduloFiltro === 'soplado') {
            $fuentes[] = DB::table('soplado_registros')->selectRaw("
                id,
                {$texto("'soplado'")} AS origen,
                {$texto('nombre_analista')} AS analista_intervencion,
                {$texto('num_traslado')} AS num_traslado,
                {$texto('placa_id')} AS placa_id,
                {$texto('serial')} AS serial,
                {$texto('placa_id')} AS identificador_1,
                {$texto('serial')} AS identificador_2,
                {$texto("'CPU'")} AS tipo_equipo,
                {$texto("'Soplado'")} AS modulo_intervencion,
                {$texto('NULL')} AS estado,
                {$colFechaSoplado} AS fecha_intervencion
            ");
        }

        if ($moduloFiltro === 'todos' || $moduloFiltro === 'portatiles') {
            $fuentes[] = DB::table('garantias_portatiles')->selectRaw("
                id,
                {$texto("'portatiles'")} AS origen,
                {$texto('nombre_analista')} AS analista_intervencion,
                {$texto('numero_traslado')} AS num_traslado,
                {$texto('placa_id_equipo')} AS placa_id,
                {$texto('serial')} AS serial,
                {$texto('placa_id_equipo')} AS identificador_1,
                {$texto('serial')} AS identificador_2,
                {$texto("'PORTATIL'")} AS tipo_equipo,
                {$texto("'Diagnóstico Portátiles'")} AS modulo_intervencion,
                {$texto('estado_actual_equipo')} AS estado,
                {$colFechaPort} AS fecha_intervencion
            ");
        }

        if (($moduloFiltro === 'todos' || $moduloFiltro === 'monitores') && Schema::hasTable('monitores_registros')) {
            $fuentes[] = DB::table('monitores_registros')->selectRaw("
                id,
                {$texto("'monitores'")} AS origen,
                {$texto('nombre_analista')} AS analista_intervencion,
                {$texto('numero_traslado')} AS num_traslado,
                {$texto('COALESCE(placa, serial)')} AS placa_id,
                {$texto('serial')} AS serial,
                {$texto('COALESCE(placa, serial)')} AS identificador_1,
                {$texto('serial')} AS identificador_2,
                {$texto("'MONITOR'")} AS tipo_equipo,
                {$texto("'Monitores'")} AS modulo_intervencion,
                {$texto('estado_actual')} AS estado,
                COALESCE(fecha_ingreso, created_at) AS fecha_intervencion
            ");
        }

        if (($moduloFiltro === 'todos' || $moduloFiltro === 'diademas') && Schema::hasTable('diademas_lotes')) {
            $fuentes[] = DB::table('diademas_lotes')->selectRaw("
                id,
                {$texto("'diademas'")} AS origen,
                {$texto('nombre_analista')} AS analista_intervencion,
                {$texto('numero_traslado')} AS num_traslado,
                {$texto("CONCAT('Lote #', id, ' (', total_unidades, ' uds)')")} AS placa_id,
                {$texto('numero_traslado')} AS serial,
                {$texto("CONCAT('Lote #', id, ' (', total_unidades, ' uds)')")} AS identificador_1,
                {$texto('numero_traslado')} AS identificador_2,
                {$texto("'DIADEMA'")} AS tipo_equipo,
                {$texto("'Diademas'")} AS modulo_intervencion,
                {$texto("'Completado'")} AS estado,
                COALESCE(fecha_ingreso, created_at) AS fecha_intervencion
            ");
        }

        if (empty($fuentes)) {
            $vacio = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10, $page);
            return [
                'maquinasIntervenidas' => $vacio,
                'total_registros'      => 0,
                'total_paginas'        => 1,
                'pagina_actual'        => 1,
                'limite'               => 10,
            ];
        }

        $eventos = array_shift($fuentes);
        foreach ($fuentes as $f) {
            $eventos = $eventos->unionAll($f);
        }

        $qMatriz = DB::query()->fromSub($eventos, 'intervenciones');
        if ($esRestringido) {
            $qMatriz->where('analista_intervencion', $nombreUsuario);
        } elseif ($filtroAnalistaNombre) {
            $qMatriz->where('analista_intervencion', $filtroAnalistaNombre);
        }
        if ($inicio && $fin) {
            $qMatriz->whereBetween('fecha_intervencion', [$inicio->toDateTimeString(), $fin->toDateTimeString()]);
        }

        $limite = 10;
        $maquinasIntervenidas = $qMatriz
            ->orderByDesc('fecha_intervencion')
            ->orderByDesc('id')
            ->orderBy('origen')
            ->paginate($limite, ['*'], 'page', $page)
            ->withQueryString();
        $maquinasIntervenidas->setCollection($maquinasIntervenidas->getCollection()->map(fn ($m) => $this->mapearIntervencion($m, $user)));

        return [
            'maquinasIntervenidas' => $maquinasIntervenidas,
            'total_registros'      => $maquinasIntervenidas->total(),
            'total_paginas'        => $maquinasIntervenidas->lastPage(),
            'pagina_actual'        => $maquinasIntervenidas->currentPage(),
            'limite'               => $maquinasIntervenidas->perPage(),
        ];
    }

    private function mapearIntervencion($m, $user = null): array
    {
        $fecha = $m->fecha_intervencion;
        $mod = strtolower((string) $m->modulo_intervencion);

        if (str_contains($mod, 'portat') || str_contains($mod, 'laptop')) {
            $modulo = 'portatiles'; $moduloLabel = 'Portátil'; $ruta = 'portatiles.index'; $permiso = 'portatiles.ver_bitacora';
        } elseif (str_contains($mod, 'sopla') || str_contains($mod, 'limpie')) {
            $modulo = 'soplado'; $moduloLabel = 'Soplado'; $ruta = 'soplado.index'; $permiso = 'soplado.ver_bitacora';
        } elseif (str_contains($mod, 'monitor')) {
            $modulo = 'monitores'; $moduloLabel = 'Monitor'; $ruta = 'monitores.index'; $permiso = null;
        } elseif (str_contains($mod, 'diadema')) {
            $modulo = 'diademas'; $moduloLabel = 'Diademas'; $ruta = 'diademas.index'; $permiso = null;
        } else {
            $modulo = 'cpu'; $moduloLabel = 'Diagnóstico CPU'; $ruta = 'equipos.index'; $permiso = 'cpus.ver_bitacora';
        }

        $estadoRaw = strtoupper(trim((string) $m->estado));
        if (in_array($estadoRaw, ['BAJA', 'DADO DE BAJA', 'DESCARTE', 'SCRAP', '1'])) {
            [$estadoLabel, $estadoTono] = ['Baja', 'red'];
        } elseif (str_contains(strtolower($estadoRaw), 'garant')) {
            [$estadoLabel, $estadoTono] = ['Garantía', 'amber'];
        } elseif (str_contains(strtolower($estadoRaw), 'pend')) {
            [$estadoLabel, $estadoTono] = ['Pendiente', 'amber'];
        } else {
            [$estadoLabel, $estadoTono] = ['Completado', 'teal'];
        }

        $url = ($permiso === null || ($user && $user->can($permiso))) ? route($ruta) : null;

        return array_merge((array) $m, [
            'placa'              => $m->identificador_1 ?: ($m->placa_id ?: '—'),
            'serial'             => $m->identificador_2 ?: ($m->serial ?: '—'),
            'fecha_intervencion' => $fecha ? Carbon::parse($fecha)->format('Y-m-d H:i:s') : null,
            'hora'               => $fecha ? Carbon::parse($fecha)->format('H:i') : '--:--',
            'fecha_corta'        => $fecha ? Carbon::parse($fecha)->format('d/m/Y') : null,
            'modulo'             => $modulo,
            'modulo_label'       => $moduloLabel,
            'estado_label'       => $estadoLabel,
            'estado_tono'        => $estadoTono,
            'detalle_url'        => $url,
        ]);
    }

    public function resolverRangoFechas(string $periodo, ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $now = Carbon::now('America/Bogota');
        $inicio = null; $fin = null; $labelPeriodo = 'Histórico Completo';

        $fechaDesde = $fechaDesde !== null ? trim($fechaDesde) : '';
        $fechaHasta = $fechaHasta !== null ? trim($fechaHasta) : '';

        if ($fechaDesde !== '' || $fechaHasta !== '') {
            try {
                $inicio = $fechaDesde !== ''
                    ? Carbon::parse($fechaDesde, 'America/Bogota')->startOfDay()
                    : Carbon::create(2000, 1, 1, 0, 0, 0, 'America/Bogota');
                $fin = $fechaHasta !== ''
                    ? Carbon::parse($fechaHasta, 'America/Bogota')->endOfDay()
                    : $now->copy()->endOfDay();

                if ($inicio->gt($fin)) {
                    [$inicio, $fin] = [$fin->copy()->startOfDay(), $inicio->copy()->endOfDay()];
                }

                $labelPeriodo = 'Del ' . $inicio->format('d/m/Y') . ' al ' . $fin->format('d/m/Y');
                return [$periodo, $inicio, $fin, $labelPeriodo];
            } catch (\Exception $e) {
                // Continuar con el período estándar si el formato de fecha es inválido
            }
        }

        switch ($periodo) {
            case 'dia': case 'hoy':
                $periodo = 'dia'; $inicio = $now->copy()->startOfDay(); $fin = $now->copy()->endOfDay();
                $labelPeriodo = 'Hoy (' . $now->format('d/m/Y') . ')'; break;
            case 'semana':
                $periodo = 'semana'; $inicio = $now->copy()->startOfWeek(); $fin = $now->copy()->endOfWeek();
                $labelPeriodo = 'Esta Semana (' . $inicio->format('d/m') . ' al ' . $fin->format('d/m/Y') . ')'; break;
            case 'mes':
                $periodo = 'mes'; $inicio = $now->copy()->startOfMonth(); $fin = $now->copy()->endOfMonth();
                $meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
                $labelPeriodo = 'Este Mes (' . $meses[$now->month - 1] . ' ' . $now->year . ')'; break;
            case 'anio': case 'ano':
                $periodo = 'anio'; $inicio = $now->copy()->startOfYear(); $fin = $now->copy()->endOfYear();
                $labelPeriodo = 'Este Año (' . $now->year . ')'; break;
            case 'todos': default:
                $periodo = 'todos'; $inicio = null; $fin = null; $labelPeriodo = 'Histórico Completo'; break;
        }
        return [$periodo, $inicio, $fin, $labelPeriodo];
    }
}
