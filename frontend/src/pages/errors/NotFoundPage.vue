<template>
  <section class="mx-auto max-w-3xl px-4 py-20 text-center">
    <h1 class="text-5xl font-bold">404</h1>
    <p class="mt-4 text-xl font-semibold">Página não encontrada</p>
    <RouterLink :to="{ name: 'home' }" class="mt-6 inline-block">
      <Button type="button" variant="outline">Voltar ao início</Button>
    </RouterLink>
  </section>
</template>

<script setup>
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
</script>
