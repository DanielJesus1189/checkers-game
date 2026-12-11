<template>
  <div class="flex min-h-[70vh] items-center justify-center px-4 py-12">
    <form class="w-full max-w-md space-y-5" @submit.prevent="handleSubmit">
      <PageHeader title="Criar conta" description="Regista-te para começares a jogar Checkers." />

      <div v-if="formError" role="alert" class="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm">
        {{ formError }}
      </div>

      <div class="space-y-2">
        <Label for="name">Nome</Label>
        <Input id="name" v-model="form.name" autocomplete="name" required />
        <p v-if="fieldErrors.name" class="text-sm text-destructive">{{ fieldErrors.name }}</p>
      </div>

      <div class="space-y-2">
        <Label for="nickname">Alcunha</Label>
        <Input id="nickname" v-model="form.nickname" autocomplete="nickname" required />
        <p v-if="fieldErrors.nickname" class="text-sm text-destructive">{{ fieldErrors.nickname }}</p>
      </div>

      <div class="space-y-2">
        <Label for="email">E-mail</Label>
        <Input id="email" v-model="form.email" type="email" autocomplete="email" required />
        <p v-if="fieldErrors.email" class="text-sm text-destructive">{{ fieldErrors.email }}</p>
      </div>

      <div class="space-y-2">
        <Label for="password">Palavra-passe</Label>
        <Input id="password" v-model="form.password" type="password" autocomplete="new-password" required />
        <p v-if="fieldErrors.password" class="text-sm text-destructive">{{ fieldErrors.password }}</p>
      </div>

      <div class="space-y-2">
        <Label for="password_confirmation">Confirmar palavra-passe</Label>
        <Input
          id="password_confirmation"
          v-model="form.password_confirmation"
          type="password"
          autocomplete="new-password"
          required
        />
        <p v-if="fieldErrors.password_confirmation" class="text-sm text-destructive">
          {{ fieldErrors.password_confirmation }}
        </p>
      </div>

      <Button type="submit" class="w-full" :disabled="loading">
        {{ loading ? 'A criar conta...' : 'Criar conta' }}
      </Button>
    </form>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import PageHeader from '@/components/common/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useFormErrors } from '@/composables/useFormErrors'
import { getErrorMessage } from '@/lib/api-errors'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()
const router = useRouter()
const { fieldErrors, setFieldErrors, clear } = useFormErrors()
const loading = ref(false)
const formError = ref('')
const form = ref({
  name: '',
  nickname: '',
  email: '',
  password: '',
  password_confirmation: '',
})

const handleSubmit = async () => {
  loading.value = true
  formError.value = ''
  clear()
  try {
    const user = await authStore.register(form.value)
    toast.success(`Bem-vindo, ${user?.name}`)
    await router.replace({ name: 'home' })
  } catch (error) {
    setFieldErrors(error)
    formError.value =
      error?.response?.status === 429
        ? 'Demasiados pedidos. Tenta novamente mais tarde.'
        : getErrorMessage(error, 'Não foi possível criar a conta.')
  } finally {
    loading.value = false
  }
}
</script>
