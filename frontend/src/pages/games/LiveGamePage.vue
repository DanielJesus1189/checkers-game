<template>
  <section class="space-y-6">
    <PageHeader :title="pageTitle" :description="subtitle">
      <template #actions>
        <Button type="button" variant="outline" @click="goToLobby">Sair para o lobby</Button>
      </template>
    </PageHeader>

    <div v-if="snapshot && snapshot.type === 'ranked'" class="flex flex-wrap gap-2 text-sm">
      <Badge variant="secondary">Competitivo</Badge>
      <Badge variant="outline">Entrada: {{ Number(snapshot.entryFee ?? 0) }} {{ settingsStore.currencySymbol }}</Badge>
      <Badge variant="outline">Prémio: {{ Number(snapshot.prize ?? 0) }} {{ settingsStore.currencySymbol }}</Badge>
      <Badge v-if="snapshot.settlement === 'pending'" variant="outline">Liquidação pendente</Badge>
      <Badge v-else-if="snapshot.settlement === 'done'" variant="outline">Liquidado</Badge>
      <Badge v-if="snapshot" variant="outline">Espectadores: {{ spectatorCount }}</Badge>
    </div>

    <div v-if="snapshot?.type === 'tournament' && snapshot.tournament" class="flex flex-wrap items-center gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
      <Badge variant="secondary">Torneio</Badge>
      <strong>{{ snapshot.tournament.name }}</strong>
      <span>{{ snapshot.tournament.roundLabel ?? `Ronda ${snapshot.tournament.round}` }}</span>
      <Badge v-if="snapshot.tournament.rematch" variant="outline">Desforra · cores trocadas</Badge>
      <span>Os empates e o avanço no quadro são geridos pela API.</span>
    </div>

    <p
      v-if="notice"
      role="status"
      class="rounded-md border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-900"
    >
      O adversário ({{ sideLabel(notice.color) }}) perdeu a ligação.
      <span v-if="notice.seconds > 0">Tem {{ notice.seconds }} segundos para voltar.</span>
      <span v-else>A verificar a ligação...</span>
    </p>

    <p v-if="error" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      {{ error }}
      <RouterLink :to="{ name: 'game-lobby' }" class="underline">Voltar ao lobby</RouterLink>
    </p>

    <LoadingSkeleton v-if="loading && !snapshot" :rows="6" />
    <EmptyState
      v-else-if="!snapshot"
      title="Jogo indisponível"
      description="Não foi possível carregar este jogo. Pode ter terminado ou o servidor foi reiniciado."
    >
      <RouterLink :to="{ name: 'game-lobby' }" class="mt-3 inline-block underline">
        Voltar ao lobby
      </RouterLink>
    </EmptyState>

    <template v-else>
      <div
        v-if="resultText"
        role="status"
        class="rounded-md border p-4"
        :class="resultClasses"
      >
        <p class="text-lg font-semibold">{{ resultText }}</p>
        <p class="mt-1 text-sm text-muted-foreground">
          Jogo terminado ao fim de {{ snapshot.moveNumber }} jogadas.
        </p>
        <p v-if="settlementText" class="mt-2 text-sm">{{ settlementText }}</p>
      </div>

      <Card v-if="snapshot.status === 'waiting'" class="waiting-game-card">
        <CardContent class="waiting-game-card__content">
          <div class="waiting-game-card__copy">
            <span class="waiting-game-card__indicator" aria-hidden="true"></span>
            <div>
              <p class="waiting-game-card__eyebrow">Jogo criado</p>
              <h2 class="waiting-game-card__title">À espera de adversário</h2>
              <p class="text-sm text-muted-foreground">
                Partilha o lobby para alguém entrar no teu jogo de {{ sideLabel(snapshot.you.color) }}.
              </p>
            </div>
          </div>
          <Button type="button" variant="outline" @click="cancelGame">Cancelar jogo</Button>
        </CardContent>
      </Card>

      <div v-else class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <Card class="mx-auto h-fit w-full max-w-[38rem] self-start py-3">
          <CardContent class="space-y-3 p-3">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
              <p class="font-medium">
                {{ snapshot.turn === snapshot.you.color ? 'É a tua vez' : `${sideLabel(snapshot.turn)} a jogar` }}
              </p>
              <p class="text-muted-foreground">
                Jogas de {{ sideLabel(snapshot.you.color) }} · Jogada {{ snapshot.moveNumber + 1 }}
              </p>
            </div>

            <CheckersBoard
              class="mx-auto"
              :board="snapshot.board"
              :legal-moves="snapshot.legalMoves ?? []"
              :you-color="snapshot.you.color"
              :turn="snapshot.turn"
              :disabled="boardDisabled"
              :last-move="snapshot.lastMove"
              @move="makeMove"
            />

            <p v-if="pending" class="text-sm text-muted-foreground">A enviar jogada...</p>
            <p v-else-if="actionError" class="text-sm text-destructive">{{ actionError }}</p>
          </CardContent>
        </Card>

        <div class="space-y-4">
          <Card
            v-for="color in ['black', 'white']"
            :key="color"
            :class="snapshot.turn === color && snapshot.status === 'playing' ? 'border-amber-500' : ''"
          >
            <CardContent class="flex items-center justify-between gap-3 py-4">
              <div class="min-w-0">
                <p class="flex min-w-0 items-center gap-2 font-medium">
                  <span class="min-w-0 truncate">{{ snapshot.players[color]?.nickname ?? '-' }}</span>
                  <Badge v-if="snapshot.players[color]?.isBot" variant="outline">Bot</Badge>
                  <Badge v-else-if="snapshot.players[color]?.isGuest" variant="outline">Convidado</Badge>
                  <Badge v-if="snapshot.you.color === color" variant="secondary">Tu</Badge>
                </p>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                  {{ sideLabel(color) }}
                  <span v-if="snapshot.players[color]?.rank"> · Rank {{ snapshot.players[color].rank }}</span>
                  <span v-if="snapshot.players[color] && !snapshot.players[color].connected && !snapshot.players[color]?.isBot"> · Desligado</span>
                </p>
              </div>
              <p
                class="font-mono text-2xl tabular-nums"
                :class="clocks[`${color}Ms`] < 30_000 ? 'text-destructive' : ''"
              >
                {{ formatClock(clocks[`${color}Ms`]) }}
              </p>
            </CardContent>
          </Card>

          <p v-if="botThinking" class="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
            O bot está a pensar…
          </p>

          <Card v-if="snapshot.status === 'playing'">
            <CardHeader class="pb-2">
              <CardTitle class="text-base">Ações</CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
              <div v-if="snapshot.type === 'tournament'" class="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
                Não é possível propor empate numa partida de torneio. Os empates e as desforras são tratados pela API.
              </div>
              <div v-else-if="drawOfferForMe" class="space-y-2 rounded-md border p-3">
                <p class="text-sm font-medium">O adversário propõe empate.</p>
                <div class="flex gap-2">
                  <Button type="button" size="sm" @click="acceptDraw">Aceitar empate</Button>
                  <Button type="button" size="sm" variant="outline" @click="declineDraw">Recusar</Button>
                </div>
              </div>
              <p v-else-if="snapshot.draw.offeredBy === snapshot.you.color" class="text-sm text-muted-foreground">
                Proposta de empate enviada. À espera de resposta.
              </p>
              <Button
                v-else
                type="button"
                variant="outline"
                class="w-full"
                :disabled="!snapshot.draw.canOffer"
                @click="offerDraw"
              >
                Propor empate
              </Button>
              <p v-if="snapshot.type !== 'tournament' && !snapshot.draw.canOffer && !snapshot.draw.offeredBy" class="text-xs text-muted-foreground">
                Podes propor empate depois de ambos jogarem e quando a posição o permitir.
              </p>

              <Button type="button" variant="destructive" class="w-full" @click="resignOpen = true">
                Desistir
              </Button>
            </CardContent>
          </Card>

          <Card>
            <CardHeader class="pb-2">
              <CardTitle class="text-base">Jogadas</CardTitle>
            </CardHeader>
            <CardContent>
              <p v-if="snapshot.history.length === 0" class="text-sm text-muted-foreground">
                Ainda não há jogadas.
              </p>
              <ol v-else class="max-h-64 space-y-1 overflow-auto pr-1 text-sm">
                <li
                  v-for="(move, index) in visibleHistory"
                  :key="historyStart + index"
                  class="flex items-center justify-between gap-2"
                >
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

    <ConfirmDialog
      :open="resignOpen"
      title="Desistir do jogo?"
      description="A partida termina imediatamente e a vitória passa para o adversário."
      confirm-label="Desistir"
      @cancel="resignOpen = false"
      @confirm="resign"
    />
  </section>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import CheckersBoard from '@/components/games/CheckersBoard.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatClock, formatEndReason, formatSnapshotMove } from '@/lib/formatters'
