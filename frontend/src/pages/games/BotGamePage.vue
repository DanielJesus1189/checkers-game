<template>
  <section class="space-y-6">
    <PageHeader
      title="Contra bot"
      description="Prática contra um bot simples. O bot joga apenas jogadas legais."
    />

    <p v-if="!socketStore.connected" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      Sem ligação ao servidor de jogo.
      <Button type="button" variant="link" class="h-auto p-0" @click="reconnect">Tentar novamente</Button>
    </p>

    <Card v-if="activeGameId">
      <CardContent class="flex flex-wrap items-center justify-between gap-3 pt-6">
        <div>
          <p class="font-medium">Tens um jogo em curso.</p>
          <p class="text-sm text-muted-foreground">Volta ao tabuleiro para continuares a partida.</p>
        </div>
        <RouterLink
          :to="{ name: 'live-game', params: { id: activeGameId } }"
          class="inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground"
        >
          Voltar ao jogo
        </RouterLink>
      </CardContent>
    </Card>

    <Card class="max-w-2xl">
      <CardHeader>
        <CardTitle>Novo jogo contra bot</CardTitle>
        <CardDescription>Escolhe o nível, a tua cor e o tempo.</CardDescription>
      </CardHeader>
      <CardContent>
        <form class="space-y-4" @submit.prevent="startGame">
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="rounded-md border p-3 cursor-pointer" :class="form.level === 1 ? 'border-primary bg-primary/5' : ''">
              <div class="flex items-center gap-2">
                <input v-model.number="form.level" type="radio" :value="1" name="bot-level" />
                <span class="font-medium">Fácil</span>
              </div>
              <p class="mt-1 text-xs text-muted-foreground">Escolhe jogadas legais ao acaso. Bom para aprender.</p>
            </label>
            <label class="rounded-md border p-3 cursor-pointer" :class="form.level === 2 ? 'border-primary bg-primary/5' : ''">
              <div class="flex items-center gap-2">
                <input v-model.number="form.level" type="radio" :value="2" name="bot-level" />
                <span class="font-medium">Normal</span>
              </div>
              <p class="mt-1 text-xs text-muted-foreground">Prefere capturas e evita erros óbvios, mas continua simples.</p>
            </label>
          </div>

          <div class="space-y-1">
            <Label for="bot-color">A tua cor</Label>
            <select id="bot-color" v-model="form.color" class="h-9 w-full rounded-md border bg-background px-3 text-sm" :disabled="creating">
              <option value="white">Brancas</option>
              <option value="black">Negras</option>
              <option value="random">Aleatória</option>
            </select>
          </div>

          <div class="space-y-1">
            <Label for="bot-clock">Tempo por jogador (tu)</Label>
            <select id="bot-clock" v-model.number="form.clockSeconds" class="h-9 w-full rounded-md border bg-background px-3 text-sm" :disabled="creating">
              <option :value="300">5 minutos</option>
              <option :value="600">10 minutos</option>
              <option :value="900">15 minutos</option>
              <option :value="1800">30 minutos</option>
            </select>
            <p class="text-xs text-muted-foreground">O relógio aplica-se apenas a ti. O bot responde sem usar tempo.</p>
          </div>

          <div class="flex items-start gap-2 rounded-md border p-3">
            <input id="bot-public" v-model="form.isPublic" type="checkbox" class="mt-1" :disabled="creating" />
            <div>
              <Label for="bot-public" class="cursor-pointer">Jogo privado</Label>
              <p class="text-xs text-muted-foreground">Se ativar, o jogo fica privado: não aparece na lista e não pode ser assistido.</p>
            </div>
          </div>

          <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>

          <Button type="submit" class="w-full" :disabled="creating || !socketStore.joined || Boolean(activeGameId)">
            {{ creating ? 'A criar...' : 'Começar jogo' }}
          </Button>
        </form>
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { onUnmounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import PageHeader from '@/components/common/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { useSocketStore } from '@/stores/socket'

const router = useRouter()
const socketStore = useSocketStore()
const socket = socketStore.socket

const creating = ref(false)
const error = ref('')
const activeGameId = ref(socketStore.activeGameId)
const awaitingGameId = ref(null)
const form = reactive({ level: 1, color: 'white', clockSeconds: 600, isPublic: true })

const reconnect = () => {
  if (!socket.connected) socket.connect()
  else socketStore.emitJoin()
}

const clearPending = () => {
  creating.value = false
  awaitingGameId.value = null
}

const handleGames = (payload = {}) => {
  activeGameId.value = payload.activeGameId ?? null
  socketStore.setActiveGame(activeGameId.value)
}

const handleGameError = (payload = {}) => {
  error.value = payload.message || 'Não foi poss?vel criar o jogo contra o bot.'
  clearPending()
}


const startGame = () => {
  if (creating.value || !socketStore.joined || activeGameId.value) return
  creating.value = true
  error.value = ''
  // We don't know the id yet; mark as awaiting and navigate on first matching game-change for a bot game we created.
  awaitingGameId.value = 'pending-bot'
  socketStore.createBotGame({ ...form })
}

watch(
  () => socketStore.joined,
  (joined) => {
    if (joined) socket.emit('get-games')
  },
  { immediate: true },
)

// When create-bot-game succeeds, server sends game-change; accept first bot game change while awaiting.
const handleGameChangeBot = (payload = {}) => {
  const game = payload.game
  if (!game?.id || game.type !== 'bot') return
  if (awaitingGameId.value === 'pending-bot') {
    awaitingGameId.value = game.id
    activeGameId.value = game.id
    socketStore.setActiveGame(game.id)
    clearPending()
    router.push({ name: 'live-game', params: { id: game.id } })
  }
}

socket.on('games', handleGames)
socket.on('game-error', handleGameError)
socket.on('game-change', handleGameChangeBot)

onUnmounted(() => {
  socket.off('games', handleGames)
  socket.off('game-error', handleGameError)
  socket.off('game-change', handleGameChangeBot)
})
</script>
