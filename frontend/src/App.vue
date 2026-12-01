<template>
  <Toaster rich-colors />
  <nav class="flex max-w-full flex-row items-center justify-between p-5">
    <RouterLink :to="{ name: 'home' }" class="text-xl font-semibold">
      Checkers
    </RouterLink>

    <NavigationMenu>
      <NavigationMenuList>
        <NavigationMenuItem>
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'about' }">About</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-if="!authStore.isLoggedIn">
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'login' }">Login</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-else>
          <NavigationMenuTrigger>{{ authStore.currentUser?.name }} · Account</NavigationMenuTrigger>
          <NavigationMenuContent>
            <NavigationMenuLink as-child>
              <RouterLink :to="{ name: 'profile' }">Profile</RouterLink>
            </NavigationMenuLink>
            <button type="button" class="w-full text-left" @click="logout">Logout</button>
          </NavigationMenuContent>
        </NavigationMenuItem>
      </NavigationMenuList>
    </NavigationMenu>
  </nav>

  <main>
    <RouterView />
  </main>
</template>

<script setup>
import { onMounted } from 'vue'
import { RouterLink, RouterView, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import 'vue-sonner/style.css'

import {
  NavigationMenu,
  NavigationMenuContent,
  NavigationMenuItem,
  NavigationMenuLink,
  NavigationMenuList,
  NavigationMenuTrigger,
} from '@/components/ui/navigation-menu'
import { Toaster } from '@/components/ui/sonner'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'

const authStore = useAuthStore()
const socketStore = useSocketStore()
const router = useRouter()

const logout = async () => {
  socketStore.emitLeave()
  await toast.promise(authStore.logout(), {
    loading: 'Logging out...',
    success: 'Logout successful',
    error: (data) => `[API] ${data?.response?.data?.message ?? 'Logout failed'}`,
  })
  await router.push({ name: 'home' })
}

onMounted(() => {
  socketStore.handleConnection()
  socketStore.handleErrorMessages()
  if (authStore.isLoggedIn) {
    socketStore.emitJoin(sessionStorage.getItem('token'))
  }
})
</script>
