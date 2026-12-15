import { useSettingsStore } from '@/stores/settings'

const LOCALE = 'pt-PT'

export const useCurrencyFormat = () => {
  const settingsStore = useSettingsStore()
  const formatInteger = (value) => {
    let integer = value
    if (typeof integer === 'string' && /^-?\d+$/.test(integer.trim())) {
      const number = Number(integer)
      integer = Number.isSafeInteger(number) ? number : BigInt(integer)
    } else if (typeof integer !== 'bigint') {
      const number = Number(integer)
      integer = Number.isFinite(number) ? Math.trunc(number) : 0
    }

    return new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 }).format(integer)
  }

  const formatEuro = (value) =>
    new Intl.NumberFormat(LOCALE, {
      style: 'currency',
      currency: 'EUR',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(Number(value) || 0)

  const formatCoins = (value, currencyLabel) => {
    const amount = Number(value) || 0
    const name = settingsStore.currencyName
    const label = Math.abs(amount) === 1 && name
      ? (name.endsWith('s') ? name.slice(0, -1) : name)
      : currencyLabel || settingsStore.currencySymbol || name || 'unidades'
    const formatted = formatInteger(value)
    return label ? `${formatted} ${label}` : formatted
  }

  return { formatInteger, formatEuro, formatCoins }
}
