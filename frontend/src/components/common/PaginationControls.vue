<template>
  <nav v-if="lastPage > 1" class="flex items-center justify-between gap-3" aria-label="Paginação">
    <Button type="button" variant="outline" :disabled="currentPage <= 1" @click="$emit('change', currentPage - 1)">
      Anterior
    </Button>
    <span class="text-sm text-muted-foreground">Página {{ currentPage }} de {{ lastPage }}</span>
    <Button
      type="button"
      variant="outline"
      :disabled="currentPage >= lastPage"
      @click="$emit('change', currentPage + 1)"
    >
      Seguinte
    </Button>
  </nav>
</template>

<script setup>
import { Button } from '@/components/ui/button'

defineProps({
  currentPage: { type: Number, required: true },
  lastPage: { type: Number, required: true },
})

defineEmits(['change'])
</script>
