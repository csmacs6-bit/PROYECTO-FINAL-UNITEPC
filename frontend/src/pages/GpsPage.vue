<template>
  <q-page class="gps-page">
    <header class="gps-header">
      <div><h1>Seguimiento del camión</h1><p v-if="!shareUrl">Ubicación desde Protrack. Consulta automática cada 30 segundos mientras esta página esté visible.</p></div>
      <q-btn v-if="!shareUrl" color="primary" no-caps icon="refresh" label="Actualizar ubicación" :loading="loading" @click="load" />
    </header>
    <section v-if="shareUrl" class="gps-shared">
      <h2>Ubicación compartida en Protrack</h2>
      <iframe class="gps-map gps-shared-map" :src="shareUrl" title="Seguimiento compartido del camión en Protrack" referrerpolicy="no-referrer" />
      <p>Si el seguimiento no carga, puedes abrirlo con el siguiente botón.</p>
      <q-btn color="primary" no-caps icon="open_in_new" label="Abrir seguimiento en otra pestaña" :href="shareUrl" target="_blank" rel="noopener noreferrer" />
      <p>El enlace funciona durante el período configurado en Protrack. Si vence, crea uno nuevo y actualízalo en el sistema.</p>
      <p>La posición y su actualización dependen de los reportes del GPS y de Protrack.</p>
    </section>
    <q-linear-progress v-if="loading" indeterminate />
    <q-banner v-if="error" class="bg-red-1 text-negative" role="alert">{{ error }}<template #action><q-btn flat label="Reintentar" @click="load" /></template></q-banner>
    <template v-if="position">
      <q-banner v-if="outdated" class="bg-orange-1 text-dark">{{ error ? 'La consulta falló. Se conserva la última ubicación recibida; no está confirmada como actual.' : 'Última posición conocida: el GPS no tiene una ubicación reciente. Comprueba su señal y conexión.' }}</q-banner>
      <section class="gps-details">
        <article><span>Camión</span><strong>{{ position.label }}</strong><small>IMEI: {{ position.imei }}</small></article>
        <article><span>Dispositivo</span><strong>{{ position.status }}</strong><small>Motor: {{ position.engine }}</small></article>
        <article><span>Velocidad del último reporte</span><strong>{{ position.speed === null ? 'Sin dato' : position.speed + ' km/h' }}</strong></article>
        <article><span>Última posición GPS</span><strong>{{ date(position.gps_time) }}</strong><small>Hora de Bolivia · {{ outdated ? 'Sin confirmar como actual' : 'Posición reciente' }}</small></article>
      </section>
      <template v-if="mapUrl">
        <iframe class="gps-map" :src="mapUrl" title="Ubicación del camión en OpenStreetMap" referrerpolicy="no-referrer" />
        <p>Coordenadas: {{ position.latitude }}, {{ position.longitude }} · Consulta recibida: {{ date(position.checked_at) }} (Bolivia).</p>
        <q-btn outline no-caps icon="open_in_new" label="Abrir mapa completo" :href="fullMapUrl" target="_blank" rel="noopener noreferrer" />
      </template>
      <q-banner v-else class="bg-grey-2">Protrack todavía no entregó coordenadas válidas para este dispositivo.</q-banner>
      <p>La frecuencia de movimiento en el mapa depende de los reportes del GPS. Una consulta nueva puede devolver la misma posición anterior.</p>
    </template>
  </q-page>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { api } from 'src/services/api'

const shareUrl = ref('')
const position = ref(null), loading = ref(false), error = ref(''), clock = ref(Date.now())
let interval, controller, disposed = false
const outdated = computed(() => {
  const timestamp = Date.parse(position.value?.gps_time)
  return !!error.value || position.value?.stale || !Number.isFinite(timestamp) || clock.value - timestamp > 120000 || timestamp - clock.value > 300000
})
const hasCoordinates = computed(() => Number.isFinite(position.value?.latitude) && Number.isFinite(position.value?.longitude))
const mapUrl = computed(() => {
  if (!hasCoordinates.value) return ''
  const { latitude: lat, longitude: lng } = position.value
  const bbox = [Math.max(-180, lng - 0.015), Math.max(-90, lat - 0.01), Math.min(180, lng + 0.015), Math.min(90, lat + 0.01)].join(',')
  return `https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent(bbox)}&layer=mapnik&marker=${lat},${lng}`
})
const fullMapUrl = computed(() => hasCoordinates.value ? `https://www.openstreetmap.org/?mlat=${position.value.latitude}&mlon=${position.value.longitude}#map=16/${position.value.latitude}/${position.value.longitude}` : '')
const date = value => value ? new Intl.DateTimeFormat('es-BO', { timeZone: 'America/La_Paz', dateStyle: 'short', timeStyle: 'medium' }).format(new Date(value)) : 'Sin reporte'
async function load() {
  if (loading.value || disposed || shareUrl.value) return
  loading.value = true
  controller = new AbortController()
  try {
    const result = await api('/gps/location', { signal: controller.signal })
    if (!disposed) { shareUrl.value = result.share_url || ''; position.value = result.data; error.value = ''; clock.value = Date.now() }
  } catch (cause) {
    if (!disposed) error.value = cause.message
  } finally {
    if (!disposed) loading.value = false
  }
}
const refresh = () => { clock.value = Date.now(); if (document.visibilityState === 'visible') load() }
onMounted(() => {
  load()
  interval = setInterval(refresh, 30000)
  document.addEventListener('visibilitychange', refresh)
})
onUnmounted(() => {
  disposed = true
  clearInterval(interval)
  controller?.abort()
  document.removeEventListener('visibilitychange', refresh)
})
</script>

<style scoped>
.gps-page { display: grid; gap: 18px; align-content: start; }
.gps-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
h1 { margin: 0; font-size: 24px; font-weight: 900; }
p, small { color: #64748b; }
.gps-shared { padding: 24px; background: white; border: 1px solid #dbe3ec; border-radius: 12px; }
.gps-shared-map { height: 70vh; min-height: 400px; }
.gps-shared h2 { font-size: 20px; margin: 0; }
.gps-details { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
article { display: grid; align-content: start; gap: 8px; background: white; border: 1px solid #dbe3ec; border-radius: 12px; padding: 16px; overflow-wrap: anywhere; }
article span { color: #64748b; font-size: 13px; }
article strong { font-size: 17px; }
.gps-map { width: 100%; height: 520px; border: 1px solid #dbe3ec; border-radius: 12px; background: #eef2f6; }
@media (max-width: 900px) { .gps-details { grid-template-columns: repeat(2, minmax(0, 1fr)); } .gps-header { align-items: start; flex-direction: column; } }
@media (max-width: 500px) { .gps-details { grid-template-columns: 1fr; } .gps-map { height: 400px; } }
</style>
