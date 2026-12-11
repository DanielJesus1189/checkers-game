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
  PAYPAL: 'Email PayPal',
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

export const apiErrorMessages = {
  insufficient_balance: 'Saldo insuficiente.',
  invalid_credentials: 'Credenciais inválidas.',
  account_blocked: 'Esta conta está bloqueada.',
  forbidden: 'Não tem permissão para realizar esta ação.',
  not_found: 'O recurso pedido não foi encontrado.',
  unauthenticated: 'É necessário iniciar sessão.',
  too_many_requests: 'Demasiados pedidos. Tente novamente mais tarde.',
  validation_error: 'Os dados fornecidos são inválidos.',
  gateway_unavailable: 'O serviço de pagamentos está indisponível.',
  gateway_invalid: 'Os dados de pagamento foram rejeitados.',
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

  if (!error?.response) return 'Não foi possível ligar ao servidor. Verifique a ligação.'
  return error?.message || fallback
}
