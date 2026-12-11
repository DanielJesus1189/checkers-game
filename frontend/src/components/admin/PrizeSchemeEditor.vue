<template>
  <div class="space-y-4">
    <div v-for="stage in stages" :key="stage.key" class="grid gap-3 rounded-md border p-3 sm:grid-cols-[minmax(0,1fr)_8rem_12rem] sm:items-end">
      <div>
        <p class="font-medium">{{ tournamentSchemeLabel(stage.key) }}</p>
        <p class="text-xs text-muted-foreground">{{ stage.winners }} prémio(s) previstos</p>
      </div>
      <label class="grid gap-1 text-sm">
        <span>Percentagem</span>
        <input
          :value="modelValue[stage.key] ?? 0"
          type="number"
          min="0"
          max="100"
          step="0.01"
          class="h-9 rounded-md border bg-background px-3"
          @input="updateValue(stage.key, $event.target.value)"
        >
      </label>
      <p class="text-sm text-muted-foreground">
        Montante da etapa: <CurrencyAmount :amount="(Number(pool) * Number(modelValue[stage.key] || 0)) / 100" />
      </p>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm" :class="valid ? 'text-emerald-700' : 'text-destructive'">
        Total: {{ total.toLocaleString('pt-PT', { maximumFractionDigits: 2 }) }}% (deve ser exatamente 100%)
      </p>
      <Button type="button" variant="outline" @click="emit('reset')">Repor predefinição</Button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

import { Button } from '@/components/ui/button'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import { tournamentSchemeLabel } from '@/lib/formatters'

const props = defineProps({
  maxPlayers: { type: Number, required: true },
  modelValue: { type: Object, required: true },
  pool: { type: [Number, String], default: 0 },
})
const emit = defineEmits(['update:modelValue', 'reset'])
const stagesBySize = {
  4: [{ key: 'semifinal', winners: 2 }, { key: 'champion', winners: 1 }],
  8: [{ key: 'quarterfinal', winners: 4 }, { key: 'semifinal', winners: 2 }, { key: 'champion', winners: 1 }],
  16: [{ key: 'round1', winners: 8 }, { key: 'quarterfinal', winners: 4 }, { key: 'semifinal', winners: 2 }, { key: 'champion', winners: 1 }],
}
const stages = computed(() => stagesBySize[props.maxPlayers] ?? [])
const total = computed(() => stages.value.reduce((sum, stage) => sum + (Number(props.modelValue[stage.key]) || 0), 0))
const valid = computed(() => Math.abs(total.value - 100) < 0.001)
const updateValue = (key, value) => {
  emit('update:modelValue', { ...props.modelValue, [key]: value === '' ? '' : Number(value) })
}
</script>
