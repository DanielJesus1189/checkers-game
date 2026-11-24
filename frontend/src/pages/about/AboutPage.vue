<template>
  <section class="mx-auto max-w-4xl px-4 py-12">
    <h1 class="text-3xl font-bold">About</h1>

    <div class="mt-6 grid gap-4 md:grid-cols-2">
      <article class="rounded-lg border p-5">
        <h2 class="font-semibold">REST API</h2>
        <p class="mt-2 text-sm text-muted-foreground">{{ apiUrl }}</p>
        <p class="mt-2 text-sm" :class="apiError ? 'text-red-600' : ''">
          {{ apiError || (apiMetadata?.name ? `${apiMetadata.name} · ${apiMetadata.version}` : 'Checking…') }}
        </p>
      </article>

      <article class="rounded-lg border p-5">
        <h2 class="font-semibold">WebSocket</h2>
        <p class="mt-2 text-sm text-muted-foreground">{{ wsUrl }}</p>
        <p class="mt-2 text-sm" :class="socket.connected ? 'text-emerald-600' : 'text-red-600'">
          {{ socket.connected ? 'Connected' : 'Disconnected' }}
        </p>
      </article>
    </div>
  </section>
</template>

<script setup>
import { inject, onMounted, ref } from 'vue'

const apiUrl = `${import.meta.env.VITE_API_URL ?? 'http://localhost:8000'}`
const wsUrl = import.meta.env.VITE_WS_URL ?? 'http://localhost:3001'
const socket = inject('socket')
const apiMetadata = ref({})
const apiError = ref('')

onMounted(async () => {
  try {
    const response = await fetch(`${apiUrl}/api/metadata`)
    const body = await response.json()

    if (!response.ok) {
      throw new Error(body.message || `HTTP ${response.status}`)
    }

    apiMetadata.value = body
  } catch (error) {
    apiError.value = error.message
  }
})
</script>
