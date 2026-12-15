# QA manual — Fase 6: frontend base, autenticação e carteira

Todas as contas de demonstração usam a palavra-passe `password`. Consulta os
dados completos em `README.md`.

## Autenticação e sessão

- [ ] Abrir `/register` e criar uma conta com nome, alcunha, e-mail e palavra-passe válidos.
- [ ] Confirmar que o registo inicia sessão e redireciona para `/`.
- [ ] Terminar sessão e iniciar sessão com `test@example.com`.
- [ ] Confirmar a mensagem de erro em linha para e-mail ou palavra-passe incorretos.
- [ ] Tentar iniciar sessão com `blocked@example.com` e confirmar a mensagem de conta bloqueada.
- [ ] Confirmar o redirecionamento para `/403` ou para uma página equivalente após o bloqueio.
- [ ] Repetir rapidamente o início de sessão e confirmar a mensagem `429` traduzida.
- [ ] Abrir anonimamente uma rota protegida e confirmar o redirecionamento para a página de início de sessão, com retorno à rota original.
- [ ] Iniciar sessão e recarregar `/profile` ou `/wallet`; confirmar que a sessão permanece ativa.
- [ ] Terminar sessão e confirmar que o token é removido e o utilizador passa a anónimo.

## Perfil

- [ ] Abrir `/profile` com `test@example.com`.
- [ ] Confirmar nome, alcunha, e-mail, classificação, fotografia e data de adesão.
- [ ] Alterar nome, alcunha e `photo_url`; guardar e confirmar a atualização.
- [ ] Introduzir uma alcunha duplicada e confirmar o erro junto ao campo.
- [ ] Alterar a palavra-passe com a palavra-passe atual `password`.
- [ ] Confirmar o sucesso e iniciar sessão com a nova palavra-passe.
- [ ] Introduzir `wrong-password` como palavra-passe atual e confirmar o erro.

## Carteira

- [ ] Abrir `/wallet` e confirmar saldo, nome/símbolo carregado das definições, taxa de câmbio e equivalente em euros.
- [ ] Confirmar que filtros vazios carregam o histórico paginado.
- [ ] Confirmar os estados de carregamento, vazio e erro, incluindo a opção de tentar novamente.
- [ ] Filtrar por tipo, estado e intervalo de datas.
- [ ] Confirmar que datas inválidas são rejeitadas.
- [ ] Confirmar que montantes, comissão, método, estado, saldo após e referência mascarada aparecem no histórico.
- [ ] Confirmar a apresentação em tabela no computador e em cartões no telemóvel.

## Depósito

- [ ] MB WAY válido: `915785345`, valor de 10 €.
- [ ] PayPal válido: `player@example.com`, valor de 10 €.
- [ ] IBAN válido: `PT50123456781234567812349`, valor de 10 €.
- [ ] Multibanco válido: `45634-123456789`, valor de 10 €.
- [ ] Visa válido: `4123456789012345`, valor de 10 €.
- [ ] Para cada tipo, testar uma referência inválida e confirmar o erro antes de chamar a API.
- [ ] Confirmar a pré-visualização de 10 €: 100 Coins brutos, 90 Coins creditados e 10 Coins de comissão.
- [ ] Confirmar a pré-visualização de 1 €: 10 Coins brutos, 9 Coins creditados e 1 Coin de comissão.
- [ ] Testar valores 0, 100 e 3,5 €; confirmar que são bloqueados antes de chamar a API.
- [ ] Testar as referências rejeitadas pela simulação do gateway: MB WAY `901234567`, PayPal `xx@example.com`, IBAN `XX12345678901234567890123`, Multibanco `92345-123456789` e Visa `4012345678901234`.
- [ ] Testar cada limite de depósito (MB WAY 5 €, PayPal 10 €, IBAN 50 €, Multibanco 20 €, Visa 30 €) no limite e um euro acima.
- [ ] Confirmar uma resposta `422` legível e que o saldo não é alterado indevidamente.
- [ ] Confirmar o erro `503` e a mensagem correta para falha conhecida ou resultado pendente.
- [ ] Simular timeout/erro `5xx`; confirmar estado pendente, mesma chave ao repetir e que o gateway não é chamado novamente.
- [ ] Confirmar que o botão fica desativado enquanto o pedido está em curso.
- [ ] Confirmar que aparece um diálogo de confirmação antes do envio.

