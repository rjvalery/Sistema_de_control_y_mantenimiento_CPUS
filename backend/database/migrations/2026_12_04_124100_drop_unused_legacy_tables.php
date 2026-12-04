<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('ci4_migrations');
        Schema::dropIfExists('personal_access_tokens');
    }

    public function down(): void
    {
        // Tablas heredadas sin uso activo (respaldo JSON disponible en storage/logs/)
    }
};
