<template>
  <div class="overflow-x-auto">
    <table class="w-full min-w-[20rem] text-left text-sm">
      <thead>
        <tr class="border-b">
          <th class="p-2">Jogador</th>
          <th class="p-2">{{ valueLabel }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.id" class="border-b">
          <td class="p-2">
            <RouterLink class="underline" :to="{ name: 'admin-user-detail', params: { id: row.id } }">
              {{ row.nickname || row.name }}
            </RouterLink>
          </td>
          <td class="p-2">{{ row[valueKey] ?? 0 }}</td>
        </tr>
        <tr v-if="!rows.length">
          <td colspan="2" class="p-3 text-muted-foreground">Sem dados.</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { RouterLink } from 'vue-router'

defineProps({
  rows: { type: Array, default: () => [] },
  valueKey: { type: String, required: true },
  valueLabel: { type: String, required: true },
})
</script>
