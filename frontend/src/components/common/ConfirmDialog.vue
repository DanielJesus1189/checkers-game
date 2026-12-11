<template>
  <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="confirm-dialog-title"
      class="w-full max-w-md rounded-lg border bg-background p-6 shadow-lg"
    >
      <h2 id="confirm-dialog-title" class="text-xl font-semibold">{{ title }}</h2>
      <p class="mt-2 text-sm text-muted-foreground">{{ description }}</p>
      <div class="mt-6 flex justify-end gap-3">
        <Button type="button" variant="outline" :disabled="loading" @click="$emit('cancel')">
          Cancelar
        </Button>
        <Button type="button" :disabled="loading" @click="$emit('confirm')">
          {{ loading ? 'A confirmar...' : confirmLabel }}
        </Button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { Button } from '@/components/ui/button'

defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  description: { type: String, default: '' },
  confirmLabel: { type: String, default: 'Confirmar' },
  loading: { type: Boolean, default: false },
})

defineEmits(['cancel', 'confirm'])
</script>
