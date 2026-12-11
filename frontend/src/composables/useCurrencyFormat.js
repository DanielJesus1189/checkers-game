const LOCALE = 'pt-PT'

export const useCurrencyFormat = () => {
  const formatInteger = (value) =>
    new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 }).format(Number(value) || 0)

  const formatEuro = (value) =>
    new Intl.NumberFormat(LOCALE, {
      style: 'currency',
      currency: 'EUR',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(Number(value) || 0)

  const formatCoins = (value, currencyName = 'Coins') => {
    const amount = Number(value) || 0
    const abs = Math.abs(amount)
    const label = abs === 1 ? 'Coin' : currencyName
    return `${formatInteger(amount)} ${label}`
  }

  return { formatInteger, formatEuro, formatCoins }
}
