<template>
  <section class="space-y-6">
    <PageHeader title="Definições da plataforma" description="As alterações afetam apenas operações futuras." />
    <p v-if="store.settingsError" role="alert" class="text-sm text-destructive">
      {{ store.settingsError }} <Button type="button" variant="link" class="h-auto p-0" @click="retryLoad">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.settingsLoading && !store.settings" :rows="4" />
    <template v-else-if="store.settings">
      <Card v-for="(fields, group) in store.settings" :key="group">
        <CardHeader><CardTitle>{{ groupLabels[group] ?? group }}</CardTitle></CardHeader>
        <CardContent class="space-y-4">
          <div v-for="field in fields" :key="field.key" class="grid gap-3 border-b pb-4 last:border-0 last:pb-0 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,20rem)]">
            <div>
              <h3 class="font-medium">{{ field.label }}</h3>
              <p class="text-sm text-muted-foreground">{{ field.description }}</p>
              <p v-if="field.min !== undefined || field.max !== undefined" class="text-xs text-muted-foreground">
                Limites: {{ field.min ?? 'sem mínimo' }} a {{ field.max ?? 'sem máximo' }}
              </p>
            </div>
            <div>
              <Input
                v-if="field.editable"
                v-model="values[field.key]"
                :type="field.type === 'integer' ? 'number' : 'text'"
                :min="field.min"
                :max="field.max"
                :step="field.type === 'integer' ? 1 : undefined"
                :aria-label="field.label"
                :aria-invalid="Boolean(fieldErrors[field.key])"
              />
              <p v-else class="rounded-md bg-muted px-3 py-2 text-sm">
                {{ field.value }} — fixo pelo enunciado; não editável.
              </p>
              <p v-if="fieldErrors[field.key]" class="mt-1 text-xs text-destructive">{{ fieldErrors[field.key] }}</p>
              <p v-if="field.editable && dirtyKeys.includes(field.key)" class="mt-1 text-xs text-amber-800">
                Valor anterior: {{ field.value }} · Novo valor: {{ values[field.key] }}
              </p>
            </div>
          </div>
        </CardContent>
      </Card>
      <div class="flex flex-wrap justify-end gap-2">
        <Button type="button" variant="outline" :disabled="!dirtyKeys.length || saving" @click="discard">Descartar</Button>
        <Button type="button" :disabled="!canSave || saving" @click="confirmOpen = true">{{ saving ? 'A guardar…' : 'Guardar alterações' }}</Button>
      </div>
    </template>

    <ConfirmDialog
      :open="confirmOpen"
      title="Confirmar alterações"
      :description="confirmationSummary"
      confirm-label="Guardar alterações"
      :loading="saving"
      @cancel="confirmOpen = false"
      @confirm="save"
    />
  </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { toast } from 'vue-sonner'

import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { getErrorMessage, getFieldErrors } from '@/lib/api-errors'
import { useAdminStore } from '@/stores/admin'
import { useSettingsStore } from '@/stores/settings'

const store = useAdminStore()
const settingsStore = useSettingsStore()
const values = reactive({})
const original = ref({})
const fieldErrors = ref({})
const saving = ref(false)
const confirmOpen = ref(false)
const groupLabels = { currency: 'Moeda', economy: 'Economia', rank: 'Classificação', time: 'Tempo' }
const fields = computed(() => Object.values(store.settings ?? {}).flat())
const dirtyKeys = computed(() => fields.value
  .filter((field) => field.editable && String(values[field.key] ?? '') !== String(original.value[field.key] ?? ''))
  .map((field) => field.key))
const canSave = computed(() => dirtyKeys.value.length > 0 && fields.value
  .filter((field) => dirtyKeys.value.includes(field.key))
  .every((field) => {
    const value = values[field.key]
    if (field.type === 'integer' && (!Number.isInteger(Number(value)) || Number(value) < 0)) return false
    if (field.min !== undefined && Number(value) < Number(field.min)) return false
    if (field.max !== undefined && Number(value) > Number(field.max)) return false
    return String(value ?? '').trim().length > 0
  }))
const confirmationSummary = computed(() => {
  const changes = fields.value
    .filter((field) => dirtyKeys.value.includes(field.key))
    .map((field) => `${field.label}: ${original.value[field.key]} → ${values[field.key]}`)
  return `${changes.join('; ')}. As alterações só afetam operações futuras.`
})

const load = async () => {
  const data = await store.loadSettings()
  const next = Object.fromEntries(Object.values(data ?? {}).flat().map((field) => [field.key, field.value]))
  Object.keys(values).forEach((key) => delete values[key])
  Object.assign(values, next)
  original.value = { ...next }
  fieldErrors.value = {}
}
const retryLoad = async () => {
  try {
    await load()
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível carregar as definições.'))
  }
}
const discard = () => {
  Object.assign(values, original.value)
  fieldErrors.value = {}
}
const save = async () => {
  if (!canSave.value || saving.value) return
  saving.value = true
  fieldErrors.value = {}
  const payload = Object.fromEntries(dirtyKeys.value.map((key) => {
    const field = fields.value.find((entry) => entry.key === key)
    return [key, field.type === 'integer' ? Number(values[key]) : String(values[key])]
  }))
  let saved = false
  try {
    await store.saveSettings(payload)
    saved = true
    await load()
    await settingsStore.refresh()
    toast.success('Definições atualizadas. As novas condições já estão disponíveis na aplicação.')
    confirmOpen.value = false
  } catch (error) {
    fieldErrors.value = getFieldErrors(error)
    toast.error(saved
      ? 'As definições foram guardadas, mas não foi possível atualizar as definições públicas.'
      : getErrorMessage(error, 'Não foi possível guardar as definições.'))
  } finally {
    saving.value = false
  }
}

onMounted(retryLoad)
</script>
