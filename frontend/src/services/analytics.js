import { computed, onMounted, onUnmounted, ref } from 'vue'
import { records, moduleData, loadRecords } from './registrations'
import { tripExpenses } from '../data/mock'

export const isCoboce = name => String(name || '').toUpperCase().includes('COBOCE')
export const freightAmount = row => row.kind === 'legacy' ? 0 : Number(row.freight || 0)
export const collectedAmount = row => row.completed && row.paymentStatus === 'Cobrado' ? Number(row.freight || 0) : 0
export const pendingAmount = rows => rows.filter(r => r.completed && r.kind !== 'legacy' && r.paymentStatus !== 'Cobrado').reduce((sum, r) => sum + freightAmount(r), 0)
export function legacyAvailable(cargoId) {
  const cargo = records.cargas.find(c => c.id === cargoId)
  if (cargo?.paymentStatus !== 'Cobrado') return 0
  return Math.max(0, Number(cargo.freight) - records.viajes.filter(t => t.cargo_id === cargoId).reduce((sum, t) => sum + Number(t.legacyPaidAmount || 0), 0))
}
export const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'America/La_Paz', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date())
export function dueDate(date) {
  if (!date) return ''
  const value = new Date(date + 'T12:00:00Z')
  value.setUTCDate(value.getUTCDate() + 15)
  return value.toISOString().slice(0, 10)
}
export const tripRows = computed(() => moduleData().trips.map(trip => {
  const extraFuel = records.combustible.filter(f => f.trip_id === trip.id && !f.initial_trip_id).reduce((sum, f) => sum + Number(f.amount ?? Number(f.liters) * Number(f.price)), 0)
  const returning = records.cargas.find(c => c.id === trip.return_cargo_id)
  return { ...trip, outboundFreight: Number(trip.freight), freight: Number(trip.freight) + Number(returning?.freight || 0), fuel: Number(trip.fuel || 0) + extraFuel, returnCargo: returning }
}))

export const freightRows = computed(() => {
  const clientName = id => records.clientes.find(c => c.id === id)?.name || 'Sin asignar'
  const truckName = id => records.camiones.find(t => t.id === id)?.plate || 'Sin asignar'
  const result = records.cargas.filter(c => {
    const activeTrips = records.viajes.filter(t => t.status !== 'Cancelado')
    return activeTrips.some(t => t.return_cargo_id === c.id) || (!isCoboce(clientName(c.client_id)) && activeTrips.some(t => t.cargo_id === c.id))
  }).map(c => {
    const trips = records.viajes.filter(t => t.cargo_id === c.id || t.return_cargo_id === c.id)
    const returnTrip = trips.find(t => t.return_cargo_id === c.id)
    return { ...c, key: 'cargo-' + c.id, kind: 'cargo', leg: returnTrip ? 'Retorno' : 'Ida', tripLabel: trips.map(t => '#' + t.id).join(', ') || 'Sin viaje asignado', returnTripId: returnTrip?.id ?? null, client: clientName(c.client_id), trucks: [...new Set(trips.map(t => truckName(t.truck_id)))].join(', '), route: c.origin + ' → ' + c.destination, completed: c.status === 'Entregada' || trips.some(t => t.cargo_id === c.id && ['Pendiente de retorno', 'En retorno', 'Completado'].includes(t.status)), date: c.departureDate || c.arrivalDate, paymentStatus: c.paymentStatus || 'Pendiente' }
  })
  for (const trip of records.viajes.filter(t => isCoboce(clientName(t.client_id)))) {
    result.push({ ...trip, key: 'trip-' + trip.id, kind: 'remission', leg: 'Ida', tripLabel: '#' + trip.id, client: clientName(trip.client_id), trucks: truckName(trip.truck_id), route: trip.origin + ' → ' + trip.destination, completed: ['Pendiente de retorno', 'En retorno', 'Completado'].includes(trip.status), paymentStatus: trip.paidAt ? 'Cobrado' : 'Pendiente', dueAt: dueDate(trip.invoicedAt) })
  }
  // Keep payments recorded under the old cargo ledger until explicitly assigned to a remission.
  for (const cargo of records.cargas.filter(c => c.paymentStatus === 'Cobrado' && isCoboce(clientName(c.client_id)))) {
    const linked = records.viajes.filter(t => t.cargo_id === cargo.id && isCoboce(clientName(t.client_id)))
    const credit = legacyAvailable(cargo.id)
    if (linked.length && credit > 0) result.push({ ...cargo, key: 'legacy-' + cargo.id, kind: 'legacy', client: clientName(cargo.client_id), description: 'Cobro anterior por carga: ' + cargo.description, freight: credit, completed: true, paymentStatus: 'Cobrado', date: cargo.departureDate, route: cargo.origin + ' → ' + cargo.destination, trucks: [...new Set(linked.map(t => truckName(t.truck_id)))].join(', ') })
  }
  return result
})

export function useLiveRecords() {
  const loading = ref(false)
  const loadError = ref('')
  let busy = false
  async function load() {
    if (busy) return
    busy = true
    loading.value = true
    try { await loadRecords('viajes'); loadError.value = '' }
    catch (error) { loadError.value = error.message }
    finally { loading.value = false; busy = false }
  }
  let timer
  const refresh = () => { if (document.visibilityState === 'visible') load() }
  onMounted(() => { load(); timer = setInterval(refresh, 30000); window.addEventListener('focus', refresh) })
  onUnmounted(() => { clearInterval(timer); window.removeEventListener('focus', refresh) })
  return { loading, loadError, load }
}

export const totalTripExpenses = trips => trips.reduce((sum, trip) => sum + tripExpenses(trip), 0)
