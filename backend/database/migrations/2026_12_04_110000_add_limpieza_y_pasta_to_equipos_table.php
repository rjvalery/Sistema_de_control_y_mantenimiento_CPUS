<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipos', function (Blueprint $table) {
            if (!Schema::hasColumn('equipos', 'estado_limpieza')) {
                $table->string('estado_limpieza', 30)->nullable()->after('da_video');
            }
            if (!Schema::hasColumn('equipos', 'requiere_pasta_termica')) {
                $table->string('requiere_pasta_termica', 10)->nullable()->after('estado_limpieza');
            }
        });
    }

    public function down(): void
    {
        Schema::table('equipos', function (Blueprint $table) {
            if (Schema::hasColumn('equipos', 'requiere_pasta_termica')) {
                $table->dropColumn('requiere_pasta_termica');
            }
            if (Schema::hasColumn('equipos', 'estado_limpieza')) {
                $table->dropColumn('estado_limpieza');
            }
        });
    }
};
