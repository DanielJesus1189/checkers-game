<template>
  <section class="space-y-6">
    <PageHeader :title="pageTitle" :description="subtitle">
      <template #actions>
        <Button type="button" variant="outline" @click="flip = !flip">{{ spectatorLabels.flipBoard }}</Button>
        <Button as-child variant="outline">
          <RouterLink :to="{ name: 'live-games' }">
            {{ spectatorLabels.backToLive }}
          </RouterLink>
        </Button>
      </template>
    </PageHeader>

    <div class="flex flex-wrap gap-2 text-sm">
      <Badge variant="secondary">{{ spectatorLabels.watching }}</Badge>
      <Badge v-if="snapshot?.type === 'ranked'" variant="outline">Competitivo</Badge>
      <Badge v-if="snapshot?.type === 'tournament'" variant="outline">Torneio</Badge>
      <Badge v-if="snapshot?.tournament?.roundLabel" variant="outline">{{ snapshot.tournament.roundLabel }}</Badge>
      <Badge variant="outline">{{ spectatorLabels.count(spectatorCount) }}</Badge>
      <span class="self-center text-muted-foreground">Está a assistir em modo só de leitura.</span>
    </div>
    <p v-if="snapshot?.tournament?.name" class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm">
      {{ snapshot.tournament.name }}<span v-if="snapshot.tournament.rematch"> · Desforra com as cores trocadas</span>
    </p>

    <p
      v-if="notice"
      role="status"
      class="rounded-md border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-900"
    >
      O jogador ({{ sideLabel(notice.color) }}) perdeu a ligação.
      <span v-if="notice.seconds > 0">Tem {{ notice.seconds }} segundos para voltar.</span>
    </p>

    <p v-if="error" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      {{ error }}
      <RouterLink v-if="notFound" :to="{ name: 'game-detail', params: { id: gameId } }" class="ml-2 underline">
        Ver detalhe do jogo
      </RouterLink>
    </p>

    <LoadingSkeleton v-if="loading && !snapshot" :rows="6" />

    <EmptyState
      v-else-if="!snapshot && notFound"
      title="Jogo indisponível"
      description="Este jogo já não está em memória. Podes consultar o detalhe público se existir."
    >
      <RouterLink :to="{ name: 'game-detail', params: { id: gameId } }" class="mt-3 inline-block underline">
        Ver detalhe do jogo
      </RouterLink>
    </EmptyState>

    <template v-else-if="snapshot">
      <div v-if="resultText" role="status" class="rounded-md border p-4" :class="resultClasses">
        <p class="text-lg font-semibold">{{ resultText }}</p>
        <p class="mt-1 text-sm text-muted-foreground">Jogo terminado ao fim de {{ snapshot.moveNumber }} jogadas.</p>
        <RouterLink :to="{ name: 'live-games' }" class="mt-3 inline-block underline">{{ spectatorLabels.backToLive }}</RouterLink>
      </div>

      <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <Card class="mx-auto h-fit w-full max-w-[38rem] self-start py-3">
          <CardContent class="space-y-3 p-3">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
              <p class="font-medium">{{ sideLabel(snapshot.turn) }} a jogar</p>
              <p class="text-muted-foreground">Jogada {{ snapshot.moveNumber + 1 }}</p>
            </div>

            <CheckersBoard
              class="mx-auto"
              :board="snapshot.board"
              :legal-moves="[]"
              :you-color="bottomColor"
              :turn="snapshot.turn"
              :disabled="true"
              :last-move="snapshot.lastMove"
            />
          </CardContent>
        </Card>

        <div class="space-y-4">
          <Card
            v-for="color in cardOrder"
            :key="color"
            :class="snapshot.turn === color && snapshot.status === 'playing' ? 'border-amber-500' : ''"
          >
            <CardContent class="flex items-center justify-between gap-3 py-4">
              <div class="min-w-0">
                <p class="flex min-w-0 items-center gap-2 font-medium">
                  <span class="min-w-0 truncate">{{ snapshot.players[color]?.nickname ?? '—' }}</span>
                  <Badge v-if="snapshot.players[color]?.isGuest" variant="outline">Convidado</Badge>
                </p>
                <p class="text-xs text-muted-foreground">
                  {{ sideLabel(color) }}
                  <span v-if="snapshot.players[color]?.rank">· Rank {{ snapshot.players[color].rank }}</span>
                  <span v-if="snapshot.players[color] && !snapshot.players[color].connected">· Desligado</span>
                </p>
              </div>
              <p class="font-mono text-2xl tabular-nums" :class="clocks[`${color}Ms`] < 30_000 ? 'text-destructive' : ''">
                {{ formatClock(clocks[`${color}Ms`]) }}
              </p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader class="pb-2">
              <CardTitle class="text-base">Jogadas</CardTitle>
            </CardHeader>
            <CardContent>
              <p v-if="snapshot.history.length === 0" class="text-sm text-muted-foreground">Ainda não há jogadas.</p>
              <ol v-else class="max-h-64 space-y-1 overflow-auto pr-1 text-sm">
                <li v-for="(move, index) in visibleHistory" :key="historyStart + index" class="flex items-center justify-between gap-2">
                  <span class="w-8 text-right text-muted-foreground">{{ historyStart + index + 1 }}.</span>
                  <span class="flex-1 font-mono">{{ formatSnapshotMove(move) }}</span>
                  <span class="text-xs text-muted-foreground">{{ sideLabel(move.color) }}</span>
                </li>
              </ol>
            </CardContent>
          </Card>
        </div>
      </div>
    </template>
  </section>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import CheckersBoard from '@/components/games/CheckersBoard.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatClock, formatEndReason, formatSnapshotMove } from '@/lib/formatters'
