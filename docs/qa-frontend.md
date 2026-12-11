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

- [ ] Abrir `/wallet` e confirmar saldo, moeda `Coins`, taxa de câmbio e equivalente em euros.
- [ ] Confirmar que filtros vazios carregam o histórico paginado.
- [ ] Confirmar os estados de carregamento, vazio e erro, incluindo a opção de tentar novamente.
- [ ] Filtrar por tipo, estado e intervalo de datas.
- [ ] Confirmar que datas inválidas são rejeitadas.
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
- [ ] Testar as referências rejeitadas pela simulação do gateway: MB WAY `901234567`, PayPal `xx@example.com`, IBAN `XX12345678901234567890123`, Multibanco `92345-123456789` e Visa `4012345678901234`.
- [ ] Confirmar uma resposta `422` legível e que o saldo não é alterado indevidamente.
- [ ] Confirmar o estado `503` ou de ligação indisponível e a possibilidade de tentar novamente.
- [ ] Confirmar que uma repetição após falha de rede conserva a chave de idempotência.
- [ ] Confirmar que o botão fica desativado enquanto o pedido está em curso.
- [ ] Confirmar que aparece um diálogo de confirmação antes do envio.

## Levantamento

- [ ] Testar as cinco referências válidas com um valor de 9 €.
- [ ] Confirmar a pré-visualização de 9 €: 90 Coins brutos, 100 Coins debitados e 10 Coins de comissão.
- [ ] Confirmar a pré-visualização de 1 €: 10 Coins brutos, 12 Coins debitados e 2 Coins de comissão.
- [ ] Confirmar que saldo insuficiente produz `422` com `errors.balance`.
- [ ] Confirmar que uma reversão fica visível e que o saldo é reposto após uma falha conhecida.
- [ ] Confirmar que uma referência inválida é rejeitada antes do pedido.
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
