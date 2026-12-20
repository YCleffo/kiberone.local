import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

export const uploadChatIcon = (payload, ...options) =>
    api.post(apiConfig.uploadChatIcon, payload, ...options)
export const uploadChatAttachment = (payload, ...options) =>
    api.post(apiConfig.uploadChatMessageFile, payload, ...options)
export const deleteChatAttachment = (payload, ...options) =>
    api.post(apiConfig.deleteChatMessageFile, payload, ...options)
export const fetchChatUserProfile = (userId, ...options) =>
    api.get(apiConfig.chatUserProfile(userId), ...options)
