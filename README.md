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

## Modo de desenvolvimento

Requisitos: PHP 8.3+, Composer 2, Node.js 22.18+ e npm. Os comandos abaixo usam
PowerShell e devem ser executados em três terminais separados.

Na primeira execução, copie os ficheiros de ambiente de exemplo sem substituir
configurações locais existentes:

```powershell
if (-not (Test-Path .\api\.env)) { Copy-Item .\api\.env.example .\api\.env }
if (-not (Test-Path .\frontend\.env)) { Copy-Item .\frontend\.env.example .\frontend\.env }
if (-not (Test-Path .\websockets\.env)) { Copy-Item .\websockets\.env.example .\websockets\.env }
```

Gere um token com `php -r "echo bin2hex(random_bytes(32));"` e coloque o mesmo
valor em `SERVICE_TOKEN` nos ficheiros `api/.env` e `websockets/.env`. Não
partilhe nem adicione os ficheiros `.env` ao controlo de versão.

**Laravel API — `http://localhost:8000`**

```powershell
cd .\api
composer install
php artisan key:generate
if (-not (Test-Path .\database\database.sqlite)) { New-Item -ItemType File .\database\database.sqlite | Out-Null }
php artisan migrate --seed
php artisan serve
```

**Vue — abra o URL indicado pelo Vite no terminal (por omissão `http://localhost:5173`)**

```powershell
cd .\frontend
npm install
npm run dev
```

**WebSocket — `http://localhost:3001`**

```powershell
cd .\websockets
npm install
npm run dev
```

Inicie primeiro a API e depois os outros serviços. O projeto configura o
WebSocket para a porta `3001`.

`php artisan migrate --seed` cria as tabelas e os dados de demonstração. Para
reiniciar a base de dados local do zero, use `php artisan migrate:fresh --seed`;
este comando apaga todos os dados atuais.

### Contas de demonstração

Todas as contas usam a password `password`:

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

### Configuração local

Os ficheiros `.env.example` já têm os endereços e portas locais predefinidos:

- API (`api/.env`): `FRONTEND_URL=http://localhost:5173`,
  `DB_CONNECTION=sqlite` e `SERVICE_TOKEN`.
- WebSocket (`websockets/.env`): `PORT=3001`,
  `API_URL=http://localhost:8000/api`, `CORS_ORIGIN=http://localhost:5173`
  e o mesmo `SERVICE_TOKEN` da API.
- Frontend (`frontend/.env`): `VITE_API_BASE_URL=http://localhost:8000/api`,
  `VITE_WS_BASE_URL=http://localhost:3001` e
  `VITE_WEB_BASE_URL=http://localhost:5173`.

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
