<template>
  <section class="space-y-6">
    <PageHeader title="Registo de auditoria" description="Histórico de ações administrativas; os registos são apenas de leitura." />
    <FilterBar :loading="store.logsLoading" @apply="applyFilters">
      <label class="grid gap-1 text-sm">ID do administrador<Input v-model="filters.admin_id" type="number" min="1" /></label>
      <label class="grid gap-1 text-sm">Ação
        <select v-model="filters.action" class="h-9 rounded-md border bg-background px-3"><option value="">Todas</option><option v-for="(label, key) in adminActionLabels" :key="key" :value="key">{{ label }}</option></select>
      </label>
      <label class="grid gap-1 text-sm">Tipo de alvo
        <select v-model="filters.target_type" class="h-9 rounded-md border bg-background px-3"><option value="">Todos</option><option v-for="(label, key) in adminTargetTypeLabels" :key="key" :value="key">{{ label }}</option></select>
      </label>
      <label class="grid gap-1 text-sm">Data inicial<Input v-model="filters.date_from" type="date" /></label>
      <label class="grid gap-1 text-sm">Data final<Input v-model="filters.date_to" type="date" /></label>
      <template #actions><Button type="button" variant="outline" @click="clearFilters">Limpar</Button></template>
    </FilterBar>

    <p v-if="store.logsError" role="alert" class="text-sm text-destructive">
      {{ store.logsError }} <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.logsLoading" :rows="5" />
    <EmptyState v-else-if="!store.logs.length" title="Sem registos" description="Não existem ações administrativas para estes filtros." />
    <template v-else>
      <div class="space-y-3">
        <article v-for="entry in store.logs" :key="entry.id" class="space-y-2 rounded-lg border p-4">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <h2 class="font-semibold">{{ adminActionLabels[entry.action] ?? entry.action }}</h2>
            <time class="text-sm text-muted-foreground">{{ formatDateTime(entry.created_at) }}</time>
          </div>
          <p class="text-sm">{{ describe(entry) }}</p>
          <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <span>Administrador: {{ entry.admin?.nickname || entry.admin?.name || `#${entry.admin_id}` }}</span>
            <span>Alvo: {{ adminTargetTypeLabels[entry.target_type] ?? entry.target_type }} #{{ entry.target_id }}</span>
            <span v-if="entry.ip">Endereço IP: {{ entry.ip }}</span>
          </div>
          <RouterLink v-if="entry.target_type === 'user' && entry.target_id" :to="{ name: 'admin-user-detail', params: { id: entry.target_id } }" class="text-sm underline">Abrir utilizador</RouterLink>
        </article>
      </div>
      <PaginationControls :current-page="Number(store.logsMeta.current_page ?? 1)" :last-page="Number(store.logsMeta.last_page ?? 1)" @change="changePage" />
    </template>
  </section>
</template>

<script setup>
import { nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import EmptyState from '@/components/common/EmptyState.vue'
import FilterBar from '@/components/common/FilterBar.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useUrlFilters } from '@/composables/useUrlFilters'
import { formatDateTime } from '@/lib/formatters'
import { adminActionLabels, adminRoleLabels, adminTargetTypeLabels } from '@/lib/labels'
import { useAdminStore } from '@/stores/admin'

const store = useAdminStore()
const route = useRoute()
const syncingUrl = ref(false)
const { filters, syncToUrl } = useUrlFilters({
  admin_id: '', action: '', target_type: '', date_from: '', date_to: '', page: '1',
})
const params = () => Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''))
const load = async () => {
  await store.loadLogs({ ...params(), per_page: 20 }).catch(() => {})
}
const applyFilters = async () => {
  filters.page = '1'
  await syncUrlAndLoad()
}
const syncUrlAndLoad = async () => {
  syncingUrl.value = true
  try {
    await syncToUrl()
  } finally {
    await nextTick()
    syncingUrl.value = false
  }
  await load()
}
const clearFilters = async () => {
  Object.assign(filters, { admin_id: '', action: '', target_type: '', date_from: '', date_to: '', page: '1' })
  await applyFilters()
}
const changePage = async (page) => {
  filters.page = String(page)
  await syncUrlAndLoad()
}
const describe = (entry) => {
  const details = entry.details ?? {}
  if (entry.action === 'settings_updated') return `Definição ${details.key ?? '—'} alterada: ${details.old ?? '—'} → ${details.new ?? '—'}.`
  if (entry.action === 'user_role_changed') return `Papel alterado: ${adminRoleLabels[details.old_role] ?? details.old_role ?? '—'} → ${adminRoleLabels[details.new_role] ?? details.new_role ?? '—'}.`
  if (entry.action === 'user_blocked') return `Conta bloqueada. Motivo: ${details.reason || 'não indicado'}.`
  if (entry.action === 'user_note_updated') return `Nota interna alterada: ${details.old || 'vazia'} → ${details.new || 'vazia'}.`
  return `${adminActionLabels[entry.action] ?? entry.action} — alvo ${adminTargetTypeLabels[entry.target_type] ?? entry.target_type} #${entry.target_id}.`
}

onMounted(load)
watch(() => route.query, () => {
  if (!syncingUrl.value) load()
}, { deep: true })
</script>
