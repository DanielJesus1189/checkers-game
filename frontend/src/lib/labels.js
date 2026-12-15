export const gameTypeLabels = {
  C: 'Casual',
  R: 'Competitivo',
  B: 'Bot',
  T: 'Torneio',
}

export const gameStatusLabels = {
  PE: 'Pendente',
  PL: 'A decorrer',
  E: 'Terminado',
  I: 'Interrompido',
}

export const gameResultLabels = {
  won: 'Vitória',
  lost: 'Derrota',
  draw: 'Empate',
}

export const endReasonLabels = {
  captured: 'Todas as peças capturadas',
  blocked: 'Sem jogadas legais',
  resigned: 'Desistência',
  timeout: 'Tempo esgotado',
  abandoned: 'Abandono',
  draw_agreed: 'Empate por acordo',
  draw_repetition: 'Empate por repetição',
  draw_20_moves: 'Empate pela regra das 20 jogadas',
  draw_12_move_rule: 'Empate pela regra das 12 jogadas',
}

export const gameSideLabels = {
  white: 'Brancas',
  black: 'Negras',
}

export const liveGameStatusLabels = {
  waiting: 'À espera de adversário',
  playing: 'A decorrer',
  ended: 'Terminado',
}

export const guestLabels = {
  nickname: 'Convidado',
  badge: 'Convidado',
  note: 'Estás a jogar como convidado. Os jogos só ficam guardados no histórico quando participa pelo menos um jogador registado.',
}

export const spectatorLabels = {
  title: 'Ao vivo',
  watching: 'A assistir',
  watch: 'Assistir',
  live: 'Em direto',
  spectator: 'Espectador',
  none: 'Não há jogos em curso',
  noneDescription: 'Quando houver jogos públicos a decorrer, aparecem aqui em tempo real.',
  backToLive: 'Ver mais jogos',
  privateGame: 'Jogo privado',
  privateGameHint: 'Jogos privados não aparecem na lista e não podem ser assistidos.',
  flipBoard: 'Inverter tabuleiro',
  count: (n) => `${n} ${n === 1 ? 'espectador' : 'espectadores'}`,
}

export const tournamentStatusLabels = {
  open: 'Aberto',
  in_progress: 'Em curso',
  finished: 'Terminado',
  cancelled: 'Cancelado',
}

const tournamentSchemeLabels = {
  round1: 'Ronda inicial',
  quarterfinal: 'Quartos de final',
  semifinal: 'Meias-finais',
  champion: 'Campeão',
}

export const tournamentSchemeLabel = (key) => tournamentSchemeLabels[key] ?? key

export const transactionTypeLabels = {
  deposit: 'Depósito',
  withdrawal: 'Levantamento',
  reversal: 'Reversão',
  game_entry: 'Entrada no jogo',
  game_prize: 'Prémio do jogo',
  game_refund: 'Reembolso do jogo',
  tournament_entry: 'Inscrição no torneio',
  tournament_prize: 'Prémio do torneio',
  tournament_refund: 'Reembolso do torneio',
}

export const transactionStatusLabels = {
  pending: 'Pendente',
  completed: 'Concluída',
  failed: 'Falhou',
}

export const adminRoleLabels = {
  A: 'Administrador',
  U: 'Utilizador',
}

export const adminUserStatusLabels = {
  active: 'Ativo',
  blocked: 'Bloqueado',
  deleted: 'Eliminado',
}

export const adminActionLabels = {
  user_blocked: 'Utilizador bloqueado',
  user_unblocked: 'Utilizador desbloqueado',
  user_role_changed: 'Papel do utilizador alterado',
  user_deleted: 'Utilizador eliminado',
  user_restored: 'Utilizador restaurado',
  user_created: 'Utilizador criado',
  user_note_updated: 'Nota interna atualizada',
  settings_updated: 'Definições atualizadas',
}

export const adminTargetTypeLabels = {
  user: 'Utilizador',
  setting: 'Definição',
}

export const paymentTypeLabels = {
  MBWAY: 'MB WAY',
  PAYPAL: 'PayPal',
  IBAN: 'IBAN',
  MB: 'Multibanco',
  VISA: 'Visa',
}

export const paymentReferenceLabels = {
  MBWAY: 'Número de telemóvel',
  PAYPAL: 'E-mail PayPal',
  IBAN: 'IBAN',
  MB: 'Referência Multibanco',
  VISA: 'Número do cartão',
}

