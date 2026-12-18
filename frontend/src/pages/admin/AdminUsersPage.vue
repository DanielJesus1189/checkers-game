<template>
  <section class="space-y-6">
    <PageHeader title="Gestão de utilizadores" description="Pesquisa, filtra e administra contas." />

    <div class="flex flex-wrap justify-end">
      <Button type="button" @click="createOpen = true">Criar utilizador</Button>
    </div>

    <FilterBar :loading="store.usersLoading" @apply="applyFilters">
      <label class="grid gap-1 text-sm"><span>Pesquisa</span><Input v-model="filters.search" placeholder="Nome, alcunha ou email" /></label>
      <label class="grid gap-1 text-sm"><span>Papel</span>
        <select v-model="filters.role" class="h-9 rounded-md border bg-background px-3">
          <option value="">Todos</option><option value="U">Utilizador</option><option value="A">Administrador</option>
        </select>
      </label>
      <label class="grid gap-1 text-sm"><span>Estado</span>
        <select v-model="filters.blocked" class="h-9 rounded-md border bg-background px-3">
          <option value="">Todos</option><option value="false">Ativo</option><option value="true">Bloqueado</option>
        </select>
      </label>
      <label class="grid gap-1 text-sm"><span>Eliminados</span>
        <select v-model="filters.deleted" class="h-9 rounded-md border bg-background px-3">
          <option value="">Todos</option><option value="false">Não</option><option value="true">Sim</option>
        </select>
      </label>
      <label class="grid gap-1 text-sm"><span>Classificação mín.</span><Input v-model="filters.rank_min" type="number" min="0" /></label>
      <label class="grid gap-1 text-sm"><span>Classificação máx.</span><Input v-model="filters.rank_max" type="number" min="0" /></label>
      <label class="grid gap-1 text-sm"><span>Registado desde</span><Input v-model="filters.created_from" type="date" /></label>
      <label class="grid gap-1 text-sm"><span>Registado até</span><Input v-model="filters.created_to" type="date" /></label>
      <template #actions><Button type="button" variant="outline" @click="clearFilters">Limpar</Button></template>
    </FilterBar>
    <p v-if="activeAdminCountError" role="alert" class="text-sm text-destructive">{{ activeAdminCountError }} As ações de eliminação ou alteração de papel de administradores ficam bloqueadas até ser possível verificar o último administrador.</p>

    <p v-if="store.usersError" role="alert" class="text-sm text-destructive">
      {{ store.usersError }}
      <Button type="button" variant="link" class="h-auto p-0" @click="loadUsers">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.usersLoading" :rows="5" />
    <EmptyState v-else-if="!store.users.length" title="Sem utilizadores" description="Não foram encontrados utilizadores com estes filtros." />
    <template v-else>
      <div class="hidden overflow-x-auto rounded-lg border md:block">
        <table class="w-full min-w-[60rem] text-left text-sm">
          <thead class="bg-muted/50"><tr>
            <th class="p-3">Utilizador</th><th class="p-3">Email</th><th class="p-3">Papel</th><th class="p-3">Estado</th>
            <th class="p-3"><button type="button" class="button-quiet underline" @click="sortBy('rank')">Classificação</button></th>
            <th class="p-3"><button type="button" class="button-quiet underline" @click="sortBy('created_at')">Registado</button></th><th class="p-3">Ações</th>
          </tr></thead>
          <tbody>
            <tr v-for="user in store.users" :key="user.id" class="border-t">
              <td class="p-3">
                <div class="flex items-center gap-2">
                  <AdminUserAvatar :user="user" />
                  <div>
                    <RouterLink :to="{ name: 'admin-user-detail', params: { id: user.id } }" class="font-medium underline">
                      {{ user.nickname }}
                    </RouterLink>
                    <span class="block text-xs text-muted-foreground">{{ user.name }}</span>
                  </div>
                </div>
              </td>
              <td class="p-3">{{ user.email }}</td>
              <td class="p-3">{{ adminRoleLabels[user.role] ?? user.role }}</td>
              <td class="p-3"><UserStatusBadge :user="user" /></td>
              <td class="p-3">{{ formatInteger(user.rank) }}</td>
              <td class="p-3">{{ formatDate(user.created_at) }}</td>
              <td class="p-3"><AdminActionsMenu><UserActions :user="user" @action="chooseAction" /></AdminActionsMenu></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="grid gap-3 md:hidden">
        <article v-for="user in store.users" :key="user.id" class="space-y-3 rounded-lg border p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2"><AdminUserAvatar :user="user" /><div><RouterLink :to="{ name: 'admin-user-detail', params: { id: user.id } }" class="font-semibold underline">{{ user.nickname }}</RouterLink><p class="text-sm text-muted-foreground">{{ user.name }}</p></div></div>
            <UserStatusBadge :user="user" />
          </div>
          <p class="break-all text-sm">{{ user.email }}</p>
          <p class="text-sm">{{ adminRoleLabels[user.role] }} · Classificação {{ formatInteger(user.rank) }}</p>
          <div class="flex flex-wrap gap-2"><UserActions :user="user" @action="chooseAction" /></div>
        </article>
      </div>
      <PaginationControls
        :current-page="Number(store.usersMeta.current_page ?? 1)"
        :last-page="Number(store.usersMeta.last_page ?? 1)"
        @change="changePage"
      />
    </template>

    <div v-if="createOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <form role="dialog" aria-modal="true" aria-labelledby="create-user-title" class="max-h-[90vh] w-full max-w-lg space-y-4 overflow-y-auto rounded-lg border bg-background p-6 shadow-lg" @submit.prevent="createUser">
        <div><h2 id="create-user-title" class="text-xl font-semibold">Criar utilizador</h2><p class="mt-1 text-sm text-muted-foreground">A API cria a carteira automaticamente.</p></div>
        <label class="grid gap-1 text-sm">Nome<Input v-model="newUser.name" required maxlength="255" /><span v-if="createFieldErrors.name" class="text-xs text-destructive">{{ createFieldErrors.name }}</span></label>
        <label class="grid gap-1 text-sm">Alcunha<Input v-model="newUser.nickname" required maxlength="50" /><span v-if="createFieldErrors.nickname" class="text-xs text-destructive">{{ createFieldErrors.nickname }}</span></label>
        <label class="grid gap-1 text-sm">Email<Input v-model="newUser.email" type="email" required /><span v-if="createFieldErrors.email" class="text-xs text-destructive">{{ createFieldErrors.email }}</span></label>
        <label class="grid gap-1 text-sm">Palavra-passe<Input v-model="newUser.password" type="password" required minlength="8" /><span v-if="createFieldErrors.password" class="text-xs text-destructive">{{ createFieldErrors.password }}</span></label>
        <label class="grid gap-1 text-sm">Confirmar palavra-passe<Input v-model="newUser.password_confirmation" type="password" required minlength="8" /><span v-if="createFieldErrors.password_confirmation" class="text-xs text-destructive">{{ createFieldErrors.password_confirmation }}</span></label>
        <label class="grid gap-1 text-sm">Papel
          <select v-model="newUser.role" class="h-9 rounded-md border bg-background px-3"><option value="U">Utilizador</option><option value="A">Administrador</option></select>
        </label>
        <p v-if="newUser.role === 'A'" class="text-sm text-amber-800">A API atual não aceita o papel na criação; só é possível criar utilizadores. Crie a conta como utilizador e altere o papel depois.</p>
        <p v-if="createError" role="alert" class="text-sm text-destructive">{{ createError }}</p>
        <div class="flex justify-end gap-2"><Button type="button" variant="outline" :disabled="creating" @click="createOpen = false">Fechar</Button><Button type="submit" :disabled="creating || newUser.role === 'A'">{{ creating ? 'A criar…' : 'Criar' }}</Button></div>
      </form>
    </div>

    <ReasonDialog
      :open="action?.type === 'block'"
      title="Bloquear utilizador"
      description="O bloqueio revoga as sessões ativas. Indique o motivo."
      confirm-label="Bloquear"
      :loading="actionLoading"
      @cancel="action = null"
      @confirm="runAction"
    />
    <ConfirmDialog
      :open="Boolean(action && action.type !== 'block')"
      :title="confirmTitle"
      :description="confirmDescription"
      :confirm-label="confirmLabel"
      :loading="actionLoading"
      @cancel="action = null"
      @confirm="runAction"
    />
  </section>
