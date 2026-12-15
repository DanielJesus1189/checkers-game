<template>
  <section class="space-y-6">
    <PageHeader
      title="Ao vivo"
      description="Acompanha jogos públicos em tempo real. Podes assistir como convidado ou como utilizador registado."
    >
      <template #actions>
        <Button type="button" variant="outline" :disabled="!socketStore.joined" @click="socketStore.requestLiveGames()">
          Atualizar
        </Button>
      </template>
    </PageHeader>

    <p v-if="!socketStore.connected" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      Sem ligação ao servidor de jogo.
      <Button type="button" variant="link" class="h-auto p-0" @click="reconnect">Tentar novamente</Button>
    </p>

    <div class="flex flex-wrap items-center gap-2">
      <Label for="live-filter" class="text-sm">Filtrar</Label>
      <select id="live-filter" v-model="filter" class="h-9 rounded-md border bg-background px-3 text-sm">
        <option value="all">Todos</option>
        <option value="casual">Casual</option>
        <option value="ranked">Competitivo</option>
        <option value="tournament">Torneios</option>
      </select>
      <span class="text-sm text-muted-foreground">{{ filteredGames.length }} jogo(s)</span>
    </div>

    <LoadingSkeleton v-if="loading" :rows="4" />

    <EmptyState
      v-else-if="filteredGames.length === 0"
      :title="spectatorLabels.none"
      :description="spectatorLabels.noneDescription"
    />

    <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <Card v-for="game in filteredGames" :key="game.id">
        <CardHeader class="pb-3">
          <div class="flex flex-wrap items-center gap-2">
            <Badge :variant="game.type === 'ranked' ? 'secondary' : 'outline'">
              {{ game.type === 'ranked' ? 'Competitivo' : game.type === 'tournament' ? 'Torneio' : 'Casual' }}
            </Badge>
            <Badge v-if="game.tournament?.roundLabel" variant="outline">{{ game.tournament.roundLabel }}</Badge>
            <Badge variant="outline">{{ spectatorLabels.count(game.spectators ?? 0) }}</Badge>
          </div>
          <CardTitle class="text-base">
            {{ playerName(game.players?.white) }} vs {{ playerName(game.players?.black) }}
          </CardTitle>
          <CardDescription v-if="game.tournament?.name">{{ game.tournament.name }}</CardDescription>
          <CardDescription>
            Jogada {{ game.moveNumber ?? 0 }} · {{ elapsedLabel(game.startedAt) }} · {{ clockLabel(game.clockSeconds) }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-3">
          <div class="grid grid-cols-2 gap-2 text-sm">
            <div>
              <p class="text-muted-foreground">Brancas</p>
              <p class="font-medium">{{ playerName(game.players?.white) }}</p>
              <p class="text-xs text-muted-foreground">Rank {{ game.players?.white?.rank ?? '—' }}</p>
            </div>
            <div>
              <p class="text-muted-foreground">Negras</p>
              <p class="font-medium">{{ playerName(game.players?.black) }}</p>
              <p class="text-xs text-muted-foreground">Rank {{ game.players?.black?.rank ?? '—' }}</p>
            </div>
          </div>

          <p v-if="game.type === 'ranked'" class="text-sm text-muted-foreground">
            Entrada: <CurrencyAmount :amount="game.entryFee ?? 0" /> · Prémio: <CurrencyAmount :amount="game.prize ?? 0" />
          </p>

          <Button type="button" class="w-full" @click="openWatch(game.id)">
            {{ spectatorLabels.watch }}
          </Button>
        </CardContent>
      </Card>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { spectatorLabels } from '@/lib/labels'
import { useSocketStore } from '@/stores/socket'

const router = useRouter()
const socketStore = useSocketStore()
const filter = ref('all')
const loading = ref(true)
const now = ref(Date.now())
let tick = null

const filteredGames = computed(() => {
  const games = socketStore.liveGames || []
  if (filter.value === 'all') return games
  return games.filter((g) => g.type === filter.value)
})

const playerName = (p) => p?.nickname ?? 'Convidado'
const clockLabel = (seconds) => `${Math.round(Number(seconds || 0) / 60)} min`
const elapsedLabel = (iso) => {
  if (!iso) return 'agora'
  const ms = Math.max(0, now.value - new Date(iso).getTime())
  const mins = Math.floor(ms / 60000)
  if (mins < 1) return 'há menos de 1 min'
  if (mins === 1) return 'há 1 min'
  return `há ${mins} min`
}

const openWatch = (gameId) => router.push({ name: 'watch-game', params: { id: gameId } })
const reconnect = () => socketStore.socket.connect()

const requestIfReady = () => {
  if (socketStore.joined) {
    socketStore.requestLiveGames()
    loading.value = false
  }
}

watch(() => socketStore.joined, (v) => { if (v) requestIfReady() })
watch(() => socketStore.liveGames, () => { loading.value = false })

onMounted(() => {
  tick = setInterval(() => { now.value = Date.now() }, 30000)
  requestIfReady()
  if (!socketStore.joined) loading.value = true
})

onUnmounted(() => {
  clearInterval(tick)
  socketStore.stopLiveGames()
})
</script>
