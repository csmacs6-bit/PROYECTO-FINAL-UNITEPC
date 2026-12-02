<template>
  <q-page class="reports-page">
    <header><h1>Reportes</h1><p>Datos de los registros guardados. Actualización automática cada 30 segundos y al volver a esta ventana.</p></header>
    <q-linear-progress v-if="loading" indeterminate />
    <q-banner v-if="loadError" class="bg-red-1 text-negative">{{ loadError }}<template #action><q-btn flat label="Reintentar" @click="load" /></template></q-banner>
    <section class="filters">
      <q-select v-model="period" outlined dense emit-value map-options :options="periodOptions" label="Período" />
      <q-input v-if="period === 'day'" v-model="day" outlined dense type="date" label="Día" />
      <q-input v-if="period === 'month'" v-model="month" outlined dense type="month" label="Mes" />
      <q-input v-if="period === 'year'" v-model="year" outlined dense type="number" min="1000" max="9999" label="Año" />
      <template v-if="period === 'range'">
        <q-input v-model="from" outlined dense type="date" label="Desde" />
        <q-input v-model="to" outlined dense type="date" :min="from" label="Hasta" />
      </template>
      <q-select v-model="truck" outlined dense clearable emit-value map-options :options="records.camiones.map(r => ({ label: r.plate, value: r.id }))" label="Camión" />
      <q-select v-model="driver" outlined dense clearable emit-value map-options :options="records.conductores.map(r => ({ label: r.name, value: r.id }))" label="Conductor" />
      <q-select v-model="client" outlined dense clearable emit-value map-options :options="records.clientes.map(r => ({ label: r.name, value: r.id }))" label="Cliente (ida o retorno)" />
      <q-input v-model="search" outlined dense clearable label="Buscar viaje, ruta o remisión" />
      <q-btn outline no-caps icon="refresh" label="Actualizar" :loading="loading" @click="load" />
    </section>
    <q-banner v-if="!validPeriod" class="bg-orange-1 text-dark" role="alert">Completa un período válido. En un rango, la fecha final debe ser igual o posterior a la inicial.</q-banner>
    <q-btn color="primary" no-caps icon="print" label="Imprimir reporte / Guardar PDF" :disable="loading || !!loadError || !validPeriod" @click="printReport" />
    <p>Se imprime la pestaña seleccionada con todos los resultados de los filtros, sin paginación. Las fechas corresponden a salida, registro de combustible o servicio de mantenimiento según el dato.</p>
    <q-tabs v-model="tab" align="left" active-color="primary"><q-tab name="summary" label="Resumen general" /><q-tab name="expenses" label="Gastos mensuales" /><q-tab name="trips" label="Viajes y retornos" /><q-tab name="maintenance" label="Mantenimiento" /><q-tab name="payments" label="Cobros y remisiones" /></q-tabs>
    <q-tab-panels v-model="tab" animated>
      <q-tab-panel name="summary">
        <section class="kpi-grid">
          <kpi-card label="Fletes registrados" :value="money(totalFreight)" icon="payments" />
          <kpi-card label="Cobrado" :value="money(collected)" icon="check_circle" />
          <kpi-card label="Entregados por cobrar" :value="money(pending)" icon="schedule" />
          <kpi-card label="Gastos de operación" :value="money(totalExpenses)" icon="receipt_long" />
          <kpi-card label="Resultado previsto" :value="money(totalFreight - totalExpenses)" icon="trending_up" />
          <kpi-card label="Cobrado menos gastos" :value="money(collected - totalExpenses)" icon="account_balance_wallet" />
          <kpi-card label="Viajes registrados" :value="trips.length" icon="route" />
          <kpi-card label="Por regresar" :value="trips.filter(t => ['Pendiente de retorno', 'En retorno'].includes(t.status)).length" icon="keyboard_return" />
        </section>
        <q-banner class="q-mt-md bg-blue-1 text-primary">Los fletes registrados incluyen importes aún por completar o cobrar. El resultado previsto no representa dinero cobrado. Los gastos incluyen diésel, viáticos, otros gastos y mantenimientos. Los cobros anteriores por carga se conservan como crédito hasta asignarlos a sus remisiones.</q-banner>
      </q-tab-panel>
      <q-tab-panel name="expenses">
        <q-table title="Gastos por mes" :rows="monthlyExpenses" :columns="expenseColumns" row-key="month" flat bordered no-data-label="No hay gastos registrados." :pagination="{ rowsPerPage: 12 }" />
        <p>Los gastos del viaje se agrupan por fecha de salida; las cargas adicionales de combustible, por su fecha de registro. El diésel inicial se cuenta una sola vez. El mantenimiento se agrupa por fecha del servicio.</p>
      </q-tab-panel>
      <q-tab-panel name="trips">
        <q-table title="Viajes de ida y vuelta" :rows="trips" :columns="tripColumns" row-key="id" flat bordered wrap-cells no-data-label="No hay viajes para estos filtros." :pagination="{ rowsPerPage: 15 }" />
      </q-tab-panel>
      <q-tab-panel name="maintenance">
        <kpi-card label="Costo de mantenimiento" :value="money(maintenance.reduce((s, r) => s + Number(r.cost), 0))" icon="build" />
        <q-table class="q-mt-md" :rows="maintenance" :columns="maintenanceColumns" row-key="id" flat bordered no-data-label="No hay mantenimientos para estos filtros." />
      </q-tab-panel>
      <q-tab-panel name="payments">
        <q-table title="Fletes, retornos y remisiones" :rows="payments" :columns="paymentColumns" row-key="key" flat bordered wrap-cells no-data-label="No hay fletes para estos filtros." :pagination="{ rowsPerPage: 15 }" />
        <q-btn class="q-mt-md" color="primary" no-caps label="Gestionar facturación y cobros" to="/fletes" />
      </q-tab-panel>
    </q-tab-panels>
  </q-page>