</template>

<script setup>
import { computed, defineComponent, h, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { toast } from 'vue-sonner'

import AdminActionsMenu from '@/components/admin/AdminActionsMenu.vue'
import AdminUserAvatar from '@/components/admin/AdminUserAvatar.vue'
import ReasonDialog from '@/components/admin/ReasonDialog.vue'
import UserStatusBadge from '@/components/admin/UserStatusBadge.vue'
import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import FilterBar from '@/components/common/FilterBar.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { formatDate, formatInteger } from '@/lib/formatters'
import { getErrorMessage, getFieldErrors } from '@/lib/api-errors'
import { adminRoleLabels } from '@/lib/labels'
import { useUrlFilters } from '@/composables/useUrlFilters'
import { useAPIStore } from '@/stores/api'
import { useAdminStore } from '@/stores/admin'
import { useAuthStore } from '@/stores/auth'

const store = useAdminStore()
const apiStore = useAPIStore()
const authStore = useAuthStore()
const route = useRoute()
const syncingUrl = ref(false)
const { filters, syncToUrl } = useUrlFilters({
  search: '', role: '', blocked: '', deleted: '', rank_min: '', rank_max: '',
  created_from: '', created_to: '', sort: 'created_at', direction: 'desc', page: '1',
})
const activeAdminCount = ref(null)
const activeAdminCountError = ref('')
const createOpen = ref(false)
const creating = ref(false)
const createError = ref('')
const createFieldErrors = ref({})
const action = ref(null)
const actionLoading = ref(false)
const newUser = reactive({ name: '', nickname: '', email: '', password: '', password_confirmation: '', role: 'U' })
const confirmTitle = computed(() => ({
  unblock: 'Desbloquear utilizador',
  role: 'Alterar papel do utilizador',
  delete: 'Eliminar utilizador',
  restore: 'Restaurar utilizador',
}[action.value?.type] ?? 'Confirmar ação'))
const confirmDescription = computed(() => ({
  unblock: 'A conta poderá voltar a iniciar sessão.',
  role: `O papel será alterado para ${adminRoleLabels[action.value?.role] ?? action.value?.role}.`,
  delete: 'A eliminação é lógica: o histórico e as transações são mantidos. Esta ação não pode ser desfeita sem restaurar a conta.',
  restore: 'A conta será restaurada.',
}[action.value?.type] ?? 'Confirma esta operação?'))
const confirmLabel = computed(() => ({
  unblock: 'Desbloquear',
  role: 'Alterar papel',
  delete: 'Eliminar',
  restore: 'Restaurar',
}[action.value?.type] ?? 'Confirmar'))

const UserActions = defineComponent({
  props: { user: { type: Object, required: true } },
  emits: ['action'],
  setup(props, { emit }) {
    const self = computed(() => String(props.user.id) === String(authStore.currentUserID))
    const lastAdmin = computed(() => props.user.role === 'A' && (activeAdminCount.value === null || activeAdminCount.value <= 1))
    const button = (label, type, disabled = false, destructive = false) => h('button', {
      type: 'button',
      class: `text-left text-sm hover:underline ${destructive ? 'text-destructive' : ''}`,
      disabled,
      onClick: () => emit('action', type, props.user),
    }, label)

    return () => h('div', { class: 'grid gap-1' }, [
      props.user.blocked && !props.user.deleted_at ? button('Desbloquear', 'unblock') : null,
      !props.user.blocked && !props.user.deleted_at ? button('Bloquear', 'block', self.value || lastAdmin.value) : null,
      !props.user.deleted_at ? button(`Tornar ${props.user.role === 'A' ? 'utilizador' : 'administrador'}`, 'role', self.value || (props.user.role === 'A' && lastAdmin.value)) : null,
      !props.user.deleted_at ? button('Eliminar', 'delete', self.value || lastAdmin.value, true) : null,
      props.user.deleted_at ? button('Restaurar', 'restore') : null,
    ])
  },
})

const queryParams = () => Object.fromEntries(
  Object.entries(filters).filter(([, value]) => value !== ''),
)
const loadUsers = async () => {
  await store.loadUsers(queryParams()).catch(() => {})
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
  await loadUsers()
}
const clearFilters = async () => {
  Object.assign(filters, { search: '', role: '', blocked: '', deleted: '', rank_min: '', rank_max: '', created_from: '', created_to: '', sort: 'created_at', direction: 'desc', page: '1' })
  await applyFilters()
}
const changePage = async (page) => {
  filters.page = String(page)
  await syncUrlAndLoad()
}
const sortBy = async (field) => {
  filters.direction = filters.sort === field && filters.direction === 'asc' ? 'desc' : 'asc'
  filters.sort = field
  await applyFilters()
}
const chooseAction = (type, user) => {
  if (String(user.id) === String(authStore.currentUserID)) return
  if (['block', 'delete', 'role'].includes(type) && user.role === 'A' && (activeAdminCount.value === null || activeAdminCount.value <= 1)) return
  action.value = { type, user, role: user.role === 'A' ? 'U' : 'A' }
}
const runAction = async (reason) => {
  if (!action.value || actionLoading.value) return
  const { type, user } = action.value
  actionLoading.value = true
  try {
    if (type === 'block') await apiStore.blockAdminUser(user.id, reason)
    if (type === 'unblock') await apiStore.unblockAdminUser(user.id)
    if (type === 'role') await apiStore.updateAdminUserRole(user.id, action.value.role)
    if (type === 'delete') await apiStore.deleteAdminUser(user.id)
    if (type === 'restore') await apiStore.restoreAdminUser(user.id)
    toast.success('Ação administrativa concluída.')
    action.value = null
    await loadUsers()
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível concluir a ação.'))
  } finally {
    actionLoading.value = false
  }
}
const createUser = async () => {
  createError.value = ''
  createFieldErrors.value = {}
  creating.value = true
  try {
    await apiStore.createAdminUser({
      name: newUser.name,
      nickname: newUser.nickname,
      email: newUser.email,
      password: newUser.password,
      password_confirmation: newUser.password_confirmation,
    })
    toast.success('Utilizador criado.')
    createOpen.value = false
    Object.assign(newUser, { name: '', nickname: '', email: '', password: '', password_confirmation: '', role: 'U' })
    await loadUsers()
  } catch (error) {
    createError.value = getErrorMessage(error, 'Não foi possível criar o utilizador.')
    createFieldErrors.value = getFieldErrors(error)
  } finally {
    creating.value = false
  }
}
const loadAdminCount = async () => {
  activeAdminCountError.value = ''
  try {
    const response = await apiStore.getAdminUsers({ role: 'A', blocked: false, deleted: false, per_page: 1 })
    activeAdminCount.value = Number(response.data.meta?.total ?? 0)
  } catch (error) {
    activeAdminCount.value = 0
    activeAdminCountError.value = getErrorMessage(error, 'Não foi possível verificar os administradores ativos.')
  }
}

onMounted(() => {
  loadUsers()
  loadAdminCount()
})
watch(() => route.query, () => {
  if (!syncingUrl.value) loadUsers()
}, { deep: true })
</script>
