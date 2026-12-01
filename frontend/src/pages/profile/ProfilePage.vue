<template>
  <section class="mx-auto max-w-3xl space-y-6 px-4 py-12">
    <Card>
      <CardHeader>
        <CardTitle>Profile Photo</CardTitle>
      </CardHeader>
      <CardContent class="flex items-center gap-6">
        <Avatar class="size-24">
          <AvatarImage
            v-if="authStore.currentUser?.photo_url"
            :src="`${appSettings.webBaseUrl}/storage/photos/${authStore.currentUser.photo_url}`"
          />
          <AvatarFallback>
            {{ authStore.currentUser?.name?.charAt(0)?.toUpperCase() || '?' }}
          </AvatarFallback>
        </Avatar>
        <div class="flex flex-wrap gap-2">
          <Button type="button" variant="outline" @click="open({ multiple: false })">
            Choose
          </Button>
          <Button type="button" :disabled="!selectedFile" @click="savePhoto">Save</Button>
          <Button type="button" variant="ghost" :disabled="!selectedFile" @click="resetPhoto">
            Cancel
          </Button>
        </div>
      </CardContent>
    </Card>

    <Card>
      <CardHeader>
        <CardTitle>Account Information</CardTitle>
      </CardHeader>
      <CardContent>
        <form class="space-y-4" @submit.prevent="saveProfile">
          <div class="space-y-2">
            <Label for="name">Name</Label>
            <Input id="name" v-model="form.name" required />
          </div>
          <div class="space-y-2">
            <Label for="nickname">Nickname</Label>
            <Input id="nickname" v-model="form.nickname" required />
          </div>
          <div class="space-y-2">
            <Label for="email">Email</Label>
            <Input id="email" :model-value="authStore.currentUser?.email" readonly />
          </div>
          <Button type="submit">Save</Button>
        </form>
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { inject, reactive, ref, watch } from 'vue'
import { useFileDialog } from '@vueuse/core'
import { toast } from 'vue-sonner'

import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'

const appSettings = inject('appSettings')
const apiStore = useAPIStore()
const authStore = useAuthStore()
const form = reactive({
  name: authStore.currentUser?.name ?? '',
  nickname: authStore.currentUser?.nickname ?? '',
})
const selectedFile = ref(undefined)
const { files, open, reset } = useFileDialog({
  accept: 'image/jpeg,image/png,image/gif',
  multiple: false,
})

watch(files, (value) => {
  selectedFile.value = value?.[0]
})

const resetPhoto = () => {
  reset()
  selectedFile.value = undefined
}

const savePhoto = async () => {
  if (!selectedFile.value) return
  await toast.promise(
    (async () => {
      const upload = await apiStore.uploadProfilePhoto(selectedFile.value)
      await apiStore.patchUserPhoto(authStore.currentUser.id, upload.data.photo_url)
      await authStore.loadCurrentUser()
    })(),
    {
      loading: 'Saving profile photo...',
      success: 'Profile photo saved',
      error: (error) => error?.response?.data?.message ?? 'Could not save profile photo',
    },
  )
  resetPhoto()
}

const saveProfile = async () => {
  await toast.promise(
    apiStore.putUser({
      id: authStore.currentUser.id,
      name: form.name,
      nickname: form.nickname,
    }).then(() => authStore.loadCurrentUser()),
    {
      loading: 'Saving profile...',
      success: 'Profile saved',
      error: (error) => error?.response?.data?.message ?? 'Could not save profile',
    },
  )
}
</script>
