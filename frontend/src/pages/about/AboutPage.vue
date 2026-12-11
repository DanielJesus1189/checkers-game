<template>
  <section class="mx-auto max-w-4xl px-4 py-12">
    <h1 class="text-3xl font-bold">Sobre a aplicação</h1>

    <div class="mt-6 grid gap-4 md:grid-cols-2">
      <article class="rounded-lg border p-5">
        <h2 class="font-semibold">API REST</h2>
        <p class="mt-2 text-sm text-muted-foreground">{{ apiUrl }}</p>
        <p class="mt-2 text-sm" :class="apiError ? 'text-red-600' : ''">
          {{ apiError || (apiMetadata?.name ? `${apiMetadata.name} · ${apiMetadata.version}` : 'A verificar…') }}
        </p>
      </article>

      <article class="rounded-lg border p-5">
        <h2 class="font-semibold">WebSocket</h2>
        <p class="mt-2 text-sm text-muted-foreground">{{ wsUrl }}</p>
        <p class="mt-2 text-sm" :class="socket.connected ? 'text-emerald-600' : 'text-red-600'">
          {{ socket.connected ? 'Ligado' : 'Desligado' }}
        </p>
      </article>
    </div>
  </section>
</template>

<script setup>
import { inject, onMounted, ref } from 'vue'

import { getErrorMessage } from '@/lib/api-errors'
import { useAPIStore } from '@/stores/api'

const appSettings = inject('appSettings')
const apiUrl = appSettings.apiBaseUrl
const wsUrl = appSettings.webSocketBaseUrl
const socket = inject('socket')
const apiMetadata = ref({})
const apiError = ref('')

onMounted(async () => {
  try {
    const apiStore = useAPIStore()
    const response = await apiStore.getMetadata()
    apiMetadata.value = response.data
  } catch (error) {
    apiError.value = getErrorMessage(error, 'Não foi possível obter os dados da API.')
  }
})
</script>
