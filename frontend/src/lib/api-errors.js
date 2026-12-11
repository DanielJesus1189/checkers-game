import { messageForError } from './labels'

export const getFieldErrors = (error) => {
  const errors = error?.response?.data?.errors
  if (!errors || typeof errors !== 'object') return {}

  return Object.fromEntries(
    Object.entries(errors).map(([field, messages]) => [
      field,
      Array.isArray(messages) ? messages.join(' ') : String(messages),
    ]),
  )
}

export const getErrorMessage = (error, fallback = 'Ocorreu um erro.') =>
  messageForError(error, fallback)
