<template>
  <form class="rounded-lg border bg-card p-4" @submit.prevent="$emit('apply')">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <slot />
    </div>
    <div class="mt-4 flex flex-wrap justify-end gap-2">
      <Button type="submit" :disabled="loading">{{ loading ? 'A carregar...' : 'Aplicar filtros' }}</Button>
      <slot name="actions" />
    </div>
  </form>
</template>

<script setup>
import { Button } from '@/components/ui/button'

defineProps({
  loading: { type: Boolean, default: false },
})

defineEmits(['apply'])
</script>
