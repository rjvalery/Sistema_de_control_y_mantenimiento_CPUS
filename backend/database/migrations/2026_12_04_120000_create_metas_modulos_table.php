<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('metas_modulos')) {
            Schema::create('metas_modulos', function (Blueprint $table) {
                $table->id();
                $table->string('modulo', 40)->unique();
                $table->string('nombre_mostrar', 100);
                $table->unsignedInteger('meta_diaria_analista')->default(15);
                $table->unsignedInteger('meta_diaria_global')->default(60);
                $table->unsignedInteger('meta_mensual')->default(1200);
                $table->unsignedTinyInteger('umbral_alerta')->default(80);
                $table->boolean('activo')->default(true);
                $table->string('actualizado_por', 150)->nullable();
                $table->timestamps();
            });
        }

        // Inicializar los 3 módulos operativos por defecto
        $defaults = [
            ['modulo' => 'cpu',        'nombre_mostrar' => 'Diagnóstico CPU'],
            ['modulo' => 'soplado',    'nombre_mostrar' => 'Soplado'],
            ['modulo' => 'portatiles', 'nombre_mostrar' => 'Diagnóstico Portátiles'],
        ];
        $now = now();
        foreach ($defaults as $item) {
            if (!DB::table('metas_modulos')->where('modulo', $item['modulo'])->exists()) {
                DB::table('metas_modulos')->insert([
                    'modulo'               => $item['modulo'],
                    'nombre_mostrar'       => $item['nombre_mostrar'],
                    'meta_diaria_analista' => 15,
                    'meta_diaria_global'   => 60,
                    'meta_mensual'         => 1200,
                    'umbral_alerta'        => 80,
                    'activo'               => true,
                    'actualizado_por'      => 'Sistema',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('metas_modulos');
    }
};
