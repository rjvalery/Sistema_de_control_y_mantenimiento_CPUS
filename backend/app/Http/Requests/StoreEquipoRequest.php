<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreEquipoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre_analista'     => ['required', 'string', 'max:255'],
            'num_traslado'        => ['required', 'string', 'max:100'],
            'placa_id'            => ['required_without:placa', 'nullable', 'string', 'min:2', 'max:100'],
            'placa'               => ['required_without:placa_id', 'nullable', 'string', 'min:2', 'max:100'],
            'serial'              => ['nullable', 'string', 'max:100'],
            'tipo_gestion'        => ['required', 'string', 'max:100'],
            'energiza'               => ['required', 'string', 'max:50'],
            'da_video'               => ['required', 'string', 'max:50'],
            'estado_limpieza'        => ['required', 'string', 'in:Limpia,Sucia'],
            'requiere_pasta_termica' => ['required', 'string', 'in:Si,No'],
            'estado_actual'          => ['required', 'string', 'in:Funcional,Garantia,Pendiente Repuesto,Baja,Operativo,Pendiente'],
            'que_va_intervenir'   => ['required_if:tipo_gestion,Intervencion', 'nullable', 'string', 'max:150'],
            'componentes'         => ['nullable', 'array'],
            'origen_pieza'        => ['required_if:tipo_gestion,Intervencion', 'nullable', 'string', 'in:Nueva,Reacondicionada,Mixto', 'max:100'],
            'descripcion_novedad' => ['required_if:tipo_gestion,Novedad', 'nullable', 'string'],
            'motivo_baja'         => ['required_if:tipo_gestion,Baja', 'nullable', 'string', 'max:255'],
            'novedad_it'          => ['required_if:tipo_gestion,IT', 'nullable', 'string'],
            'descripcion_it'      => ['nullable', 'string'],
            'solucion_garantias'  => ['nullable', 'string'],
            'timestamp_registro'  => ['nullable', 'string', 'max:50'],
            'ubicacion_destino'   => ['required', 'string', 'max:150'],
            'foto_equipo'         => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'evidencia'           => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'foto'                => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'foto_ruta'           => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return [
            'nombre_analista'     => 'Nombre del analista',
            'num_traslado'        => 'Número de traslado',
            'placa_id'            => 'Placa ID o Serial',
            'placa'               => 'Placa ID',
            'serial'              => 'Serial',
            'tipo_gestion'        => 'Tipo de gestión',
            'energiza'               => '¿Energiza?',
            'da_video'               => '¿Da video?',
            'estado_limpieza'        => '¿Limpieza interna?',
            'requiere_pasta_termica' => '¿Cambio de pasta térmica?',
            'estado_actual'          => 'Estado actual del equipo',
            'que_va_intervenir'   => 'Componente a intervenir',
            'origen_pieza'        => 'Origen de la pieza',
            'descripcion_novedad' => 'Descripción de la novedad',
            'motivo_baja'         => 'Motivo de baja',
            'novedad_it'          => 'Información de gestión IT',
            'solucion_garantias'  => 'Solución o trámite de garantías',
            'ubicacion_destino'   => 'Ubicación destino',
            'evidencia'           => 'Evidencia fotográfica',
        ];
    }

    public function messages(): array
    {
        return [
            'que_va_intervenir.required_if'   => 'Debes seleccionar al menos una pieza a intervenir.',
            'origen_pieza.required_if'        => 'Debes seleccionar la condición (Nueva o Reacondicionada) de las piezas intervenidas.',
            'origen_pieza.in'                 => 'La condición de la pieza debe ser Nueva, Reacondicionada o Mixto.',
            'descripcion_novedad.required_if' => 'Debes describir la novedad del equipo.',
            'motivo_baja.required_if'         => 'Debes seleccionar el motivo de baja del equipo.',
            'novedad_it.required_if'          => 'Debes escribir la información de la gestión IT.',
        ];
    }
}
