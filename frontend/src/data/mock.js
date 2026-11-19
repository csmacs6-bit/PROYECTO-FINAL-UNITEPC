export const trucks = []

export const drivers = []

export const clients = []

export const trips = []

export const maintenance = []

export const fuelRecords = []

export const cargo = []

export const users = []

export function tripExpenses(trip) {
  return ['fuel', 'tolls', 'food', 'others'].reduce((sum, name) => sum + (Number(trip[name]) || 0), 0)
}

export function tripProfit(trip) {
  return (trip.freight || 0) - tripExpenses(trip)
}

export function money(value) {
  return `Bs ${Number(value || 0).toLocaleString('es-BO')}`
}