## Levantamento

- [ ] Testar as cinco referências válidas com um valor de 9 €.
- [ ] Confirmar a pré-visualização de 9 €: 90 Coins brutos, 100 Coins debitados e 10 Coins de comissão.
- [ ] Confirmar a pré-visualização de 1 €: 10 Coins brutos, 12 Coins debitados e 2 Coins de comissão.
- [ ] Testar cada limite de levantamento (MB WAY 5 €, PayPal 10 €, IBAN 50 €, Multibanco 20 €, Visa 30 €) no limite e um euro acima.
- [ ] Confirmar que saldo insuficiente produz `422` com `errors.balance`.
- [ ] Confirmar que uma reversão fica visível e que o saldo é reposto após uma falha conhecida.
- [ ] Confirmar que uma referência inválida é rejeitada antes do pedido.
- [ ] Simular timeout/erro `5xx`; confirmar que o débito fica pendente e reservado, sem reversão automática.
- [ ] Confirmar o limite de cinco levantamentos por minuto e a resposta `429`.

## Responsividade

- [ ] Confirmar que a navegação abre e fecha no telemóvel.
- [ ] Confirmar que não existe deslocamento horizontal da página.
- [ ] Confirmar que a carteira continua utilizável em ecrãs estreitos.
- [ ] Confirmar que o histórico muda de tabela para cartões no telemóvel.
- [ ] Confirmar que as páginas de início de sessão, registo e perfil permanecem legíveis no telemóvel.

## Fase 7 — Histórico, classificação e torneios

### Histórico e detalhe do jogo

- [ ] Abrir `/history` sem sessão e confirmar o redirecionamento para o início de sessão, regressando ao histórico após autenticar.
- [ ] Confirmar que `/history` apresenta carregamento, estatísticas do perfil, estado vazio, erro e opção para tentar novamente.
- [ ] Filtrar o histórico por tipo, resultado, datas e alcunha/ID do adversário; confirmar que aplicar e limpar filtros atualiza a query string.
- [ ] Recarregar ou partilhar uma URL de histórico filtrada e confirmar que os filtros e a página são restaurados.
- [ ] Confirmar que as estatísticas do cabeçalho vêm do perfil e não apenas da página atual do histórico.
- [ ] Abrir um jogo terminado e confirmar jogadores, classificações antes/depois, resultado, motivo, duração, entrada/prémio e jogadas em duas colunas.
- [ ] Confirmar jogo não terminado, jogo interrompido quando disponível, ID inexistente (`404`) e jogo proibido (`403`).
- [ ] Confirmar que as jogadas respeitam as casas 1–32 e que não é inventado o marcador de captura `x` quando o payload não o fornece.

### Páginas públicas, classificação e perfil

- [ ] Sem autenticação, abrir `/leaderboard`, `/players/{id}`, `/tournaments`, `/tournaments/{id}` e um jogo público terminado.
- [ ] Confirmar que a linha do utilizador autenticado fica realçada na classificação.
- [ ] Usar o cartão «A tua posição» para navegar para a página correta da classificação.
- [ ] Navegar pelas páginas da classificação e validar posições globais, top 3 e estados vazio/erro/tentar novamente.
- [ ] Abrir um perfil público ativo e confirmar fotografia, alcunha, classificação, posição, jogos, vitórias, empates, derrotas e taxa de vitórias.
- [ ] Abrir o perfil do próprio utilizador e confirmar a ligação para edição; confirmar que e-mail e saldo não aparecem.
- [ ] Abrir o perfil de uma conta bloqueada ou apagada e confirmar o estado não encontrado/oculto (`404`).
- [ ] Confirmar que a data de adesão aparece como indisponível nos perfis públicos de terceiros enquanto a API não expuser `created_at`.

