import assert from 'node:assert/strict'
import { records } from '../frontend/src/services/registrations.js'
import { tripRows, freightRows, freightAmount, collectedAmount, pendingAmount, legacyAvailable, dueDate, isCoboce } from '../frontend/src/services/analytics.js'
import { tripExpenses } from '../frontend/src/data/mock.js'
import { DIESEL_PRICE, dieselLiters } from '../frontend/src/services/fuel.js'

assert.equal(DIESEL_PRICE, 17.95)
assert.equal(dieselLiters(1795), 100)
assert.equal(dieselLiters(800), 44.57)
assert.equal(dieselLiters('750.50'), 41.81)
assert.equal(dieselLiters(''), 0)
assert.equal(pendingAmount([
  { kind: 'cargo', leg: 'Retorno', freight: '6500.00', completed: true, paymentStatus: 'Pendiente' },
  { kind: 'legacy', freight: '14000.00', completed: true, paymentStatus: 'Cobrado' },
]), 6500, 'Old receipts must never hide an unpaid completed return')

records.clientes = [{ id: 1, name: 'COBOCE R.L.' }, { id: 2, name: 'Cliente de retorno' }]
records.camiones = [{ id: 1, plate: 'ABC123' }]
records.conductores = [{ id: 1, name: 'Juan' }]
records.cargas = [
  { id: 1, client_id: 1, description: 'Cemento', freight: '5000.00', departureDate: '2026-11-01', status: 'Entregada' },
  { id: 2, client_id: 2, description: 'Retorno', freight: '2500.00', departureDate: '2026-11-03', status: 'En transito' },
]
records.viajes = [{ id: 1, cargo_id: 1, return_cargo_id: 2, client_id: 1, truck_id: 1, driver_id: 1, freight: '5000.00', fuel: '1000.00', food: '300.00', others: '50.00', status: 'En retorno', remissionNumber: 'REM-001', date: '2026-11-01', invoicedAt: '2026-11-04', paidAt: null }]
records.combustible = [
  { id: 1, trip_id: 1, initial_trip_id: 1, amount: '1000.00', liters: null, price: null },
  { id: 2, trip_id: 1, initial_trip_id: null, liters: '100.00', price: '3.74' },
]
assert.equal(tripRows.value[0].freight, 7500, 'Include the return freight once')
assert.equal(tripRows.value[0].fuel, 1374, 'Count initial diesel once plus additional fuel')
assert.equal(tripExpenses(tripRows.value[0]), 1724, 'Add numeric expenses, not decimal strings')
assert.equal(freightRows.value.length, 2, 'One COBOCE remission plus one return freight')
assert.equal(freightRows.value.reduce((sum, row) => sum + Number(row.freight), 0), 7500)
assert.equal(freightRows.value.find(row => row.kind === 'remission').completed, true, 'Outbound delivered while the truck is returning')
assert.equal(freightRows.value.find(row => row.kind === 'cargo').completed, false)
assert.equal(freightRows.value.find(row => row.id === 2 && row.kind === 'cargo').leg, 'Retorno')
assert.equal(freightRows.value.find(row => row.id === 2 && row.kind === 'cargo').returnTripId, 1)
assert.equal(freightRows.value.find(row => row.id === 2 && row.kind === 'cargo').tripLabel, '#1')
records.cargas[1].status = 'Entregada'
records.cargas[1].paymentStatus = 'Cobrado'
records.viajes[0].paidAt = '2026-11-07'
assert.equal(freightRows.value.filter(row => row.completed && row.paymentStatus === 'Cobrado').reduce((sum, row) => sum + Number(row.freight), 0), 7500, 'Reactive collection totals include outbound and return')
records.cargas[1].freight = '2700.00'
assert.equal(tripRows.value[0].freight, 7700, 'Return edits update financial totals immediately')
records.viajes[0].paidAt = null
records.cargas[0].paymentStatus = 'Cobrado'
records.cargas[0].paidAt = '2026-11-05'
records.cargas[1].paymentStatus = 'Pendiente'
assert.equal(legacyAvailable(1), 5000)
assert.equal(freightRows.value.reduce((sum, row) => sum + freightAmount(row), 0), 7700, 'Historical payments do not add freight income')
assert.equal(freightRows.value.reduce((sum, row) => sum + collectedAmount(row), 0), 5000, 'Retain historical cash without guessing which remission was paid')
assert.equal(pendingAmount(freightRows.value), 7700, 'Unallocated old cash cannot mark an individual freight as paid')
records.viajes[0].paidAt = '2026-11-05'
records.viajes[0].legacyPaidAmount = '5000.00'
assert.equal(legacyAvailable(1), 0)
assert.equal(freightRows.value.filter(row => row.kind === 'legacy').length, 0)
assert.equal(freightRows.value.reduce((sum, row) => sum + collectedAmount(row), 0), 5000, 'Allocating an old receipt never counts it twice')
records.viajes[0].legacyPaidAmount = 0
assert.equal(freightRows.value.reduce((sum, row) => sum + collectedAmount(row), 0), 10000, 'A genuinely new payment is separate from the old receipt')
records.viajes[0].client_id = 2
records.cargas[0].client_id = 2
records.viajes.push({ ...records.viajes[0], id: 2, return_cargo_id: null })
assert.equal(freightRows.value.filter(row => row.id === 1).length, 1, 'General cargo with several trips has one freight balance')
assert.equal(dueDate('2026-12-20'), '2027-01-04')
assert.equal(dueDate('2028-02-20'), '2028-03-06')
assert.equal(dueDate(null), '')
assert.equal(isCoboce('Cooperativa COBOCE RL'), true)
records.viajes = []
records.combustible = []
records.mantenimiento = []
for (const cargo of records.cargas) { cargo.status = 'Programada'; cargo.paymentStatus = 'Pendiente'; cargo.paidAt = null }
assert.equal(freightRows.value.length, 0, 'Cargo definitions without trips do not create freight balances')
assert.equal(pendingAmount(freightRows.value), 0)
assert.equal(records.cargas.length, 2, 'Starting over preserves the cargo definitions')
console.log('Analytics checks passed: expenses, returns, remissions, balances, reactivity and estimated dates.')