import { gameSideLabels } from '@/lib/labels'
import { useSettingsStore } from '@/stores/settings'
import { useSocketStore } from '@/stores/socket'

const route = useRoute()
const router = useRouter()
const socketStore = useSocketStore()
const settingsStore = useSettingsStore()
const socket = socketStore.socket

const gameId = computed(() => String(route.params.id ?? ''))
const snapshot = ref(null)
const loading = ref(true)
const error = ref('')
const actionError = ref('')
const settlement = ref(null)
const pending = ref(false)
const resignOpen = ref(false)
const notice = ref(null)

let tickTimer = null
let noticeTimer = null
const now = ref(Date.now())

const sideLabel = (color) => gameSideLabels[color] ?? color ?? '—'
const spectatorCount = computed(() => socketStore.spectatorCounts[gameId.value] ?? snapshot.value?.spectators ?? 0)

const pageTitle = computed(() => {
  if (snapshot.value?.type === 'ranked') return 'Jogo competitivo'
  if (snapshot.value?.type === 'tournament') return 'Jogo de torneio'
  if (snapshot.value?.type === 'bot') return 'Contra bot'
  return 'Jogo casual'
})
const subtitle = computed(() => {
  if (!snapshot.value) return 'Carregar jogo...'
  if (snapshot.value.status === 'waiting') return 'A partida começa assim que alguém entrar.'
  if (snapshot.value.status === 'ended') return 'Jogo terminado.'
  if (snapshot.value.type === 'ranked') return 'Partida competitiva.'
  if (snapshot.value.type === 'tournament') return 'Partida pública do torneio.'
  if (snapshot.value.type === 'bot') return 'Prática contra um bot simples. O relógio aplica-se apenas a ti.'
  return 'Bom jogo.'
})

