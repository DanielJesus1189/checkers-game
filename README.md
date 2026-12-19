# Checkers — Damas portuguesas online

Plataforma distribuída de Damas portuguesas (DAD 2026/27)

## Arquitetura

```text
frontend/ -> API REST Laravel via axios
frontend/ -> tempo real via Socket.IO
websockets/ -> valida os Sanctum tokens contra api/
api/ -> SQLite, Sanctum, regras económicas e dados persistentes
```

- Laravel 13, PHP >= 8.3, SQLite, Sanctum, Pest 5, Pint e Laravel Boost.
- Vue 3.5, Vite 8, Pinia 4, Vue Router 5, Tailwind 4, shadcn-vue, vue-sonner.
- Node.js >= 22.18, Socket.IO 4.8, ES modules.
- O servidor WebSocket é a autoridade do jogo.
- Dinheiro e rank só são alterados pela API em transações atómicas e idempotentes.
- A única regraset de Damas portuguesas está hardcoded em
  `websockets/state/game.js` e é aplicada pelo servidor WebSocket; 

## Estrutura

```text
api/                  Laravel REST API
websockets/           servidor Socket.IO e regras em state/game.js
frontend/             SPA Vue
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
php artisan storage:link
composer run dev
```

Contas de demonstração (todas usam a password `password`):

- Utilizador de teste: `test@example.com`
- Admin: `admin@example.com`
- Jogadores: `ana.silva@example.com`, `bruno.costa@example.com`,
  `carla.sousa@example.com`, `diogo.martins@example.com`,
  `elisa.ferreira@example.com`, `filipe.almeida@example.com`,
  `gabriela.pinto@example.com`, `hugo.rodrigues@example.com`,
  `ines.carvalho@example.com`, `joao.ribeiro@example.com`,
  `katia.lopes@example.com`, `luis.gomes@example.com`,
  `maria.teixeira@example.com`, `nuno.moreira@example.com`,
  `olga.fernandes@example.com`, `pedro.santos@example.com`,
  `rita.nunes@example.com`, `tiago.oliveira@example.com` e
  `vera.correia@example.com`.
- Conta bloqueada para testes: `blocked@example.com` (não pode iniciar sessão).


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
npm run build
npm run dev
```

## Variáveis

- API: `.env.example` — `FRONTEND_URL`, `CHECKERS_GATEWAY_URL`,
  `CHECKERS_EXCHANGE_RATE`, `CHECKERS_FEE_PERCENT`, `SERVICE_TOKEN`,
  `DB_JOURNAL_MODE=WAL`.
- WebSocket: `.env.example` — `PORT=3001`, `API_URL` (inclui `/api`);
  `CORS_ORIGIN`; `SERVICE_TOKEN`; opcionais `GAME_CLOCK_SECONDS`,
  `RECONNECT_GRACE_SECONDS`, `DRAW_AGREEMENT_POLICY`, `DRAW_OFFER_COOLDOWN_MS`,
  `RESULT_RETENTION_MS`, `PERSISTENCE_ATTEMPTS`, `PERSISTENCE_RETRY_DELAY_MS`,
  `API_TIMEOUT_MS`. `API_BASE_URL` continua aceite como alternativa.
- Frontend: `.env.example` — `VITE_API_BASE_URL` (inclui `/api`),
  `VITE_WS_BASE_URL`, `VITE_WEB_BASE_URL`.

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

## Implantação no cluster Kubernetes

O ficheiro [docs/deploy.md](docs/deploy.md) contém o runbook completo para o grupo 19.
Os ficheiros em `deployment/` estão preparados para a versão inicial `v1.1`.
Os valores reais de `APP_KEY` e `SERVICE_TOKEN` devem ser criados manualmente.
Não devem ser escritos nos ficheiros commitados nem fornecidos por Kubernetes Secrets.