### Torneios

- [ ] Filtrar a lista por Aberto, Em curso, Terminado e Cancelado; confirmar participantes/máximo, inscrição, bolsa de prémios e início.
- [ ] Como utilizador anónimo, confirmar que a ligação para iniciar sessão regressa ao detalhe do mesmo torneio.
- [ ] Com saldo suficiente, confirmar o diálogo com o custo exato, a inscrição, o saldo atualizado e a lista de participantes atualizada.
- [ ] Num torneio aberto, cancelar a inscrição e confirmar o diálogo com o reembolso exato, o saldo atualizado e a remoção da inscrição.
- [ ] Com saldo insuficiente, confirmar a ação desativada, a explicação e a ligação para a carteira.
- [ ] Confirmar que a inscrição está desativada num torneio cheio ou não aberto e que a saída está desativada depois do início.
- [ ] Confirmar a tabela do esquema de prémios, os participantes registados, o realce da própria inscrição, o aviso de campeão e o aviso de reembolso num torneio cancelado.
- [ ] Confirmar o quadro, vencedores, estados dos jogos, ligações para jogos quando existe um ID disponível e atualização manual sem polling nem sockets.
- [ ] Validar quadros de 4, 8 e 16 jogadores e estados Aberto, Em curso, Terminado e Cancelado com dados de demonstração adequados.
- [ ] Em `/my-tournaments`, confirmar estado, etapa alcançada, prémio e paginação.
- [ ] Confirmar estados vazios, erros e opção para tentar novamente nas páginas de lista, detalhe e inscrições.

### Responsividade

- [ ] Verificar a navegação e os links condicionais do utilizador numa janela de telemóvel.
- [ ] Confirmar que histórico e classificação apresentam cartões legíveis em vez de tabelas demasiado largas.
- [ ] Confirmar que torneios e perfis permanecem legíveis sem deslocamento horizontal da página.
- [ ] Confirmar que o quadro pode ser deslocado horizontalmente dentro do seu próprio contentor em ecrãs estreitos.

**Limite dos dados semeados atuais:** os seeders criam torneios Abertos, Em curso
e Terminados, mas não criam um torneio Cancelado nem quadros iniciados de 4, 8
e 16 jogadores. O torneio Em curso tem quatro jogadores, mas ainda não tem
quadro; o torneio Terminado não tem participantes nem quadro. Preparar dados
adequados de quadro/cancelamento antes de marcar essas verificações como concluídas.

## Fase 8 — Administração

Usar a conta de administrador indicada em `README.md`. Não deixar a sessão do
administrador aberta ao terminar os testes.

### Acesso e navegação

- [ ] Sem sessão, abrir cada rota `/admin`, `/admin/users`,
  `/admin/users/{id}`, `/admin/tournaments`, `/admin/tournaments/new`,
  `/admin/tournaments/{id}/edit`, `/admin/settings`, `/admin/ledger` e
  `/admin/logs`; confirmar redirecionamento para login e retorno à rota pedida.
- [ ] Como jogador normal, abrir as mesmas rotas; confirmar redirecionamento
  para acesso negado e ausência de qualquer conteúdo administrativo antes do
  redirecionamento.
- [ ] Como administrador, abrir todas as rotas e confirmar a navegação lateral,
  breadcrumbs, realce da secção ativa e menu móvel.
- [ ] Confirmar que «Administração» só aparece na navegação para administradores.

### Painel e utilizadores

- [ ] No painel, testar os períodos de 7, 30 e 90 dias e um intervalo
  personalizado; recarregar e partilhar a URL para confirmar a query.
- [ ] Confirmar totais, estados sem dados/erro, atualizar, classificação,
  vitórias, tipos de jogo e estados dos torneios; confirmar que o painel não
  apresenta séries diárias nem contagens de estados de jogo que a API não fornece.
- [ ] Em utilizadores, testar pesquisa, filtros de papel/estado/eliminado,
  classificação, datas, ordenação, paginação e restauração dos filtros pela URL.
