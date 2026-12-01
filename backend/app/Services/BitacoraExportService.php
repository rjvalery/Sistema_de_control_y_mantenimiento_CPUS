<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

class BitacoraExportService
{
    /**
     * Genera una respuesta HTTP tipo StreamedResponse para descargar un CSV
     * iterando sobre los resultados con bajo consumo de memoria.
     *
     * @param string $nombreArchivo
     * @param array $encabezados
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     * @param \Closure $callbackFila Callback que recibe ($registro) y retorna un array con las columnas
     * @return StreamedResponse
     */
    public function exportarCsvStream(string $nombreArchivo, array $encabezados, $query, \Closure $callbackFila): StreamedResponse
    {
        $headersHttp = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $nombreArchivo . '"',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];

        $callbackStream = function () use ($encabezados, $query, $callbackFila) {
            $handle = fopen('php://output', 'w');

            // Insertar BOM UTF-8 para que Excel reconozca los caracteres especiales (tildes, ñ)
            fwrite($handle, "\xEF\xBB\xBF");

            // Escribir los encabezados (usamos ';' porque en español es el delimitador por defecto de Excel)
            fputcsv($handle, $encabezados, ';');

            // Iterar los resultados usando cursor() para evitar picos de memoria (RAM)
            foreach ($query->cursor() as $registro) {
                $filaTransformada = $callbackFila($registro);
                fputcsv($handle, $filaTransformada, ';');
            }

            fclose($handle);
        };

        return response()->stream($callbackStream, 200, $headersHttp);
    }

    /**
     * Genera un StreamedResponse CSV permitiendo escribir filas desde múltiples tablas/fuentes
     * mediante un callback que recibe la función $escribirFila(array $columnas).
     */
    public function exportarCsvDesdeCallback(string $nombreArchivo, array $encabezados, \Closure $escritorFilas): StreamedResponse
    {
        $headersHttp = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $nombreArchivo . '"',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];

        $callbackStream = function () use ($encabezados, $escritorFilas) {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            $handle = fopen('php://output', 'w');

            // BOM UTF-8 para Excel en español
            fwrite($handle, "\xEF\xBB\xBF");

            // Delimitador ';' estándar en Excel en español
            fputcsv($handle, $encabezados, ';');

            $escribirFila = function (array $fila) use ($handle) {
                $filaLimpia = array_map(function ($val) {
                    if ($val === null) {
                        return '';
                    }
                    $str = (string) $val;
                    // Reemplazar saltos de línea y tabulaciones para evitar filas rotas en Excel
                    return trim(preg_replace('/[\r\n\t]+/', ' ', $str));
                }, $fila);
                fputcsv($handle, $filaLimpia, ';');
            };

            $escritorFilas($escribirFila);

            fclose($handle);
        };

        return response()->stream($callbackStream, 200, $headersHttp);
    }
}
