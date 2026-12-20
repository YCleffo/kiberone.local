import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

export const sendEmailConfirmationCode = (payload, ...options) =>
    api.post(apiConfig.sendConfirmCodeUser, payload, ...options)
export const confirmStudentEmail = (payload, ...options) =>
    api.post(apiConfig.updateStudentEmail, payload, ...options)
export const resetAccountPassword = (payload, ...options) =>
    api.post(apiConfig.resetAccountPassword, payload, ...options)
export const createStudentLoginLink = (payload, ...options) =>
    api.post(apiConfig.studentLoginLink, payload, ...options)
export const generateParentInvite = (payload, ...options) =>
    api.post(apiConfig.generateInvite, payload, ...options)
export const fetchAuthSessions = (...options) => api.get(apiConfig.authSessionsV1, ...options)
export const requestRevokeOtherSessions = (payload, ...options) =>
    api.post(apiConfig.authRevokeOtherSessionsV1, payload, ...options)
export const fetchTwoFactorStatus = (...options) => api.get(apiConfig.twoFactorStatus, ...options)
export const startTwoFactorSetup = (payload, ...options) =>
    api.post(apiConfig.twoFactorSetup, payload, ...options)
export const confirmTwoFactorSetup = (payload, ...options) =>
    api.post(apiConfig.twoFactorConfirm, payload, ...options)
export const requestDisableTwoFactor = (payload, ...options) =>
    api.post(apiConfig.twoFactorDisable, payload, ...options)

export const revokeAuthSession = (sessionId) =>
    api.delete(`${apiConfig.authSessionsV1}/${sessionId}`)
export const resolvePasswordEndpoint = (actorType) =>
    ({
        parent: apiConfig.updateParentPassword,
        student: apiConfig.updateStudentPassword,
        staff: apiConfig.updatePassword
    })[actorType] || null
export const changeAccountPassword = (endpoint, payload, ...options) =>
    api.post(endpoint, payload, ...options)
