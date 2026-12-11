<template>
  <div class="mx-auto min-h-[calc(100vh-5rem)] max-w-7xl px-4 pb-8 sm:px-6 lg:px-8">
    <div class="flex items-center justify-between border-b py-4 lg:hidden">
      <RouterLink :to="{ name: 'admin-dashboard' }" class="font-semibold">Administração</RouterLink>
      <Button type="button" variant="outline" aria-label="Abrir navegação" @click="menuOpen = !menuOpen">
        {{ menuOpen ? 'Fechar' : 'Menu' }}
      </Button>
    </div>

    <div class="grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:py-6">
      <aside
        class="lg:block"
        :class="menuOpen ? 'block' : 'hidden'"
        aria-label="Navegação da administração"
      >
        <nav class="space-y-1 rounded-lg border p-3 lg:sticky lg:top-4">
          <RouterLink
            v-for="item in links"
            :key="item.name"
            :to="{ name: item.name }"
            class="block rounded-md px-3 py-2 text-sm"
            :class="route.name === item.name ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
            @click="menuOpen = false"
          >
            {{ item.label }}
          </RouterLink>
        </nav>
      </aside>

      <main class="min-w-0 space-y-5">
        <nav aria-label="Trilho de navegação" class="text-sm text-muted-foreground">
          <RouterLink :to="{ name: 'admin-dashboard' }" class="hover:underline">Administração</RouterLink>
          <template v-if="route.name !== 'admin-dashboard'">
            <span aria-hidden="true"> / </span>
            <span class="text-foreground">{{ currentLabel }}</span>
          </template>
        </nav>
        <RouterView />
      </main>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'

import { Button } from '@/components/ui/button'

const route = useRoute()
const menuOpen = ref(false)
const links = [
  { name: 'admin-dashboard', label: 'Resumo' },
  { name: 'admin-users', label: 'Utilizadores' },
  { name: 'admin-tournaments', label: 'Torneios' },
  { name: 'admin-settings', label: 'Definições' },
  { name: 'admin-ledger', label: 'Livro-razão' },
  { name: 'admin-logs', label: 'Auditoria' },
]
const currentLabel = computed(() => route.meta.title ?? 'Administração')
</script>
