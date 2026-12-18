<template>
  <section class="space-y-6">
    <PageHeader
      title="Jogar"
      description="Cria um jogo casual ou entra num jogo à espera de adversário. As regras são aplicadas pelo servidor."
    >
      <template #actions>
        <Button type="button" variant="outline" :disabled="!socketStore.joined" @click="requestGames">
          Atualizar
        </Button>
      </template>
    </PageHeader>

    <p v-if="!socketStore.connected" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      Sem ligação ao servidor de jogo.
      <Button type="button" variant="link" class="h-auto p-0" @click="reconnect">Tentar novamente</Button>
    </p>
    <p v-else-if="socketStore.authError" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      {{ socketStore.authError }}
    </p>

    <p v-if="socketStore.identity?.isGuest" class="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
      {{ guestLabels.note }}
    </p>

    <Card v-if="activeGameId" class="lobby-resume-card">
      <CardContent class="lobby-resume-card__content">
        <div class="lobby-resume-card__copy">
          <span class="lobby-resume-card__indicator" aria-hidden="true"></span>
          <div>
            <p class="lobby-resume-card__eyebrow">Partida em curso</p>
            <p class="text-sm text-muted-foreground">Retoma o jogo de onde ficou.</p>
          </div>
        </div>
        <Button as-child>
          <RouterLink :to="{ name: 'live-game', params: { id: activeGameId } }">
            Voltar ao jogo
          </RouterLink>
        </Button>
      </CardContent>
    </Card>

    <div class="grid gap-6 lg:grid-cols-[20rem_1fr]">
      <Card>
        <CardHeader>
          <CardTitle>Criar jogo casual</CardTitle>
          <CardDescription>Escolhe a tua cor e o tempo de cada jogador.</CardDescription>
        </CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="createGame">
            <div class="space-y-1">
              <Label for="lobby-color">A tua cor</Label>
              <select
                id="lobby-color"
                v-model="form.color"
                class="h-9 w-full rounded-md border bg-background px-3 text-sm"
                :disabled="creating"
              >
                <option value="white">Brancas</option>
                <option value="black">Negras</option>
                <option value="random">Aleatória</option>
              </select>
            </div>
            <div class="space-y-1">
              <Label for="lobby-clock">Tempo por jogador</Label>
              <select
                id="lobby-clock"
                v-model.number="form.clockSeconds"
                class="h-9 w-full rounded-md border bg-background px-3 text-sm"
                :disabled="creating"
              >
                <option :value="300">5 minutos</option>
                <option :value="600">10 minutos</option>
                <option :value="900">15 minutos</option>
                <option :value="1800">30 minutos</option>
              </select>
            </div>
            <div class="flex items-start gap-2 rounded-md border p-3">
              <input id="lobby-public" v-model="form.isPublic" type="checkbox" class="mt-1" :disabled="creating" />
              <div>
                <Label for="lobby-public" class="cursor-pointer">Jogo público</Label>
                <p class="text-xs text-muted-foreground">Se desativares, o jogo fica privado: não aparece na lista e não pode ser assistido.</p>
              </div>
            </div>
            <p class="text-xs text-muted-foreground">
              A cor oposta fica para quem entrar no jogo.
            </p>
            <Button type="submit" class="w-full" :disabled="creating || !socketStore.joined">
              {{ creating ? 'A criar...' : 'Criar jogo' }}
            </Button>
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Jogos à espera de adversário</CardTitle>
          <CardDescription>Entra num jogo público e começa a partida.</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>

          <LoadingSkeleton v-if="loading" :rows="3" />
          <EmptyState
            v-else-if="waitingGames.length === 0"
            title="Não há jogos à espera"
            description="Cria um jogo e espera que outro jogador entre."
          />

          <ul v-else class="space-y-3">
            <li
              v-for="game in waitingGames"
              :key="game.id"
              class="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3"
            >
              <div class="space-y-1">
                <p class="flex flex-wrap items-center gap-2 font-medium">
                  {{ game.creator.nickname }}
                  <Badge v-if="game.creator.isGuest" variant="outline">{{ guestLabels.badge }}</Badge>
                  <Badge v-if="game.own" variant="secondary">O teu jogo</Badge>
                </p>
                <p class="text-sm text-muted-foreground">
                  Joga de {{ sideLabel(game.color) }} · {{ clockLabel(game.clockSeconds) }} · {{ formatDateTime(game.createdAt) }}
                </p>
              </div>
              <div class="flex items-center gap-2">
                <Button
                  v-if="game.own"
                  type="button"
                  variant="outline"
                  :disabled="cancelling === game.id"
                  @click="cancelGame(game.id)"
                >
                  {{ cancelling === game.id ? 'A cancelar...' : 'Cancelar' }}
                </Button>
                <Button
                  v-else
                  type="button"
                  :disabled="Boolean(activeGameId) || joining === game.id || !socketStore.joined"
                  @click="joinGame(game.id)"
                >
                  {{ joining === game.id ? 'A entrar...' : 'Entrar' }}
                </Button>
              </div>
            </li>
          </ul>
        </CardContent>
      </Card>
    </div>

    <Card>
      <CardHeader class="flex-row items-center justify-between gap-3">
        <div>
          <CardTitle>Jogos ao vivo</CardTitle>
          <CardDescription>Partidas públicas a decorrer neste momento.</CardDescription>
        </div>
        <RouterLink :to="{ name: 'live-games' }" class="text-sm underline">Ver todos</RouterLink>
      </CardHeader>
      <CardContent>
        <p v-if="topLiveGames.length === 0" class="text-sm text-muted-foreground">Não há jogos em curso.</p>
        <ul v-else class="space-y-2">
          <li v-for="g in topLiveGames" :key="g.id" class="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm">
            <div>
              <p class="font-medium">{{ g.players?.white?.nickname ?? 'Convidado' }} vs {{ g.players?.black?.nickname ?? 'Convidado' }}</p>
              <p class="text-muted-foreground">{{ g.type === 'ranked' ? 'Competitivo' : 'Casual' }} · {{ g.spectators ?? 0 }} espectador(es)</p>
            </div>
            <RouterLink :to="{ name: 'watch-game', params: { id: g.id } }" class="underline">Assistir</RouterLink>
          </li>
        </ul>
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { computed, onUnmounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { formatDateTime } from '@/lib/formatters'
import { gameSideLabels, guestLabels } from '@/lib/labels'
import { useSocketStore } from '@/stores/socket'

const router = useRouter()
const socketStore = useSocketStore()
const socket = socketStore.socket

const games = ref([])
const activeGameId = ref(null)
const loading = ref(true)
const error = ref('')
const creating = ref(false)
const joining = ref('')
const cancelling = ref('')
// Game this page is waiting for. Only this game triggers the automatic
// transition to the board, so browsing the lobby during a live game does not
// yank the player back on every opponent move.
const awaitingGameId = ref(null)

const form = reactive({ color: 'white', clockSeconds: 600, isPublic: true })

const waitingGames = computed(() => games.value.filter((game) => !game.own || activeGameId.value === game.id))
const topLiveGames = computed(() => (socketStore.liveGames || []).slice(0, 3))
const sideLabel = (color) => gameSideLabels[color] ?? color
const clockLabel = (seconds) => `${Math.round(Number(seconds || 0) / 60)} min`

const handleGames = (payload = {}) => {
  games.value = Array.isArray(payload.games) ? payload.games : []
  activeGameId.value = payload.activeGameId ?? null
  socketStore.setActiveGame(activeGameId.value)
  loading.value = false
  error.value = ''
  cancelling.value = ''
  if (awaitingGameId.value && !games.value.some((game) => game.id === awaitingGameId.value)) {
    awaitingGameId.value = null
  }
}

const requestGames = () => {
  if (!socketStore.joined) return
  loading.value = true
  socket.emit('get-games')
}

const clearPending = () => {
  creating.value = false
  joining.value = ''
  cancelling.value = ''
  awaitingGameId.value = null
}

const handleGameError = (payload = {}) => {
  error.value = payload.message || 'Não foi possível concluir a operação.'
  clearPending()
  loading.value = false
}

const handleGameChange = (payload = {}) => {
  const game = payload.game
  if (!game) return

  if (game.status === 'waiting' && game.you?.color) {
    awaitingGameId.value = game.id
    creating.value = false
    return
  }

  if (game.status !== 'playing') return
  if (game.id !== awaitingGameId.value && game.id !== joining.value) return

  clearPending()
  socketStore.setActiveGame(game.id)
  router.push({ name: 'live-game', params: { id: game.id } })
}

const createGame = () => {
  if (!socketStore.joined) return
  error.value = ''
  creating.value = true
  socket.emit('create-game', { color: form.color, clockSeconds: form.clockSeconds, isPublic: form.isPublic })
}

const joinGame = (gameId) => {
  error.value = ''
  joining.value = gameId
  socket.emit('join-game', { gameId })
}

const cancelGame = (gameId) => {
  error.value = ''
  cancelling.value = gameId
  awaitingGameId.value = null
  socket.emit('cancel-game', { gameId })
}

const reconnect = () => {
  loading.value = true
  socket.connect()
}

socket.on('games', handleGames)
socket.on('game-change', handleGameChange)
socket.on('game-error', handleGameError)

const stopJoinedWatch = watch(
  () => socketStore.joined,
  (joined) => {
    if (joined) {
      requestGames()
      socketStore.requestLiveGames()
    }
  },
  { immediate: true },
)

onUnmounted(() => {
  socket.off('games', handleGames)
  socket.off('game-change', handleGameChange)
  socket.off('game-error', handleGameError)
  socketStore.stopLiveGames()
  stopJoinedWatch()
})
</script>
