<template>
  <img v-if="photoUrl" :src="photoUrl" :alt="`Fotografia de ${user.nickname || user.name}`" class="shrink-0 rounded-full object-cover" :class="sizeClass">
  <span v-else class="flex shrink-0 items-center justify-center rounded-full bg-muted font-medium" :class="sizeClass" aria-hidden="true">
    {{ (user.nickname || user.name || '?').charAt(0).toUpperCase() }}
  </span>
</template>

<script setup>
import { computed, inject } from 'vue'

const props = defineProps({
  user: { type: Object, required: true },
  size: { type: String, default: 'md' },
})
const appSettings = inject('appSettings', {})
const sizeClass = computed(() => props.size === 'lg' ? 'size-16 text-xl' : 'size-9 text-sm')
const photoUrl = computed(() => {
  const photo = props.user.photo_url
  if (!photo) return ''
  if (/^https?:\/\//i.test(photo)) return photo
  const base = String(appSettings.webBaseUrl ?? '').replace(/\/$/, '')
  if (String(photo).startsWith('/')) return `${base}${photo}`
  return `${base}/storage/photos/${photo}`
})
</script>
