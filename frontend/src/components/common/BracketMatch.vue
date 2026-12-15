<template>
  <div
    class="relative z-10 w-56 rounded-lg border bg-card p-3 shadow-sm"
    :class="isMyMatch ? 'border-amber-500 ring-2 ring-amber-200' : ''"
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
      <span v-if="Number(match.rematch_count) > 0" class="text-xs text-amber-700">
        Desforra {{ match.rematch_count }}
      </span>
      <RouterLink
        v-if="match.game_uuid && (match.status === 'in_progress' || match.status === 'playing' || match.status === 'ready')"
        :to="{ name: 'watch-game', params: { id: match.game_uuid } }"
        class="text-xs font-medium underline"
      >
        Assistir
      </RouterLink>
      <RouterLink
        v-else-if="match.game_id"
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
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import PlayerLink from '@/components/common/PlayerLink.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'

const props = defineProps({
  match: { type: Object, required: true },
  roundIndex: { type: Number, required: true },
  matchIndex: { type: Number, required: true },
  currentUserId: { type: [Number, String], default: null },
})

const isMyMatch = computed(() => [props.match.player1?.id, props.match.player2?.id]
  .some((id) => id !== null && id !== undefined && String(id) === String(props.currentUserId)))

const isWinner = (player) =>
  player?.id !== null &&
  player?.id !== undefined &&
  String(player.id) === String(props.match.winner_id)
</script>
