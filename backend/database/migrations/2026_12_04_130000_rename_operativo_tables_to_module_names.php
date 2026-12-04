<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Renombra las tablas operativas para alinearlas con los nombres de sus módulos:
     * - equipos              -> cpus_registros
     * - garantias_portatiles -> portatiles_registros
     */
    public function up(): void
    {
        if (Schema::hasTable('equipos') && !Schema::hasTable('cpus_registros')) {
            Schema::rename('equipos', 'cpus_registros');
        }

        if (Schema::hasTable('garantias_portatiles') && !Schema::hasTable('portatiles_registros')) {
            Schema::rename('garantias_portatiles', 'portatiles_registros');
        }
    }

    /**
     * Revierte el renombrado a los nombres originales.
     */
    public function down(): void
    {
        if (Schema::hasTable('cpus_registros') && !Schema::hasTable('equipos')) {
            Schema::rename('cpus_registros', 'equipos');
        }

        if (Schema::hasTable('portatiles_registros') && !Schema::hasTable('garantias_portatiles')) {
            Schema::rename('portatiles_registros', 'garantias_portatiles');
        }
    }
};
