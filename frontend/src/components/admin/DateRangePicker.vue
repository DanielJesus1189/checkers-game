<template>
  <form class="flex flex-wrap items-end gap-3" @submit.prevent="emit('apply')">
    <label class="grid gap-1 text-sm">
      <span>Período</span>
      <select v-model="preset" class="h-9 rounded-md border bg-background px-3" @change="selectPreset">
        <option value="7">Últimos 7 dias</option>
        <option value="30">Últimos 30 dias</option>
        <option value="90">Últimos 90 dias</option>
        <option value="custom">Personalizado</option>
      </select>
    </label>
    <label class="grid gap-1 text-sm">
      <span>De</span>
      <input v-model="from" type="date" class="h-9 rounded-md border bg-background px-3" @input="preset = 'custom'">
    </label>
    <label class="grid gap-1 text-sm">
      <span>Até</span>
      <input v-model="to" type="date" class="h-9 rounded-md border bg-background px-3" @input="preset = 'custom'">
    </label>
    <Button type="submit" :disabled="!validRange">Aplicar</Button>
  </form>
</template>

<script setup>
import { computed, ref, watch } from 'vue'

import { Button } from '@/components/ui/button'

const props = defineProps({
  modelValue: {
    type: Object,
    default: () => ({ from: '', to: '', preset: '30' }),
  },
})
const emit = defineEmits(['update:modelValue', 'apply'])
const from = ref(props.modelValue.from)
const to = ref(props.modelValue.to)
const preset = ref(props.modelValue.preset || '30')
const validRange = computed(() => from.value && to.value && from.value <= to.value)

watch(
  () => props.modelValue,
  (value) => {
    from.value = value.from
    to.value = value.to
    preset.value = value.preset || '30'
  },
  { deep: true },
)

const asDate = (date) => {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}
const selectPreset = () => {
  if (preset.value === 'custom') return
  const end = new Date()
  const start = new Date(end)
  start.setDate(start.getDate() - Number(preset.value) + 1)
  from.value = asDate(start)
  to.value = asDate(end)
}

watch([from, to, preset], () => {
  emit('update:modelValue', { from: from.value, to: to.value, preset: preset.value })
})
</script>
