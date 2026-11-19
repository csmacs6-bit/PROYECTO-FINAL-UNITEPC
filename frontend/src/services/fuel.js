import pricing from '../../../shared/fuel.json'

export const DIESEL_PRICE = pricing.dieselPricePerLiter
export const dieselLiters = amount => Math.round((Number(amount) || 0) / DIESEL_PRICE * 100) / 100
