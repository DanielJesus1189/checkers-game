# Implantação no Kubernetes da escola

Este runbook prepara o Checkers no namespace `dad-group-19`, com imagens `v1.1`.
Todos os comandos desta página são executados por si. Nenhum é executado automaticamente.

## 1. Pré-requisitos

- Ligue-se à rede da escola ou à VPN.
- Instale Docker e `kubectl`.
- Coloque o ficheiro kubeconfig em `~/.kube/config`.
- Configure o Docker para aceitar o registry HTTP inseguro:

  ```text
  registry-172.22.21.115.sslip.io
  ```

- Teste o acesso ao cluster:

  ```powershell
  kubectl get pods
  ```

## 2. Criar os segredos

1. Gere uma chave Laravel:

   ```powershell
   cd api
   php artisan key:generate --show
   ```

2. Gere um token partilhado longo:

   ```powershell
   php -r "echo bin2hex(random_bytes(32));"
   ```

3. Coloque a chave Laravel em `api/.env.production` no campo `APP_KEY`, substituindo
   `base64:CHANGE_ME`.
4. Coloque o mesmo `SERVICE_TOKEN` em `api/.env.production` e substitua
   `SERVICE_TOKEN=CHANGE_ME` no DockerfileWS antes da construção.
5. Mantenha os valores reais fora do controlo de versão. O tutorial não usa Kubernetes Secrets.

## 3. Construir e publicar as imagens

Execute a partir da raiz do projeto.

```powershell
docker build --platform linux/amd64 `
  -f deployment/DockerfileLaravel `
  -t registry-172.22.21.115.sslip.io/dad-group-19/api:v1.1 `
  ./api

docker build --platform linux/amd64 `
  -f deployment/DockerfileVue `
  -t registry-172.22.21.115.sslip.io/dad-group-19/web:v1.1 `
  ./frontend

docker build --platform linux/amd64 `
  -f deployment/DockerfileWS `
  -t registry-172.22.21.115.sslip.io/dad-group-19/ws:v1.1 `
  ./websockets
```

Publique-as:

```powershell
docker push registry-172.22.21.115.sslip.io/dad-group-19/api:v1.1
docker push registry-172.22.21.115.sslip.io/dad-group-19/web:v1.1
docker push registry-172.22.21.115.sslip.io/dad-group-19/ws:v1.1
```

## 4. Aplicar os recursos Kubernetes

```powershell
kubectl apply -f deployment/
kubectl -n dad-group-19 get pods
kubectl -n dad-group-19 rollout status deployment/laravel-app
kubectl -n dad-group-19 rollout status deployment/vue-app
kubectl -n dad-group-19 rollout status deployment/websocket-server
```

Os pods devem apresentar `READY 1/1`. Os exemplos em
`deployment/extra_examples/` não são aplicados pelo comando anterior.

## 5. Criar e semear a base de dados SQLite

Esta estratégia usa SQLite dentro do container. Os dados são apagados quando o pod
de Laravel é substituído. Antes de executar esta etapa, confirme que o pod
`laravel-app` está Ready.

```powershell
kubectl -n dad-group-19 get pods -l app=laravel-app
kubectl -n dad-group-19 exec deployment/laravel-app -- php artisan migrate:fresh --seed --force
```

`migrate:fresh` apaga todos os dados existentes. Repita-o depois de substituir o
pod da API para criar novamente as tabelas e os utilizadores de demonstração.

Para servir fotos carregadas, o image prepara o link `public/storage` durante o build.

## 6. Verificação funcional

Confirme os três URLs públicos:

- Web: http://web-dad-group-19-172.22.21.253.sslip.io
- API: http://api-dad-group-19-172.22.21.253.sslip.io
- WebSocket: http://ws-dad-group-19-172.22.21.253.sslip.io

Teste:

- A página web carrega e `/games/123` recarrega sem 404.
- Páginas públicas e classificação estão disponíveis como convidado.
- Login com `admin@example.com` e com um jogador de demonstração; ambos usam a password `password`.
- Dois navegadores conseguem jogar uma partida casual.
- Uma partida contra o bot inicia e termina.
- A página da carteira mostra o saldo.
- Um depósito é enviado ao gateway externo configurado.
- Páginas de administração são acessíveis apenas ao administrador.
- Inscrição, live bracket e partidas de torneio funcionam em tempo real.

## 7. Reimplantar alterações

1. Aumente a versão nas três imagens e nos três YAML.
2. Reconstrua e publique cada imagem com a nova versão.
3. Execute `kubectl apply -f deployment/`.
4. Reinicie os deployments ou aguarde pelos novos pods:

   ```powershell
   kubectl -n dad-group-19 rollout restart deployment/laravel-app
   kubectl -n dad-group-19 rollout restart deployment/vue-app
   kubectl -n dad-group-19 rollout restart deployment/websocket-server
   ```

Com SQLite no container, semeie novamente após uma nova API pod:

```powershell
kubectl -n dad-group-19 exec deployment/laravel-app -- php artisan migrate:fresh --seed --force
```

## 8. Ler logs

```powershell
kubectl -n dad-group-19 logs deployment/laravel-app
kubectl -n dad-group-19 logs deployment/vue-app
kubectl -n dad-group-19 logs deployment/websocket-server
```

## 9. Resolução de problemas

| Sintoma | Verificação |
|---|---|
| Erros CORS | Confirme `FRONTEND_URL` no pod da API e o origin do frontend. |
| WebSocket não liga | Confirme porta 3001, host `ws-dad-group-19-...`, ingress WebSocket e `API_URL=http://laravel-app:80/api`. |
| Ingress devolve 502 | Confirme o Service e o `targetPort` da aplicação; consulte os logs do pod. |
| `database is locked` | Confirme uma única replica da API e `DB_BUSY_TIMEOUT=5000`. |
| `no such table` | Execute novamente `migrate:fresh --seed --force`. |
| Pod pendente | Consulte `kubectl describe pod` e os recursos/prioridade disponíveis. |
| Erro de image pull | Confirme o nome, a versão e o acesso HTTP inseguro ao registry. |
| Porta incorreta | API 80, Web 80 e WebSocket 3001. |
| Versão não atualiza | Verifique que todas as imagens e YAML usam o mesmo `vVERSION` novo. |

