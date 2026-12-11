<template>
  <section class="space-y-6">
    <PageHeader title="Histórico de jogos" description="Consulta e filtra os teus jogos anteriores.">
      <template #actions>
        <Button type="button" variant="outline" @click="loadData">Atualizar</Button>
      </template>
    </PageHeader>

    <Card>
      <CardHeader>
        <CardTitle>Resumo</CardTitle>
      </CardHeader>
      <CardContent>
        <p v-if="leaderboard.ownPositionError" class="mb-3 text-sm text-destructive">
          {{ leaderboard.ownPositionError }}
        </p>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <div><p class="text-sm text-muted-foreground">Jogos realizados</p><p class="text-xl font-semibold">{{ stats.games_played ?? '—' }}</p></div>
          <div><p class="text-sm text-muted-foreground">Vitórias</p><p class="text-xl font-semibold">{{ stats.wins ?? '—' }}</p></div>
          <div><p class="text-sm text-muted-foreground">Empates</p><p class="text-xl font-semibold">{{ stats.draws ?? '—' }}</p></div>
          <div><p class="text-sm text-muted-foreground">Derrotas</p><p class="text-xl font-semibold">{{ stats.losses ?? '—' }}</p></div>
          <div><p class="text-sm text-muted-foreground">Taxa de vitórias</p><p class="text-xl font-semibold">{{ stats.win_rate ?? '—' }}<span v-if="stats.win_rate !== undefined">%</span></p></div>
        </div>
      </CardContent>
    </Card>

    <FilterBar :loading="gamesStore.historyLoading" @apply="applyFilters">
      <div class="space-y-1">
        <Label for="history-type">Tipo</Label>
        <select id="history-type" v-model="filters.type" class="w-full rounded-md border bg-background px-3 py-2 text-sm">
          <option value="">Todos os tipos</option>
          <option value="C">Casual</option>
          <option value="R">Competitivo</option>
          <option value="B">Bot</option>
          <option value="T">Torneio</option>
        </select>
      </div>
      <div class="space-y-1">
        <Label for="history-result">Resultado</Label>
        <select id="history-result" v-model="filters.result" class="w-full rounded-md border bg-background px-3 py-2 text-sm">
          <option value="">Todos os resultados</option>
          <option value="won">Vitória</option>
          <option value="lost">Derrota</option>
          <option value="draw">Empate</option>
        </select>
      </div>
      <div class="space-y-1">
        <Label for="history-from">De</Label>
        <Input id="history-from" v-model="filters.from" type="date" />
      </div>
      <div class="space-y-1">
        <Label for="history-to">Até</Label>
        <Input id="history-to" v-model="filters.to" type="date" />
      </div>
      <div class="space-y-1 sm:col-span-2">
        <Label for="history-opponent">Adversário</Label>
        <Input id="history-opponent" v-model="filters.opponent" placeholder="Pesquisar por alcunha" />
      </div>
      <template #actions>
        <Button type="button" variant="outline" @click="resetFilters">Limpar filtros</Button>
      </template>
    </FilterBar>

    <Card>
      <CardContent class="space-y-4 pt-6">
        <p v-if="gamesStore.historyError" role="alert" class="text-sm text-destructive">
          {{ gamesStore.historyError }}
          <Button type="button" variant="link" class="h-auto p-0" @click="loadData">Tentar novamente</Button>
        </p>
        <LoadingSkeleton v-else-if="gamesStore.historyLoading" :rows="4" />
        <EmptyState
          v-else-if="gamesStore.history.length === 0"
          title="Ainda não tens jogos"
          description="Não foram encontrados jogos para estes filtros."
        >
          <RouterLink :to="{ name: 'tournaments' }" class="mt-3 inline-block underline">
            Explorar torneios
          </RouterLink>
        </EmptyState>
        <template v-else>
          <div class="space-y-3 md:hidden">
            <article v-for="game in gamesStore.history" :key="game.id" class="space-y-3 rounded-lg border p-4">
              <div class="flex items-center justify-between gap-2">
                <RouterLink :to="{ name: 'game-detail', params: { id: game.id } }" class="font-medium underline">
                  {{ formatDateTime(game.ended_at || game.began_at) }}
                </RouterLink>
                <ResultBadge :result="game.your_result ?? game.result" />
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <GameTypeBadge :type="game.type" />
                <PlayerLink :player="game.opponent" :fallback="opponentFallback(game)" compact />
              </div>
              <p class="text-sm text-muted-foreground">{{ formatEndReason(game.end_reason) }}</p>
              <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <RankChange :value="game.your_rank_change" />
                <span>{{ formatDuration(game.duration_seconds) }}</span>
                <span>{{ moveCount(game) }} jogadas</span>
              </div>
              <p v-if="game.your_prize !== undefined || game.entry_fee !== undefined" class="text-sm">
                {{ game.your_prize !== undefined ? 'Prémio' : 'Entrada' }}:
                <CurrencyAmount :amount="game.your_prize ?? game.entry_fee" />
              </p>
            </article>
          </div>

          <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-[60rem] text-left text-sm">
              <thead class="border-b text-muted-foreground">
                <tr>
                  <th class="p-2">Data</th>
                  <th class="p-2">Tipo</th>
                  <th class="p-2">Adversário</th>
                  <th class="p-2">Resultado</th>
                  <th class="p-2">Motivo</th>
                  <th class="p-2">Classificação</th>
                  <th class="p-2">Prémio/entrada</th>
                  <th class="p-2">Duração</th>
                  <th class="p-2">Jogadas</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="game in gamesStore.history" :key="game.id" class="border-b">
                  <td class="p-2">
                    <RouterLink :to="{ name: 'game-detail', params: { id: game.id } }" class="underline">
                      {{ formatDateTime(game.ended_at || game.began_at) }}
                    </RouterLink>
                  </td>
                  <td class="p-2"><GameTypeBadge :type="game.type" /></td>
                  <td class="p-2"><PlayerLink :player="game.opponent" :fallback="opponentFallback(game)" compact /></td>
                  <td class="p-2"><ResultBadge :result="game.your_result ?? game.result" /></td>
                  <td class="p-2">{{ formatEndReason(game.end_reason) }}</td>
                  <td class="p-2"><RankChange :value="game.your_rank_change" /></td>
                  <td class="p-2">
                    <CurrencyAmount v-if="game.your_prize !== undefined || game.entry_fee !== undefined" :amount="game.your_prize ?? game.entry_fee" />
                    <span v-else>—</span>
                  </td>
                  <td class="p-2">{{ formatDuration(game.duration_seconds) }}</td>
                  <td class="p-2">{{ moveCount(game) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        <PaginationControls
          :current-page="gamesStore.historyMeta.current_page ?? gamesStore.historyPage"
          :last-page="gamesStore.historyMeta.last_page ?? 1"
          @change="changePage"
        />
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import FilterBar from '@/components/common/FilterBar.vue'
import GameTypeBadge from '@/components/common/GameTypeBadge.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import PlayerLink from '@/components/common/PlayerLink.vue'
import RankChange from '@/components/common/RankChange.vue'
import ResultBadge from '@/components/common/ResultBadge.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useUrlFilters } from '@/composables/useUrlFilters'
import { formatDateTime, formatDuration, formatEndReason } from '@/lib/formatters'
import { useAuthStore } from '@/stores/auth'
import { useGamesStore } from '@/stores/games'
import { useLeaderboardStore } from '@/stores/leaderboard'

const defaults = { type: '', result: '', from: '', to: '', opponent: '' }
const { filters, syncToUrl } = useUrlFilters(defaults)
const route = useRoute()
const authStore = useAuthStore()
const gamesStore = useGamesStore()
const leaderboard = useLeaderboardStore()
const stats = computed(() => leaderboard.ownPosition ?? {})

const moveCount = (game) =>
  Array.isArray(game.moves)
    ? game.moves.length
    : (Number(game.player1_moves) || 0) + (Number(game.player2_moves) || 0)

const opponentFallback = (game) => (game.type === 'B' ? 'Bot' : 'Convidado')

const loadHistory = (page = 1) =>
  gamesStore.loadMyGames({ ...filters, page }).catch(() => {})

const loadData = async () => {
  const requestedPage = Number(route.query.page)
  const page = Number.isInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
  await Promise.all([
    loadHistory(page),
    authStore.currentUserID
      ? leaderboard.loadOwnPosition(authStore.currentUserID).catch(() => {})
      : Promise.resolve(),
  ])
}

const applyFilters = async () => {
  await syncToUrl({ page: undefined })
  await loadHistory(1)
}

const resetFilters = async () => {
  Object.assign(filters, defaults)
  await applyFilters()
}

const changePage = async (page) => {
  await syncToUrl({ page: page > 1 ? page : undefined })
  await loadHistory(page)
}

onMounted(() => {
  loadData()
})
</script>
