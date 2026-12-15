export const paymentTypes = ['MBWAY', 'PAYPAL', 'IBAN', 'MB', 'VISA']

export const paymentRules = {
  MBWAY: {
    regex: /^9\d{8}$/,
    placeholder: '915785345',
    hint: '9 dígitos começados por 9',
  },
  PAYPAL: {
    regex: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
    placeholder: 'nome@exemplo.com',
    hint: 'Um endereço de e-mail válido',
  },
  IBAN: {
    regex: /^[A-Za-z]{2}\d{23}$/,
    placeholder: 'PT50123456781234567812349',
    hint: '2 letras maiúsculas seguidas de 23 dígitos',
  },
  MB: {
    regex: /^\d{5}-\d{9}$/,
    placeholder: '45634-123456789',
    hint: 'Formato entidade-referência: 5 dígitos - 9 dígitos',
  },
  VISA: {
    regex: /^4\d{15}$/,
    placeholder: '4123456789012345',
    hint: '16 dígitos começados por 4',
  },
}

export const validatePaymentReference = (type, reference) =>
  Boolean(paymentRules[type]?.regex.test(reference.trim()))

export const validatePaymentValue = (value) =>
  Number.isInteger(Number(value)) && Number(value) >= 1 && Number(value) <= 99