export const paymentReferencePlaceholders = {
  MBWAY: '9XXXXXXXX',
  PAYPAL: 'nome@exemplo.com',
  IBAN: 'PT50000000000000000000000',
  MB: '12345-123456789',
  VISA: '4XXXXXXXXXXXXXXX',
}

export const gameErrorMessages = {
  not_joined: 'Ainda não entraste no servidor de jogo.',
  rate_limited: 'Demasiados pedidos. Tenta novamente dentro de instantes.',
  ranked_disabled: 'Os jogos competitivos estão temporariamente indisponíveis.',
  ranked_requires_login: 'Inicia sessão para jogar jogos competitivos.',
  already_queued: 'Já estás na fila competitiva.',
  already_in_game: 'Já tens um jogo ativo.',
  ranked_insufficient_balance: 'Não tens saldo suficiente para a entrada deste jogo.',
  ranked_unavailable: 'Não foi possível iniciar o jogo competitivo. Tenta novamente.',
  ranked_cannot_cancel: 'Os jogos competitivos não podem ser cancelados.',
  blocked: 'Esta conta está bloqueada.',
  invalid_payload: 'Os dados enviados são inválidos.',
  game_not_found: 'Jogo não encontrado.',
  game_not_started: 'O jogo ainda não começou.',
  game_not_available: 'Este jogo já não está disponível.',
  game_over: 'O jogo já terminou.',
  not_a_player: 'Não participas neste jogo.',
  not_your_turn: 'Não é a tua vez de jogar.',
  own_game: 'Não podes entrar no teu próprio jogo.',
  invalid_path: 'O caminho da jogada é inválido.',
  illegal_move: 'Jogada ilegal.',
  capture_mandatory: 'É obrigatório capturar.',
  maximum_capture_required: 'Tens de completar a captura máxima.',
  draw_not_allowed: 'Não é possível propor empate nesta posição.',
  draw_offer_pending: 'Já existe uma proposta de empate pendente.',
  already_player: 'Já participas neste jogo.',
  too_many_spectators: 'Este jogo atingiu o limite de espectadores.',
  too_many_watching: 'Estás a assistir ao número máximo de jogos em simultâneo.',
  server_busy: 'O servidor está ocupado. Tenta novamente dentro de instantes.',
  internal_error: 'Ocorreu um erro inesperado no servidor.',
}

export const gameErrorMessage = (code, fallback = 'Ocorreu um erro no jogo.') =>
  gameErrorMessages[code] || fallback

export const apiErrorMessages = {
  insufficient_balance: 'Saldo insuficiente.',
  idempotency_conflict: 'Esta chave já foi usada com outros dados de pagamento.',
  invalid_credentials: 'Credenciais inválidas.',
  account_blocked: 'Esta conta está bloqueada.',
  forbidden: 'Não tens permissão para realizar esta ação.',
  not_found: 'O recurso pedido não foi encontrado.',
  unauthenticated: 'É necessário iniciar sessão.',
  too_many_requests: 'Demasiados pedidos. Tenta novamente mais tarde.',
  validation_error: 'Os dados fornecidos são inválidos.',
  gateway_unavailable: 'O serviço de pagamentos está indisponível. A transação foi cancelada com segurança.',
  gateway_rejected: 'O serviço de pagamentos rejeitou os dados enviados.',
  payment_outcome_unknown: 'O resultado do pagamento é desconhecido. A transação ficou pendente para reconciliação; não repitas com uma nova chave.',
  game_not_found: 'Jogo não encontrado.',
}

export const errorCodeFromResponse = (error) => {
  const data = error?.response?.data
  return data?.error_code || data?.code || null
}

export const messageForError = (error, fallback = 'Ocorreu um erro.') => {
  const code = errorCodeFromResponse(error)
  if (code && apiErrorMessages[code]) return apiErrorMessages[code]

  const data = error?.response?.data
  if (data?.message) return data.message

  const firstFieldError = Object.values(data?.errors ?? {}).flat()[0]
  if (firstFieldError) return String(firstFieldError)

  if (!error?.response) {
    if (error?.isAxiosError || error?.request) {
      return 'Não foi possível ligar ao servidor. Verifica a ligação.'
    }
    return error?.message || fallback
  }
  return error?.message || fallback
}


export const botLevelLabels = {
  1: 'Fácil',
  2: 'Normal',
}
