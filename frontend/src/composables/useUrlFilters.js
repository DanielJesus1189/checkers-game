import { reactive, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const queryValue = (value) => {
  if (typeof value === 'string') return value
  if (Array.isArray(value)) return typeof value[0] === 'string' ? value[0] : ''
  return ''
}

export const useUrlFilters = (defaults) => {
  const route = useRoute()
  const router = useRouter()
  const filters = reactive({ ...defaults })

  const syncFromUrl = () => {
    Object.keys(defaults).forEach((key) => {
      filters[key] = queryValue(route.query[key]) || defaults[key]
    })
  }

  const syncToUrl = async (extraQuery = {}) => {
    const query = { ...route.query }
    Object.keys(defaults).forEach((key) => {
      const value = String(filters[key] ?? '').trim()
      if (value) query[key] = value
      else delete query[key]
    })
    Object.entries(extraQuery).forEach(([key, value]) => {
      if (value === undefined || value === null || value === '') delete query[key]
      else query[key] = String(value)
    })
    await router.replace({ query })
  }

  syncFromUrl()
  watch(() => route.query, syncFromUrl, { deep: true })

  return { filters, syncToUrl }
}
