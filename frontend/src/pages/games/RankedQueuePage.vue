<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-3xl font-bold">Competitivo</h1>
      <p class="mt-2 text-muted-foreground">
        Entra na fila para jogar uma partida competitiva. A entrada só é confirmada quando o servidor da API registar o jogo.
      </p>
    </div>

    <Card>
      <CardHeader>
        <CardTitle>Fila competitiva</CardTitle>
        <CardDescription>Emparelhamento por rank com janela progressiva.</CardDescription>
      </CardHeader>
      <CardContent class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="rounded-lg border p-3 text-sm">
            <div class="text-muted-foreground">Entrada</div>
            <div class="font-medium"><CurrencyAmount :amount="entryFee" /></div>
          </div>
          <div class="rounded-lg border p-3 text-sm">
            <div class="text-muted-foreground">Prémio potencial</div>
            <div class="font-medium"><CurrencyAmount :amount="entryFee * 2" /></div>
          </div>
          <div class="rounded-lg border p-3 text-sm">
            <div class="text-muted-foreground">O teu saldo</div>
            <div class="font-medium"><CurrencyAmount :amount="balance" /></div>
          </div>
          <div class="rounded-lg border p-3 text-sm">
            <div class="text-muted-foreground">O teu rank</div>
            <div class="font-medium">{{ rank ?? '—' }}</div>
          </div>
        </div>

        <p v-if="!canAfford" class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
          Não tens saldo suficiente para a entrada. Podes carregar a carteira antes de entrar na fila.
          <RouterLink :to="{ name: 'wallet' }" class="underline">Depositar na carteira</RouterLink>
        </p>

        <div class="rounded-lg border p-4">
          <div class="flex items-center justify-between gap-4">
            <div>
              <p class="font-medium">{{ statusLabel }}</p>
              <p class="text-sm text-muted-foreground">{{ statusHint }}</p>
            </div>
            <Badge :variant="socketStore.queueStatus === 'queued' ? 'default' : 'secondary'">
              {{ socketStore.queueStatus === 'queued' ? 'Em fila' : 'Fora da fila' }}
            </Badge>
          </div>

          <div v-if="socketStore.queueStatus === 'queued'" class="mt-4 grid gap-3 sm:grid-cols-3 text-sm">
            <div>
              <div class="text-muted-foreground">Tempo em fila</div>
              <div class="font-medium">{{ socketStore.queueWaitedSeconds }} s</div>
            </div>
            <div>
              <div class="text-muted-foreground">Janela actual</div>
              <div class="font-medium">±{{ socketStore.queueWindowSize }}</div>
            </div>
            <div>
              <div class="text-muted-foreground">Rank de referência</div>
              <div class="font-medium">{{ socketStore.queueRank ?? rank ?? '—' }}</div>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap gap-3">
          <Button v-if="socketStore.queueStatus !== 'queued'" :disabled="!canAfford || !socketStore.connected" @click="joinQueue">
            Entrar na fila
          </Button>
          <Button v-else variant="outline" @click="cancelQueue">Cancelar fila</Button>
          <RouterLink v-if="socketStore.activeGameId" :to="{ name: 'live-game', params: { id: socketStore.activeGameId } }">
            <Button variant="secondary">Ir para o jogo em curso</Button>
          </RouterLink>
        </div>

        <p v-if="!socketStore.connected" class="text-sm text-muted-foreground">
          A ligação ao servidor de jogo está indisponível. Aguarda a reconexão.
        </p>
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'
import { useSocketStore } from '@/stores/socket'

const authStore = useAuthStore()
const settingsStore = useSettingsStore()
const socketStore = useSocketStore()

const entryFee = computed(() => Number(settingsStore.rankedEntryFee ?? 0))
const balance = computed(() => Number(authStore.currentUser?.balance ?? 0))
const rank = computed(() => authStore.currentUser?.rank ?? null)
const canAfford = computed(() => balance.value >= entryFee.value)

const statusLabel = computed(() => {
  if (socketStore.queueStatus === 'queued') return 'À procura de adversário...'
  if (socketStore.queueStatus === 'matched') return 'Adversário encontrado!'
  return 'Pronto para entrar na fila.'
})

const statusHint = computed(() => {
  if (socketStore.queueStatus === 'queued') return 'A janela de rank aumenta com o tempo de espera.'
  if (socketStore.queueStatus === 'matched') return 'A preparar o jogo...'
  return 'Quando houver compatibilidade, o jogo começa automaticamente.'
})

const joinQueue = () => {
  socketStore.joinRankedQueue()
}

const cancelQueue = () => {
  socketStore.cancelRankedQueue()
}

onMounted(async () => {
  await settingsStore.load()
})
</script>
