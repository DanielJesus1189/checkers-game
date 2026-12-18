<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
import { useSocketStore } from '@/stores/socket'

const socketStore = useSocketStore()
const now = ref(Date.now())
let timer = null

onMounted(() => { timer = setInterval(() => { now.value = Date.now() }, 1000) })
onUnmounted(() => { if (timer) clearInterval(timer) })

const matches = computed(() => socketStore.tournamentPendingMatches ?? [])
const outcome = computed(() => {
  const current = socketStore.tournamentOutcome
  return current && current.expiresAt > now.value ? current : null
})

const remaining = (m) => {
  if (!m?.deadlineAt) return null
  const deadline = new Date(m.deadlineAt).getTime()
  const serverNow = new Date(m.serverNow ?? m.deadlineAt).getTime()
  const duration = Math.max(0, deadline - serverNow)
  const elapsed = Math.max(0, now.value - (m.receivedAt ?? now.value))
  return Math.max(0, Math.ceil((duration - elapsed) / 1000))
}

const checkIn = (m) => socketStore.checkInTournament(m.tournamentId, m.matchId)
const checkedIn = (m) => (m.checkedIn ?? []).includes('you')
</script>

<template>
  <div v-if="matches.length || outcome" class="mb-4 space-y-2 border-b bg-amber-50 p-2">
    <p
      v-if="outcome"
      role="status"
      class="mx-auto max-w-6xl rounded-md border px-3 py-2 text-sm font-medium"
      :class="outcome.type === 'eliminated' || outcome.type === 'cancelled' ? 'border-slate-300 bg-white text-slate-700' : 'border-emerald-300 bg-emerald-50 text-emerald-900'"
    >
      {{ outcome.message }}
    </p>
    <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-2 text-sm">
      <div v-for="m in matches" :key="m.matchId" class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-white px-3 py-2">
        <div class="min-w-0">
          <p class="font-medium text-amber-900">
            Torneio: {{ m.tournamentName }} · {{ m.roundLabelKey === 'final' ? 'Final' : m.roundLabelKey === 'semifinal' ? 'Meias-finais' : m.roundLabelKey === 'quarterfinal' ? 'Quartos de final' : `Ronda ${m.round}` }}
            <span v-if="m.rematch" class="ml-2 rounded bg-amber-100 px-2 py-0.5 text-xs">Desempate (cores trocadas)</span>
          </p>
          <p class="text-slate-700">
            Adversário: <strong>{{ m.opponent?.nickname ?? '—' }}</strong>
            <span v-if="m.opponent?.rank != null" class="text-slate-500"> (rank {{ m.opponent.rank }})</span>
            <span v-if="remaining(m) != null" class="ml-2 text-slate-500">Prazo: {{ remaining(m) }}s</span>
          </p>
          <p class="text-xs text-slate-500">
            Estado: {{ checkedIn(m) ? 'Presença confirmada; à espera do adversário.' : 'A aguardar a confirmação da tua presença.' }}
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button
            v-if="!checkedIn(m)"
            type="button"
            :disabled="remaining(m) === 0"
            class="rounded-md bg-amber-600 px-3 py-1.5 text-white hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-50"
            @click="checkIn(m)"
          >
            {{ remaining(m) === 0 ? 'Prazo terminado' : 'Confirmar presença' }}
          </button>
          <Button as-child variant="outline" size="sm">
            <RouterLink :to="`/tournaments/${m.tournamentId}`">Ver torneio</RouterLink>
          </Button>
        </div>
      </div>
    </div>
  </div>
</template>
