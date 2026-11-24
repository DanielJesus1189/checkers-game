# Checkers — Damas portuguesas online

Plataforma distribuída de Damas portuguesas (DAD 2026/27), baseada no
`Lab 05 - Multiplayer WebSockets`.

## Arquitetura

```text
frontend/ -> API REST Laravel via axios
frontend/ -> tempo real via Socket.IO
websockets/ -> valida os Sanctum tokens contra api/
websockets/ -> importa packages/checkers-engine/
api/ -> SQLite, Sanctum, regras económicas e dados persistentes
```

- Laravel 13, PHP >= 8.3, SQLite, Sanctum, Pest 5, Pint and Laravel Boost.
- Vue 3.5, Vite 8, Pinia 4, Vue Router 5, Tailwind 4, shadcn-vue, vue-sonner.
- Node.js >= 22.18, Socket.IO 4.8, ES modules.
- O servidor WebSocket é a autoridade do jogo.
- Dinheiro e rank só são alterados pela API em transações atómicas e idempotentes.
- O pacote `packages/checkers-engine/` é importado via dependências `file:`.

## Estrutura

```text
api/                  Laravel REST API
websockets/           servidor Socket.IO
frontend/             SPA Vue
packages/checkers-engine/  motor ESM partilhado
docs/                 decisões, contratos e progresso
.agents/skills/       instruções específicas do projeto
setup-agent-links.sh  cria ligações para agentes
setup-agent-links.ps1 versão PowerShell
base/                 Lab 05 temporário; removido no fim da migração
```

## Portas locais

| Componente | Porta |
|---|---:|
| API Laravel | 8000 |
| Socket.IO | 3001 |
| Frontend Vite | 5173 |

## Arranque

### API

```powershell
cd api
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite -Force
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Contas de demonstração: `test@example.com` / `password` e
`admin@example.com` / `password`.

### WebSocket

```powershell
cd websockets
npm install
Copy-Item .env.example .env
npm run dev
```

### Frontend

```powershell
cd frontend
npm install
Copy-Item .env.example .env
npm run dev
```

## Motor partilhado

```text
websockets/package.json: "@checkers/engine": "file:../packages/checkers-engine"
frontend/package.json:   "@checkers/engine": "file:../packages/checkers-engine"
```

```powershell
npm test --prefix packages/checkers-engine
```

## Variáveis

- API: `.env.example` — `FRONTEND_URL`, `CHECKERS_GATEWAY_URL`,
  `CHECKERS_EXCHANGE_RATE`, `CHECKERS_FEE_PERCENT`, `SERVICE_TOKEN`,
  `DB_JOURNAL_MODE=WAL`.
- WebSocket: `.env.example` — `PORT=3001`, `API_URL`, `CORS_ORIGIN`,
  `SERVICE_TOKEN`.
- Frontend: `.env.example` — `VITE_API_URL`, `VITE_WS_URL`.

## Verificação

```powershell
cd api
php artisan test --compact
vendor/bin/pint --dirty --format agent

cd ../websockets
npm run lint
npm test
npm run dev

cd ../frontend
npm run lint
npm run build
```
