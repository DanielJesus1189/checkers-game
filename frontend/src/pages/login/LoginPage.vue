<template>
  <div class="flex min-h-[70vh] items-center justify-center px-4">
    <form class="w-full max-w-md space-y-5" @submit.prevent="handleSubmit">
      <h1 class="text-3xl font-bold">Sign in</h1>

      <div class="space-y-2">
        <label for="email" class="text-sm font-medium">Email</label>
        <Input id="email" v-model="formData.email" type="email" required />
      </div>

      <div class="space-y-2">
        <label for="password" class="text-sm font-medium">Password</label>
        <Input id="password" v-model="formData.password" type="password" required />
      </div>

      <Button type="submit" class="w-full">Sign in</Button>
    </form>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'

const authStore = useAuthStore()
const socketStore = useSocketStore()
const router = useRouter()

const formData = ref({
  email: 'test@example.com',
  password: 'password',
})

const handleSubmit = async () => {
  await toast.promise(authStore.login(formData.value), {
    loading: 'Logging in...',
    success: (data) => `Welcome, ${data?.name}`,
    error: (error) => {
      const response = error?.response?.data
      const validationMessage = Object.values(response?.errors ?? {}).flat()[0]

      return validationMessage ?? response?.message ?? error?.message ?? 'Login failed.'
    },
  })

  const token = localStorage.getItem('checkers_auth_token')
  socketStore.emitJoin(token)
  await router.push({ name: 'home' })
}
</script>
