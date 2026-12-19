# Progresso de preparação para Kubernetes

## Preparado

- Namespace `dad-group-19` nos YAML fornecidos.
- Imagens iniciais `v1.1`.
- Dockerfiles Laravel, Vue e WebSocket alinhados às portas e runtimes do projeto.
- API em SQLite com uma replica e estratégia Recreate.
- WebSocket em uma replica com estratégia Recreate.
- Estado do WebSocket em `STATE_DIR=/app/data` com utilizador gravável.
- Frontend configurado com `VITE_API_BASE_URL`, `VITE_WS_BASE_URL` e `VITE_WEB_BASE_URL`.
- nginx preparado para fallback SPA de Vue Router.
- Runbook manual em `docs/deploy.md`.

## Ainda manual

- Preencher `APP_KEY` real.
- Preencher o `SERVICE_TOKEN` real igual na API e no WebSocket.
- Construir e publicar as três imagens.
- Aplicar os YAML com `kubectl`.
- Executar a migração e o seeding.
- Verificar os URLs e os fluxos da aplicação.
