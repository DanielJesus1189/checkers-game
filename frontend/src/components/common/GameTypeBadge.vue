<template>
  <Badge variant="outline">{{ labels[type] ?? type ?? '' }}</Badge>
</template>

<script setup>
import { Badge } from '@/components/ui/badge'

defineProps({
  type: { type: String, default: '' },
})

const labels = {
  C: 'Casual',
  R: 'Competitivo',
  B: 'Bot',
  T: 'Torneio',
}
</script>
