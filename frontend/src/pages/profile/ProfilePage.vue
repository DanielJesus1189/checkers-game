<template>
  <section class="mx-auto max-w-3xl space-y-6 px-4 py-12">
    <Card>
      <CardHeader>
        <CardTitle>Fotografia de perfil</CardTitle>
      </CardHeader>
      <CardContent class="flex items-center gap-6">
        <Avatar class="size-24">
          <AvatarImage
            v-if="authStore.currentUser?.photo_url"
            :src="`${appSettings.webBaseUrl}/storage/photos/${authStore.currentUser.photo_url}`"
            :alt="authStore.currentUser.name"
          />
          <AvatarFallback>
            {{ authStore.currentUser?.name?.charAt(0)?.toUpperCase() || '?' }}
          </AvatarFallback>
        </Avatar>
        <div class="flex flex-wrap gap-2">
          <Button type="button" variant="outline" @click="open({ multiple: false })">
            Escolher ficheiro
          </Button>
          <Button type="button" :disabled="!selectedFile" @click="savePhoto">Guardar</Button>
          <Button type="button" variant="ghost" :disabled="!selectedFile" @click="resetPhoto">
            Cancelar
          </Button>
        </div>
      </CardContent>
    </Card>

    <Card>
      <CardHeader>
        <CardTitle>Informações da conta</CardTitle>
      </CardHeader>
      <CardContent>
        <form class="space-y-4" @submit.prevent="saveProfile">
          <div class="space-y-2">
            <Label for="name">Nome</Label>
            <Input id="name" v-model="form.name" autocomplete="name" required />
          </div>
          <div class="space-y-2">
            <Label for="nickname">Alcunha</Label>
            <Input id="nickname" v-model="form.nickname" autocomplete="nickname" required />
          </div>
          <div class="space-y-2">
            <Label for="email">E-mail</Label>
            <Input id="email" :model-value="authStore.currentUser?.email" readonly />
          </div>
          <Button type="submit">Guardar alterações</Button>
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
import { getErrorMessage } from '@/lib/api-errors'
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
      loading: 'A guardar a fotografia de perfil...',
      success: 'Fotografia de perfil atualizada.',
      error: (error) => getErrorMessage(error, 'Não foi possível guardar a fotografia de perfil.'),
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
      loading: 'A guardar o perfil...',
      success: 'Perfil atualizado.',
      error: (error) => getErrorMessage(error, 'Não foi possível guardar o perfil.'),
    },
  )
}
</script>