- [ ] Criar um utilizador com dados válidos e testar erros por campo e email ou
  alcunha duplicados. A API atual não atribui o papel enviado na criação.
- [ ] Bloquear outro utilizador com motivo obrigatório; confirmar revogação de
  sessão e que a conta bloqueada perde acesso nas próximas chamadas autenticadas.
- [ ] Desbloquear, alterar papel, eliminar e restaurar uma conta; confirmar o
  diálogo de confirmação, o estado atualizado e a manutenção do histórico após
  eliminação lógica.
- [ ] Tentar bloquear/eliminar/demover o próprio administrador e o último
  administrador ativo; confirmar que a interface impede a ação e que a API
  também a rejeita.
- [ ] Tentar eliminar um utilizador com jogo em curso e outro inscrito num
  torneio ativo; confirmar a mensagem da API e que a conta não é eliminada.
- [ ] Abrir o detalhe de uma conta bloqueada e de uma eliminada; confirmar
  motivo, autor e data do bloqueio, saldo, estatísticas, nota interna,
  movimentos e jogos recentes.

### Torneios e definições

- [ ] Criar torneios de 4, 8 e 16 participantes; testar soma de prémios diferente
  de 100%, valores inválidos, data passada e esquema válido; confirmar
  pré-visualização da bolsa e montantes.
- [ ] Editar um torneio aberto; confirmar que um torneio iniciado não pode ser
  editado.
- [ ] Tentar iniciar com lugares por preencher; confirmar ação desativada e
  explicação. Preencher o torneio de teste e confirmar o início e o quadro.
- [ ] Cancelar um torneio aberto com participantes; confirmar a indicação de
  reembolso e verificar o reembolso efetivo.
- [ ] Alterar definições válidas e inválidas; confirmar limites, erro por campo,
  resumo antigo → novo, diálogo de confirmação e opção para descartar.
- [ ] Depois de guardar definições, confirmar que nome/símbolo da moeda, câmbio
  e taxa competitiva atualizam nas páginas que os usam; confirmar que a comissão
  é editável entre 0 e 99 % e afeta apenas operações futuras.

### Livro-razão e auditoria

- [ ] Filtrar o livro-razão por tipo, estado, utilizador, jogo, torneio,
  intervalo de datas e montante; confirmar totais e paginação.
- [ ] Exportar CSV com filtros e confirmar que só as linhas correspondentes são
  incluídas; verificar acentos, montantes e referências mascaradas.
- [ ] Executar reconciliação com dados coerentes e confirmar estado OK e hora da
  verificação; testar também uma inconsistência preparada em ambiente de teste
  e confirmar ligação ao utilizador.
- [ ] Confirmar que pagamentos pendentes aparecem como requerendo revisão; só
  depois de verificar o gateway, reconciliar com `php artisan payments:reconcile`.
- [ ] Abrir o detalhe de uma transação e seguir ligações para utilizador, jogo
  ou torneio; confirmar que as referências de pagamento aparecem mascaradas.
- [ ] Confirmar que o registo de auditoria mostra ações de utilizadores e
  definições com descrições pt-PT e detalhes anterior → novo, sem controlos de
  edição ou eliminação.
- [ ] Confirmar estados vazios e erros nas páginas administrativas.

### Responsividade e acessibilidade

- [ ] Em ecrã móvel, abrir/fechar a navegação lateral e utilizar formulários,
  tabelas/cartões, confirmações e paginação sem deslocamento horizontal da página.
- [ ] Verificar títulos/descrições dos gráficos, valores legíveis sem hover,
  navegação por teclado, foco visível e estados de carregamento.

**Limitações conhecidas da API (não corrigidas nesta fase):** o endpoint de
estatísticas não fornece séries diárias nem detalhes de torneios; a criação administrativa de utilizadores não aceita
`role`; a API de torneios não regista ações administrativas em `admin_logs` e
o significado das percentagens do esquema de prémios diverge entre validação e
pagamento. A reconciliação não inclui timestamp no payload e o detalhe do
bloqueio devolve o ID do administrador, não o respetivo nome. Validar estes
comportamentos com a API antes de fechar a fase.
