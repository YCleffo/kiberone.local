import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

export const fetchTypingResults = (...options) =>
    api.get(apiConfig.studentTypingResults, ...options)