</template>
<script setup>
import { computed, ref } from 'vue'
import { useQuasar } from 'quasar'
import { matchesPeriod, isValidPeriod, printTableReport } from 'src/services/report-print'
import KpiCard from 'components/KpiCard.vue'
import { money } from 'src/data/mock'
import { records, moduleData } from 'src/services/registrations'
import { tripRows, freightRows, freightAmount, collectedAmount, pendingAmount, useLiveRecords, today } from 'src/services/analytics'
const { loading, loadError, load } = useLiveRecords()
const tab = ref('summary'), month = ref(''), truck = ref(null), driver = ref(null), client = ref(null), search = ref('')
const period = ref('all'), day = ref(today()), year = ref(today().slice(0, 4)), from = ref(today()), to = ref(today())
const periodOptions = [{ label: 'Todos', value: 'all' }, { label: 'Diario', value: 'day' }, { label: 'Mensual', value: 'month' }, { label: 'Anual', value: 'year' }, { label: 'Rango de fechas', value: 'range' }]
month.value = today().slice(0, 7)
const periodFilter = computed(() => ({ period: period.value, day: day.value, month: month.value, year: String(year.value || ''), from: from.value, to: to.value }))
const validPeriod = computed(() => isValidPeriod(periodFilter.value))
const inMonth = date => matchesPeriod(date, periodFilter.value)
const baseTrips = computed(() => tripRows.value.filter(t => (!truck.value || t.truck_id === truck.value) && (!driver.value || t.driver_id === driver.value) && (!client.value || t.client_id === client.value || t.returnCargo?.client_id === client.value) && (!search.value || [t.id, t.description, t.origin, t.destination, t.remissionNumber, t.returnCargo?.description].join(' ').toLowerCase().includes(search.value.toLowerCase()))))
const trips = computed(() => baseTrips.value.filter(t => inMonth(t.date) || (t.returnCargo && inMonth(t.returnCargo.departureDate || t.returnCargo.arrivalDate))))
const maintenance = computed(() => moduleData().maintenance.filter(m => inMonth(m.date) && (!truck.value || m.truck_id === truck.value) && ((!driver.value && !client.value && !search.value) || baseTrips.value.some(t => t.truck_id === m.truck_id))))
const payments = computed(() => freightRows.value.filter(r => inMonth(r.date) && (!client.value || r.client_id === client.value) && (!truck.value && !driver.value && !search.value || baseTrips.value.some(t => r.kind === 'remission' ? t.id === r.id : t.cargo_id === r.id || t.return_cargo_id === r.id))))
const totalFreight = computed(() => payments.value.filter(r => r.status !== 'Cancelado').reduce((sum, r) => sum + freightAmount(r), 0))
const collected = computed(() => payments.value.reduce((sum, r) => sum + collectedAmount(r), 0))
const pending = computed(() => pendingAmount(payments.value))
const monthlyExpenses = computed(() => {
  const groups = new Map()
  function add(date, category, amount) {
    if (!date || !inMonth(date)) return
    const key = date.slice(0, 7)
    if (!groups.has(key)) groups.set(key, { month: key, fuel: 0, food: 0, others: 0, maintenance: 0, total: 0 })
    const row = groups.get(key); row[category] += Number(amount || 0); row.total += Number(amount || 0)
  }
  for (const t of baseTrips.value) {
    // Initial fuel is stored on the trip and mirrored in Combustible.
    const original = records.viajes.find(r => r.id === t.id)
    add(t.date, 'fuel', original.fuel); add(t.date, 'food', t.food); add(t.date, 'others', Number(t.others || 0) + Number(t.tolls || 0))
  }
  for (const f of records.combustible.filter(f => !f.initial_trip_id && (!truck.value || f.truck_id === truck.value) && (f.trip_id ? baseTrips.value.some(t => t.id === f.trip_id) : !driver.value && !client.value && !search.value))) add(f.date, 'fuel', f.amount ?? Number(f.liters) * Number(f.price))
  for (const m of maintenance.value) add(m.date, 'maintenance', m.cost)
  return [...groups.values()].sort((a, b) => b.month.localeCompare(a.month))
})
const totalExpenses = computed(() => monthlyExpenses.value.reduce((s, r) => s + r.total, 0))
const cols = values => values.map(c => ({ align: 'left', sortable: true, ...c }))
const expenseColumns = cols([{ name: 'month', label: 'Mes', field: 'month' }, ...[['fuel', 'Diésel'], ['food', 'Viáticos'], ['others', 'Otros gastos'], ['maintenance', 'Mantenimiento'], ['total', 'Total']].map(([name, label]) => ({ name, label, field: name, format: money }))])
const tripColumns = cols([
  { name: 'id', label: 'Viaje', field: 'id' }, { name: 'description', label: 'Descripción', field: 'description' },
  { name: 'date', label: 'Salida de ida', field: 'date' }, { name: 'truck', label: 'Camión', field: 'truck' }, { name: 'driver', label: 'Conductor', field: 'driver' }, { name: 'client', label: 'Cliente de ida', field: 'client' },
  { name: 'route', label: 'Ruta de ida', field: t => t.origin + ' → ' + t.destination },
  { name: 'return', label: 'Carga de retorno', field: t => t.returnCargo ? t.returnCargo.description + ' · ' + t.returnCargo.origin + ' → ' + t.returnCargo.destination : 'Sin registrar' },
  { name: 'remissionNumber', label: 'Remisión', field: t => t.remissionNumber || '—' },
  { name: 'outboundFreight', label: 'Flete ida', field: 'outboundFreight', format: money },
  { name: 'returnFreight', label: 'Flete retorno', field: t => Number(t.returnCargo?.freight || 0), format: money },
  { name: 'freight', label: 'Flete total', field: 'freight', format: money },
  { name: 'returnedAt', label: 'Regreso a Cochabamba', field: t => t.returnedAt || '—' }, { name: 'status', label: 'Estado', field: 'status' },
])
const maintenanceColumns = cols(['date', 'truck', 'description', 'type', 'status', 'cost'].map((name, i) => ({ name, field: name, label: ['Fecha', 'Camión', 'Descripción', 'Tipo', 'Estado', 'Costo'][i], ...(name === 'cost' ? { format: money } : {}) })))
const paymentColumns = cols([
  { name: 'date', label: 'Fecha de salida', field: 'date' }, { name: 'description', label: 'Viaje / carga', field: 'description' }, { name: 'client', label: 'Cliente', field: 'client' },
  { name: 'remissionNumber', label: 'Remisión', field: r => r.remissionNumber || '—' }, { name: 'freight', label: 'Flete', field: r => Number(r.freight), format: money },
  { name: 'delivery', label: 'Entrega', field: r => r.completed ? 'Completado' : r.status }, { name: 'invoicedAt', label: 'Fecha facturada', field: r => r.invoicedAt || '—' }, { name: 'dueAt', label: 'Cobro estimado', field: r => r.dueAt || '—' },
  { name: 'paymentStatus', label: 'Cobro', field: 'paymentStatus' }, { name: 'paidAt', label: 'Fecha cobrada', field: r => r.paidAt || '—' },
])
const $q = useQuasar()
function printReport() {
  if (!validPeriod.value || loading.value || loadError.value) return
  const reports = {
    summary: { title: 'Resumen general', columns: cols([{ name: 'label', label: 'Concepto', field: 'label' }, { name: 'value', label: 'Valor', field: 'value' }]), rows: [
      ['Fletes registrados', money(totalFreight.value)], ['Cobrado', money(collected.value)], ['Entregados por cobrar', money(pending.value)],
      ['Gastos de operación', money(totalExpenses.value)], ['Resultado previsto', money(totalFreight.value - totalExpenses.value)],
      ['Cobrado menos gastos', money(collected.value - totalExpenses.value)], ['Viajes registrados', trips.value.length],
      ['Por regresar', trips.value.filter(t => ['Pendiente de retorno', 'En retorno'].includes(t.status)).length],
    ].map(([label, value]) => ({ label, value })) },
    expenses: { title: 'Gastos por mes', columns: expenseColumns, rows: monthlyExpenses.value },
    trips: { title: 'Viajes y retornos', columns: tripColumns, rows: trips.value },
    maintenance: { title: 'Mantenimiento', columns: maintenanceColumns, rows: maintenance.value },
    payments: { title: 'Cobros y remisiones', columns: paymentColumns, rows: payments.value },
  }
  const filter = periodFilter.value
  const periodLabel = { all: 'Todos', day: filter.day, month: filter.month, year: filter.year, range: filter.from + ' al ' + filter.to }[filter.period]
  const labels = ['Período: ' + periodLabel]
  if (truck.value) labels.push('Camión: ' + records.camiones.find(r => r.id === truck.value)?.plate)
  if (driver.value) labels.push('Conductor: ' + records.conductores.find(r => r.id === driver.value)?.name)
  if (client.value) labels.push('Cliente: ' + records.clientes.find(r => r.id === client.value)?.name)
  if (search.value) labels.push('Búsqueda: ' + search.value)
  try {
    printTableReport({ ...reports[tab.value], filters: labels, note: 'Las fechas corresponden a salida, registro de combustible o servicio según el dato. Los fletes incluyen importes pendientes de cobro. El resultado previsto no representa dinero cobrado. Los gastos incluyen diésel, viáticos, otros gastos y mantenimiento.' })
  } catch {
    $q.notify({ type: 'negative', message: 'No se pudo abrir la impresión. Intenta nuevamente.' })
  }
}
</script>
<style scoped>
.reports-page { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; min-width: 0; }
.reports-page > * { min-width: 0; }
h1 { margin: 0; color: #1f2937; font-size: 24px; font-weight: 900; }
p { color: #6b7280; }
.filters, .kpi-grid { display: grid; gap: 16px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
@media (max-width: 800px) { .filters, .kpi-grid { grid-template-columns: 1fr; } }
</style>