const boardDisabled = computed(
  () =>
    !snapshot.value ||
    snapshot.value.status !== 'playing' ||
    pending.value ||
    snapshot.value.turn !== snapshot.value.you.color,
)

const clocks = computed(() => {
  const base = snapshot.value?.clocks ?? { whiteMs: 0, blackMs: 0 }
  if (snapshot.value?.status !== 'playing') {
    return { whiteMs: base.whiteMs ?? 0, blackMs: base.blackMs ?? 0 }
  }
  const elapsed = Math.max(0, now.value - (base.serverNow ?? now.value))
  const adjust = (color) => {
    const value = base[`${color}Ms`] ?? 0
    return snapshot.value.turn === color ? Math.max(0, value - elapsed) : value
  }
  return { whiteMs: adjust('white'), blackMs: adjust('black') }
})

const botThinking = computed(() => {
  if (!snapshot.value || snapshot.value.status !== 'playing') return false
  const turn = snapshot.value.turn
  return Boolean(snapshot.value.players?.[turn]?.isBot)
})

const drawOfferForMe = computed(
  () =>
    snapshot.value?.draw?.offeredBy &&
    snapshot.value.draw.offeredBy !== snapshot.value.you.color,
)

const resultText = computed(() => {
  const result = snapshot.value?.result
  if (!result) return ''
  const reason = formatEndReason(result.reason)
  if (result.winner === null) return `Empate — ${reason}`
  if (result.winner === snapshot.value.you.color) return `Ganhaste — ${reason}`
  if (snapshot.value.you.color) return `Perdeste — ${reason}`
  return `${sideLabel(result.winner)} vencem — ${reason}`
})

const resultClasses = computed(() => {
  const result = snapshot.value?.result
  if (!result) return ''
  if (result.winner === null) return 'border-amber-500/50 bg-amber-50 text-amber-900'
  if (result.winner === snapshot.value.you.color) {
    return 'border-emerald-500/50 bg-emerald-50 text-emerald-900'
  }
  return 'border-destructive/40 bg-destructive/5 text-destructive'
})

const historyStart = computed(() => Math.max(0, (snapshot.value?.history.length ?? 0) - 30))
const visibleHistory = computed(() => (snapshot.value?.history ?? []).slice(historyStart.value))

const requestRejoin = () => {
  if (!socketStore.joined || !gameId.value) return
  socket.emit('rejoin-game', { gameId: gameId.value })
}

const applySnapshot = (game) => {
  snapshot.value = game
  loading.value = false
  pending.value = false
  actionError.value = ''
  error.value = ''
  socketStore.setActiveGame(game.status === 'ended' ? null : game.id)
  if (game.status === 'ended' || game.status === 'waiting') {
    notice.value = null
  }
}

const handleGameChange = (payload = {}) => {
  if (!payload.game || payload.game.id !== gameId.value) return
  applySnapshot(payload.game)
}

const handleGameOver = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  socketStore.setActiveGame(null)
  notice.value = null
  const message =
    payload.winner === null
      ? 'Empate.'
      : payload.winner === snapshot.value?.you.color
        ? 'Ganhaste!'
        : 'Perdeste.'
  toast.info(message)
}

