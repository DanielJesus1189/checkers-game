<template>
  <section class="space-y-6">
    <PageHeader title="Os meus torneios" description="Acompanha as tuas inscrições e os resultados." />

    <Card>
      <CardContent class="space-y-4 pt-6">
        <p v-if="store.myError" role="alert" class="text-sm text-destructive">
          {{ store.myError }}
          <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
        </p>
        <p v-if="store.myDetailsError" role="alert" class="text-sm text-destructive">
          {{ store.myDetailsError }}
        </p>
        <LoadingSkeleton v-if="store.myLoading || store.myDetailsLoading" :rows="4" />
        <EmptyState
          v-else-if="store.myItems.length === 0"
          title="Sem torneios"
          description="Ainda não estás inscrito em torneios."
        >
          <RouterLink :to="{ name: 'tournaments' }" class="mt-3 inline-block underline">
            Explorar torneios
          </RouterLink>
        </EmptyState>
        <div v-else class="space-y-3">
          <article
            v-for="tournament in store.myItems"
            :key="tournament.id"
            class="flex flex-wrap items-center justify-between gap-4 rounded-md border p-4"
          >
            <div class="space-y-2">
              <RouterLink
                :to="{ name: 'tournament-detail', params: { id: tournament.id } }"
                class="font-medium underline"
              >
                {{ tournament.name }}
              </RouterLink>
              <div class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <span>{{ reachedStage(tournament) }}</span>
                <span v-if="hasPendingMatch(tournament.id)" class="rounded bg-amber-100 px-2 py-0.5 font-medium text-amber-900">Partida pronta</span>
                <span aria-hidden="true">·</span>
                <span>Prémio: {{ prizeWon(tournament) }}</span>
              </div>
            </div>
            <div class="flex items-center gap-3">
              <TournamentStatusBadge :status="tournament.status" />
              <RouterLink :to="{ name: 'tournament-detail', params: { id: tournament.id } }" class="underline">
                Ver
              </RouterLink>
            </div>
          </article>
        </div>
        <PaginationControls
          :current-page="store.myMeta.current_page ?? store.myPage"
          :last-page="store.myMeta.last_page ?? 1"
          @change="changePage"
        />
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'

import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { tournamentPrizeWon, tournamentStageLabel } from '@/lib/formatters'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'
import { useTournamentsStore } from '@/stores/tournaments'
import { useCurrencyFormat } from '@/composables/useCurrencyFormat'
import { useSocketStore } from '@/stores/socket'

const authStore = useAuthStore()
const settingsStore = useSettingsStore()
const store = useTournamentsStore()
const socketStore = useSocketStore()
const { formatCoins } = useCurrencyFormat()
const hasPendingMatch = (tournamentId) => socketStore.tournamentPendingMatches.some(
  (match) => Number(match.tournamentId) === Number(tournamentId),
)

const load = async () => {
  await store.loadMyTournaments().catch(() => {})
  if (store.myItems.length) await store.loadMyTournamentDetails().catch(() => {})
}

const reachedStage = (tournament) => {
  const detail = store.myDetails[tournament.id]
  const player = detail?.players?.find((entry) => String(entry.user_id) === String(authStore.currentUserID))
  if (!detail || !player) return 'Fase não disponível'
  if (String(detail.winner_id) === String(authStore.currentUserID)) return 'Campeão'
  if (player.eliminated_round) {
    return `Eliminado em ${tournamentStageLabel(tournament.max_players, player.eliminated_round)}`
  }
  if (detail.status === 'open') return 'Inscrito'
  if (detail.status === 'cancelled') return 'Cancelado'
  const currentRound = (detail.bracket ?? [])
    .filter((round) =>
      (round.matches ?? []).some(
        (match) =>
          String(match.player1?.id) === String(authStore.currentUserID) ||
          String(match.player2?.id) === String(authStore.currentUserID),
      ),
    )
    .map((round) => Number(round.round))
    .filter(Number.isFinite)
    .sort((left, right) => right - left)[0]
  if (currentRound) return `${tournamentStageLabel(tournament.max_players, currentRound)} · em curso`
  return 'Em curso'
}

const prizeWon = (tournament) => {
  const detail = store.myDetails[tournament.id]
  if (!detail) return 'Não disponível'
  const amount = tournamentPrizeWon(detail, authStore.currentUserID)
  return amount === null ? 'Não disponível' : formatCoins(amount, settingsStore.currencySymbol)
}

const changePage = async (page) => {
  await store.loadMyTournaments(page).catch(() => {})
  if (store.myItems.length) await store.loadMyTournamentDetails().catch(() => {})
}

onMounted(load)
</script>
