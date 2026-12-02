<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TransportBackup
{
    // Parent records precede their dependants, including the linked driver account.
    public const TABLES = ['camiones', 'conductores', 'clientes', 'usuarios', 'cargas', 'viajes', 'combustible', 'mantenimiento'];

    public function create(string $directory): string
    {
        $tables = DB::transaction(function () {
            $tables = [];
            foreach (self::TABLES as $table) {
                $tables[$table] = DB::table($table)->orderBy('id')->lockForUpdate()->get()->map(fn ($row) => (array) $row)->all();
            }
            return $tables;
        });
        $encrypted = Crypt::encryptString(json_encode(['version' => 1, 'createdAt' => now()->toIso8601String(), 'tables' => $tables], JSON_THROW_ON_ERROR));
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el directorio de respaldos.');
        }
        $file = rtrim($directory, '/\\').'/transportes-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.enc';
        $handle = fopen($file, 'x');
        if (!$handle) throw new RuntimeException('No se pudo crear el respaldo.');
        try {
            if (fwrite($handle, $encrypted) !== strlen($encrypted)) throw new RuntimeException('El respaldo quedó incompleto.');
        } finally {
            fclose($handle);
        }
        if (hash_file('sha256', $file) !== hash('sha256', $encrypted)) throw new RuntimeException('No se pudo verificar el respaldo.');
        return $file;
    }

    public function restore(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) throw new RuntimeException('No se puede leer el respaldo.');
        $snapshot = json_decode(Crypt::decryptString(file_get_contents($file)), true, 512, JSON_THROW_ON_ERROR);
        if (($snapshot['version'] ?? null) !== 1 || array_keys($snapshot['tables'] ?? []) !== self::TABLES) {
            throw new RuntimeException('El formato del respaldo no es compatible.');
        }
        return DB::transaction(function () use ($snapshot) {
            foreach ([...self::TABLES, 'access_tokens'] as $table) {
                if (DB::table($table)->exists()) throw new RuntimeException('La recuperación requiere una base migrada sin registros. Los datos existentes no se sobrescriben.');
            }
            $counts = [];
            foreach (self::TABLES as $table) {
                $rows = $snapshot['tables'][$table];
                if (!is_array($rows)) throw new RuntimeException('El respaldo contiene una tabla inválida.');
                foreach (array_chunk($rows, 50) as $chunk) DB::table($table)->insert($chunk);
                $counts[$table] = DB::table($table)->count();
                if ($counts[$table] !== count($rows)) throw new RuntimeException('No se pudo verificar la recuperación.');
            }
            // Sessions are intentionally not restored: each user must sign in again.
            return $counts;
        });
    }
}
