<template>
  <section class="space-y-6">
    <PageHeader :title="store.detail?.name ?? 'Torneio'" description="Informação, participantes e quadro do torneio.">
      <template #actions>
        <Button type="button" variant="outline" :disabled="store.detailLoading" @click="load">
          Atualizar
        </Button>
      </template>
    </PageHeader>

    <p v-if="store.detailError" role="alert" class="text-sm text-destructive">
      {{ store.detailError }}
      <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>

    <LoadingSkeleton v-if="store.detailLoading && !store.detail" :rows="4" />
    <EmptyState
      v-else-if="!store.detail"
      title="Torneio não encontrado"
      description="Não foi possível carregar este torneio."
    />

    <template v-else>
      <Card class="tournament-overview">
        <CardContent class="tournament-overview__content">
          <div class="tournament-overview__heading">
            <div class="tournament-overview__status">
              <TournamentStatusBadge :status="displayStatus" />
              <p class="text-sm text-muted-foreground">
                Início · {{ formatDateTime(store.detail.starts_at) }}
              </p>
            </div>
            <div
              v-if="displayStatus === 'finished' && championId"
              class="rounded-md bg-emerald-50 p-3 text-sm text-emerald-900"
            >
              <span class="font-semibold">Campeão: </span>
              <PlayerLink :player="winner" compact />
            </div>
            <p v-else-if="displayStatus === 'cancelled'" class="rounded-md bg-muted p-3 text-sm">
              Torneio cancelado. Os reembolsos são processados pela API.
            </p>
          </div>

          <dl class="tournament-stat-grid">
            <div class="tournament-stat">
              <dt class="text-muted-foreground">Participantes</dt>
              <dd class="tournament-stat__value">
                {{ store.detail.players_count }}
                <span class="tournament-stat__unit">/ {{ store.detail.max_players }}</span>
              </dd>
            </div>
            <div class="tournament-stat">
              <dt class="text-muted-foreground">Inscrição</dt>
              <dd class="tournament-stat__value">
                <CurrencyAmount :amount="store.detail.entry_fee" />
              </dd>
            </div>
            <div class="tournament-stat">
              <dt class="text-muted-foreground">Bolsa de prémios</dt>
              <dd class="tournament-stat__value">
                <CurrencyAmount :amount="store.detail.pool" />
              </dd>
            </div>
            <div v-if="authStore.isLoggedIn" class="tournament-stat">
              <dt class="text-muted-foreground">Saldo disponível</dt>
              <dd class="tournament-stat__value">
                <CurrencyAmount v-if="!walletStore.loading && !walletStore.error" :amount="walletStore.balance" />
                <span v-else-if="walletStore.loading">A carregar…</span>
                <span v-else class="text-destructive">{{ walletStore.error }}</span>
              </dd>
            </div>
          </dl>

          <div v-if="authStore.isLoggedIn" class="tournament-overview__actions">
            <Button
              v-if="isRegistered"
              type="button"
              variant="outline"
              :disabled="store.detail.status !== 'open'"
              @click="confirmAction = 'leave'"
            >
              Cancelar inscrição
            </Button>
            <Button
              v-else
              type="button"
              :disabled="!canJoin"
              @click="confirmAction = 'join'"
            >
              Inscrever-me
            </Button>
            <p v-if="joinUnavailableReason" class="text-sm text-muted-foreground">
              {{ joinUnavailableReason }}
            </p>
            <RouterLink
              v-if="isInsufficientBalance"
              :to="{ name: 'wallet' }"
              class="inline-block text-sm font-medium underline"
            >
              Depositar na carteira
            </RouterLink>
            <Button
              v-if="store.detail.status === 'open' && walletStore.error"
              type="button"
              variant="link"
              class="h-auto p-0"
              @click="walletStore.loadBalance().catch(() => {})"
            >
              Tentar carregar o saldo novamente
            </Button>
          </div>
          <div v-else-if="store.detail.status === 'open'" class="tournament-login-callout">
            <p>Inicia sessão para te inscreveres neste torneio.</p>
            <Button as-child>
              <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }">
                Iniciar sessão
              </RouterLink>
            </Button>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Participantes</CardTitle>
        </CardHeader>
        <CardContent>
          <EmptyState
            v-if="!store.detail.players?.length"
            title="Ainda sem participantes"
            description="Os jogadores inscritos aparecerão aqui."
          />
          <ol v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li
              v-for="(player, index) in store.detail.players"
              :key="player.user_id"
              class="flex items-center justify-between gap-3 rounded-md border p-3"
              :class="String(player.user_id) === String(authStore.currentUserID) ? 'border-primary bg-primary/5' : ''"
            >
              <PlayerLink :player="{ id: player.user_id, nickname: player.nickname }" :rank="player.rank" compact />
              <span class="text-right text-xs text-muted-foreground">
                <span v-if="String(player.user_id) === String(authStore.currentUserID)" class="block font-medium text-foreground">Tu</span>
                Cabeça de série {{ player.seed ?? index + 1 }}
              </span>
            </li>
          </ol>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Esquema de prémios</CardTitle>
        </CardHeader>
        <CardContent>
          <PrizeSchemeTable
            :prize-scheme="store.detail.prize_scheme"
            :pool="store.detail.pool"
          />
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Quadro do torneio</CardTitle>
        </CardHeader>
        <CardContent>
          <div v-if="myPendingMatches.length" class="mb-4 space-y-2">
            <div v-for="match in myPendingMatches" :key="match.matchId" class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm">
              <span>
                Partida pronta contra <strong>{{ match.opponent?.nickname ?? 'adversário' }}</strong>.
                <span v-if="match.rematch"> É uma desforra com as cores trocadas.</span>
                <span v-if="(match.checkedIn ?? []).includes('you')"> Presença confirmada.</span>
              </span>
              <Button
                v-if="!(match.checkedIn ?? []).includes('you')"
                type="button"
                size="sm"
                @click="socketStore.checkInTournament(match.tournamentId, match.matchId)"
              >
                Confirmar presença
              </Button>
            </div>
          </div>
          <BracketView
            :bracket="displayBracket"
            :max-players="store.detail.max_players"
            :current-user-id="authStore.currentUserID"
          />
        </CardContent>
      </Card>
    </template>

    <ConfirmDialog
      :open="Boolean(confirmAction)"
      :title="confirmAction === 'join' ? 'Confirmar inscrição' : 'Cancelar inscrição'"
      :description="confirmationDescription"
      :confirm-label="confirmAction === 'join' ? 'Inscrever-me' : 'Cancelar inscrição'"
      :loading="actionLoading"
      @cancel="confirmAction = ''"
      @confirm="submitAction"
    />
  </section>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { toast } from 'vue-sonner'

