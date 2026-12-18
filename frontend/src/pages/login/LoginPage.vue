<template>
  <div class="flex min-h-[70vh] items-center justify-center px-4">
    <form class="w-full max-w-md space-y-5" @submit.prevent="handleSubmit">
      <PageHeader title="Iniciar sessão" description="Acede à tua conta para continuar." />

      <div class="space-y-2">
        <Label for="email">E-mail</Label>
        <Input id="email" v-model="formData.email" type="email" autocomplete="email" required />
      </div>

      <div class="space-y-2">
        <Label for="password">Palavra-passe</Label>
        <Input id="password" v-model="formData.password" type="password" autocomplete="current-password" required />
      </div>

      <Button type="submit" class="w-full" :disabled="loading">
        {{ loading ? 'A iniciar sessão...' : 'Iniciar sessão' }}
      </Button>
    </form>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import PageHeader from '@/components/common/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { getErrorMessage } from '@/lib/api-errors'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const loading = ref(false)

const formData = ref({
  email: '',
  password: '',
})

const handleSubmit = async () => {
  loading.value = true
  try {
    const user = await authStore.login(formData.value)
    toast.success(`Bem-vindo, ${user?.name ?? 'jogador'}.`)
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : null
    await router.replace(redirect || { name: 'home' })
  } catch (error) {
    toast.error(getErrorMessage(error, 'Não foi possível iniciar sessão.'))
  } finally {
    loading.value = false
  }
}
</script>
