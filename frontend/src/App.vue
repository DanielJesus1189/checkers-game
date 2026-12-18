<template>
  <div class="app-shell">
    <Toaster
      rich-colors
      position="top-right"
      close-button
      close-button-position="top-right"
      container-aria-label="Notificações"
      :toast-options="{ closeButtonAriaLabel: 'Fechar aviso' }"
    />
    <TournamentMatchBanner v-if="authStore.isLoggedIn" />

    <header class="site-header">
      <div class="site-header__inner">
        <RouterLink
          :to="{ name: 'home' }"
          class="brand"
          aria-label="Checkers — página inicial"
          @click="closeMenu"
        >
          <span class="brand__mark" aria-hidden="true">
            <span></span><span></span><span></span><span></span>
          </span>
          <span class="brand__name">Checkers</span>
        </RouterLink>

        <button
          type="button"
          class="mobile-menu-toggle"
          :aria-expanded="menuOpen"
          aria-controls="primary-navigation"
          @click="menuOpen = !menuOpen"
        >
          <span>{{ menuOpen ? 'Fechar' : 'Menu' }}</span>
          <span class="mobile-menu-toggle__icon" aria-hidden="true">
            <span></span><span></span>
          </span>
        </button>

        <nav
          id="primary-navigation"
          class="primary-navigation"
          :class="{ 'is-open': menuOpen }"
          aria-label="Navegação principal"
        >
          <div class="primary-navigation__links">
            <RouterLink :to="{ name: 'leaderboard' }" @click="closeMenu">
              Classificação
            </RouterLink>
            <RouterLink :to="{ name: 'tournaments' }" @click="closeMenu">Torneios</RouterLink>
            <RouterLink :to="{ name: 'game-lobby' }" @click="closeMenu">Jogar</RouterLink>
            <RouterLink :to="{ name: 'bot-game' }" @click="closeMenu">Contra bot</RouterLink>
            <RouterLink :to="{ name: 'live-games' }" @click="closeMenu">Ao vivo</RouterLink>
            <RouterLink :to="{ name: 'ranked-queue' }" @click="closeMenu">Competitivo</RouterLink>
            <RouterLink
              v-if="socketStore.activeGameId"
              :to="{ name: 'live-game', params: { id: socketStore.activeGameId } }"
              class="primary-navigation__current-game"
              @click="closeMenu"
            >
              Jogo em curso
            </RouterLink>
          </div>

          <div class="primary-navigation__account">
            <template v-if="authStore.isLoggedIn">
              <details class="account-menu">
                <summary>
                  <span class="account-menu__name">{{ authStore.currentUser?.name ?? 'Conta' }}</span>
                  <span class="account-menu__label">Conta</span>
                </summary>
                <div class="account-menu__panel">
                  <RouterLink :to="{ name: 'profile' }" @click="closeMenu">Perfil</RouterLink>
                  <RouterLink :to="{ name: 'wallet' }" @click="closeMenu">
                    Carteira
                    <CurrencyAmount
                      v-if="authStore.currentUser"
                      :amount="authStore.currentUser.balance ?? 0"
                    />
                  </RouterLink>
                  <RouterLink :to="{ name: 'history' }" @click="closeMenu">Histórico</RouterLink>
                  <RouterLink :to="{ name: 'my-tournaments' }" @click="closeMenu">
                    Os meus torneios
                  </RouterLink>
                  <RouterLink
                    v-if="authStore.isAdmin"
                    :to="{ name: 'admin-dashboard' }"
                    @click="closeMenu"
                  >
                    Administração
                  </RouterLink>
                  <button type="button" class="button-quiet" @click="logout">
                    Terminar sessão
                  </button>
                </div>
              </details>
            </template>
            <template v-else>
              <RouterLink :to="{ name: 'login' }" class="account-login" @click="closeMenu">
                Iniciar sessão
              </RouterLink>
              <RouterLink :to="{ name: 'register' }" class="account-register" @click="closeMenu">
                Registar
              </RouterLink>
            </template>
          </div>
        </nav>
      </div>
    </header>

    <main class="site-main">
      <RouterView />
    </main>

    <footer class="site-footer">
      <span>Checkers <span aria-hidden="true">·</span> Damas portuguesas online</span>
      <RouterLink :to="{ name: 'about' }">Sobre o projeto</RouterLink>
    </footer>
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import TournamentMatchBanner from '@/components/common/TournamentMatchBanner.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import 'vue-sonner/style.css'
import { Toaster } from '@/components/ui/sonner'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'
import { useSocketStore } from '@/stores/socket'

const authStore = useAuthStore()
const settingsStore = useSettingsStore()
const socketStore = useSocketStore()
const router = useRouter()
const route = useRoute()
const menuOpen = ref(false)

const closeMenu = () => {
  menuOpen.value = false
}

watch(
  () => route.fullPath,
  () => closeMenu(),
)

const logout = async () => {
  socketStore.emitLeave()
  await toast.promise(authStore.logout(), {
    loading: 'A terminar sessão...',
    success: 'Sessão terminada com sucesso.',
    error: (data) => `[API] ${data?.response?.data?.message ?? 'Falha ao terminar sessão.'}`,
  })
  await router.push({ name: 'home' })
  socketStore.emitJoin()
}

onMounted(() => {
  settingsStore.load()
  socketStore.handleConnection()
  socketStore.handleErrorMessages()
  socketStore.handleRanked()
  socketStore.handleTournaments()
  socketStore.emitJoin()
})
</script>
