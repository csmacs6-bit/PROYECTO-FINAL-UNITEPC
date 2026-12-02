import {
  cargo,
  clients,
  drivers,
  fuelRecords,
  maintenance,
  money,
  tripExpenses,
  tripProfit,
  trips,
  trucks,
  users,
} from './mock'

import { DIESEL_PRICE } from '../services/fuel'

export function createModules(data = {}) {
  const { trucks = [], drivers = [], clients = [], cargo = [], trips = [], fuelRecords = [], maintenance = [], users = [] } = data
  return {
    viajes: {
      title: 'Viajes',
      subtitle: 'Administracion visual de viajes, rutas, gastos y estados.',
      action: 'Nuevo Viaje',
      icon: 'route',
      kpis: [
        { label: 'Total Fletes', value: money(trips.reduce((sum, trip) => sum + trip.freight, 0)), icon: 'payments' },
        { label: 'Total Gastos', value: money(trips.reduce((sum, trip) => sum + tripExpenses(trip), 0)), icon: 'receipt_long' },
        { label: 'Ganancia Neta', value: money(trips.reduce((sum, trip) => sum + tripProfit(trip), 0)), icon: 'trending_up' },
      ],
      filters: ['Buscar viaje', 'Estado', 'Camion', 'Conductor', 'Cliente', 'Mes'],
      cards: trips.map((trip) => ({
        id: trip.id,
        title: trip.description,
        subtitle: `${trip.origin} -> ${trip.destination}`,
        status: trip.status,
        hasReturn: !!trip.return_cargo_id,
        returnedAt: trip.returnedAt,
        meta: [
          ['Salida', trip.date],
          ['Llegada', trip.arrivalDate || 'Pendiente'],
          ['Camion', trip.truck],
          ['Conductor', trip.driver],
          ['Empresa', trip.client],
          ['Diésel', money(trip.fuel)],
          ['Viáticos', money(trip.food)],
          ['Otros gastos', money(trip.others)],
          ['Detalle de gastos', trip.expenseNotes || 'Sin detalle'],
          ['Remisión', trip.remissionNumber || 'Sin registrar'],
          ['Retorno', trip.returnCargo ? `${trip.returnCargo.description}: ${trip.returnCargo.origin} → ${trip.returnCargo.destination}` : trip.returnedAt ? 'Volvió sin carga' : 'Pendiente'],
          ['Flete retorno', money(trip.returnCargo?.freight)],
          ['Regreso a Cochabamba', trip.returnedAt || 'Pendiente'],
        ],
        finance: [
          ['Flete', money(trip.freight), 'primary'],
          ['Gastos', money(tripExpenses(trip)), 'danger'],
          ['Ganancia', money(tripProfit(trip)), 'primary'],
        ],
      })),
    },
    camiones: {
      title: 'Camiones',
      subtitle: 'Control visual de unidades, estado operativo y asignacion.',
      action: 'Nueva Unidad',
      icon: 'local_shipping',
      cards: trucks.map((truck) => ({
        id: truck.id,
        title: truck.plate,
        subtitle: `${truck.model} - ${truck.year}`,
        status: truck.status,
        meta: [
          ['Conductor', truck.driver],
          ['GPS', truck.gps],
        ],
      })),
    },
    conductores: {
      title: 'Conductores',
      subtitle: 'Registro visual de conductores y licencias.',
      action: 'Nuevo Conductor',
      icon: 'engineering',
      table: {
        columns: ['Nombre', 'Licencia', 'Telefono', 'Camion', 'Estado'],
        rows: drivers.map((driver) => [driver.name, driver.license, driver.phone, driver.truck, driver.status]),
      },
    },
    clientes: {
      title: 'Clientes',
      subtitle: 'Empresas y contactos frecuentes para viajes de carga.',
      action: 'Nuevo Cliente',
      icon: 'domain',
      cards: clients.map((client) => ({
        id: client.id,
        title: client.name,
        subtitle: `NIT ${client.nit}`,
        meta: [
          ['Telefono', client.phone],
          ['Email', client.email],
          ['Direccion', client.address],
          ['Contacto', client.contact],
        ],
      })),
    },
    cargas: {
      title: 'Cargas',
      subtitle: 'Consulta de cargas y estados actualizados desde los viajes.',
      icon: 'inventory_2',
      table: {
        columns: ['Descripcion', 'Ruta', 'Peso', 'Flete', 'Estado', 'Fechas'],
        rows: cargo.map((item) => [
          item.description,
          `${item.origin} -> ${item.destination}`,
          item.weight,
          money(item.freight),
          item.status,
          item.dates,
        ]),
      },
    },
    combustible: {
      title: 'Combustible',
      subtitle: `El diésel del viaje se calcula a ${money(DIESEL_PRICE)} por litro. Registra o corrige el importe desde el viaje.`,
      readOnly: true,
      icon: 'local_gas_station',
      kpis: [
        { label: 'Total Litros', value: `${fuelRecords.reduce((sum, item) => sum + item.liters, 0).toLocaleString('es-BO', { maximumFractionDigits: 2 })} L`, icon: 'local_gas_station' },
        { label: 'Costo Total', value: money(fuelRecords.reduce((sum, item) => sum + Number(item.amount ?? item.liters * item.price), 0)), icon: 'payments' },
        { label: 'Precio Promedio', value: money(fuelRecords.reduce((sum, item) => sum + item.liters, 0) ? fuelRecords.reduce((sum, item) => sum + item.liters * item.price, 0) / fuelRecords.reduce((sum, item) => sum + item.liters, 0) : 0), icon: 'speed' },
      ],
      table: {
        columns: ['Fecha', 'Camion', 'Litros', 'Precio/L', 'Total', 'Ubicacion'],
        rows: fuelRecords.map((item) => [
          item.date,
          item.truck,
          item.price > 0 ? `${item.liters.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} L` : 'Sin registrar',
          item.price ? money(item.price) : 'Sin registrar',
          money(item.amount ?? item.liters * item.price),
          item.location || 'Registrado desde el viaje',
        ]),
      },
    },
    mantenimiento: {
      title: 'Mantenimiento',
      subtitle: 'Servicios preventivos y correctivos de la flota.',
      action: 'Nuevo Mantenimiento',
      icon: 'build',
      alert: maintenance.length ? `${maintenance.filter((item) => item.status === 'Programado').length} mantenimiento(s) proximo(s)` : '',
      kpis: [
        { label: 'Costo Total', value: money(maintenance.reduce((sum, item) => sum + item.cost, 0)), icon: 'payments' },
        { label: 'Programados', value: maintenance.filter((item) => item.status === 'Programado').length, icon: 'event' },
        { label: 'Proximos 30 dias', value: 0, icon: 'warning' },
      ],
      cards: maintenance.map((item) => ({
        id: item.id,
        title: item.description,
        subtitle: `${item.truck} - ${item.workshop}`,
        status: item.status,
        meta: [
          ['Tipo', item.type],
          ['Fecha', item.date],
          ['Odometro', item.odometer],
          ['Proxima fecha', item.nextDate],
          ['Costo', money(item.cost)],
        ],
      })),
    },
    gps: {
      title: 'GPS en Vivo',
      subtitle: 'Ubicacion visual de unidades y estado operativo.',
      icon: 'location_on',
      map: true,
      kpis: [
        { label: 'Disponibles', value: trucks.filter((truck) => truck.status === 'Disponible').length, icon: 'check_circle' },
        { label: 'En Transito', value: trucks.filter((truck) => truck.status === 'En transito').length, icon: 'route' },
        { label: 'Mantenimiento', value: trucks.filter((truck) => truck.status === 'Mantenimiento').length, icon: 'build' },
      ],
      cards: trucks.map((truck) => ({
        id: truck.id,
        title: truck.plate,
        subtitle: truck.model,
        status: truck.status,
        meta: [
          ['Conductor', truck.driver],
          ['Identificador GPS', truck.gps],
        ],
      })),
    },
    usuarios: {
      title: 'Usuarios',
      subtitle: 'Gestiona los datos, roles y acceso de las cuentas del sistema.',
      action: 'Crear usuario',
      icon: 'groups',
      cards: users.map((user) => ({
        id: user.id,
        title: user.fullName,
        subtitle: `@${user.username}`,
        status: user.status,
        meta: [
          ['Rol', user.role],
          ['Registro', user.registeredAt],
          ['Cuenta', user.own ? 'Tu propia cuenta' : 'Gestionable'],
        ],
      })),
    },
  }
}

export const modules = createModules({ trucks, drivers, clients, cargo, trips, fuelRecords, maintenance, users })
