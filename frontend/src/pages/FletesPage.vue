<template>
  <q-page class="freights-page">
    <header class="page-header">
      <div>
        <h1>{{ remissionsOnly ? 'Remisiones' : 'Fletes' }}</h1>
        <p>{{ remissionsOnly ? 'COBOCE R.L.: selecciona el viaje y registra su número de remisión. Aquí puedes seguir su entrega, facturación y cobro.' : 'Control de cobros de ida y retorno. Los números de remisión se registran en el apartado Remisiones del menú.' }}</p>
      </div>
      <q-btn v-if="remissionsOnly" color="primary" no-caps icon="add" label="Registrar remisión" :disable="loading || !!loadError || saving" @click="openRegistration" />
      <q-btn v-else outline color="primary" no-caps icon="description" label="Ir a Remisiones" to="/remisiones" />
    </header>
    <q-linear-progress v-if="loading" indeterminate />
    <q-banner v-if="loadError" class="bg-red-1 text-negative">{{ loadError }}<template #action><q-btn flat label="Reintentar" @click="load" /></template></q-banner>
    <section class="summary">
      <kpi-card label="Fletes entregados" :value="money(total)" icon="payments" />
      <kpi-card label="Por cobrar" :value="money(pending)" icon="schedule" />
      <kpi-card label="Cobrado" :value="money(collected)" icon="check_circle" />
    </section>
    <q-tabs v-if="!remissionsOnly" v-model="tab" align="left" active-color="primary"><q-tab name="all" label="Todos los fletes" /><q-tab name="remissions" label="Ida COBOCE R.L." /><q-tab name="returns" label="Fletes de retorno" /><q-tab name="other" label="Otros fletes" /></q-tabs>
    <section class="filters">
      <q-input v-model="search" outlined dense clearable label="Buscar remisión, viaje, cliente o camión" />
      <q-select v-model="status" outlined dense :options="['Todos', 'Por completar', 'Completado', 'Facturado', 'Por cobrar', 'Cobrado']" label="Estado" />
      <q-input v-model="month" outlined dense clearable type="month" label="Mes de salida" />
    </section>
    <q-banner v-if="remissionsOnly || tab === 'remissions'" class="bg-blue-1 text-primary">La remisión queda Completado al entregar la ida, aunque el camión todavía no haya vuelto. El cobro estimado es 15 días después de facturar; puedes marcar Cobrado en la fecha real.</q-banner>
    <q-banner v-if="!remissionsOnly && tab === 'returns'" class="bg-blue-1 text-primary">Los fletes de retorno aparecen automáticamente al registrar la carga de regreso. Puedes marcarlos como Cobrados cuando la carga esté entregada; su cobro es independiente del flete de ida.</q-banner>
    <q-banner v-if="legacyCredit" class="bg-orange-1 text-orange-10">Se conservan {{ money(legacyCredit) }} de cobros anteriores registrados por carga, pendientes de asignar a una remisión. No reducen lo pendiente de otros viajes o retornos. Al tickear una remisión puedes aplicar ese cobro anterior o registrar un cobro nuevo.</q-banner>
    <q-table :rows="filteredRows" :columns="columns" row-key="key" :pagination="{ rowsPerPage: 15 }" no-data-label="No hay registros para estos filtros." flat bordered wrap-cells>
      <template #body-cell-remissionNumber="props">
        <q-td :props="props">
          <template v-if="props.row.kind === 'remission'">
            <strong>{{ props.row.remissionNumber || 'Sin registrar' }}</strong>
            <q-btn v-if="remissionsOnly" flat dense round icon="edit" aria-label="Registrar o editar remisión" :disable="saving || loading || !!loadError" @click="editRemission(props.row)" />
          </template>
          <span v-else>—</span>
        </q-td>
      </template>
      <template #body-cell-stage="props"><q-td :props="props"><q-badge :label="stage(props.row)" :color="props.row.paymentStatus === 'Cobrado' ? 'positive' : 'primary'" /></q-td></template>
      <template #body-cell-invoiced="props">
        <q-td :props="props"><q-checkbox v-if="props.row.kind === 'remission'" :model-value="!!props.row.invoicedAt" label="Facturado" :disable="saving || loading || !!loadError || !props.row.completed || !props.row.remissionNumber || !!props.row.paidAt" @update:model-value="value => tick(props.row, 'invoiced', value)" /><span v-else>—</span></q-td>
      </template>
      <template #body-cell-paid="props">
        <q-td :props="props"><span v-if="props.row.kind === 'legacy'">Cobro anterior por asignar</span><q-checkbox v-else :model-value="props.row.paymentStatus === 'Cobrado'" label="Cobrado" :disable="saving || loading || !!loadError || !props.row.completed || (props.row.kind === 'remission' && !props.row.invoicedAt)" @update:model-value="value => tick(props.row, 'paid', value)" /></q-td>
      </template>
    </q-table>
    <q-dialog v-model="allocationOpen" persistent>
      <q-card style="width: 500px; max-width: 95vw">
        <q-card-section class="text-h6">Identificar el cobro de esta remisión</q-card-section>
        <q-card-section>La carga tiene un cobro anterior disponible. Aplicarlo conserva su fecha y evita contar el dinero dos veces. Usa Cobro nuevo si recibiste otro pago.</q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" :disable="saving" v-close-popup />
          <q-btn flat label="Cobro nuevo" :disable="saving" @click="allocate(false)" />
          <q-btn color="primary" label="Aplicar cobro anterior" :loading="saving" @click="allocate(true)" />
        </q-card-actions>
      </q-card>
    </q-dialog>
    <q-dialog v-if="remissionsOnly" v-model="remissionOpen" persistent>
      <q-card style="width: 560px; max-width: 95vw"><q-form @submit="saveNumber">
        <q-card-section class="text-h6">Registrar remisión</q-card-section>
        <q-card-section class="q-gutter-md">
          <q-banner v-if="numberError" class="bg-red-1 text-negative">{{ numberError }}</q-banner>
          <q-select v-model="selectedTripId" outlined label="Seleccionar viaje COBOCE R.L. *" :options="tripOptions" emit-value map-options :disable="saving" :rules="[value => !!value || 'Selecciona el viaje de la remisión.']">
            <template #no-option><q-item><q-item-section>No hay viajes COBOCE R.L. disponibles. Registra primero el viaje.</q-item-section></q-item></template>
          </q-select>
          <q-input v-model="number" outlined label="Número de remisión *" maxlength="255" :rules="[value => !!value?.trim() || 'Indica el número de remisión.']" :disable="saving || !selectedTripId" />
          <p v-if="selected">{{ selected.date }} · {{ selected.route }} · {{ money(selected.freight) }}</p>
        </q-card-section>
        <q-card-actions align="right"><q-btn flat label="Cancelar" :disable="saving" v-close-popup /><q-btn color="primary" type="submit" label="Guardar" :loading="saving" /></q-card-actions>
      </q-form></q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import KpiCard from 'components/KpiCard.vue'
