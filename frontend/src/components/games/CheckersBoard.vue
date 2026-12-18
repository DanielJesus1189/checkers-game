<template>
  <div
    class="grid aspect-square w-full max-w-xl grid-cols-8 grid-rows-8 overflow-hidden rounded-lg border-2 border-amber-900/60 shadow-md"
    role="grid"
    :aria-label="`Tabuleiro de damas, vistas das ${sideLabel}`"
  >
    <button
      v-for="(cell, index) in flatCells"
      :key="index"
      type="button"
      role="gridcell"
      class="checkers-board__square relative flex items-center justify-center"
      :class="cellClasses(cell)"
      :disabled="!cell.square || disabled"
      :aria-label="cellLabel(cell)"
      :aria-pressed="cell.square ? selected.includes(cell.square) : undefined"
      @click="handleClick(cell.square)"
    >
      <span
        v-if="pieceAt(cell.square)"
        class="flex h-[72%] w-[72%] items-center justify-center rounded-full border-2 shadow-sm transition-transform"
        :class="pieceClasses(pieceAt(cell.square))"
      >
        <span v-if="pieceAt(cell.square).king" class="text-lg leading-none">♛</span>
      </span>
      <span
        v-else-if="isNextSquare(cell.square)"
        class="pointer-events-none h-3 w-3 rounded-full bg-emerald-500/90 ring-2 ring-emerald-100"
      />
    </button>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'

import { boardRows } from '@/lib/board'
import { gameSideLabels } from '@/lib/labels'

const props = defineProps({
  board: { type: Array, default: () => [] },
  legalMoves: { type: Array, default: () => [] },
  youColor: { type: String, default: 'white' },
  turn: { type: String, default: 'white' },
  disabled: { type: Boolean, default: false },
  lastMove: { type: Object, default: null },
})

const emit = defineEmits(['move'])

const selected = ref([])

const flatCells = computed(() => boardRows(props.youColor).flat())
const sideLabel = computed(() => (gameSideLabels[props.youColor] ?? 'Brancas').toLowerCase())

const paths = computed(() => (Array.isArray(props.legalMoves) ? props.legalMoves : []))
const origins = computed(() => new Set(paths.value.map((path) => path[0])))

const matchingPaths = computed(() => {
  if (selected.value.length === 0) return []
  return paths.value.filter((path) =>
    selected.value.every((square, index) => path[index] === square),
  )
})

const nextSquares = computed(() => {
  const squares = new Set()
  for (const path of matchingPaths.value) {
    if (path.length > selected.value.length) squares.add(path[selected.value.length])
  }
  return squares
})

const lastSquares = computed(() => new Set(props.lastMove?.path ?? []))

watch(
  () => [props.board, props.turn, props.legalMoves],
  () => {
    selected.value = []
  },
)

const pieceAt = (square) => (square ? (props.board[square - 1] ?? null) : null)

const isOrigin = (square) => square !== null && origins.value.has(square)
const isSelected = (square) => square !== null && selected.value.includes(square)
const isNextSquare = (square) => square !== null && nextSquares.value.has(square)

const cellClasses = (cell) => {
  const classes = [(cell.row + cell.col) % 2 === 1 ? 'bg-amber-800' : 'bg-amber-100']
  if (!cell.square) return classes
  if (isSelected(cell.square)) classes.push('ring-inset ring-4 ring-amber-400')
  else if (lastSquares.value.has(cell.square)) classes.push('ring-inset ring-2 ring-amber-300/80')
  else if (isOrigin(cell.square) && !props.disabled) classes.push('ring-inset ring-2 ring-emerald-400/80')
  if (!props.disabled && (isOrigin(cell.square) || isNextSquare(cell.square))) {
    classes.push('cursor-pointer hover:brightness-110')
  } else if (!props.disabled) {
    classes.push('cursor-default')
  }
  if (!cell.square) classes.push('cursor-default')
  return classes
}

const pieceClasses = (piece) => {
  if (piece.color === 'white') {
    return 'border-stone-400 bg-stone-50 text-stone-800'
  }
  return 'border-stone-500 bg-stone-900 text-amber-200'
}

const cellLabel = (cell) => {
  if (!cell.square) return undefined
  const piece = pieceAt(cell.square)
  if (!piece) return `Casa ${cell.square}`
  const side = gameSideLabels[piece.color] ?? piece.color
  return `Casa ${cell.square}, ${piece.king ? 'dama' : 'peão'} ${side.toLowerCase()}`
}

const handleClick = (square) => {
  if (!square || props.disabled) return

  if (selected.value.length === 0) {
    if (isOrigin(square)) selected.value = [square]
    return
  }

  const candidate = [...selected.value, square]
  const complete = paths.value.find(
    (path) =>
      path.length === candidate.length &&
      candidate.every((step, index) => path[index] === step),
  )

  if (complete) {
    selected.value = []
    emit('move', [...complete])
    return
  }

  const continues = paths.value.some(
    (path) =>
      path.length > candidate.length &&
      candidate.every((step, index) => path[index] === step),
  )

  if (continues) {
    selected.value = candidate
    return
  }

  selected.value = isOrigin(square) ? [square] : []
}
</script>
