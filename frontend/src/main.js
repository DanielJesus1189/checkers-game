import { createApp } from 'vue'
import { io } from 'socket.io-client'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'

const appSettings = {
  webSocketBaseUrl: import.meta.env.VITE_WS_BASE_URL ?? 'http://localhost:3001',
  apiBaseUrl: import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api',
  webBaseUrl: import.meta.env.VITE_WEB_BASE_URL ?? 'http://localhost:8000',
}

const app = createApp(App)

const socket = io(appSettings.webSocketBaseUrl, {
  transports: ['websocket'],
  auth: {
    token: sessionStorage.getItem('token') || null,
    guestKey: sessionStorage.getItem('checkers.guestKey') || null,
  },
})

app.provide('socket', socket)
app.provide('appSettings', appSettings)

app.use(createPinia())
app.use(router)
app.mount('#app')