import { money } from 'src/data/mock'
import { freightRows, freightAmount, pendingAmount, collectedAmount, legacyAvailable, today, useLiveRecords } from 'src/services/analytics'
import { tripOperation, updateFreightPayment } from 'src/services/registrations'
const { loading, loadError, load } = useLiveRecords()
const props = defineProps({ remissionsOnly: Boolean })
const $q = useQuasar()
const search = ref(''), month = ref(''), status = ref('Todos'), tab = ref('all')
const saving = ref(false), remissionOpen = ref(false), selected = ref(null), number = ref(''), numberError = ref('')
const pageRows = computed(() => props.remissionsOnly ? freightRows.value.filter(r => ['remission', 'legacy'].includes(r.kind)) : freightRows.value)
const total = computed(() => pageRows.value.filter(r => r.completed).reduce((sum, r) => sum + freightAmount(r), 0))
const pending = computed(() => pendingAmount(pageRows.value))
const collected = computed(() => pageRows.value.reduce((sum, r) => sum + collectedAmount(r), 0))
const legacyCredit = computed(() => freightRows.value.filter(r => r.kind === 'legacy').reduce((sum, r) => sum + Number(r.freight), 0))
const allocationOpen = ref(false), allocationRow = ref(null)
const stage = row => row.paymentStatus === 'Cobrado' ? 'Cobrado' : row.invoicedAt ? 'Facturado' : row.completed ? 'Completado' : row.status === 'Cancelado' ? 'Cancelado' : 'Por completar'
const filteredRows = computed(() => freightRows.value.filter(row => {
  const query = String(search.value || '').trim().toLowerCase()
  const matchesTab = props.remissionsOnly || tab.value === 'remissions' ? row.kind === 'remission' : tab.value === 'returns' ? row.leg === 'Retorno' : tab.value === 'other' ? row.kind !== 'remission' && row.leg !== 'Retorno' : true
  return matchesTab &&
    (!query || [row.id, row.tripLabel, row.leg, row.description, row.client, row.trucks, row.remissionNumber, row.route].join(' ').toLowerCase().includes(query)) &&
    (status.value === 'Todos' || (status.value === 'Por cobrar' ? row.completed && row.paymentStatus !== 'Cobrado' : stage(row) === status.value)) && (!month.value || row.date?.startsWith(month.value))
}))
const columns = [
  { name: 'leg', label: 'Tipo de flete', field: row => row.leg || 'Cobro anterior' },
  { name: 'tripLabel', label: 'Viaje asociado', field: row => row.tripLabel || '—' },
  { name: 'remissionNumber', label: 'Remisión', field: 'remissionNumber' },
  { name: 'description', label: 'Viaje / carga', field: 'description' },
  { name: 'date', label: 'Fecha de salida', field: 'date', sortable: true },
  { name: 'client', label: 'Cliente', field: 'client' },
  { name: 'trucks', label: 'Camión', field: 'trucks' },
  { name: 'route', label: 'Ruta', field: 'route' },
  { name: 'freight', label: 'Flete', field: row => Number(row.freight), format: money, sortable: true },
  { name: 'stage', label: 'Estado', field: stage },
  { name: 'invoiced', label: 'Facturación', field: 'invoicedAt' },
  { name: 'dueAt', label: 'Cobro estimado (+15 días)', field: row => row.dueAt ? row.dueAt + (!row.paidAt && row.dueAt < today() ? ' · Revisar cobro' : '') : '—' },
  { name: 'paid', label: 'Cobro', field: 'paidAt' },
  { name: 'paidAt', label: 'Fecha cobrada', field: row => row.paidAt || '—' },
].map(c => ({ align: 'left', ...c }))
const selectedTripId = ref(null)
const tripOptions = computed(() => freightRows.value.filter(row => row.kind === 'remission' && row.status !== 'Cancelado').map(row => ({ value: row.id, label: `#${row.id} · ${row.date} · ${row.description} · ${row.route}${row.remissionNumber ? ' · Remisión ' + row.remissionNumber : ''}` })))
watch(selectedTripId, id => {
  selected.value = freightRows.value.find(row => row.kind === 'remission' && row.id === id) || null
  number.value = selected.value?.remissionNumber || ''
  numberError.value = ''
})
function openRegistration() { selectedTripId.value = null; selected.value = null; number.value = ''; numberError.value = ''; remissionOpen.value = true }
function editRemission(row) { selectedTripId.value = row.id; selected.value = row; number.value = row.remissionNumber || ''; numberError.value = ''; remissionOpen.value = true }
async function saveNumber() {
  if (saving.value) return
  if (!selected.value) { numberError.value = 'Selecciona el viaje de la remisión.'; return }
  saving.value = true
  try { await tripOperation(selected.value.id, 'remision', { remissionNumber: number.value.trim() }); remissionOpen.value = false }
  catch (error) { numberError.value = Object.values(error.errors || {}).flat().join(' ') || error.message }
  finally { saving.value = false }
}
async function allocate(useLegacyPayment) {
  await tick(allocationRow.value, 'paid', true, useLegacyPayment, true)
  allocationOpen.value = false
}
async function tick(row, field, value, useLegacyPayment = false, chosen = false) {
  if (saving.value) return
  if (row.kind === 'remission' && field === 'paid' && value && !chosen && legacyAvailable(row.cargo_id) >= Number(row.freight) && legacyAvailable(row.cargo_id) > 0) {
    allocationRow.value = row; allocationOpen.value = true; return
  }
  saving.value = true
  try {
    if (row.kind === 'remission') await tripOperation(row.id, 'remision', { [field]: value, useLegacyPayment })
    else await updateFreightPayment(row.id, { paymentStatus: value ? 'Cobrado' : 'Pendiente', paidAt: value ? today() : null })
    $q.notify({ type: 'positive', message: 'Estado actualizado.' })
  } catch (error) { $q.notify({ type: 'negative', message: error.message }) }
  finally { saving.value = false }
}
</script>
<style scoped>
.freights-page { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; min-width: 0; }
.freights-page > * { min-width: 0; }
.page-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
h1 { margin: 0; color: #1f2937; font-size: 24px; font-weight: 900; }
p { color: #6b7280; }
.summary, .filters { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.filters { padding: 16px; border: 1px solid #dbeafe; border-radius: 12px; background: white; }
@media (max-width: 700px) { .summary, .filters { grid-template-columns: 1fr; } }
</style>
