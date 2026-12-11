<template>
  <section class="space-y-6">
    <PageHeader :title="user?.nickname || 'Detalhe do utilizador'" description="Perfil, atividade e ações administrativas.">
      <template #actions>
        <RouterLink :to="{ name: 'admin-users' }" class="text-sm underline">Voltar à lista</RouterLink>
      </template>
    </PageHeader>

    <p v-if="store.userError" role="alert" class="text-sm text-destructive">
      {{ store.userError }}
      <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.userLoading" :rows="5" />
    <EmptyState v-else-if="!user" title="Utilizador não encontrado" description="A conta pode não existir ou já não estar disponível." />

    <template v-else>
      <Card>
        <CardContent class="space-y-5 pt-6">
          <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-4">
              <AdminUserAvatar :user="user" size="lg" />
              <div>
                <h2 class="text-xl font-semibold">{{ user.name }} <span class="text-muted-foreground">(@{{ user.nickname }})</span></h2>
                <p>{{ user.email }}</p>
                <p class="text-sm text-muted-foreground">Registado em {{ formatDateTime(user.created_at) }}</p>
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <UserStatusBadge :user="user" />
              <span class="rounded-full border px-2 py-0.5 text-xs">{{ adminRoleLabels[user.role] ?? user.role }}</span>
            </div>
          </div>
          <div v-if="user.blocked" class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
            <p><strong>Motivo do bloqueio:</strong> {{ user.blocked_reason || 'Não indicado.' }}</p>
            <p><strong>Bloqueado por administrador:</strong> {{ user.blocked_by ?? '—' }} · {{ formatDateTime(user.blocked_at) }}</p>
          </div>
          <p v-if="adminCountError" role="alert" class="text-sm text-destructive">{{ adminCountError }} A eliminação ou alteração do papel fica bloqueada até ser possível verificar o último administrador.</p>
          <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Saldo da carteira" :value="formatCoins(user.wallet_balance)" />
            <StatCard label="Jogos" :value="number(user.games_played)" />
            <StatCard label="Vitórias" :value="number(user.wins)" />
            <StatCard label="Empates" :value="number(user.draws)" />
            <StatCard label="Derrotas" :value="number(user.losses)" />
            <StatCard label="Torneios" :value="number(user.tournaments_count)" />
          </div>
          <div class="flex flex-wrap gap-2">
            <Button v-if="user.blocked && !user.deleted_at" type="button" variant="outline" @click="action = 'unblock'">Desbloquear</Button>
            <Button v-else-if="!user.deleted_at && !isSelf" type="button" variant="outline" :disabled="user.role === 'A' && (activeAdminCount === null || activeAdminCount <= 1)" @click="action = 'block'">Bloquear</Button>
            <Button v-if="!user.deleted_at && !isSelf" type="button" variant="outline" :disabled="user.role === 'A' && (activeAdminCount === null || activeAdminCount <= 1)" @click="action = 'role'">Alterar papel</Button>
            <Button v-if="user.deleted_at" type="button" variant="outline" @click="action = 'restore'">Restaurar</Button>
            <Button v-else-if="!isSelf" type="button" variant="destructive" :disabled="user.role === 'A' && (activeAdminCount === null || activeAdminCount <= 1)" @click="action = 'delete'">Eliminar</Button>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Nota interna</CardTitle></CardHeader>
        <CardContent class="space-y-3">
          <textarea v-model="note" rows="4" maxlength="2000" class="w-full rounded-md border bg-background p-3" aria-label="Nota interna do administrador" />
          <div class="flex justify-end"><Button type="button" :disabled="savingNote || note === (user.admin_note || '')" @click="saveNote">{{ savingNote ? 'A guardar…' : 'Guardar nota' }}</Button></div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader class="flex flex-row items-center justify-between gap-3">
          <CardTitle>Movimentos recentes</CardTitle>
          <RouterLink :to="{ name: 'admin-ledger', query: { user_id: String(user.id) } }" class="text-sm underline">Ver livro-razão</RouterLink>
        </CardHeader>
        <CardContent>
          <EmptyState v-if="!user.latest_transactions?.length" title="Sem movimentos recentes" />
          <div v-else class="overflow-x-auto">
            <table class="w-full min-w-[34rem] text-left text-sm">
              <thead><tr class="border-b"><th class="p-2">Data</th><th class="p-2">Tipo</th><th class="p-2">Estado</th><th class="p-2">Montante</th></tr></thead>
              <tbody><tr v-for="tx in user.latest_transactions" :key="tx.id" class="border-b">
                <td class="p-2">{{ formatDateTime(tx.created_at) }}</td><td class="p-2">{{ formatTransactionType(tx.type) }}</td>
                <td class="p-2">{{ formatTransactionStatus(tx.status) }}</td><td class="p-2"><CurrencyAmount :amount="tx.amount" /></td>
              </tr></tbody>
            </table>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Jogos recentes</CardTitle></CardHeader>
        <CardContent>
          <EmptyState v-if="!user.latest_games?.length" title="Sem jogos recentes" />
          <div v-else class="overflow-x-auto">
            <table class="w-full min-w-[32rem] text-left text-sm">
              <thead><tr class="border-b"><th class="p-2">Jogo</th><th class="p-2">Tipo</th><th class="p-2">Estado</th><th class="p-2">Data</th></tr></thead>
              <tbody><tr v-for="game in user.latest_games" :key="game.id" class="border-b">
                <td class="p-2"><RouterLink :to="{ name: 'game-detail', params: { id: game.id } }" class="underline">#{{ game.id }}</RouterLink></td>
                <td class="p-2">{{ gameTypeLabels[game.type] ?? game.type }}</td><td class="p-2">{{ gameStatusLabels[game.status] ?? game.status }}</td><td class="p-2">{{ formatDateTime(game.updated_at) }}</td>
              </tr></tbody>
            </table>
          </div>
        </CardContent>
      </Card>
    </template>

    <ReasonDialog
      :open="action === 'block'"
      title="Bloquear utilizador"
      description="Indique o motivo do bloqueio. As sessões ativas serão revogadas."
      confirm-label="Bloquear"
      :loading="actionLoading"
      @cancel="action = ''"
      @confirm="runAction"
    />
    <ConfirmDialog
      :open="Boolean(action && action !== 'block')"
      :title="confirmTitle"
      :description="confirmDescription"
      :confirm-label="confirmLabel"
      :loading="actionLoading"
      @cancel="action = ''"
      @confirm="runAction"
    />
  </section>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { toast } from 'vue-sonner'

