import { reactive } from 'vue'

import { getFieldErrors } from '@/lib/api-errors'

export const useFormErrors = () => {
  const fieldErrors = reactive({})

  const setFieldErrors = (error) => {
    Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
    Object.assign(fieldErrors, getFieldErrors(error))
  }

  const clear = () => {
    Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
  }

  return { fieldErrors, setFieldErrors, clear }
}
