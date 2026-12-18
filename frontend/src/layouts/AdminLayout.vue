<template>
  <div class="admin-shell">
    <div class="admin-mobile-bar">
      <RouterLink :to="{ name: 'admin-dashboard' }">Administração</RouterLink>
      <Button
        type="button"
        variant="outline"
        :aria-expanded="menuOpen"
        aria-controls="admin-navigation"
        @click="menuOpen = !menuOpen"
      >
        {{ menuOpen ? 'Fechar' : 'Menu' }}
      </Button>
    </div>

    <div class="admin-layout">
      <aside
        id="admin-navigation"
        class="admin-sidebar"
        :class="{ 'is-open': menuOpen }"
        aria-label="Navegação da administração"
      >
        <nav class="admin-navigation">
          <RouterLink
            v-for="item in links"
            :key="item.name"
            :to="{ name: item.name }"
            class="admin-navigation__link"
            :class="{ 'is-active': route.name === item.name }"
            @click="menuOpen = false"
          >
            {{ item.label }}
          </RouterLink>
        </nav>
      </aside>

      <main class="admin-content">
        <nav aria-label="Trilho de navegação" class="admin-breadcrumbs">
          <RouterLink :to="{ name: 'admin-dashboard' }">Administração</RouterLink>
          <template v-if="route.name !== 'admin-dashboard'">
            <span aria-hidden="true"> / </span>
            <span>{{ currentLabel }}</span>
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
