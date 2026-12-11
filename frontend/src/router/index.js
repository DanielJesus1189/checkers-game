import { createRouter, createWebHistory } from 'vue-router'

import HomePage from '@/pages/home/HomePage.vue'
import { useAuthStore } from '@/stores/auth'
import { toast } from 'vue-sonner'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', name: 'home', component: HomePage, meta: { title: 'Início' } },
    { path: '/about', name: 'about', component: () => import('@/pages/about/AboutPage.vue'), meta: { title: 'Sobre' } },
    { path: '/login', name: 'login', component: () => import('@/pages/login/LoginPage.vue'), meta: { title: 'Entrar' } },
    { path: '/register', name: 'register', component: () => import('@/pages/register/RegisterPage.vue'), meta: { title: 'Registar' } },
    { path: '/leaderboard', name: 'leaderboard', component: () => import('@/pages/leaderboard/LeaderboardPage.vue'), meta: { title: 'Classificação' } },
    { path: '/players/:id', name: 'player-profile', component: () => import('@/pages/players/PlayerProfilePage.vue'), meta: { title: 'Perfil do jogador' } },
    { path: '/tournaments', name: 'tournaments', component: () => import('@/pages/tournaments/TournamentsPage.vue'), meta: { title: 'Torneios' } },
    { path: '/tournaments/:id', name: 'tournament-detail', component: () => import('@/pages/tournaments/TournamentDetailPage.vue'), meta: { title: 'Torneio' } },
    { path: '/my-tournaments', name: 'my-tournaments', component: () => import('@/pages/tournaments/MyTournamentsPage.vue'), meta: { requiresAuth: true, title: 'Os meus torneios' } },
    { path: '/wallet', name: 'wallet', component: () => import('@/pages/wallet/WalletPage.vue'), meta: { requiresAuth: true, title: 'Carteira' } },
    { path: '/history', name: 'history', component: () => import('@/pages/history/HistoryPage.vue'), meta: { requiresAuth: true, title: 'Histórico' } },
    { path: '/games/:id', name: 'game-detail', component: () => import('@/pages/games/GameDetailPage.vue'), meta: { title: 'Jogo' } },
    { path: '/profile', name: 'profile', component: () => import('@/pages/profile/ProfilePage.vue'), meta: { requiresAuth: true, title: 'Perfil' } },
    { path: '/forbidden', name: 'forbidden', component: () => import('@/pages/errors/ForbiddenPage.vue'), meta: { title: 'Acesso negado' } },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/pages/errors/NotFoundPage.vue'), meta: { title: 'Página não encontrada' } },
  ],
})

let _firstRoute = true

router.beforeEach(async (to) => {
  const authStore = useAuthStore()

  if (_firstRoute) {
    _firstRoute = false
    authStore.reloadLocalToken()
    await authStore.loadCurrentUser()
  }

  if (to.meta.requiresAuth && !authStore.isLoggedIn) {
    toast.error('É necessário iniciar sessão para aceder a esta página.')
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  document.title = to.meta?.title ? `${to.meta.title} · Checkers` : 'Checkers'

  return true
})

export default router
