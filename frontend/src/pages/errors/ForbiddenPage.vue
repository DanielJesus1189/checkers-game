<template>
  <section class="mx-auto max-w-3xl px-4 py-20 text-center">
    <h1 class="text-5xl font-bold">403</h1>
    <p class="mt-4 text-xl font-semibold">Acesso proibido</p>
    <p class="mt-2 text-muted-foreground">
      Esta conta está bloqueada ou não tem permissão para ver esta página.
    </p>
    <RouterLink :to="{ name: 'home' }" class="mt-6 inline-block">
      <Button type="button" variant="outline">Voltar ao início</Button>
    </RouterLink>
  </section>
</template>

<script setup>
import { RouterLink } from 'vue-router'
import { Button } from '@/components/ui/button'
</script>
