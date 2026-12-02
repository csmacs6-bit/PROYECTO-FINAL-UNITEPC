<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('usuarios')->whereIn('role', ['Usuario', 'Operador'])
            ->update(['role' => 'Administrador', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Existing administrators cannot be distinguished from converted accounts.
    }
};
