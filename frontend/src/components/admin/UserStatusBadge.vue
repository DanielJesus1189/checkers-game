<template>
  <span
    class="inline-flex rounded-full border px-2 py-0.5 text-xs font-medium"
    :class="statusClass"
    :aria-label="`Estado: ${label}`"
  >
    {{ label }}
  </span>
</template>

<script setup>
import { computed } from 'vue'

import { adminUserStatusLabels } from '@/lib/labels'

const props = defineProps({
  user: { type: Object, required: true },
})

const state = computed(() => {
  if (props.user.deleted_at) return 'deleted'
  return props.user.blocked ? 'blocked' : 'active'
})
const label = computed(() => adminUserStatusLabels[state.value])
const statusClass = computed(() => ({
  'border-emerald-300 bg-emerald-50 text-emerald-800': state.value === 'active',
  'border-amber-300 bg-amber-50 text-amber-900': state.value === 'blocked',
  'border-slate-300 bg-slate-100 text-slate-700': state.value === 'deleted',
}))
</script>
