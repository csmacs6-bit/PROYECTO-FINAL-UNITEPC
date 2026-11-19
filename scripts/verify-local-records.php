<?php

// Read-only snapshot for cross-checking the UI against the existing local database.
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$schema = json_decode(file_get_contents(__DIR__.'/../shared/registrations.json'), true);
$records = [];
foreach (array_keys($schema) as $table) {
    if ($table !== 'usuarios') $records[$table] = DB::table($table)->orderByDesc('id')->get()->map(fn ($row) => (array) $row)->all();
}
$clients = array_column($records['clientes'], 'name', 'id');
$coboce = fn ($id) => str_contains(mb_strtoupper($clients[$id] ?? ''), 'COBOCE');
$freight = $collected = $expenses = 0;
foreach ($records['viajes'] as $trip) {
    $expenses += (float) $trip['fuel'] + (float) $trip['food'] + (float) $trip['others'];
    if ($coboce($trip['client_id'])) {
        if ($trip['status'] !== 'Cancelado') $freight += (float) $trip['freight'];
        if ($trip['paidAt'] && in_array($trip['status'], ['Pendiente de retorno', 'En retorno', 'Completado'])) $collected += (float) $trip['freight'];
    }
}
foreach ($records['cargas'] as $cargo) {
    $linked = array_filter($records['viajes'], fn ($t) => $t['cargo_id'] == $cargo['id']);
    $returns = array_filter($records['viajes'], fn ($t) => $t['return_cargo_id'] == $cargo['id'] && $t['status'] !== 'Cancelado');
    $active = array_filter($linked, fn ($t) => $t['status'] !== 'Cancelado');
    if (!$linked && !$returns) continue;
    if ((!$coboce($cargo['client_id']) && $active) || $returns) {
        $freight += (float) $cargo['freight'];
        if ($cargo['paymentStatus'] === 'Cobrado' && $cargo['status'] === 'Entregada') $collected += (float) $cargo['freight'];
    } elseif ($cargo['paymentStatus'] === 'Cobrado') {
        $assigned = array_sum(array_column($linked, 'legacyPaidAmount'));
        $collected += max(0, (float) $cargo['freight'] - $assigned);
    }
}
foreach ($records['combustible'] as $fuel) {
    if (!$fuel['initial_trip_id']) $expenses += $fuel['amount'] === null ? (float) $fuel['liters'] * (float) $fuel['price'] : (float) $fuel['amount'];
}
foreach ($records['mantenimiento'] as $maintenance) $expenses += (float) $maintenance['cost'];

$snapshot = ['records' => $records, 'expected' => compact('freight', 'collected', 'expenses')];
file_put_contents(__DIR__.'/../.transport-verification.json', json_encode($snapshot, JSON_THROW_ON_ERROR));
echo 'Read-only local snapshot: '.count($records['viajes']).' trips, '.count($records['cargas'])." cargo records. No users or credentials exported.\n";
