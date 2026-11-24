import { createApp } from 'vue'
import { io } from 'socket.io-client'
import { createPinia } from 'pinia'
import { ENGINE_VERSION } from '@checkers/engine'

import App from './App.vue'
import router from './router'

const API_BASE_URL = `${import.meta.env.VITE_API_URL ?? 'http://localhost:8000'}/api`
const WS_URL = import.meta.env.VITE_WS_URL ?? 'http://localhost:3001'

console.info(`[Checkers] Engine ${ENGINE_VERSION}`)

const app = createApp(App)

const socket = io(WS_URL, {
  transports: ['websocket'],
  auth: {
    token: localStorage.getItem('checkers_auth_token') || null,
  },
})

app.provide('socket', socket)
app.provide('apiBaseURL', API_BASE_URL)

app.use(createPinia())
app.use(router)
app.mount('#app')
