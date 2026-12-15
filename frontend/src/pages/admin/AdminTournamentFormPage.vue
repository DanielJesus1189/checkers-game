<template>
  <section class="space-y-6">
    <PageHeader :title="isEdit ? 'Editar torneio' : 'Criar torneio'" description="Define a inscrição, o quadro e a distribuição dos prémios." />
    <p v-if="loadError" role="alert" class="text-sm text-destructive">{{ loadError }}</p>
    <LoadingSkeleton v-else-if="loading && isEdit" :rows="4" />
    <form v-else class="space-y-5" @submit.prevent="save">
      <label class="grid gap-1 text-sm">Nome<Input v-model="form.name" required maxlength="255" /><span v-if="fieldErrors.name" class="text-xs text-destructive">{{ fieldErrors.name }}</span></label>
      <div class="grid gap-4 sm:grid-cols-3">
        <label class="grid gap-1 text-sm">Taxa de inscrição ({{ settingsStore.currencySymbol || settingsStore.currencyName || 'unidades' }})<Input v-model.number="form.entry_fee" type="number" min="0" step="1" required /><span v-if="fieldErrors.entry_fee" class="text-xs text-destructive">{{ fieldErrors.entry_fee }}</span></label>
        <label class="grid gap-1 text-sm">Máximo de participantes
          <select v-model.number="form.max_players" class="h-9 rounded-md border bg-background px-3"><option :value="4">4</option><option :value="8">8</option><option :value="16">16</option></select>
          <span v-if="fieldErrors.max_players" class="text-xs text-destructive">{{ fieldErrors.max_players }}</span>
        </label>
        <label class="grid gap-1 text-sm">Data e hora de início<Input v-model="form.starts_at" type="datetime-local" /><span v-if="fieldErrors.starts_at" class="text-xs text-destructive">{{ fieldErrors.starts_at }}</span></label>
      </div>
      <div class="rounded-lg border p-4">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div><h2 class="font-semibold">Esquema de prémios</h2><p class="text-sm text-muted-foreground">Bolsa prevista: <CurrencyAmount :amount="pool" />. As percentagens introduzidas têm de somar 100%.</p></div>
          <p v-if="fieldErrors.prize_scheme" role="alert" class="text-sm text-destructive">{{ fieldErrors.prize_scheme }}</p>
        </div>
        <PrizeSchemeEditor v-model="form.prize_scheme" :max-players="form.max_players" :pool="pool" @reset="resetScheme" />
      </div>
      <p v-if="formError" role="alert" class="text-sm text-destructive">{{ formError }}</p>
      <div class="flex flex-wrap gap-2">
        <Button type="submit" :disabled="!valid || loading">{{ loading ? 'A guardar…' : isEdit ? 'Guardar alterações' : 'Criar torneio' }}</Button>
        <Button type="button" variant="outline" @click="router.push({ name: 'admin-tournaments' })">Voltar</Button>
      </div>
    </form>
  </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import PageHeader from '@/components/common/PageHeader.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PrizeSchemeEditor from '@/components/admin/PrizeSchemeEditor.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { getErrorMessage, getFieldErrors } from '@/lib/api-errors'
import { useAPIStore } from '@/stores/api'
import { useSettingsStore } from '@/stores/settings'

const route = useRoute()
const router = useRouter()
const apiStore = useAPIStore()
const settingsStore = useSettingsStore()
const isEdit = computed(() => Boolean(route.params.id))
const loading = ref(false)
const loadError = ref('')
const formError = ref('')
const fieldErrors = ref({})
const form = reactive({ name: '', entry_fee: 10, max_players: 8, starts_at: '', prize_scheme: {} })
const pool = computed(() => Number(form.entry_fee || 0) * Number(form.max_players || 0))
const schemeTotal = computed(() => Object.values(form.prize_scheme).reduce((sum, value) => sum + (Number(value) || 0), 0))
const startValid = computed(() => !form.starts_at || new Date(form.starts_at).getTime() > Date.now())
const valid = computed(() =>
  form.name.trim() &&
  Number.isInteger(Number(form.entry_fee)) &&
  Number(form.entry_fee) >= 0 &&
  [4, 8, 16].includes(Number(form.max_players)) &&
  startValid.value &&
  Math.abs(schemeTotal.value - 100) < 0.001,
)
const defaults = {
  4: { semifinal: 30, champion: 70 },
  8: { quarterfinal: 20, semifinal: 20, champion: 60 },
  16: { round1: 20, quarterfinal: 10, semifinal: 10, champion: 60 },
}
const resetScheme = () => {
  form.prize_scheme = { ...defaults[form.max_players] }
}
const dateTimeLocal = (value) => {
  const date = new Date(value)
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset())
  return date.toISOString().slice(0, 16)
}
watch(() => form.max_players, resetScheme)
const load = async () => {
  if (!isEdit.value) {
    resetScheme()
    return
  }
  loading.value = true
  loadError.value = ''
  try {
    const response = await apiStore.getTournament(route.params.id)
    const data = response.data.data ?? response.data
    if (data.status !== 'open') {
      loadError.value = 'Só é possível editar torneios abertos.'
      return
    }
    form.name = data.name ?? ''
    form.entry_fee = Number(data.entry_fee) || 0
    form.max_players = Number(data.max_players) || 8
    form.starts_at = data.starts_at ? dateTimeLocal(data.starts_at) : ''
    form.prize_scheme = { ...data.prize_scheme }
  } catch (error) {
    loadError.value = getErrorMessage(error, 'Não foi possível carregar o torneio.')
  } finally {
    loading.value = false
  }
}
const save = async () => {
  if (!valid.value || loading.value) return
  loading.value = true
  formError.value = ''
  fieldErrors.value = {}
  const payload = {
    name: form.name.trim(),
    entry_fee: Number(form.entry_fee),
    max_players: Number(form.max_players),
    starts_at: form.starts_at ? new Date(form.starts_at).toISOString() : null,
    prize_scheme: form.prize_scheme,
  }
  try {
    if (isEdit.value) await apiStore.updateAdminTournament(route.params.id, payload)
    else await apiStore.createAdminTournament(payload)
    toast.success(isEdit.value ? 'Torneio atualizado.' : 'Torneio criado.')
    await router.push({ name: 'admin-tournaments' })
  } catch (error) {
    formError.value = getErrorMessage(error, 'Não foi possível guardar o torneio.')
    fieldErrors.value = getFieldErrors(error)
  } finally {
    loading.value = false
  }
}

onMounted(load)
onMounted(() => settingsStore.load())
</script>
