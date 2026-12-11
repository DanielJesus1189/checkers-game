<template>
  <section class="space-y-6">
    <PageHeader title="Gestão de torneios" description="Cria, atualiza e controla torneios." />
    <div class="flex flex-wrap items-end justify-between gap-3">
      <label class="grid gap-1 text-sm">Estado
        <select v-model="status" class="h-9 rounded-md border bg-background px-3" @change="applyStatus">
          <option value="">Todos</option><option value="open">Aberto</option><option value="in_progress">Em curso</option><option value="finished">Terminado</option><option value="cancelled">Cancelado</option>
        </select>
      </label>
      <div class="flex gap-2">
        <Button type="button" variant="outline" :disabled="store.tournamentsLoading" @click="load">Atualizar</Button>
        <Button as-child><RouterLink :to="{ name: 'admin-tournament-create' }">Criar torneio</RouterLink></Button>
      </div>
    </div>

    <p v-if="store.tournamentsError" role="alert" class="text-sm text-destructive">
      {{ store.tournamentsError }} <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.tournamentsLoading" :rows="4" />
    <EmptyState v-else-if="!store.tournaments.length" title="Sem torneios" description="Não existem torneios para este filtro." />
    <template v-else>
      <div class="grid gap-3">
        <article v-for="tournament in store.tournaments" :key="tournament.id" class="space-y-3 rounded-lg border p-4">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <RouterLink :to="{ name: 'tournament-detail', params: { id: tournament.id } }" class="text-lg font-semibold underline">{{ tournament.name }}</RouterLink>
              <p class="text-sm text-muted-foreground">Início: {{ formatDateTime(tournament.starts_at) }}</p>
            </div>
            <TournamentStatusBadge :status="tournament.status" />
          </div>
          <div class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <p>Participantes: {{ tournament.players_count ?? 0 }} / {{ tournament.max_players }}</p>
            <p>Inscrição: <CurrencyAmount :amount="tournament.entry_fee" /></p>
            <p>Bolsa de prémios: <CurrencyAmount :amount="tournament.pool" /></p>
            <p>Estado: {{ tournamentStatusLabels[tournament.status] ?? tournament.status }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <RouterLink :to="{ name: 'tournament-detail', params: { id: tournament.id } }" class="text-sm underline">Ver página pública</RouterLink>
            <Button v-if="tournament.status === 'open'" as-child variant="outline">
              <RouterLink :to="{ name: 'admin-tournament-edit', params: { id: tournament.id } }">Editar</RouterLink>
            </Button>
            <Button v-if="tournament.status === 'open'" type="button" :disabled="!isFull(tournament)" @click="confirmAction = { type: 'start', tournament }">Iniciar</Button>
            <Button v-if="tournament.status === 'open'" type="button" variant="destructive" @click="confirmAction = { type: 'cancel', tournament }">Cancelar torneio</Button>
            <p v-if="tournament.status === 'open' && !isFull(tournament)" class="text-xs text-muted-foreground">
              O início fica disponível quando houver {{ tournament.max_players }} participantes ({{ tournament.players_count ?? 0 }} inscritos).
            </p>
          </div>
        </article>
      </div>
      <PaginationControls :current-page="Number(store.tournamentsMeta.current_page ?? 1)" :last-page="Number(store.tournamentsMeta.last_page ?? 1)" @change="changePage" />
    </template>

    <ConfirmDialog
      :open="Boolean(confirmAction)"
      :title="confirmAction?.type === 'cancel' ? 'Cancelar torneio' : 'Iniciar torneio'"
      :description="confirmAction?.type === 'cancel' ? 'O torneio será cancelado e todas as inscrições serão reembolsadas pela API.' : 'O quadro será criado agora. Confirme que a lista está completa.'"
      :confirm-label="confirmAction?.type === 'cancel' ? 'Cancelar torneio' : 'Iniciar'"
      :loading="actionLoading"
      @cancel="confirmAction = null"
      @confirm="runAction"
    />
  </section>
</template>

<script setup>
import { nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'
import { Button } from '@/components/ui/button'
import { formatDateTime } from '@/lib/formatters'
import { getErrorMessage } from '@/lib/api-errors'
import { tournamentStatusLabels } from '@/lib/labels'
import { useAdminStore } from '@/stores/admin'
import { useAPIStore } from '@/stores/api'

const store = useAdminStore()
const apiStore = useAPIStore()
const route = useRoute()
const router = useRouter()
const status = ref(typeof route.query.status === 'string' ? route.query.status : '')
const page = ref(Number(route.query.page) || 1)
const confirmAction = ref(null)
const actionLoading = ref(false)
const syncingUrl = ref(false)
const isFull = (tournament) => Number(tournament.players_count) >= Number(tournament.max_players)
const load = async () => {
  await store.loadTournaments({ status: status.value || undefined, page: page.value, per_page: 15 }).catch(() => {})
}
const applyStatus = async () => {
  page.value = 1
  await updateUrlAndLoad({ ...route.query, status: status.value || undefined, page: undefined })
}
const changePage = async (value) => {
  page.value = value
  await updateUrlAndLoad({ ...route.query, page: String(value) })
}
const updateUrlAndLoad = async (query) => {
  syncingUrl.value = true
  try {
    await router.replace({ query })
  } finally {
    await nextTick()
    syncingUrl.value = false
  }
  await load()
}
const runAction = async () => {
  if (!confirmAction.value || actionLoading.value) return
  actionLoading.value = true
  const { type, tournament } = confirmAction.value
  try {
    if (type === 'start') await apiStore.startAdminTournament(tournament.id)
    else await apiStore.cancelAdminTournament(tournament.id)
    toast.success(type === 'start' ? 'Torneio iniciado.' : 'Torneio cancelado; os reembolsos foram processados pela API.')
    confirmAction.value = null
    await load()
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível atualizar o torneio.'))
  } finally {
    actionLoading.value = false
  }
}

onMounted(load)
watch(() => route.query, () => {
  if (syncingUrl.value) return
  status.value = typeof route.query.status === 'string' ? route.query.status : ''
  page.value = Number(route.query.page) || 1
  load()
}, { deep: true })
</script>
