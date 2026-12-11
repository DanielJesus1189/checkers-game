<template>
  <section class="mx-auto max-w-4xl space-y-8 px-4 py-10">
    <PageHeader title="Perfil do jogador" description="Classificação e estatísticas públicas." />

    <LoadingSkeleton v-if="loading" :rows="5" />
    <div v-else-if="errorStatus === 404" class="rounded-lg border p-6">
      <h2 class="text-xl font-semibold">Jogador não encontrado</h2>
      <p class="mt-2 text-sm text-muted-foreground">
        Este jogador pode estar bloqueado, ter sido removido ou já não estar visível publicamente.
      </p>
      <RouterLink :to="{ name: 'leaderboard' }" class="mt-4 inline-block underline">
        Voltar à classificação
      </RouterLink>
    </div>
    <div v-else-if="error" role="alert" class="rounded-lg border p-6">
      <p class="text-sm text-destructive">{{ error }}</p>
      <Button type="button" variant="outline" class="mt-3" @click="loadPlayer">Tentar novamente</Button>
    </div>
    <template v-else-if="player">
      <Card>
        <CardHeader>
          <div class="flex flex-wrap items-center justify-between gap-4">
            <PlayerLink :player="player" :rank="player.rank" />
            <RouterLink
              v-if="isOwnProfile"
              :to="{ name: 'profile' }"
              class="text-sm font-medium underline"
            >
              Editar o meu perfil
            </RouterLink>
          </div>
        </CardHeader>
        <CardContent class="space-y-6">
          <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
              <p class="text-sm text-muted-foreground">Posição na classificação</p>
              <p class="text-xl font-semibold">#{{ player.position }}</p>
            </div>
            <div>
              <p class="text-sm text-muted-foreground">Jogos realizados</p>
              <p class="text-xl font-semibold">{{ player.games_played }}</p>
            </div>
            <div>
              <p class="text-sm text-muted-foreground">Membro desde</p>
              <p>{{ memberSince }}</p>
            </div>
            <div>
              <p class="text-sm text-muted-foreground">Vitórias</p>
              <p class="text-xl font-semibold">{{ player.wins }}</p>
            </div>
            <div>
              <p class="text-sm text-muted-foreground">Empates</p>
              <p class="text-xl font-semibold">{{ player.draws }}</p>
            </div>
            <div>
              <p class="text-sm text-muted-foreground">Derrotas</p>
              <p class="text-xl font-semibold">{{ player.losses }}</p>
            </div>
          </div>
          <div>
            <div class="mb-2 flex items-center justify-between text-sm">
              <span>Taxa de vitórias</span><strong>{{ Number(player.win_rate).toFixed(1) }}%</strong>
            </div>
            <div
              class="h-3 overflow-hidden rounded-full bg-muted"
              role="progressbar"
              :aria-valuenow="winRate"
              aria-valuemin="0"
              aria-valuemax="100"
              :aria-label="`Taxa de vitórias: ${winRate}%`"
            >
              <div class="h-full rounded-full bg-emerald-600" :style="{ width: `${winRate}%` }" />
            </div>
          </div>
          <p v-if="memberSince === 'Não disponível'" class="text-xs text-muted-foreground">
            A data de adesão não está disponível no perfil público.
          </p>
        </CardContent>
      </Card>
    </template>
  </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PlayerLink from '@/components/common/PlayerLink.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader } from '@/components/ui/card'
import { formatDate } from '@/lib/formatters'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const apiStore = useAPIStore()
const authStore = useAuthStore()
const player = ref(null)
const loading = ref(false)
const error = ref('')
const errorStatus = ref(null)
let requestId = 0

const isOwnProfile = computed(
  () =>
    authStore.currentUserID !== undefined &&
    String(authStore.currentUserID) === String(route.params.id),
)
const winRate = computed(() =>
  Math.max(0, Math.min(100, Number(player.value?.win_rate) || 0)),
)
const memberSince = computed(() => {
  const value = isOwnProfile.value
    ? authStore.currentUser?.created_at
    : player.value?.created_at
  return value ? formatDate(value) : 'Não disponível'
})

const loadPlayer = async () => {
  const request = ++requestId
  loading.value = true
  error.value = ''
  errorStatus.value = null
  player.value = null
  try {
    const response = await apiStore.getPlayer(route.params.id)
    if (request === requestId) player.value = response.data.data ?? response.data
  } catch (requestError) {
    if (request === requestId) {
      errorStatus.value = requestError?.response?.status ?? null
      error.value = requestError?.response?.data?.message || 'Não foi possível carregar este jogador.'
    }
  } finally {
    if (request === requestId) loading.value = false
  }
}

watch(() => route.params.id, loadPlayer, { immediate: true })
</script>
