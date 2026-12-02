import { reactive } from 'vue'
import schema from '../../../shared/registrations.json'
import { api } from './api'

export { schema }
export const records = reactive(Object.fromEntries(Object.keys(schema).map((key) => [key, []])))

export async function loadRecords(key) {
  const keys = key === 'usuarios' ? ['usuarios', 'conductores'] : Object.keys(schema).filter((name) => name !== 'usuarios')
  const results = await Promise.all(keys.map(async (name) => [name, (await api(`/${name}`)).data]))
  for (const [name, rows] of results) records[name] = rows
}

export async function createRecord(key, payload) {
  const result = await api(`/${key}`, { method: 'POST', body: payload })
  if (result.fuelRecords) records.combustible = result.fuelRecords
  records[key].unshift(result.data)
  if (key === 'viajes') records.cargas = (await api('/cargas')).data
  return result.data
}

export function moduleData() {
  const find = (key, id, field) => records[key].find((row) => row.id === Number(id))?.[field] || 'Sin asignar'
  return {
    trucks: records.camiones.map((row) => ({ ...row, status: row.status === 'Mantenimiento' || records.mantenimiento.some(m => m.truck_id === row.id && m.status === 'En proceso') ? 'Mantenimiento' : records.viajes.some(t => t.truck_id === row.id && ['En transito', 'Pendiente de retorno', 'En retorno'].includes(t.status)) ? 'En transito' : row.status, driver: records.conductores.find((driver) => driver.truck_id === row.id)?.name || 'Sin asignar', gps: row.gps || 'Sin GPS' })),
    drivers: records.conductores.map((row) => ({ ...row, truck: find('camiones', row.truck_id, 'plate') })),
    clients: records.clientes,
    cargo: records.cargas.map((row) => ({ ...row, weight: row.weight == null ? 'Sin indicar' : `${row.weight} t`, dates: `${row.departureDate || 'Sin indicar'} / ${row.arrivalDate || 'Pendiente'}` })),
    trips: records.viajes.map((row) => ({ ...row, freight: Number(row.freight), cargo: find('cargas', row.cargo_id, 'description'), truck: find('camiones', row.truck_id, 'plate'), driver: find('conductores', row.driver_id, 'name'), client: find('clientes', row.client_id, 'name') })),
    fuelRecords: records.combustible.map((row) => ({ ...row, liters: Number(row.liters), price: Number(row.price), truck: find('camiones', row.truck_id, 'plate') })),
    maintenance: records.mantenimiento.map((row) => ({ ...row, cost: Number(row.cost), truck: find('camiones', row.truck_id, 'plate'), nextDate: row.nextDate || 'Sin programar' })),
    users: records.usuarios.map((row) => ({ ...row, registeredAt: row.created_at?.slice(0, 10) })),
  }
}

export async function updateRecord(key, id, payload) {
  const result = await api('/' + key + '/' + id, { method: 'PUT', body: payload })
  if (result.fuelRecords) records.combustible = result.fuelRecords
  const index = records[key].findIndex(row => row.id === id)
  if (index !== -1) records[key].splice(index, 1, result.data)
  if (key === 'viajes') records.cargas = (await api('/cargas')).data
  if (key === 'usuarios') {
    const session = JSON.parse(localStorage.getItem('tm_auth_session') || 'null')
    if (session?.id === id) localStorage.setItem('tm_auth_session', JSON.stringify({ ...session, ...result.data }))
  }
  return result.data
}

export async function deleteRecord(key, id) {
  await api('/' + key + '/' + id, { method: 'DELETE' })
  const index = records[key].findIndex(row => row.id === id)
  if (index !== -1) records[key].splice(index, 1)
}

export async function updateFreightPayment(id, payload) {
  const result = await api(`/fletes/${id}/cobro`, { method: 'PUT', body: payload })
  const index = records.cargas.findIndex(row => row.id === id)
  if (index !== -1) records.cargas.splice(index, 1, result.data)
  return result.data
}

export async function tripOperation(id, action, payload) {
  const result = await api('/viajes/' + id + '/' + action, { method: ['retorno', 'retorno-simple'].includes(action) ? 'POST' : 'PUT', body: payload })
  const index = records.viajes.findIndex(row => row.id === id)
  if (index !== -1) records.viajes.splice(index, 1, result.data)
  await loadRecords('viajes')
  return result.data
}
