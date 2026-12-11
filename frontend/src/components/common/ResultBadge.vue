<template>
  <Badge :class="resultClass" variant="outline">{{ label }}</Badge>
</template>

<script setup>
import { computed } from 'vue'

import { Badge } from '@/components/ui/badge'

const props = defineProps({
  result: { type: String, default: '' },
})

const labels = {
  won: 'Vitória',
  lost: 'Derrota',
  draw: 'Empate',
  interrupted: 'Interrompido',
  I: 'Interrompido',
}

const label = computed(() => labels[props.result] ?? props.result ?? '')
const resultClass = computed(() => {
  if (props.result === 'won') return 'border-emerald-300 bg-emerald-50 text-emerald-800'
  if (props.result === 'lost') return 'border-red-300 bg-red-50 text-red-800'
  if (props.result === 'draw') return 'border-slate-300 bg-slate-50 text-slate-700'
  if (props.result === 'interrupted' || props.result === 'I') {
    return 'border-amber-300 bg-amber-50 text-amber-800'
  }
  return ''
})
</script>
