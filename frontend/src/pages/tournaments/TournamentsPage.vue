<template>
  <section class="space-y-6">
    <PageHeader title="Torneios" description="Consulta os torneios disponíveis e acompanha as tuas inscrições." />

    <div class="flex flex-wrap items-end justify-between gap-4">
      <div class="space-y-1">
        <Label for="tournament-status">Estado</Label>
        <select
          id="tournament-status"
          v-model="selectedStatus"
          class="w-full rounded-md border bg-background px-3 py-2 text-sm"
          @change="changeStatus"
        >
          <option value="">Todos os estados</option>
          <option value="open">Abertos</option>
          <option value="in_progress">Em curso</option>
          <option value="finished">Terminados</option>
          <option value="cancelled">Cancelados</option>
        </select>
      </div>
      <Button type="button" variant="outline" @click="load">Atualizar</Button>
    </div>

    <Card>
      <CardContent class="space-y-4 pt-6">
        <p v-if="store.error" role="alert" class="text-sm text-destructive">
          {{ store.error }}
          <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
        </p>
        <LoadingSkeleton v-else-if="store.loading" :rows="4" />
        <EmptyState
          v-else-if="store.items.length === 0"
          title="Sem torneios"
          description="Não existem torneios para este filtro."
        />
        <div v-else class="grid gap-4 md:grid-cols-2">
          <article
            v-for="tournament in store.items"
            :key="tournament.id"
            class="space-y-4 rounded-lg border p-4"
          >
            <div class="flex items-start justify-between gap-3">
              <div>
                <RouterLink
                  :to="{ name: 'tournament-detail', params: { id: tournament.id } }"
                  class="font-semibold underline"
                >
                  {{ tournament.name }}
                </RouterLink>
                <p class="mt-1 text-sm text-muted-foreground">
                  {{ formatDateTime(tournament.starts_at) }}
                </p>
              </div>
              <TournamentStatusBadge :status="tournament.status" />
            </div>
            <div class="grid grid-cols-2 gap-3 text-sm">
              <p>
                <span class="text-muted-foreground">Jogadores: </span>
                {{ tournament.players_count ?? 0 }} / {{ tournament.max_players }}
              </p>
              <p>
                <span class="text-muted-foreground">Inscrição: </span>
                <CurrencyAmount :amount="tournament.entry_fee" />
              </p>
              <p>
                <span class="text-muted-foreground">Bolsa de prémios: </span>
                <CurrencyAmount :amount="tournament.pool" />
              </p>
              <p v-if="authStore.isLoggedIn && myStatus(tournament)">
                <span class="text-muted-foreground">A tua participação: </span>
                {{ myStatus(tournament) }}
              </p>
            </div>
            <RouterLink
              :to="{ name: 'tournament-detail', params: { id: tournament.id } }"
              class="inline-block text-sm font-medium underline"
            >
              Ver detalhes
            </RouterLink>
          </article>
        </div>
        <p v-if="authStore.isLoggedIn && store.myError" class="text-sm text-destructive">
          {{ store.myError }}
        </p>
        <PaginationControls
          :current-page="store.meta.current_page ?? store.page"
          :last-page="store.meta.last_page ?? 1"
          @change="changePage"
        />
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { formatDateTime, tournamentStageLabel } from '@/lib/formatters'
import { useAuthStore } from '@/stores/auth'
import { useTournamentsStore } from '@/stores/tournaments'

const authStore = useAuthStore()
const store = useTournamentsStore()
const selectedStatus = ref(store.status)

const myStatus = (tournament) => {
  const detail = store.myDetails[tournament.id]
  const player = detail?.players?.find((entry) => String(entry.user_id) === String(authStore.currentUserID))
  if (!player) return ''
  if (String(detail.winner_id) === String(authStore.currentUserID)) return 'Campeão'
  if (player.eliminated_round) {
    return `Eliminado: ${tournamentStageLabel(tournament.max_players, player.eliminated_round)}`
  }
  return 'Inscrito'
}

const load = async () => {
  const requests = [store.loadList({ nextPage: store.page, nextStatus: selectedStatus.value })]
  if (authStore.isLoggedIn) {
    requests.push(
      store.loadMyTournaments().then(() => store.loadMyTournamentDetails()),
    )
  }
  await Promise.allSettled(requests)
}

const changeStatus = async () => {
  await store.loadList({ nextPage: 1, nextStatus: selectedStatus.value }).catch(() => {})
}

const changePage = async (page) => {
  await store.loadList({ nextPage: page, nextStatus: selectedStatus.value }).catch(() => {})
}

onMounted(load)
</script>
