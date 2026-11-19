<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class OperationalReset
{
    public function run(string $backupDirectory): array
    {
        return DB::transaction(function () use ($backupDirectory) {
            $tables = ['camiones', 'cargas', 'viajes', 'combustible', 'mantenimiento'];
            $snapshot = [];
            foreach ($tables as $table) {
                $snapshot[$table] = DB::table($table)->orderBy('id')->lockForUpdate()->get()->map(fn ($row) => (array) $row)->all();
            }
            $unchanged = [];
            foreach (['clientes', 'conductores', 'usuarios'] as $table) {
                $unchanged[$table] = hash('sha256', DB::table($table)->orderBy('id')->get()->toJson());
            }
            if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
                throw new RuntimeException('No se pudo crear la carpeta de respaldo. No se eliminaron registros.');
            }
            $backup = rtrim($backupDirectory, '/\\').'/before-operational-reset-'.now('America/La_Paz')->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
            $json = json_encode(['createdAt' => now('America/La_Paz')->toIso8601String(), 'tables' => $snapshot, 'fuelPricing' => json_decode(file_get_contents(base_path('../shared/fuel.json')), true)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $handle = fopen($backup, 'x');
            if (!$handle) throw new RuntimeException('No se pudo crear el respaldo. No se eliminaron registros.');
            try {
                $written = fwrite($handle, $json);
                fflush($handle);
            } finally {
                fclose($handle);
            }
            if ($written !== strlen($json) || hash_file('sha256', $backup) !== hash('sha256', $json)) {
                throw new RuntimeException('El respaldo no se pudo verificar. No se eliminaron registros.');
            }

            // Delete dependent records first, without disabling foreign-key constraints.
            foreach (['combustible', 'mantenimiento', 'viajes'] as $table) DB::table($table)->delete();
            DB::table('cargas')->update(['status' => 'Programada', 'arrivalDate' => null, 'paymentStatus' => 'Pendiente', 'paidAt' => null, 'updated_at' => now()]);
            DB::table('camiones')->whereIn('status', ['En transito', 'Mantenimiento'])->update(['status' => 'Disponible', 'updated_at' => now()]);

            foreach (['combustible', 'mantenimiento', 'viajes'] as $table) {
                if (DB::table($table)->exists()) throw new RuntimeException('La limpieza no se completó; se revierte la operación.');
            }
            foreach ($unchanged as $table => $hash) {
                if ($hash !== hash('sha256', DB::table($table)->orderBy('id')->get()->toJson())) throw new RuntimeException('Un registro base cambió; se revierte la operación.');
            }
            foreach (['camiones', 'cargas'] as $table) {
                if (DB::table($table)->count() !== count($snapshot[$table])) throw new RuntimeException('Un registro base falta; se revierte la operación.');
            }
            return ['backup' => $backup, 'before' => array_map('count', $snapshot), 'after' => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all()];
        });
    }
}
