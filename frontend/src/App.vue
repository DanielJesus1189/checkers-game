<template>
  <Toaster rich-colors />
  <nav class="flex max-w-full flex-row items-center justify-between p-5">
    <RouterLink :to="{ name: 'home' }" class="text-xl font-semibold">
      Checkers
    </RouterLink>

    <div class="flex items-center gap-4">
      <RouterLink :to="{ name: 'about' }" class="text-sm">About</RouterLink>

      <template v-if="!authStore.isLoggedIn">
        <RouterLink :to="{ name: 'login' }" class="text-sm">Login</RouterLink>
      </template>
      <template v-else>
        <span class="text-sm text-muted-foreground">{{ authStore.currentUser?.name }}</span>
        <button type="button" class="text-sm" @click="logout">Logout</button>
      </template>
    </div>
  </nav>

  <main>
    <RouterView />
  </main>
</template>

<script setup>
import { onMounted } from 'vue'
import { RouterLink, RouterView } from 'vue-router'
import { toast } from 'vue-sonner'
import 'vue-sonner/style.css'

import { Toaster } from '@/components/ui/sonner'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'

const authStore = useAuthStore()
const socketStore = useSocketStore()

const logout = async () => {
  socketStore.emitLeave()

  await toast.promise(authStore.logout(), {
    loading: 'Logging out...',
    success: 'Logout successful',
    error: (data) => `[API] ${data?.response?.data?.message ?? 'Logout failed'}`,
  })
}

onMounted(async () => {
  socketStore.handleConnection()

  if (authStore.isLoggedIn) {
    await authStore.restoreSession()
  }

  if (authStore.isLoggedIn) {
    const token = localStorage.getItem('checkers_auth_token')
    socketStore.emitJoin(token)
  }
})
</script>
