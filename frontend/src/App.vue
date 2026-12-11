<template>
  <Toaster rich-colors />
  <nav class="mx-auto flex max-w-6xl flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
    <RouterLink :to="{ name: 'home' }" class="text-xl font-semibold">
      Checkers
    </RouterLink>

    <NavigationMenu>
      <NavigationMenuList class="flex flex-wrap gap-1">
        <NavigationMenuItem>
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'leaderboard' }">Classificação</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem>
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'tournaments' }">Torneios</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-if="authStore.isLoggedIn">
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'history' }">Histórico</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-if="authStore.isAdmin">
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'admin-dashboard' }">Administração</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-if="authStore.isLoggedIn">
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'wallet' }">Carteira</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-if="!authStore.isLoggedIn">
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'login' }">Iniciar sessão</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-if="!authStore.isLoggedIn">
          <NavigationMenuLink as-child>
            <RouterLink :to="{ name: 'register' }">Registar</RouterLink>
          </NavigationMenuLink>
        </NavigationMenuItem>
        <NavigationMenuItem v-else>
          <NavigationMenuTrigger>{{ authStore.currentUser?.name }} — Conta</NavigationMenuTrigger>
          <NavigationMenuContent>
            <div class="grid min-w-48 gap-1 p-2">
              <NavigationMenuLink as-child>
                <RouterLink :to="{ name: 'profile' }" class="rounded-md px-3 py-2 text-sm hover:bg-accent">Perfil</RouterLink>
              </NavigationMenuLink>
              <NavigationMenuLink as-child>
                <RouterLink :to="{ name: 'my-tournaments' }" class="rounded-md px-3 py-2 text-sm hover:bg-accent">Os meus torneios</RouterLink>
              </NavigationMenuLink>
              <button type="button" class="rounded-md px-3 py-2 text-left text-sm hover:bg-accent" @click="logout">Terminar sessão</button>
            </div>
          </NavigationMenuContent>
        </NavigationMenuItem>
      </NavigationMenuList>
    </NavigationMenu>
  </nav>

  <main class="mx-auto max-w-6xl px-5 pb-10">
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
    loading: 'A terminar sessão...',
    success: 'Sessão terminada com sucesso.',
    error: (data) => `[API] ${data?.response?.data?.message ?? 'Falha ao terminar sessão.'}`,
  })
  await router.push({ name: 'home' })
}

onMounted(() => {
  socketStore.handleConnection()
  socketStore.handleErrorMessages()
  if (authStore.isLoggedIn) {
    socketStore.emitJoin(localStorage.getItem('token'))
  }
})
</script>
