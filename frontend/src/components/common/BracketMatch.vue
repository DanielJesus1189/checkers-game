<template>
  <div
    class="relative z-10 w-56 rounded-lg border bg-card p-3 shadow-sm"
    :data-bracket-round="roundIndex"
    :data-match-index="matchIndex"
  >
    <div class="space-y-2">
      <div
        class="rounded-md p-1"
        :class="isWinner(match.player1) ? 'bg-emerald-100 ring-1 ring-emerald-300' : ''"
      >
        <PlayerLink :player="match.player1" fallback="A definir" compact />
      </div>
      <div class="border-t" />
      <div
        class="rounded-md p-1"
        :class="isWinner(match.player2) ? 'bg-emerald-100 ring-1 ring-emerald-300' : ''"
      >
        <PlayerLink :player="match.player2" fallback="A definir" compact />
      </div>
    </div>
    <div class="mt-3 flex items-center justify-between gap-2">
      <TournamentStatusBadge :status="match.status" />
      <RouterLink
        v-if="match.game_id"
        :to="{ name: 'game-detail', params: { id: match.game_id } }"
        class="text-xs font-medium underline"
      >
        Ver jogo
      </RouterLink>
      <span
        v-else-if="match.game_uuid"
        class="text-xs text-muted-foreground"
        title="A API expõe um UUID aqui, mas a rota de detalhe do jogo usa o ID numérico."
      >
        Jogo registado
      </span>
    </div>
  </div>
</template>

<script setup>
import { RouterLink } from 'vue-router'

import PlayerLink from '@/components/common/PlayerLink.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'

const props = defineProps({
  match: { type: Object, required: true },
  roundIndex: { type: Number, required: true },
  matchIndex: { type: Number, required: true },
})

const isWinner = (player) =>
  player?.id !== null &&
  player?.id !== undefined &&
  String(player.id) === String(props.match.winner_id)
</script>
