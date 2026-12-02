<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

Artisan::command('transport:backup {--path= : Directorio de destino}', function () {
    try {
        $path = app(\App\Services\TransportBackup::class)->create($this->option('path') ?: storage_path('app/private/backups'));
        $this->info('Respaldo cifrado y verificado: '.$path);
        $this->comment('Conserva la APP_KEY de esta instalación por separado para poder recuperarlo.');
        return 0;
    } catch (\Throwable $error) {
        $this->error($error instanceof \RuntimeException ? $error->getMessage() : 'No se pudo crear el respaldo.');
        return 1;
    }
})->purpose('Respaldar los registros del transporte sin modificar la base');

Artisan::command('transport:restore {file : Respaldo cifrado .enc}', function () {
    try {
        $counts = app(\App\Services\TransportBackup::class)->restore($this->argument('file'));
        $this->table(['Tabla', 'Registros recuperados'], collect($counts)->map(fn ($count, $table) => [$table, $count])->values()->all());
        return 0;
    } catch (\Throwable $error) {
        $this->error($error instanceof \Illuminate\Contracts\Encryption\DecryptException ? 'El respaldo no es válido o la APP_KEY no coincide.' : ($error instanceof \RuntimeException ? $error->getMessage() : 'No se pudo recuperar el respaldo. La operación se revirtió.'));
        return 1;
    }
})->purpose('Recuperar registros en una base migrada vacía, conservando relaciones');

Artisan::command('transport:gps-check', function () {
    try {
        $position = app(\App\Services\Protrack::class)->location();
        $this->info('Protrack respondió correctamente. Estado: '.$position['status']);
        $this->info('Coordenadas válidas: '.($position['latitude'] !== null ? 'sí' : 'no'));
        return 0;
    } catch (\Throwable $error) {
        $this->error($error instanceof \RuntimeException ? $error->getMessage() : 'No se pudo completar el diagnóstico GPS.');
        return 1;
    }
})->purpose('Comprobar GPS sin mostrar credenciales, tokens ni coordenadas');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('transport:admin', function () {
    $name = $this->ask('Nombre completo');
    $username = mb_strtolower(trim((string) $this->ask('Usuario')));
    $password = $this->secret('Contraseña (mínimo 8 caracteres)');
    if (!$name || !$username || strlen((string) $password) < 8) {
        $this->error('Completa los datos y utiliza una contraseña de al menos 8 caracteres.');
        return 1;
    }
    if (DB::table('usuarios')->where('username', $username)->exists()) {
        $this->error('El usuario ya existe.');
        return 1;
    }
    DB::table('usuarios')->insert(['fullName' => $name, 'username' => $username, 'password' => Hash::make($password), 'role' => 'Administrador', 'status' => 'Activo', 'created_at' => now(), 'updated_at' => now()]);
    $this->info('Administrador creado.');
})->purpose('Crear el administrador inicial sin credenciales predeterminadas');

Artisan::command('transport:database', function () {
    $connection = config('database.connections.mysql');
    $database = $connection['database'];
    if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $database)) {
        $this->error('El nombre de la base de datos solo puede contener letras, números y guiones bajos.');
        return 1;
    }
    $connection['database'] = null;
    config(['database.connections.setup_transport' => $connection]);
    DB::connection('setup_transport')->statement("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    DB::purge('setup_transport');
    $this->info('Base de datos preparada: '.$database);
})->purpose('Crear la base MySQL configurada sin borrar datos existentes');
