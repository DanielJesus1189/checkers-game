<template>
  <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <form
      role="dialog"
      aria-modal="true"
      aria-labelledby="reason-dialog-title"
      class="w-full max-w-md space-y-4 rounded-lg border bg-background p-6 shadow-lg"
      @submit.prevent="emit('confirm', reason.trim())"
    >
      <div>
        <h2 id="reason-dialog-title" class="text-xl font-semibold">{{ title }}</h2>
        <p class="mt-2 text-sm text-muted-foreground">{{ description }}</p>
      </div>
      <label class="grid gap-1 text-sm">
        <span>Motivo <span aria-hidden="true">*</span></span>
        <textarea v-model="reason" required maxlength="1000" rows="4" class="rounded-md border bg-background p-3" />
      </label>
      <div class="flex justify-end gap-3">
        <Button type="button" variant="outline" :disabled="loading" @click="emit('cancel')">Cancelar</Button>
        <Button type="submit" :disabled="loading || !reason.trim()">{{ loading ? 'A guardar…' : confirmLabel }}</Button>
      </div>
    </form>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'

import { Button } from '@/components/ui/button'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  description: { type: String, default: '' },
  confirmLabel: { type: String, default: 'Confirmar' },
  loading: { type: Boolean, default: false },
})
const emit = defineEmits(['cancel', 'confirm'])
const reason = ref('')
watch(() => props.open, (open) => {
  if (open) reason.value = ''
})
</script>
