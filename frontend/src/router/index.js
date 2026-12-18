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
    { path: '/games/lobby', name: 'game-lobby', component: () => import('@/pages/games/GameLobbyPage.vue'), meta: { title: 'Jogar' } },
    { path: '/games/bot', name: 'bot-game', component: () => import('@/pages/games/BotGamePage.vue'), meta: { title: 'Contra bot' } },
    { path: '/games/ranked', name: 'ranked-queue', component: () => import('@/pages/games/RankedQueuePage.vue'), meta: { requiresAuth: true, title: 'Competitivo' } },
    { path: '/games/live', name: 'live-games', component: () => import('@/pages/games/LiveGamesPage.vue'), meta: { title: 'Ao vivo' } },
    { path: '/games/:id/watch', name: 'watch-game', component: () => import('@/pages/games/WatchGamePage.vue'), meta: { title: 'Assistir' } },
    { path: '/games/history/:id', name: 'game-detail', component: () => import('@/pages/games/GameDetailPage.vue'), meta: { title: 'Jogo' } },
    { path: '/games/:id', name: 'live-game', component: () => import('@/pages/games/LiveGamePage.vue'), meta: { title: 'Jogo casual' } },
    { path: '/profile', name: 'profile', component: () => import('@/pages/profile/ProfilePage.vue'), meta: { requiresAuth: true, title: 'Perfil' } },
    { path: '/forbidden', name: 'forbidden', component: () => import('@/pages/errors/ForbiddenPage.vue'), meta: { title: 'Acesso negado' } },
    {
      path: '/admin',
      component: () => import('@/layouts/AdminLayout.vue'),
      meta: { requiresAuth: true, requiresRole: 'admin' },
      children: [
        { path: '', name: 'admin-dashboard', component: () => import('@/pages/admin/AdminDashboardPage.vue'), meta: { title: 'Administração' } },
        { path: 'users', name: 'admin-users', component: () => import('@/pages/admin/AdminUsersPage.vue'), meta: { title: 'Utilizadores' } },
        { path: 'users/:id', name: 'admin-user-detail', component: () => import('@/pages/admin/AdminUserDetailPage.vue'), meta: { title: 'Detalhe do utilizador' } },
        { path: 'tournaments', name: 'admin-tournaments', component: () => import('@/pages/admin/AdminTournamentsPage.vue'), meta: { title: 'Torneios' } },
        { path: 'tournaments/new', name: 'admin-tournament-create', component: () => import('@/pages/admin/AdminTournamentFormPage.vue'), meta: { title: 'Criar torneio' } },
        { path: 'tournaments/:id/edit', name: 'admin-tournament-edit', component: () => import('@/pages/admin/AdminTournamentFormPage.vue'), meta: { title: 'Editar torneio' } },
        { path: 'settings', name: 'admin-settings', component: () => import('@/pages/admin/AdminSettingsPage.vue'), meta: { title: 'Definições' } },
        { path: 'ledger', name: 'admin-ledger', component: () => import('@/pages/admin/AdminLedgerPage.vue'), meta: { title: 'Livro-razão' } },
        { path: 'logs', name: 'admin-logs', component: () => import('@/pages/admin/AdminLogsPage.vue'), meta: { title: 'Registo de auditoria' } },
      ],
    },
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

  if (to.meta.requiresRole === 'admin' && !authStore.isAdmin) {
    return { name: 'forbidden' }
  }

  document.title = to.meta?.title ? `${to.meta.title} · Damas online` : 'Damas online'

  return true
})

export default router
