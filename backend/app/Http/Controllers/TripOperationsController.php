<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TripOperationsController extends Controller
{
    public function deliverOutbound(Request $request, int $id)
    {
        $data = $request->validate(['arrivalDate' => 'required|date_format:Y-m-d'], ['required' => 'Indica la fecha de entrega.', 'date_format' => 'Elige una fecha de entrega válida.']);
        return DB::transaction(function () use ($id, $data) {
            $trip = DB::table('viajes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($trip, 404);
            abort_unless(in_array($trip->status, ['Programado', 'En transito', 'Pendiente de retorno']) && !$trip->returnedAt && !$trip->return_cargo_id, 422, 'Este viaje ya tiene su regreso registrado o está cancelado.');
            abort_if($data['arrivalDate'] < $trip->date, 422, 'La entrega no puede ser anterior a la salida del viaje.');
            abort_if(($trip->invoicedAt || $trip->paidAt) && $data['arrivalDate'] !== $trip->arrivalDate, 422, 'La entrega ya está asociada a una remisión facturada.');
            DB::table('viajes')->where('id', $id)->update([...$data, 'status' => 'Pendiente de retorno', 'updated_at' => now()]);
            DB::table('cargas')->where('id', $trip->cargo_id)->update([...$data, 'status' => 'Entregada', 'updated_at' => now()]);
            return response()->json(['data' => DB::table('viajes')->find($id)]);
        });
    }

    public function simpleReturn(Request $request, int $id)
    {
        $data = $request->validate([
            'client_id' => 'required|integer|exists:clientes,id',
            'description' => 'required|string|max:255',
            'origin' => 'required|string|max:255',
            'freight' => 'required|numeric|min:0|max:999999999999.99',
            'returnedAt' => 'required|date_format:Y-m-d',
        ], [
            'required' => 'Completa :attribute.', 'exists' => 'Selecciona un cliente de la lista.',
            'numeric' => 'Escribe un importe válido.', 'min' => 'El flete no puede ser negativo.',
            'max' => 'El dato de :attribute supera el máximo permitido.', 'date_format' => 'Elige una fecha de regreso válida.',
        ], ['client_id' => 'el cliente', 'description' => 'qué transportó de vuelta', 'origin' => 'desde dónde volvió', 'freight' => 'el flete del retorno', 'returnedAt' => 'la fecha de regreso']);
        return DB::transaction(function () use ($id, $data) {
            $trip = DB::table('viajes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($trip, 404);
            abort_unless(in_array($trip->status, ['Pendiente de retorno', 'Completado']) && $trip->arrivalDate && !$trip->return_cargo_id && !$trip->returnedAt, 422, 'Primero registra la entrega de ida. Si ya registraste el regreso, no debes repetirlo.');
            abort_if($data['returnedAt'] < $trip->arrivalDate, 422, 'El regreso no puede ser anterior a la entrega de ida.');
            $cargoId = DB::table('cargas')->insertGetId([
                'client_id' => $data['client_id'], 'description' => $data['description'], 'origin' => $data['origin'],
                'destination' => 'Cochabamba', 'freight' => $data['freight'], 'type' => 'Retorno',
                'weight' => null, 'departureDate' => null, 'arrivalDate' => $data['returnedAt'],
                'status' => 'Entregada', 'paymentStatus' => 'Pendiente', 'paidAt' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('viajes')->where('id', $id)->update(['return_cargo_id' => $cargoId, 'returnedAt' => $data['returnedAt'], 'status' => 'Completado', 'updated_at' => now()]);
            return response()->json(['data' => DB::table('viajes')->find($id), 'cargo' => DB::table('cargas')->find($cargoId)], 201);
        });
    }

    public function emptyReturn(Request $request, int $id)
    {
        $data = $request->validate(['returnedAt' => 'required|date_format:Y-m-d'], ['required' => 'Indica la fecha de regreso.', 'date_format' => 'Elige una fecha de regreso válida.']);
        return DB::transaction(function () use ($id, $data) {
            $trip = DB::table('viajes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($trip, 404);
            abort_unless(in_array($trip->status, ['Pendiente de retorno', 'Completado']) && $trip->arrivalDate && !$trip->return_cargo_id && !$trip->returnedAt, 422, 'Primero registra la entrega de ida. Si ya registraste el regreso, no debes repetirlo.');
            abort_if($data['returnedAt'] < $trip->arrivalDate, 422, 'El regreso no puede ser anterior a la entrega de ida.');
            DB::table('viajes')->where('id', $id)->update([...$data, 'status' => 'Completado', 'updated_at' => now()]);
            return response()->json(['data' => DB::table('viajes')->find($id)]);
        });
    }

    public static function isCoboce(string $name): bool
    {
        return str_contains(mb_strtoupper($name), 'COBOCE');
    }

    public function remission(Request $request, int $id)
    {
        $data = $request->validate([
            'remissionNumber' => ['sometimes', 'required', 'string', 'max:255', \Illuminate\Validation\Rule::unique('viajes')->ignore($id)],
            'invoiced' => ['sometimes', 'boolean'],
            'paid' => ['sometimes', 'boolean'],
            'useLegacyPayment' => ['sometimes', 'boolean'],
        ]);
        abort_if(isset($data['remissionNumber']) && trim($data['remissionNumber']) === '', 422, 'Indica el número de remisión.');
        return DB::transaction(function () use ($id, $data) {
            $trip = DB::table('viajes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($trip, 404);
            $client = DB::table('clientes')->find($trip->client_id);
            abort_unless(self::isCoboce($client->name), 422, 'Este control de remisiones corresponde a COBOCE R.L.');
            $changes = [];
            if (isset($data['remissionNumber'])) $changes['remissionNumber'] = trim($data['remissionNumber']);
            $number = $changes['remissionNumber'] ?? $trip->remissionNumber;
            $today = Carbon::now('America/La_Paz')->toDateString();
            if (array_key_exists('invoiced', $data)) {
                abort_if($data['invoiced'] && (!$number || !in_array($trip->status, ['Pendiente de retorno', 'En retorno', 'Completado'])), 422, 'Registra la remisión y completa la entrega de ida antes de facturar.');
                abort_if(!$data['invoiced'] && $trip->paidAt, 422, 'Desmarca Cobrado antes de desmarcar Facturado.');
                $changes['invoicedAt'] = $data['invoiced'] ? ($trip->invoicedAt ?? $today) : null;
            }
            if (array_key_exists('paid', $data)) {
                $invoicedAt = array_key_exists('invoicedAt', $changes) ? $changes['invoicedAt'] : $trip->invoicedAt;
                abort_if($data['paid'] && (!$invoicedAt || !$number || !in_array($trip->status, ['Pendiente de retorno', 'En retorno', 'Completado'])), 422, 'Primero completa y factura la remisión.');
                if (!$data['paid']) {
                    $changes['legacyPaidAmount'] = 0;
                } elseif (!$trip->paidAt && ($data['useLegacyPayment'] ?? false)) {
                    $cargo = DB::table('cargas')->where('id', $trip->cargo_id)->lockForUpdate()->first();
                    $allocated = DB::table('viajes')->where('cargo_id', $trip->cargo_id)->sum('legacyPaidAmount');
                    abort_unless($cargo->paymentStatus === 'Cobrado' && $cargo->paidAt && round((float) $cargo->freight - (float) $allocated, 2) >= round((float) $trip->freight, 2), 422, 'El cobro anterior no tiene saldo suficiente para esta remisión.');
                    $changes['legacyPaidAmount'] = $trip->freight;
                    $changes['paidAt'] = $cargo->paidAt;
                }
                $changes['paidAt'] ??= $data['paid'] ? ($trip->paidAt ?? $today) : null;
            }
            DB::table('viajes')->where('id', $id)->update([...$changes, 'updated_at' => now()]);
            return response()->json(['data' => DB::table('viajes')->find($id)]);
        });
    }

    public function returnCargo(Request $request, int $id)
    {
        $data = $request->validate([
            'description' => 'required|string|max:255', 'type' => 'required|string|max:255',
            'weight' => 'required|numeric|min:0.01|max:999999999999.99',
            'client_id' => 'required|integer|exists:clientes,id',
            'origin' => 'required|string|max:255', 'destination' => 'required|string|in:Cochabamba',
            'freight' => 'required|numeric|min:0|max:999999999999.99',
            'departureDate' => 'required|date_format:Y-m-d',
            'arrivalDate' => 'nullable|date_format:Y-m-d|after_or_equal:departureDate',
            'observations' => 'nullable|string|max:5000',
            'outboundArrivalDate' => 'required|date_format:Y-m-d|before_or_equal:departureDate',
        ]);
        return DB::transaction(function () use ($id, $data) {
            $trip = DB::table('viajes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($trip, 404);
            abort_if($trip->return_cargo_id || $trip->status === 'Cancelado', 422, 'El viaje ya tiene retorno registrado o está cancelado.');
            abort_if($data['outboundArrivalDate'] < $trip->date, 422, 'La entrega de ida no puede ser anterior a la salida.');
            abort_if($data['weight'] > DB::table('camiones')->find($trip->truck_id)->capacity, 422, 'La carga de retorno supera la capacidad del camión.');
            $outbound = $data['outboundArrivalDate'];
            unset($data['outboundArrivalDate']);
            $cargoId = DB::table('cargas')->insertGetId([...$data, 'status' => 'En transito', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('viajes')->where('id', $id)->update(['return_cargo_id' => $cargoId, 'arrivalDate' => $outbound, 'status' => 'En retorno', 'returnedAt' => null, 'updated_at' => now()]);
            DB::table('cargas')->where('id', $trip->cargo_id)->update(['status' => 'Entregada', 'arrivalDate' => $outbound, 'updated_at' => now()]);
            return response()->json(['data' => DB::table('viajes')->find($id), 'cargo' => DB::table('cargas')->find($cargoId)], 201);
        });
    }

    public function closeReturn(Request $request, int $id)
    {
        $data = $request->validate(['returnedAt' => 'required|date_format:Y-m-d']);
        return DB::transaction(function () use ($id, $data) {
            $trip = DB::table('viajes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($trip, 404);
            abort_unless($trip->return_cargo_id && $trip->status === 'En retorno', 422, 'Primero registra la carga de retorno.');
            $cargo = DB::table('cargas')->find($trip->return_cargo_id);
            abort_if($data['returnedAt'] < $cargo->departureDate, 422, 'El regreso no puede ser anterior a la salida del retorno.');
            DB::table('viajes')->where('id', $id)->update([...$data, 'status' => 'Completado', 'updated_at' => now()]);
            DB::table('cargas')->where('id', $cargo->id)->update(['arrivalDate' => $data['returnedAt'], 'status' => 'Entregada', 'updated_at' => now()]);
            return response()->json(['data' => DB::table('viajes')->find($id), 'cargo' => DB::table('cargas')->find($cargo->id)]);
        });
    }
}
