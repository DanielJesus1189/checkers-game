<template>
  <component
    :is="player?.id ? RouterLink : 'span'"
    :to="player?.id ? { name: 'player-profile', params: { id: player.id } } : undefined"
    class="inline-flex min-w-0 items-center gap-2"
  >
    <Avatar :class="compact ? 'size-7' : 'size-9'">
      <AvatarImage v-if="avatarUrl" :src="avatarUrl" :alt="displayName" />
      <AvatarFallback>{{ displayName.charAt(0).toUpperCase() || '?' }}</AvatarFallback>
    </Avatar>
    <span class="min-w-0">
      <span class="block truncate font-medium">{{ displayName }}</span>
      <span v-if="rank !== null && rank !== undefined" class="block text-xs text-muted-foreground">
        Classificação {{ rank }}
      </span>
    </span>
  </component>
</template>

<script setup>
import { computed, inject } from 'vue'
import { RouterLink } from 'vue-router'

import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'

const props = defineProps({
  player: { type: Object, default: null },
  fallback: { type: String, default: 'Convidado' },
  rank: { type: [Number, String], default: null },
  compact: { type: Boolean, default: false },
})

const appSettings = inject('appSettings', {})
const displayName = computed(() => props.player?.nickname || props.fallback)
const avatarUrl = computed(() => {
  const photo = props.player?.photo_url
  if (!photo) return ''
  if (/^https?:\/\//i.test(photo)) return photo
  const base = String(appSettings.webBaseUrl ?? '').replace(/\/$/, '')
  if (photo.startsWith('/')) return `${base}${photo}`
  return `${base}/storage/photos/${photo}`
})
</script>
