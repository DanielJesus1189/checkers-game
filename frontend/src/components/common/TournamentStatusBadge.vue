<template>
  <Badge :class="statusClass" variant="outline">{{ labels[status] ?? status ?? '' }}</Badge>
</template>

<script setup>
import { computed } from 'vue'

import { Badge } from '@/components/ui/badge'

const props = defineProps({
  status: { type: String, default: '' },
})

const labels = {
  open: 'Aberto',
  in_progress: 'Em curso',
  finished: 'Terminado',
  cancelled: 'Cancelado',
  pending: 'Pendente',
  ready: 'Pronto',
}

const statusClass = computed(() => {
  if (props.status === 'open' || props.status === 'ready') {
    return 'border-emerald-300 bg-emerald-50 text-emerald-800'
  }
  if (props.status === 'in_progress') return 'border-blue-300 bg-blue-50 text-blue-800'
  if (props.status === 'finished') return 'border-slate-300 bg-slate-50 text-slate-700'
  if (props.status === 'cancelled') return 'border-red-300 bg-red-50 text-red-800'
  return ''
})
</script>
