<?php

namespace App\Http\Controllers;

use App\Models\MetaModulo;
use Illuminate\Http\Request;

class MetaModuloController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user || (!$user->can('metas.configurar') && !$user->hasRole('admin'))) {
            return redirect()->route('dashboard')->with('error', 'No tienes permisos para configurar metas operativas.');
        }

        $mapa = MetaModulo::obtenerMapaActivas();
        $orden = array_keys(MetaModulo::MODULOS_OPERATIVOS);
        $metas = collect($orden)->map(fn ($clave) => $mapa->get($clave))->filter()->values();

        $ultimaMeta = $metas->sortByDesc('updated_at')->first();

        return view('metas.index', [
            'metas'               => $metas,
            'ultimaActualizacion' => $ultimaMeta?->updated_at,
            'actualizadoPor'      => $ultimaMeta?->actualizado_por,
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        if (!$user || (!$user->can('metas.configurar') && !$user->hasRole('admin'))) {
            return redirect()->route('dashboard')->with('error', 'No tienes permisos para modificar metas operativas.');
        }

        $modulosPermitidos = array_keys(MetaModulo::MODULOS_OPERATIVOS);

        $rules = [
            'metas' => ['required', 'array'],
        ];
        foreach ($modulosPermitidos as $clave) {
            $rules["metas.{$clave}.meta_diaria_analista"] = ['required', 'integer', 'min:1', 'max:50000'];
            $rules["metas.{$clave}.meta_diaria_global"]   = ['required', 'integer', 'min:1', 'max:50000'];
            $rules["metas.{$clave}.meta_mensual"]         = ['required', 'integer', 'min:1', 'max:50000'];
            $rules["metas.{$clave}.umbral_alerta"]        = ['required', 'integer', 'min:10', 'max:99'];
            $rules["metas.{$clave}.activo"]               = ['required', 'boolean'];
        }

        $validated = $request->validate($rules);
        $autor = $user->nombre ?? $user->usuario ?? 'Administrador';

        foreach ($modulosPermitidos as $clave) {
            $datos = $validated['metas'][$clave];
            MetaModulo::updateOrCreate(
                ['modulo' => $clave],
                [
                    'nombre_mostrar'       => MetaModulo::MODULOS_OPERATIVOS[$clave],
                    'meta_diaria_analista' => (int) $datos['meta_diaria_analista'],
                    'meta_diaria_global'   => (int) $datos['meta_diaria_global'],
                    'meta_mensual'         => (int) $datos['meta_mensual'],
                    'umbral_alerta'        => (int) $datos['umbral_alerta'],
                    'activo'               => (bool) $datos['activo'],
                    'actualizado_por'      => $autor,
                ]
            );
        }

        return redirect()->route('metas.index')->with('msg', 'Configuración de metas operativas guardada correctamente.');
    }
}
