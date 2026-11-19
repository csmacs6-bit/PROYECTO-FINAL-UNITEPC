import assert from 'node:assert/strict'
import { createSSRApp, h, defineComponent } from 'vue'
import { renderToString } from '@vue/server-renderer'
import Dashboard from '../frontend/src/pages/DashboardPage.vue'
import Reports from '../frontend/src/pages/ReportesPage.vue'
import Freights from '../frontend/src/pages/FletesPage.vue'
import Remissions from '../frontend/src/pages/RemisionesPage.vue'
import RegistrationDialog from '../frontend/src/components/RegistrationDialog.vue'
import Trips from '../frontend/src/pages/GenericModulePage.vue'
import ReturnDialog from '../frontend/src/components/ReturnCargoDialog.vue'
import { records } from '../frontend/src/services/registrations.js'
import { money } from '../frontend/src/data/mock.js'
import { readFileSync } from 'node:fs'
import { freightRows, freightAmount, collectedAmount } from '../frontend/src/services/analytics.js'

async function main() {
  globalThis.localStorage = { getItem: () => JSON.stringify({ token: 'test-only', role: 'Administrador' }) }
  globalThis.fetch = async url => ({ ok: true, status: 200, json: async () => ({ data: records[url.split('/').pop()] || [] }) })
  records.clientes = [{ id: 1, name: 'COBOCE R.L.' }, { id: 2, name: 'Cliente de retorno' }]
  records.camiones = [{ id: 1, plate: 'ABC123', status: 'Disponible' }]
  records.conductores = [{ id: 1, name: 'Juan' }]
  records.cargas = [
    { id: 1, client_id: 1, description: 'Cemento', origin: 'Cochabamba', destination: 'La Paz', freight: '5000.00', departureDate: '2026-11-01', status: 'Entregada' },
    { id: 2, client_id: 2, description: 'Retorno de prueba', origin: 'La Paz', destination: 'Cochabamba', freight: '2500.00', departureDate: '2026-11-03', status: 'En transito' },
  ]
  records.viajes = [{ id: 1, cargo_id: 1, return_cargo_id: 2, description: 'Viaje de prueba', client_id: 1, truck_id: 1, driver_id: 1, origin: 'Cochabamba', destination: 'La Paz', freight: '5000.00', fuel: '1000.00', food: '300.00', others: '50.00', status: 'En retorno', remissionNumber: 'REM-001', date: '2026-11-01', arrivalDate: '2026-11-02', invoicedAt: '2026-11-04', paidAt: null }]
  records.combustible = [{ id: 1, trip_id: 1, truck_id: 1, initial_trip_id: 1, amount: '1000.00', liters: null, price: null }]
  records.mantenimiento = [{ id: 1, truck_id: 1, cost: '200.00', date: '2026-11-01', status: 'Realizado' }]
  const snapshot = process.env.TRANSPORT_VERIFY_SNAPSHOT ? JSON.parse(readFileSync(process.env.TRANSPORT_VERIFY_SNAPSHOT, 'utf8')) : null
  if (snapshot) {
    Object.assign(records, snapshot.records)
    const revenue = freightRows.value.filter(r => r.status !== 'Cancelado').reduce((sum, r) => sum + freightAmount(r), 0)
    const cash = freightRows.value.reduce((sum, r) => sum + collectedAmount(r), 0)
    assert.ok(Math.abs(revenue - snapshot.expected.freight) < 0.005, 'Local DB and UI agree on freight totals')
    assert.ok(Math.abs(cash - snapshot.expected.collected) < 0.005, 'Local DB and UI agree on collected money, including historical payments')
  }

  async function render(component, props = {}) {
    const app = createSSRApp({ render: () => h(component, props) })
    const warnings = []
    app.config.warnHandler = text => warnings.push(text)
    const names = ['QPage', 'QLinearProgress', 'QBanner', 'QBtn', 'QTabs', 'QTab', 'QTabPanels', 'QTabPanel', 'QInput', 'QSelect', 'QTable', 'QTd', 'QBadge', 'QCheckbox', 'QDialog', 'QCard', 'QCardSection', 'QCardActions', 'QForm', 'QIcon', 'QSpace', 'QItem', 'QItemSection']
    for (const name of names) app.component(name, defineComponent({
      inheritAttrs: false,
      props: ['modelValue', 'rows', 'columns', 'label'],
      setup(p, { slots }) {
        return () => {
          if (name === 'QDialog' && !p.modelValue) return null
          if (name === 'QTable') return h('section', p.rows.map(row => h('p', p.columns.map(col => String(typeof col.field === 'function' ? col.field(row) : row[col.field] ?? '')).join(' | '))))
          return h('section', [p.label, slots.default?.()])
        }
      },
    }))
    app.directive('close-popup', {})
    const html = await renderToString(app)
    assert.equal(warnings.length, 0, warnings.join('\n'))
    assert.doesNotMatch(html, /NaN|\[object Object\]/)
    return html
  }
  const dashboard = await render(Dashboard)
  assert.ok(dashboard.includes(money(snapshot?.expected.freight ?? 7500)), 'Dashboard shows the expected freight total')
  assert.ok(dashboard.includes(money(snapshot?.expected.expenses ?? 1550)), 'Dashboard includes maintenance without duplicating diesel')
  if (snapshot) assert.ok(dashboard.includes(money(snapshot.expected.collected)), 'Dashboard preserves historical cash')
  else assert.ok(dashboard.includes('En retorno'))
  const reports = await render(Reports)
  if (!snapshot) {
    assert.ok(reports.includes('Retorno de prueba'))
    assert.ok(reports.includes('REM-001'))
    assert.ok(reports.includes('2026-11-19'), 'Estimated collection date appears in reports')
  }
  assert.ok(reports.includes(money(snapshot?.expected.expenses ?? 1550)))
  assert.ok(reports.includes(money(snapshot?.expected.freight ?? 7500)))
  const freights = await render(Freights)
  assert.ok(freights.includes(snapshot ? 'Fletes' : 'REM-001'))
  assert.ok(freights.includes('Ir a Remisiones'))
  assert.ok(freights.includes('Fletes de retorno'))
  if (!snapshot) assert.ok(freights.includes('Retorno de prueba'), 'Return freight is visible immediately on opening Fletes')
  assert.ok(!freights.includes('Registrar o editar remisión'))
  const remissions = await render(Remissions)
  assert.ok(remissions.includes('Registrar remisión'), 'Remissions have a separate registration entry point')
  assert.ok(remissions.includes('selecciona el viaje'), 'Registration is associated with a selected trip')
  const tripForm = await render(RegistrationDialog, { modelValue: true, moduleKey: 'viajes', record: records.viajes[0] })
  assert.doesNotMatch(tripForm.toLowerCase(), /remisi/, 'Trip registration and editing never ask for a remission number')
  assert.ok(tripForm.includes('Empresa'));
  assert.ok(tripForm.includes('de la carga que'));
  assert.doesNotMatch(tripForm, /Primero registra carga /i);
  const trips = await render(Trips, { moduleKey: 'viajes' })
  assert.ok(trips.includes(snapshot ? 'Viajes' : 'Ya volví a Cochabamba'))
  const simpleReturn = await render(ReturnDialog, { modelValue: true, trip: records.viajes[0], mode: 'return' })
  assert.ok(simpleReturn.includes('Guardar retorno y terminar'))
  assert.ok(simpleReturn.includes('Cliente del retorno'))
  assert.ok(simpleReturn.includes('Flete del retorno (Bs)'))
  assert.ok(!simpleReturn.includes('Peso (toneladas)'))
  assert.ok(!simpleReturn.includes('Fecha de salida'))
  const delivery = await render(ReturnDialog, { modelValue: true, trip: records.viajes[0], mode: 'delivery' })
  assert.ok(delivery.includes('Guardar entrega'))
  assert.ok(!delivery.includes('Cliente del retorno'))
  const emptyReturn = await render(ReturnDialog, { modelValue: true, trip: records.viajes[0], mode: 'empty' })
  assert.ok(emptyReturn.includes('Volví sin carga'))
  assert.ok(!emptyReturn.includes('Flete del retorno (Bs)'))
  if (!snapshot) {
    records.viajes[0].status = 'Pendiente de retorno'
    records.viajes[0].return_cargo_id = null
    const waiting = await render(Trips, { moduleKey: 'viajes' })
    assert.ok(waiting.includes('Registrar retorno'))
    assert.ok(waiting.includes('Volví sin carga'))
    assert.ok(!waiting.includes('Ya volví a Cochabamba'))
  }
  console.log('Component checks passed: dashboard, reports, remissions, trips and return forms render with real records.')
}
export default main()