const settlementText = computed(() => {
  const s = settlement.value
  if (!s) {
    if (['ranked', 'tournament'].includes(snapshot.value?.type) && snapshot.value?.status === 'ended' && snapshot.value?.settlement === 'pending') {
      return 'A liquidação está pendente. A API confirmará o resultado e os valores em breve.'
    }
    return ''
  }
  const you = s.you ?? {}
  const parts = []
  const tournamentResult = s.tournament?.result
  const tournamentMessages = {
    champion: 'És o campeão do torneio.',
    advanced: 'Avançaste para a próxima fase.',
    eliminated: 'Foste eliminado do torneio.',
    rematch: 'A partida ficou empatada; haverá uma desforra com as cores trocadas.',
  }
  if (tournamentMessages[tournamentResult]) parts.push(tournamentMessages[tournamentResult])
  if (typeof you.delta === 'number') parts.push(`Variação de rank: ${you.delta > 0 ? '+' : ''}${you.delta}`)
  if (typeof you.prize === 'number' && you.prize > 0) parts.push(`Prémio: ${you.prize} ${settingsStore.currencyName || settingsStore.currencySymbol}`)
  if (typeof you.refund === 'number' && you.refund > 0) parts.push(`Reembolso: ${you.refund} ${settingsStore.currencySymbol}`)
  if (typeof you.balance === 'number') parts.push(`Saldo: ${you.balance} ${settingsStore.currencySymbol}`)
  return parts.join(' · ')
})

const handleGameSettled = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  settlement.value = payload
  if (snapshot.value && snapshot.value.id === gameId.value) {
    snapshot.value = { ...snapshot.value, settlement: 'done', settlementInfo: payload }
  }
}

const handleGameError = (payload = {}) => {
  pending.value = false
  if (payload.code === 'game_not_found' || payload.code === 'not_a_player') {
    loading.value = false
    error.value =
      payload.code === 'not_a_player'
        ? 'Não participas neste jogo.'
        : payload.message || 'Jogo não encontrado.'
    return
  }
  actionError.value = payload.message || 'Não foi possível concluir a jogada.'
}

const handleDisconnected = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  clearInterval(noticeTimer)
  const seconds = Math.max(0, Math.ceil(Number(payload.graceSeconds) || 0))
  notice.value = { color: payload.color, seconds }
  noticeTimer = setInterval(() => {
    if (!notice.value) return
    if (notice.value.seconds <= 0) {
      clearInterval(noticeTimer)
      return
    }
    notice.value = { ...notice.value, seconds: notice.value.seconds - 1 }
  }, 1000)
}

const handleReconnected = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  notice.value = null
  clearInterval(noticeTimer)
}

const handleDrawOffered = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  toast.info('O adversário propôs empate.')
}

const handleSpectatorsUpdate = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  if (snapshot.value) snapshot.value = { ...snapshot.value, spectators: Number(payload.count ?? 0) }
}

const handleDrawDeclined = (payload = {}) => {
  if (payload.gameId !== gameId.value) return
  toast.info('O adversário recusou o empate.')
}

const makeMove = (path) => {
  if (boardDisabled.value) return
  pending.value = true
  actionError.value = ''
  socket.emit('make-move', { gameId: gameId.value, path })
}

const resign = () => {
  resignOpen.value = false
  socket.emit('resign', { gameId: gameId.value })
}

const offerDraw = () => socket.emit('offer-draw', { gameId: gameId.value })
const acceptDraw = () => socket.emit('accept-draw', { gameId: gameId.value })
const declineDraw = () => socket.emit('decline-draw', { gameId: gameId.value })

const cancelGame = () => {
  socket.emit('cancel-game', { gameId: gameId.value })
  goToLobby()
}

const goToLobby = () => router.push({ name: 'game-lobby' })

const stopJoinedWatch = watch(
  () => socketStore.joined,
  (joined) => {
    if (joined) requestRejoin()
  },
  { immediate: true },
)

onMounted(() => {
  tickTimer = setInterval(() => {
    now.value = Date.now()
  }, 250)

  socket.on('game-change', handleGameChange)
  socket.on('game-over', handleGameOver)
  socket.on('game-settled', handleGameSettled)
  socket.on('game-error', handleGameError)
  socket.on('player-disconnected', handleDisconnected)
  socket.on('player-reconnected', handleReconnected)
  socket.on('draw-offered', handleDrawOffered)
  socket.on('draw-declined', handleDrawDeclined)
  socket.on('spectators-update', handleSpectatorsUpdate)

  requestRejoin()
})

onUnmounted(() => {
  clearInterval(tickTimer)
  clearInterval(noticeTimer)
  socket.off('game-change', handleGameChange)
  socket.off('game-over', handleGameOver)
  socket.off('game-settled', handleGameSettled)
  socket.off('game-error', handleGameError)
  socket.off('player-disconnected', handleDisconnected)
  socket.off('player-reconnected', handleReconnected)
  socket.off('draw-offered', handleDrawOffered)
  socket.off('draw-declined', handleDrawDeclined)
  socket.off('spectators-update', handleSpectatorsUpdate)
  stopJoinedWatch()
})
</script>
