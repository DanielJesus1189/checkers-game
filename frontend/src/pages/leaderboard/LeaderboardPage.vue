<template>
  <section class="space-y-6">
    <PageHeader title="Classificação" description="Jogadores ordenados pela classificação competitiva." />

    <Card v-if="authStore.isLoggedIn">
      <CardContent class="flex flex-wrap items-center justify-between gap-4 pt-6">
        <div>
          <h2 class="font-semibold">A tua posição</h2>
          <p v-if="store.ownPositionLoading" class="text-sm text-muted-foreground">A carregar…</p>
          <p v-else-if="store.ownPositionError" class="text-sm text-destructive">{{ store.ownPositionError }}</p>
          <p v-else-if="store.ownPosition" class="text-sm text-muted-foreground">
            Posição {{ store.ownPosition.position }} · Classificação {{ store.ownPosition.rank }}
          </p>
          <p v-else class="text-sm text-muted-foreground">A tua posição ainda não está disponível.</p>
        </div>
        <RouterLink
          v-if="store.ownPosition"
          :to="{ name: 'player-profile', params: { id: store.ownPosition.id } }"
          class="text-sm font-medium underline"
        >
          Ver perfil
        </RouterLink>
        <Button
          v-if="store.ownPosition && ownPositionPage !== store.page"
          type="button"
          variant="link"
          class="h-auto p-0"
          @click="loadPage(ownPositionPage)"
        >
          Ver posição na página {{ ownPositionPage }}
        </Button>
      </CardContent>
    </Card>

    <section
      v-if="store.page === 1 && podium.length"
      class="leaderboard-podium"
      aria-label="Pódio da classificação"
    >
      <ol class="leaderboard-podium__list">
        <li
          v-for="(entry, index) in podium"
          :key="entry.id"
          class="leaderboard-podium__entry"
          :class="{ 'is-first': Number(entry.position ?? index + 1) === 1 }"
        >
          <span class="leaderboard-podium__place">{{ entry.position ?? index + 1 }}</span>
          <div class="min-w-0">
            <PlayerLink :player="entry" :rank="entry.rank" compact />
            <p class="leaderboard-podium__record">
              {{ entry.wins ?? 0 }} vitórias <span aria-hidden="true">·</span>
              {{ entry.games ?? 0 }} jogos
            </p>
          </div>
        </li>
      </ol>
    </section>

    <Card>
      <CardContent class="space-y-4 pt-6">
        <p v-if="store.error" role="alert" class="text-sm text-destructive">
          {{ store.error }}
          <Button type="button" variant="link" class="h-auto p-0" @click="loadPage">Tentar novamente</Button>
        </p>
        <LoadingSkeleton v-if="store.loading" :rows="5" />
        <EmptyState
          v-else-if="store.entries.length === 0"
          title="Sem jogadores"
          description="Ainda não há jogadores na classificação."
        />
        <div v-else>
          <ol class="space-y-3 md:hidden">
            <li
              v-for="(entry, index) in store.entries"
              :key="entry.id ?? index"
              class="space-y-3 rounded-md border p-4"
              :class="String(entry.id) === String(authStore.currentUserID) ? 'border-primary bg-primary/5' : ''"
            >
              <div class="flex items-center justify-between gap-3">
                <PlayerLink :player="entry" :rank="entry.rank" compact />
                <span class="rounded-full bg-muted px-2 py-1 text-xs font-semibold">
                  #{{ entry.position ?? index + 1 }}
                </span>
              </div>
              <p class="text-sm text-muted-foreground">{{ entry.games ?? 0 }} jogos · {{ entry.wins ?? 0 }} vitórias</p>
            </li>
          </ol>
          <div class="hidden overflow-x-auto rounded-md border md:block">
            <table class="w-full min-w-[34rem] text-left text-sm">
              <thead class="border-b bg-muted/50 text-muted-foreground">
                <tr>
                  <th scope="col" class="p-3">Posição</th>
                  <th scope="col" class="p-3">Jogador</th>
                  <th scope="col" class="p-3">Classificação</th>
                  <th scope="col" class="p-3">Jogos</th>
                  <th scope="col" class="p-3">Vitórias</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(entry, index) in store.entries"
                  :key="entry.id ?? index"
                  class="border-b last:border-0"
                  :class="String(entry.id) === String(authStore.currentUserID) ? 'bg-primary/5 font-medium' : ''"
                >
                  <td class="p-3">{{ entry.position ?? index + 1 }}</td>
                  <td class="p-3"><PlayerLink :player="entry" compact /></td>
                  <td class="p-3">{{ entry.rank ?? '—' }}</td>
                  <td class="p-3">{{ entry.games ?? 0 }}</td>
                  <td class="p-3">{{ entry.wins ?? 0 }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <PaginationControls
          :current-page="store.meta.current_page ?? store.page"
          :last-page="store.meta.last_page ?? 1"
          @change="changePage"
        />
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'

import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import PlayerLink from '@/components/common/PlayerLink.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useLeaderboardStore } from '@/stores/leaderboard'

const authStore = useAuthStore()
const store = useLeaderboardStore()
const podium = computed(() => store.entries.slice(0, 3))
const ownPositionPage = computed(() => Math.max(1, Math.ceil((Number(store.ownPosition?.position) || 1) / 15)))

const loadPage = (page = store.page) => store.loadPage(page).catch(() => {})
const changePage = (page) => loadPage(page)

onMounted(() => {
  loadPage(1)
  if (authStore.isLoggedIn) store.loadOwnPosition(authStore.currentUserID).catch(() => {})
})
</script>