import BracketView from '@/components/common/BracketView.vue'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PlayerLink from '@/components/common/PlayerLink.vue'
import PrizeSchemeTable from '@/components/common/PrizeSchemeTable.vue'
import TournamentStatusBadge from '@/components/common/TournamentStatusBadge.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useCurrencyFormat } from '@/composables/useCurrencyFormat'
import { formatDateTime } from '@/lib/formatters'
import { getErrorMessage } from '@/lib/api-errors'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'
import { useTournamentsStore } from '@/stores/tournaments'
import { useWalletStore } from '@/stores/wallet'
import { useSocketStore } from '@/stores/socket'

const route = useRoute()
const authStore = useAuthStore()
const store = useTournamentsStore()
const walletStore = useWalletStore()
const settingsStore = useSettingsStore()
const socketStore = useSocketStore()
const { formatCoins } = useCurrencyFormat()
const confirmAction = ref('')
const actionLoading = ref(false)
const liveTournament = ref(null)

const displayStatus = computed(() => liveTournament.value?.status ?? store.detail?.status)
const displayBracket = computed(() => liveTournament.value?.bracket ?? store.detail?.bracket ?? [])
const championId = computed(() => liveTournament.value?.champion?.id ?? store.detail?.winner_id)
const myPendingMatches = computed(() => socketStore.tournamentPendingMatches.filter(
  (match) => Number(match.tournamentId) === Number(route.params.id),
))

