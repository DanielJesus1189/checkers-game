<template>
  <EmptyState
    v-if="rounds.length === 0"
    title="Quadro indisponível"
    description="O quadro será criado quando o torneio começar."
  />
  <div v-else class="overflow-x-auto overscroll-x-contain rounded-lg border">
    <div ref="bracketContent" class="relative flex min-w-max items-stretch gap-14 p-5">
      <svg
        class="pointer-events-none absolute inset-0 z-0 text-muted-foreground"
        :width="svgSize.width"
        :height="svgSize.height"
        :viewBox="`0 0 ${svgSize.width} ${svgSize.height}`"
        aria-hidden="true"
      >
        <path
          v-for="(path, index) in connectorPaths"
          :key="index"
          :d="path"
          fill="none"
          stroke="currentColor"
          stroke-width="1.5"
          opacity="0.55"
        />
      </svg>
      <section
        v-for="(round, roundIndex) in rounds"
        :key="round.round"
        class="relative z-10 flex min-w-56 flex-col gap-5"
      >
        <h3 class="text-sm font-semibold text-muted-foreground">
          {{ tournamentStageLabel(maxPlayers, round.round) }}
        </h3>
        <BracketMatch
          v-for="(match, matchIndex) in round.matches"
          :key="match.id ?? `${round.round}-${match.position ?? matchIndex}`"
          :match="match"
          :round-index="roundIndex"
          :match-index="matchIndex"
          :current-user-id="currentUserId"
        />
      </section>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import BracketMatch from '@/components/common/BracketMatch.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { tournamentStageLabel } from '@/lib/formatters'

const props = defineProps({
  bracket: { type: Array, default: () => [] },
  maxPlayers: { type: [Number, String], default: 8 },
  currentUserId: { type: [Number, String], default: null },
})

const bracketContent = ref(null)
const connectorPaths = ref([])
const svgSize = ref({ width: 0, height: 0 })
let resizeObserver

const rounds = computed(() =>
  [...(props.bracket ?? [])]
    .sort((left, right) => Number(left.round) - Number(right.round))
    .map((round) => ({
      ...round,
      matches: [...(round.matches ?? [])].sort(
        (left, right) => Number(left.position ?? left.match_number) - Number(right.position ?? right.match_number),
      ),
    })),
)

const updateConnectors = async () => {
  await nextTick()
  const content = bracketContent.value
  if (!content) return

  const bounds = content.getBoundingClientRect()
  svgSize.value = { width: content.scrollWidth, height: content.scrollHeight }
  const matchElements = [...content.querySelectorAll('[data-bracket-round]')]
  const groups = rounds.value.map((_, roundIndex) =>
    matchElements
      .filter((element) => Number(element.dataset.bracketRound) === roundIndex)
      .sort((left, right) => Number(left.dataset.matchIndex) - Number(right.dataset.matchIndex)),
  )
  const paths = []

  groups.slice(0, -1).forEach((matches, roundIndex) => {
    matches.forEach((match, matchIndex) => {
      const nextMatch = groups[roundIndex + 1]?.[Math.floor(matchIndex / 2)]
      if (!nextMatch) return
      const from = match.getBoundingClientRect()
      const to = nextMatch.getBoundingClientRect()
      const x1 = from.right - bounds.left
      const y1 = from.top + from.height / 2 - bounds.top
      const x2 = to.left - bounds.left
      const y2 = to.top + to.height / 2 - bounds.top
      const middleX = (x1 + x2) / 2
      paths.push(`M ${x1} ${y1} H ${middleX} V ${y2} H ${x2}`)
    })
  })

  connectorPaths.value = paths
}

watch(() => props.bracket, updateConnectors, { deep: true, flush: 'post' })
onMounted(() => {
  updateConnectors()
  if (typeof ResizeObserver !== 'undefined' && bracketContent.value) {
    resizeObserver = new ResizeObserver(updateConnectors)
    resizeObserver.observe(bracketContent.value)
  }
  window.addEventListener('resize', updateConnectors)
})
onBeforeUnmount(() => {
  resizeObserver?.disconnect()
  window.removeEventListener('resize', updateConnectors)
})
</script>
