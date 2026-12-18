<template>
  <section class="home-page">
    <div class="home-hero">
      <div class="home-hero__copy">
        <p class="home-hero__eyebrow">Damas portuguesas · Multijogador online</p>
        <h1>Estratégia, jogada a jogada.</h1>
        <p class="home-hero__description">
          Encontra uma partida, acompanha os jogos em direto e descobre quem lidera a classificação.
        </p>
        <div class="home-hero__actions">
          <RouterLink
            :to="{ name: 'game-lobby' }"
            class="home-hero__action home-hero__action--primary"
          >
            Encontrar partida
          </RouterLink>
          <RouterLink
            :to="{ name: 'live-games' }"
            class="home-hero__action home-hero__action--secondary"
          >
            Ver jogos ao vivo
          </RouterLink>
        </div>
      </div>

      <div class="home-hero__board-wrap" aria-hidden="true">
        <div class="home-board">
          <div class="home-board__grid">
            <span
              v-for="square in boardSquares"
              :key="square"
              class="home-board__square"
              :class="{ 'home-board__square--dark': isDarkSquare(square) }"
            >
              <span
                v-if="hasPiece(square)"
                class="home-board__piece"
                :class="{ 'home-board__piece--dark': isDarkPiece(square) }"
              ></span>
            </span>
          </div>
        </div>
        <p class="home-board__caption">Damas portuguesas</p>
      </div>
    </div>

    <div class="home-sections">
      <Card class="home-panel">
        <CardHeader>
          <div class="flex items-center justify-between gap-3">
            <CardTitle>Melhores jogadores</CardTitle>
            <RouterLink :to="{ name: 'leaderboard' }" class="home-section-link">
              Ver classificação
            </RouterLink>
          </div>
        </CardHeader>
        <CardContent class="space-y-3">
          <p v-if="leaderboard.topError" role="alert" class="text-sm text-destructive">
            {{ leaderboard.topError }}
            <Button type="button" variant="link" class="h-auto p-0" @click="loadTop">
              Tentar novamente
            </Button>
          </p>
          <LoadingSkeleton v-else-if="leaderboard.topLoading" :rows="3" />
          <EmptyState
            v-else-if="leaderboard.topEntries.length === 0"
            title="Ainda sem jogadores"
            description="A classificação ficará disponível quando existirem jogadores."
          />
          <ol v-else class="space-y-3">
            <li
              v-for="(player, index) in leaderboard.topEntries.slice(0, 5)"
              :key="player.id"
              class="home-list-row flex items-center gap-3 rounded-md border p-3"
            >
              <span class="w-7 text-center font-semibold">{{ player.position ?? index + 1 }}</span>
              <PlayerLink :player="player" :rank="player.rank" />
            </li>
          </ol>
        </CardContent>
      </Card>

      <Card class="home-panel">
        <CardHeader>
          <div class="flex items-center justify-between gap-3">
            <CardTitle>Torneios abertos</CardTitle>
            <RouterLink :to="{ name: 'tournaments' }" class="home-section-link">
              Ver torneios
            </RouterLink>
          </div>
        </CardHeader>
        <CardContent class="space-y-3">
          <p v-if="tournaments.error" role="alert" class="text-sm text-destructive">
            {{ tournaments.error }}
            <Button
              type="button"
              variant="link"
              class="h-auto p-0"
              @click="loadOpenTournaments"
            >
              Tentar novamente
            </Button>
          </p>
          <LoadingSkeleton v-else-if="tournaments.loading" :rows="3" />
          <EmptyState
            v-else-if="openTournaments.length === 0"
            title="Sem torneios abertos"
            description="Ainda não há torneios disponíveis para inscrição."
          />
          <ul v-else class="space-y-3">
            <li
              v-for="tournament in openTournaments"
              :key="tournament.id"
              class="home-list-row flex flex-wrap items-center justify-between gap-3 rounded-md border p-3"
            >
              <div class="min-w-0">
                <RouterLink
                  :to="{ name: 'tournament-detail', params: { id: tournament.id } }"
                  class="font-medium"
                >
                  {{ tournament.name }}
                </RouterLink>
                <p class="text-sm text-muted-foreground">
                  {{ tournament.players_count ?? 0 }} / {{ tournament.max_players }} jogadores
                  · <CurrencyAmount :amount="tournament.entry_fee" />
                </p>
              </div>
              <TournamentStatusBadge :status="tournament.status" />
            </li>
          </ul>
        </CardContent>
      </Card>
    </div>

    <Card v-if="authStore.isLoggedIn" class="home-panel">
      <CardHeader>
        <div class="flex items-center justify-between gap-3">
          <CardTitle>Os teus últimos jogos</CardTitle>
          <RouterLink :to="{ name: 'history' }" class="home-section-link">
            Ver histórico
          </RouterLink>
        </div>
      </CardHeader>
      <CardContent class="space-y-3">
        <p v-if="games.historyError" role="alert" class="text-sm text-destructive">
          {{ games.historyError }}
          <Button type="button" variant="link" class="h-auto p-0" @click="loadRecentGames">
            Tentar novamente
          </Button>
        </p>
        <LoadingSkeleton v-else-if="games.historyLoading" :rows="3" />
        <EmptyState
          v-else-if="games.history.length === 0"
          title="Ainda não tens jogos"
          description="Explora os torneios disponíveis para começares."
        >
          <RouterLink :to="{ name: 'tournaments' }" class="home-section-link mt-3 inline-block">
            Explorar torneios
          </RouterLink>
        </EmptyState>
        <ul v-else class="space-y-3">
          <li
            v-for="game in games.history.slice(0, 3)"
            :key="game.id"
            class="home-list-row flex flex-wrap items-center justify-between gap-3 rounded-md border p-3"
          >
            <div class="space-y-1">
              <RouterLink
                :to="{ name: 'game-detail', params: { id: game.id } }"
                class="font-medium"
              >
                {{ formatDateTime(game.ended_at || game.began_at) }}
              </RouterLink>
              <div class="flex flex-wrap items-center gap-2">
                <PlayerLink
                  :player="game.opponent"
                  :fallback="game.type === 'B' ? 'Bot' : 'Convidado'"
                  compact
                />
                <GameTypeBadge :type="game.type" />
              </div>
            </div>
            <ResultBadge :result="game.your_result ?? game.result" />
          </li>
        </ul>
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import GameTypeBadge from '@/components/common/GameTypeBadge.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PlayerLink from '@/components/common/PlayerLink.vue'
import ResultBadge from '@/components/common/ResultBadge.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatDateTime } from '@/lib/formatters'
import { useAuthStore } from '@/stores/auth'
import { useGamesStore } from '@/stores/games'
import { useLeaderboardStore } from '@/stores/leaderboard'
import { useTournamentsStore } from '@/stores/tournaments'

const authStore = useAuthStore()
const games = useGamesStore()
const leaderboard = useLeaderboardStore()
const tournaments = useTournamentsStore()
const boardSquares = Array.from({ length: 64 }, (_, index) => index)
const openTournaments = computed(() =>
  tournaments.items.filter((tournament) => tournament.status === 'open').slice(0, 3),
)

const isDarkSquare = (square) => {
  const row = Math.floor(square / 8)
  const column = square % 8
  return (row + column) % 2 === 1
}

const hasPiece = (square) => {
  const row = Math.floor(square / 8)
  return isDarkSquare(square) && (row < 3 || row > 4)
}

const isDarkPiece = (square) => Math.floor(square / 8) < 3
const loadTop = () => leaderboard.loadTop(5).catch(() => {})
const loadOpenTournaments = () =>
  tournaments.loadList({ nextPage: 1, nextStatus: 'open' }).catch(() => {})
const loadRecentGames = () => games.loadMyGames({ page: 1, per_page: 3 }).catch(() => {})

onMounted(() => {
  loadTop()
  loadOpenTournaments()
  if (authStore.isLoggedIn) loadRecentGames()
})
</script>
