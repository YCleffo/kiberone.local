import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

export const fetchParentCaptcha = (...options) => api.get(apiConfig.parentCaptcha, ...options)
export const findParentChild = (payload, ...options) =>
    api.post(apiConfig.parentFindChild, payload, ...options)
export const registerParent = (payload, ...options) =>
    api.post(apiConfig.parentRegister, payload, ...options)
