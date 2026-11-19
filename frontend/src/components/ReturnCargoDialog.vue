<template>
  <q-dialog v-model="visible" persistent>
    <q-card style="width: 580px; max-width: 95vw">
      <q-form @submit="save">
        <q-card-section class="text-h6">{{ title }}</q-card-section>
        <q-card-section class="q-gutter-md" style="max-height: 65vh; overflow-y: auto">
          <div class="text-subtitle1 text-weight-medium">{{ trip?.description }}</div>
          <p class="text-grey-8">{{ instructions }}</p>
          <q-banner v-if="message" class="bg-red-1 text-negative" role="alert">{{ message }}</q-banner>
          <template v-if="mode === 'return'">
            <q-select v-model="form.client_id" outlined label="Cliente del retorno *" :options="records.clientes.map(c => ({ label: c.name, value: c.id }))" emit-value map-options :rules="[required]" :disable="saving" :error="!!errors.client_id" :error-message="errors.client_id?.[0]" />
            <q-input v-model="form.description" outlined label="¿Qué transportó de vuelta? *" maxlength="255" :rules="[required]" :disable="saving" :error="!!errors.description" :error-message="errors.description?.[0]" />
            <q-input v-model="form.origin" outlined label="¿Desde dónde volvió? *" maxlength="255" :rules="[required]" :disable="saving" :error="!!errors.origin" :error-message="errors.origin?.[0]" />
            <q-input v-model="form.freight" outlined type="number" min="0" step="0.01" label="Flete del retorno (Bs) *" :rules="[required, value => Number.isFinite(Number(value)) && Number(value) >= 0 || 'Escribe un importe igual o mayor a cero.']" :disable="saving" :error="!!errors.freight" :error-message="errors.freight?.[0]" />
          </template>
          <q-input v-if="mode === 'delivery'" v-model="form.arrivalDate" outlined type="date" label="Fecha de entrega de ida *" :min="trip?.date" :rules="[required]" :disable="saving" :error="!!errors.arrivalDate" :error-message="errors.arrivalDate?.[0]" />
          <q-input v-else v-model="form.returnedAt" outlined type="date" label="Fecha de regreso a Cochabamba *" :min="trip?.arrivalDate || trip?.date" :rules="[required]" :disable="saving" :error="!!errors.returnedAt" :error-message="errors.returnedAt?.[0]" />
          <div v-if="mode === 'return'" class="text-caption text-grey-8">El destino es Cochabamba. Se usa el mismo camión y conductor; el combustible y los viáticos ya están registrados.</div>
        </q-card-section>
        <q-card-actions align="right" class="q-pa-md">
          <q-btn flat no-caps size="lg" label="Cancelar" :disable="saving" @click="visible = false" />
          <q-btn color="primary" no-caps size="lg" type="submit" :label="saveLabel" :loading="saving" />
        </q-card-actions>
      </q-form>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { records, tripOperation } from 'src/services/registrations'
import { today } from 'src/services/analytics'

const props = defineProps({ modelValue: Boolean, trip: Object, mode: { type: String, default: 'return' } })
const emit = defineEmits(['update:modelValue'])
const visible = computed({ get: () => props.modelValue, set: value => emit('update:modelValue', value) })
const title = computed(() => ({ delivery: 'Entregué la carga de ida', return: 'Registrar retorno', empty: 'Volví sin carga', close: 'Ya volví a Cochabamba' })[props.mode])
const instructions = computed(() => ({
  delivery: 'Indica el día en que se entregó la carga. Puedes registrar el retorno después, cuando el camión vuelva.',
  return: 'Completa estos datos al volver a Cochabamba. El viaje quedará terminado y este flete aparecerá por cobrar.',
  empty: 'Solo indica cuándo volvió el camión. El viaje se cerrará sin crear un flete de retorno.',
  close: 'La carga de retorno ya está guardada. Indica cuándo volvió para terminar el viaje.',
})[props.mode])
const saveLabel = computed(() => props.mode === 'delivery' ? 'Guardar entrega' : props.mode === 'return' ? 'Guardar retorno y terminar' : 'Guardar regreso y terminar')
const form = reactive({})
const saving = ref(false), message = ref(''), errors = ref({})
const $q = useQuasar()
const required = value => (value !== null && value !== undefined && String(value).trim() !== '') || 'Completa este dato.'
watch(() => props.modelValue, open => {
  if (!open) return
  Object.assign(form, { client_id: null, description: '', origin: props.trip?.destination || '', freight: '', arrivalDate: today(), returnedAt: today() })
  errors.value = {}; message.value = ''
})
async function save() {
  if (saving.value) return
  saving.value = true; message.value = ''; errors.value = {}
  try {
    const action = { delivery: 'entrega', return: 'retorno-simple', empty: 'sin-carga', close: 'regreso' }[props.mode]
    const payload = props.mode === 'delivery' ? { arrivalDate: form.arrivalDate } : props.mode === 'return' ? { client_id: form.client_id, description: form.description.trim(), origin: form.origin.trim(), freight: form.freight, returnedAt: form.returnedAt } : { returnedAt: form.returnedAt }
    await tripOperation(props.trip.id, action, payload)
    visible.value = false
    $q.notify({ type: 'positive', message: props.mode === 'delivery' ? 'Entrega guardada. Puedes registrar el retorno cuando vuelva el camión.' : 'Listo. El viaje quedó terminado.' })
  } catch (error) { errors.value = error.errors || {}; message.value = Object.values(errors.value).flat().join(' ') || error.message }
  finally { saving.value = false }
}
</script>