import { gameSideLabels, spectatorLabels } from '@/lib/labels'
import { useSocketStore } from '@/stores/socket'

const route = useRoute()
const router = useRouter()
const socketStore = useSocketStore()
const socket = socketStore.socket

const gameId = computed(() => String(route.params.id ?? ''))
const snapshot = ref(null)
const loading = ref(true)
const error = ref('')
const notFound = ref(false)
const notice = ref(null)
const flip = ref(false)
const now = ref(Date.now())

let tickTimer = null
let noticeTimer = null

const sideLabel = (color) => gameSideLabels[color] ?? color ?? '—'
const bottomColor = computed(() => (flip.value ? 'black' : 'white'))
const cardOrder = computed(() => (flip.value ? ['white', 'black'] : ['black', 'white']))
const spectatorCount = computed(() => socketStore.spectatorCounts[gameId.value] ?? snapshot.value?.spectators ?? 0)

const pageTitle = computed(() => (snapshot.value?.type === 'ranked' ? 'Assistir (competitivo)' : 'Assistir'))
const subtitle = computed(() => {
  if (!snapshot.value) return 'A carregar jogo...'
  if (snapshot.value.status === 'ended') return 'Jogo terminado.'
  return 'Visualização em tempo real, só de leitura.'
})

const clocks = computed(() => {
  const base = snapshot.value?.clocks ?? { whiteMs: 0, blackMs: 0 }
  if (snapshot.value?.status !== 'playing') return { whiteMs: base.whiteMs ?? 0, blackMs: base.blackMs ?? 0 }
  const elapsed = Math.max(0, now.value - (base.serverNow ?? now.value))
  const adjust = (color) => {
    const value = base[`${color}Ms`] ?? 0
    return snapshot.value.turn === color ? Math.max(0, value - elapsed) : value
  }
  return { whiteMs: adjust('white'), blackMs: adjust('black') }
})

const resultText = computed(() => {
  const result = snapshot.value?.result
  if (!result) return ''
  const reason = formatEndReason(result.reason)
  if (result.winner === null) return `Empate — ${reason}`
  return `Vitória das ${sideLabel(result.winner).toLowerCase()} — ${reason}`
})

const resultClasses = computed(() => {
  const result = snapshot.value?.result
  if (!result) return ''
  if (result.winner === null) return 'border-amber-500/50 bg-amber-50 text-amber-900'
  return 'border-emerald-500/50 bg-emerald-50 text-emerald-900'
})

const historyStart = computed(() => Math.max(0, (snapshot.value?.history.length ?? 0) - 30))
const visibleHistory = computed(() => (snapshot.value?.history ?? []).slice(historyStart.value))

const applySnapshot = (game) => {
  // If this socket is actually a player, go to the play page.
  if (game?.you?.role === 'player' && game?.you?.color) {
    router.replace({ name: 'live-game', params: { id: game.id } })
    return
  }
  snapshot.value = game
  loading.value = false
  error.value = ''
  notFound.value = false
}

const handleGameChange = (payload = {}) => {
  if (!payload.game || payload.game.id !== gameId.value) return
  applySnapshot(payload.game)
}

const handleGameOver = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  notice.value = null
}

const handleDisconnected = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  clearInterval(noticeTimer)
  const seconds = Math.max(0, Math.ceil(Number(payload.graceSeconds) || 0))
  notice.value = { color: payload.color, seconds }
  noticeTimer = setInterval(() => {
    if (!notice.value) return
    if (notice.value.seconds <= 0) { clearInterval(noticeTimer); return }
    notice.value = { ...notice.value, seconds: notice.value.seconds - 1 }
  }, 1000)
}

const handleReconnected = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  notice.value = null
  clearInterval(noticeTimer)
}

const handleGameError = (payload = {}) => {
  if (payload.code === 'game_not_found' || payload.code === 'already_player') {
    loading.value = false
    notFound.value = payload.code === 'game_not_found'
    error.value = payload.message || 'Jogo não encontrado.'
    if (payload.code === 'already_player') {
      router.replace({ name: 'live-game', params: { id: gameId.value } })
    }
    return
  }
  error.value = payload.message || 'Ocorreu um erro.'
}

const handleSpectatorsUpdate = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  if (snapshot.value) snapshot.value = { ...snapshot.value, spectators: payload.count }
}

const requestWatch = () => {
  if (!socketStore.joined || !gameId.value) return
  socketStore.watchGame(gameId.value)
}

watch(() => socketStore.joined, (joined) => { if (joined) requestWatch() }, { immediate: true })

onMounted(() => {
  tickTimer = setInterval(() => { now.value = Date.now() }, 250)
  socket.on('game-change', handleGameChange)
  socket.on('game-over', handleGameOver)
  socket.on('game-error', handleGameError)
  socket.on('player-disconnected', handleDisconnected)
  socket.on('player-reconnected', handleReconnected)
  socket.on('spectators-update', handleSpectatorsUpdate)
  requestWatch()
})

onUnmounted(() => {
  clearInterval(tickTimer)
  clearInterval(noticeTimer)
  socket.off('game-change', handleGameChange)
  socket.off('game-over', handleGameOver)
  socket.off('game-error', handleGameError)
  socket.off('player-disconnected', handleDisconnected)
  socket.off('player-reconnected', handleReconnected)
  socket.off('spectators-update', handleSpectatorsUpdate)
  socketStore.unwatchGame(gameId.value)
})
</script>