import ReasonDialog from '@/components/admin/ReasonDialog.vue'
import AdminUserAvatar from '@/components/admin/AdminUserAvatar.vue'
import StatCard from '@/components/admin/StatCard.vue'
import UserStatusBadge from '@/components/admin/UserStatusBadge.vue'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatDateTime, formatInteger, formatTransactionStatus, formatTransactionType } from '@/lib/formatters'
import { getErrorMessage } from '@/lib/api-errors'
import { adminRoleLabels, gameStatusLabels, gameTypeLabels } from '@/lib/labels'
import { useAdminStore } from '@/stores/admin'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'

const route = useRoute()
const store = useAdminStore()
const apiStore = useAPIStore()
const authStore = useAuthStore()
const settingsStore = useSettingsStore()
const note = ref('')
const savingNote = ref(false)
const action = ref('')
const actionLoading = ref(false)
const activeAdminCount = ref(null)
const adminCountError = ref('')
const user = computed(() => store.user)
const isSelf = computed(() => String(user.value?.id) === String(authStore.currentUserID))
const confirmTitle = computed(() => ({ unblock: 'Desbloquear utilizador', role: 'Alterar papel', delete: 'Eliminar utilizador', restore: 'Restaurar utilizador' }[action.value] ?? 'Confirmar ação'))
const confirmDescription = computed(() => ({
  unblock: 'A conta poderá voltar a iniciar sessão.',
  role: `O papel será alterado para ${user.value?.role === 'A' ? 'Utilizador' : 'Administrador'}.`,
  delete: 'A eliminação é lógica e preserva o histórico e as transações.',
  restore: 'A conta será restaurada.',
}[action.value] ?? 'Confirma esta operação?'))
const confirmLabel = computed(() => ({ unblock: 'Desbloquear', role: 'Alterar papel', delete: 'Eliminar', restore: 'Restaurar' }[action.value] ?? 'Confirmar'))
const formatCoins = (amount) => `${formatInteger(amount)} ${settingsStore.currencySymbol || settingsStore.currencyName}`
const number = (value) => formatInteger(value)

const load = async () => {
  const result = await store.loadUser(route.params.id).catch(() => null)
  note.value = result?.admin_note ?? ''
}
const loadAdminCount = async () => {
  adminCountError.value = ''
  try {
    const response = await apiStore.getAdminUsers({ role: 'A', blocked: false, deleted: false, per_page: 1 })
    activeAdminCount.value = Number(response.data.meta?.total ?? 0)
  } catch (error) {
    activeAdminCount.value = 0
    adminCountError.value = getErrorMessage(error, 'Não foi possível verificar os administradores ativos.')
  }
}
const saveNote = async () => {
  savingNote.value = true
  try {
    await apiStore.updateAdminUserNote(user.value.id, note.value || null)
    toast.success('Nota interna atualizada.')
    await load()
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível guardar a nota.'))
  } finally {
    savingNote.value = false
  }
}
const runAction = async (reason) => {
  if (!user.value || actionLoading.value) return
  actionLoading.value = true
  try {
    if (action.value === 'block') await apiStore.blockAdminUser(user.value.id, reason)
    if (action.value === 'unblock') await apiStore.unblockAdminUser(user.value.id)
    if (action.value === 'role') await apiStore.updateAdminUserRole(user.value.id, user.value.role === 'A' ? 'U' : 'A')
    if (action.value === 'delete') await apiStore.deleteAdminUser(user.value.id)
    if (action.value === 'restore') await apiStore.restoreAdminUser(user.value.id)
    toast.success('Ação administrativa concluída.')
    action.value = ''
    await load()
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível concluir a ação.'))
  } finally {
    actionLoading.value = false
  }
}

watch(() => route.params.id, load)
onMounted(() => {
  load()
  loadAdminCount()
})
</script>
