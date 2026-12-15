<template>
  <section class="space-y-6">
    <PageHeader title="Detalhe do jogo" description="Resultado, jogadores e jogadas." />

    <p v-if="store.gameError" role="alert" class="text-sm text-destructive">
      {{ store.gameError }}
      <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-if="store.gameLoading && !game" :rows="4" />
    <EmptyState
      v-else-if="!game"
      title="Jogo indisponível"
      description="Não foi possível carregar os detalhes deste jogo."
    />

    <template v-else>
      <Card>
        <CardContent class="space-y-6 pt-6">
          <div class="flex flex-wrap items-center gap-2">
            <GameTypeBadge :type="game.type" />
            <Badge variant="outline">{{ gameStatusLabels[game.status] ?? game.status }}</Badge>
            <ResultBadge v-if="game.your_result" :result="game.your_result" />
            <Badge v-else-if="game.status === 'E'" variant="outline">
              {{ game.winner ? `Vitória: ${game.winner.nickname}` : 'Empate' }}
            </Badge>
          </div>

          <div class="grid gap-5 md:grid-cols-2">
            <div class="space-y-2 rounded-md border p-4">
              <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Brancas</p>
              <PlayerLink :player="game.player1" :fallback="game.type === 'B' ? (game.bot_level == 2 ? 'Bot Normal' : 'Bot Fácil') : 'Convidado'" />
              <p class="text-sm text-muted-foreground">
                Classificação:
                {{ rankLabel(game.ranks?.player1_before, game.ranks?.player1_after) }}
              </p>
              <p class="text-sm text-muted-foreground">Jogadas: {{ game.player1_moves ?? 0 }}</p>
            </div>
            <div class="space-y-2 rounded-md border p-4">
              <p class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Pretas</p>
              <PlayerLink :player="game.player2" :fallback="game.type === 'B' ? (game.bot_level == 2 ? 'Bot Normal' : 'Bot Fácil') : 'Convidado'" />
              <p class="text-sm text-muted-foreground">
                Classificação:
                {{ rankLabel(game.ranks?.player2_before, game.ranks?.player2_after) }}
              </p>
              <p class="text-sm text-muted-foreground">Jogadas: {{ game.player2_moves ?? 0 }}</p>
            </div>
          </div>

          <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div>
              <dt class="text-muted-foreground">Início</dt>
              <dd>{{ formatDateTime(game.began_at) }}</dd>
            </div>
            <div>
              <dt class="text-muted-foreground">Fim</dt>
              <dd>{{ formatDateTime(game.ended_at) }}</dd>
            </div>
            <div>
              <dt class="text-muted-foreground">Duração</dt>
              <dd>{{ formatDuration(game.duration_seconds) }}</dd>
            </div>
            <div>
              <dt class="text-muted-foreground">Motivo do fim</dt>
              <dd>{{ formatEndReason(game.end_reason) }}</dd>
            </div>
            <div v-if="game.type === 'R'">
              <dt class="text-muted-foreground">Valor de entrada</dt>
              <dd><CurrencyAmount :amount="game.entry_fee ?? 0" /></dd>
            </div>
            <div v-if="game.type === 'R'">
              <dt class="text-muted-foreground">Prémio</dt>
              <dd><CurrencyAmount :amount="game.your_prize ?? game.prize ?? 0" /></dd>
            </div>
          </dl>

          <div v-if="game.winner" class="space-y-2 border-t pt-4">
            <p class="text-sm text-muted-foreground">Vencedor</p>
            <PlayerLink :player="game.winner" compact />
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Jogadas</CardTitle>
        </CardHeader>
        <CardContent>
          <EmptyState
            v-if="moveRows.length === 0"
            title="Sem jogadas registadas"
            description="Não existem jogadas disponíveis para este jogo."
          />
          <div v-else class="overflow-x-auto rounded-md border">
            <table class="w-full min-w-[22rem] text-left text-sm">
              <thead class="border-b bg-muted/50">
                <tr>
                  <th scope="col" class="p-3">N.º</th>
                  <th scope="col" class="p-3">Brancas</th>
                  <th scope="col" class="p-3">Pretas</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in moveRows" :key="row.number" class="border-b last:border-0">
                  <td class="p-3">{{ row.number }}</td>
                  <td class="p-3 font-mono">{{ row.white }}</td>
                  <td class="p-3 font-mono">{{ row.black }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Repetição do tabuleiro</CardTitle>
        </CardHeader>
        <CardContent>
          <p class="text-sm text-muted-foreground">
            A repetição visual do jogo estará disponível numa fase futura.
          </p>
        </CardContent>
      </Card>
    </template>
  </section>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import GameTypeBadge from '@/components/common/GameTypeBadge.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PlayerLink from '@/components/common/PlayerLink.vue'
import ResultBadge from '@/components/common/ResultBadge.vue'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatDateTime, formatDuration, formatEndReason, formatMove } from '@/lib/formatters'
import { gameStatusLabels } from '@/lib/labels'
import { useGamesStore } from '@/stores/games'

const route = useRoute()
const store = useGamesStore()
const game = computed(() => store.currentGame)
const moveRows = computed(() => {
  const moves = Array.isArray(game.value?.moves) ? game.value.moves : []
  const rows = []
  for (let index = 0; index < moves.length; index += 2) {
    rows.push({
      number: Math.floor(index / 2) + 1,
      white: formatMove(moves[index]),
      black: moves[index + 1] === undefined ? '—' : formatMove(moves[index + 1]),
    })
  }
  return rows
})

const rankLabel = (before, after) => {
  if (before === null || before === undefined) return '—'
  if (after === null || after === undefined) return String(before)
  return `${before} → ${after}`
}

const load = () => store.loadGame(route.params.id).catch(() => {})
onMounted(load)
</script>