const isRegistered = computed(() =>
  store.detail?.players?.some((player) => String(player.user_id) === String(authStore.currentUserID)),
)
const isFull = computed(() => Number(store.detail?.players_count) >= Number(store.detail?.max_players))
const isInsufficientBalance = computed(
  () =>
    store.detail?.status === 'open' &&
    !isRegistered.value &&
    !walletStore.loading &&
    !walletStore.error &&
    Number(walletStore.balance) < Number(store.detail?.entry_fee),
)
const canJoin = computed(
  () =>
    store.detail?.status === 'open' &&
    !isRegistered.value &&
    !isFull.value &&
    !walletStore.loading &&
    !walletStore.error &&
    Number(walletStore.balance) >= Number(store.detail?.entry_fee),
)
const joinUnavailableReason = computed(() => {
  if (!store.detail) return ''
  if (store.detail.status !== 'open') {
    return isRegistered.value
      ? 'Não é possível cancelar a inscrição depois do início do torneio.'
      : 'As inscrições não estão abertas neste momento.'
  }
  if (isRegistered.value) return ''
  if (isFull.value) return 'O torneio está completo.'
  if (walletStore.loading) return 'A verificar o saldo da carteira…'
  if (walletStore.error) return 'Não foi possível verificar o saldo. Atualiza a carteira e tenta novamente.'
  if (isInsufficientBalance.value) {
    return `Saldo insuficiente. A inscrição custa ${formatCoins(store.detail?.entry_fee, settingsStore.currencySymbol)}.`
  }
  return ''
})
const winner = computed(() => {
  const player = store.detail?.players?.find(
    (entry) => String(entry.user_id) === String(championId.value),
  )
  return player ? { id: player.user_id, nickname: player.nickname } : null
})
const confirmationDescription = computed(() => {
  if (confirmAction.value === 'join') {
    return `A inscrição custa ${formatCoins(store.detail?.entry_fee, settingsStore.currencySymbol)}. O valor será descontado da tua carteira.`
  }
  return `A inscrição será cancelada e receberás ${formatCoins(store.detail?.entry_fee, settingsStore.currencySymbol)} de reembolso.`
})

const load = async () => {
  const requests = [store.loadDetail(route.params.id)]
  if (authStore.isLoggedIn) requests.push(walletStore.loadBalance())
  await Promise.allSettled(requests)
}

const submitAction = async () => {
  if (actionLoading.value || !confirmAction.value) return
  actionLoading.value = true
  try {
    if (confirmAction.value === 'join') {
      await store.join(route.params.id)
      toast.success('Inscrição realizada com sucesso.')
    } else {
      await store.leave(route.params.id)
      toast.success('Inscrição cancelada.')
    }
    confirmAction.value = ''
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível atualizar a inscrição.'))
  } finally {
    actionLoading.value = false
  }
}

onMounted(async () => {
  await load()
  socketStore.subscribeTournament(route.params.id)
})

onUnmounted(() => {
  socketStore.unsubscribeTournament(route.params.id)
})

watch(() => route.params.id, async (id, previousId) => {
  if (!id || id === previousId) return
  socketStore.unsubscribeTournament(previousId)
  liveTournament.value = null
  await load()
  socketStore.subscribeTournament(id)
})

watch(() => socketStore.tournamentBracket, (b) => {
  if (b && String(b.tournamentId) === String(route.params.id)) {
    liveTournament.value = b
    // Keep ranks/seeds/player metadata from the public detail resource while
    // the bracket event updates immediately without a full page reload.
    store.refreshDetail(route.params.id).catch(() => {})
  }
})
</script>
