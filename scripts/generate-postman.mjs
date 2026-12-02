import { readFileSync, writeFileSync, mkdirSync } from 'node:fs'

const schema = JSON.parse(readFileSync('shared/registrations.json', 'utf8'))
const variables = [{ key: 'baseUrl', value: 'http://127.0.0.1:8000/api' }, { key: 'username', value: '' }, { key: 'password', value: '' }, { key: 'token', value: '' }]
const collection = {
  info: { name: 'Transportes - entrega final', description: 'Use una base de demostracion. Complete username y password localmente. Las solicitudes de escritura modifican registros; no ejecute la coleccion completa sobre produccion.', schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json' },
  auth: { type: 'bearer', bearer: [{ key: 'token', value: '{{token}}', type: 'string' }] },
  variable: variables, item: [],
}
function item(name, method, path, body, description = '') {
  return { name, request: { method, header: [{ key: 'Accept', value: 'application/json' }, ...(body ? [{ key: 'Content-Type', value: 'application/json' }] : [])],
    url: '{{baseUrl}}' + path, description,
    ...(body ? { body: { mode: 'raw', raw: JSON.stringify(body, null, 2), options: { raw: { language: 'json' } } } } : {}) } }
}
const login = item('Iniciar sesion', 'POST', '/login', { username: '{{username}}', password: '{{password}}' })
login.request.auth = { type: 'noauth' }
login.event = [{ listen: 'test', script: { type: 'text/javascript', exec: ["pm.test('Login correcto', () => pm.response.to.have.status(200));", "if (pm.response.code === 200) pm.collectionVariables.set('token', pm.response.json().token);"] } }]
collection.item.push({ name: 'Autenticacion', item: [login, item('Opciones de registro publico', 'GET', '/auth/options'), item('Cerrar sesion', 'POST', '/logout')] })
const examples = {
  usuarios: { fullName: 'Cuenta de prueba', username: 'prueba.final', password: '{{password}}', password_confirmation: '{{password}}', role: 'Chofer', status: 'Activo', driver_id: '{{conductores_id}}' },
  camiones: { plate: 'DEMO-API-001', brand: 'Volvo', model: 'FH', year: 2020, vehicleType: 'Tractocamion', capacity: 30, status: 'Disponible' },
  conductores: { name: 'Conductor API', identity: 'DEMO-CI-API', license: 'DEMO-LIC-API', category: 'C', expiresAt: '2028-12-31', phone: '70000000', truck_id: '{{camiones_id}}', status: 'Activo' },
  clientes: { name: 'COBOCE R.L. prueba API', nit: 'DEMO-NIT-API', phone: '70000000', email: 'demo@example.com', address: 'Cochabamba', contact: 'Contacto de prueba' },
  cargas: { description: 'Carga API', type: 'General', weight: 20, origin: 'Cochabamba', destination: 'La Paz', client_id: '{{clientes_id}}', freight: 5000, departureDate: '2026-12-01', status: 'Programada' },
  viajes: { description: 'Carga dentro del viaje', client_id: '{{clientes_id}}', truck_id: '{{camiones_id}}', driver_id: '{{conductores_id}}', origin: 'Cochabamba', destination: 'La Paz', date: '2026-12-01', freight: 5000, fuel: 1000, food: 300, others: 0, status: 'Programado' },
  combustible: { date: '2026-12-01', truck_id: '{{camiones_id}}', trip_id: '{{viajes_id}}', liters: 10, price: 17.95, odometer: 10000, location: 'Estacion de prueba' },
  mantenimiento: { truck_id: '{{camiones_id}}', description: 'Cambio de aceite', type: 'Preventivo', date: '2026-12-01', odometer: 10000, cost: 300, workshop: 'Taller de prueba', nextDate: '2027-01-01', status: 'Realizado' },
}
for (const module of ['clientes', 'camiones', 'conductores', 'usuarios', 'cargas', 'viajes', 'combustible', 'mantenimiento']) {
  variables.push({ key: module + '_id', value: '' })
  const description = 'Campos: ' + schema[module].map(f => f.name + (f.required ? ' (obligatorio)' : '')).join(', ')
  const create = item('Crear ' + module, 'POST', '/' + module, examples[module], description)
  create.event = [{ listen: 'test', script: { type: 'text/javascript', exec: ["pm.test('Creado', () => pm.response.to.have.status(201));", "if (pm.response.code === 201) pm.collectionVariables.set('" + module + "_id', String(pm.response.json().data.id));"] } }]
  collection.item.push({ name: module, item: [item('Listar ' + module, 'GET', '/' + module), create, item('Editar ' + module, 'PUT', '/' + module + '/{{' + module + '_id}}', examples[module], 'Requiere los campos obligatorios. Ajuste los valores antes de enviar.'), item('Eliminar ' + module, 'DELETE', '/' + module + '/{{' + module + '_id}}', null, 'Solo registros de prueba sin dependencias. Puede responder 409 o 422 si existen relaciones u operaciones protegidas.')] })
}
collection.item.push({ name: 'Operaciones del viaje', item: [
  item('Entregar ida', 'PUT', '/viajes/{{viajes_id}}/entrega', { arrivalDate: '2026-12-02' }),
  item('Registrar remision COBOCE', 'PUT', '/viajes/{{viajes_id}}/remision', { remissionNumber: 'DEMO-REM-001' }),
  item('Facturar remision', 'PUT', '/viajes/{{viajes_id}}/remision', { invoiced: true }),
  item('Cobrar remision', 'PUT', '/viajes/{{viajes_id}}/remision', { paid: true }),
  item('Regreso con carga', 'POST', '/viajes/{{viajes_id}}/retorno-simple', { client_id: '{{clientes_id}}', description: 'Mercaderia de retorno', origin: 'La Paz', freight: 2500, returnedAt: '2026-12-02' }),
  item('Regreso vacio (alternativa)', 'PUT', '/viajes/{{viajes_id}}/sin-carga', { returnedAt: '2026-12-02' }),
  item('Cobrar carga entregada', 'PUT', '/fletes/{{cargas_id}}/cobro', { paymentStatus: 'Cobrado', paidAt: '2026-12-02' }),
] })
collection.item.push({ name: 'Consultas especiales', item: [item('GPS (administrador)', 'GET', '/gps/location'), item('Resumen chofer (usar su token)', 'GET', '/chofer/resumen')] })
mkdirSync('docs', { recursive: true })
writeFileSync('docs/transportes.postman_collection.json', JSON.stringify(collection, null, 2) + '\n')
console.log('Postman collection generated without credentials.')
