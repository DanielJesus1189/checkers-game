# Handoff — localização pt-PT e Fase 7

## Estado atual

- A implementação da Fase 7 foi reconstruída com base na especificação, nos contratos da API e no código existente; não havia uma versão original commitada para restaurar.
- A interface, mensagens da API/WebSocket e dados de demonstração estão em Português de Portugal. Identificadores técnicos, rotas, campos JSON, enums e eventos mantêm-se inalterados.
- As migrações de moeda e conteúdo de demonstração foram aplicadas à base de dados local, sem a recriar.
- Frontend e WebSocket já estavam ativos. A API respondia em `8000` através de um `php artisan serve` existente; não foi iniciado outro processo `composer run dev` para evitar conflito de porta. A presença de um worker da fila não foi confirmada.

## Alterações relevantes

- Frontend da Fase 7: histórico, detalhe de jogo, classificação, perfis públicos e páginas de torneios, com estados de carregamento/erro e formatação pt-PT.
- Moeda formatada como `1 Coin` / `N Coins`; os valores continuam a vir das definições da API.
- API: locale `pt_PT`, mensagens de validação/erro e conteúdo de demonstração traduzidos; migration reversível para atualizar registos semeados já existentes.
- WebSocket: mensagens visíveis traduzidas; nomes de eventos e códigos de erro preservados.
- README atualizado para `composer run dev` na API e `npm run dev` nos WebSockets e no frontend.
- Checklist manual traduzida em `docs/qa-frontend.md`.

## Verificação

- API: `php artisan test --compact` — 171 testes passaram (908 asserções).
- WebSocket: `npm test` e `npm run lint` passaram.
- Frontend: ESLint sem correção automática, Oxlint em `src` e `npm run build` passaram.
- Browser: home, lista de torneios e detalhe de torneio carregaram; os nomes de demonstração aparecem em pt-PT.
- A versão local de Node é `v24.11.1`, abaixo do requisito declarado pelo frontend (`^22.18.0 || >=24.12.0`); o build passou apesar do aviso de engine.

## Trabalho ainda pendente

- Completar a checklist manual em `docs/qa-frontend.md`: autenticação, perfil, carteira, histórico, classificação, inscrições/saídas e layouts móveis.
- Confirmar os fluxos de saldo insuficiente e os diferentes estados/brackets sem executar ações que alterem dados de demonstração sem necessidade.
- A Fase 7 continua parcialmente aberta até concluir esse QA.

## Cuidados para a continuação

- Não traduzir identificadores técnicos nem alterar contratos da API/WebSocket sem atualizar a documentação correspondente.
- Evitar `Pint --dirty` sem rever o diff de UTF-8: uma execução anterior corrompeu acentos em texto português.
- Não fazer commits automaticamente.
