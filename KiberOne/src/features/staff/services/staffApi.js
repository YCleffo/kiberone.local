import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'

export const fetchStaffProfile = (staffId, ...options) =>
    api.get(apiConfig.staffProfile(staffId), ...options)
export const fetchStudentTypingResults = (studentId, ...options) =>
    api.get(apiConfig.staffStudentTypingResults(studentId), ...options)
export const fetchLessonDetails = (lessonId, ...options) =>
    api.get(apiConfig.lessonDetails(lessonId), ...options)
export const fetchStaffReports = (...options) => api.get(apiConfig.staffReports, ...options)
export const createStaff = (payload, ...options) =>
    api.post(apiConfig.createStaff, payload, ...options)
export const updateStaff = (payload, ...options) =>
    api.post(apiConfig.updateStaff, payload, ...options)
export const updateStaffGroups = (payload, ...options) =>
    api.post(apiConfig.updateUserGroups, payload, ...options)
export const resetStaffPassword = (payload, ...options) =>
    api.post(apiConfig.resetStaffPassword, payload, ...options)
export const fetchStaffList = (...options) => api.get(apiConfig.staffList, ...options)
export const fetchAdminGroups = (payload, ...options) =>
    api.post(apiConfig.adminGroups, payload, ...options)
export const fetchUsers = (...options) => api.get(apiConfig.users, ...options)
export const deleteStaff = (...options) => api.delete(apiConfig.deleteStaff, ...options)
export const bulkResetPasswords = (payload, ...options) =>
    api.post(apiConfig.bulkResetPasswords, payload, ...options)

export const downloadBulkData = (type, ...options) =>
    api.get(
        type === 'students' ? apiConfig.bulkStudentsExport : apiConfig.bulkGroupsExport,
        ...options
    )
export const importBulkData = (type, payload, ...options) =>
    api.post(
        type === 'students' ? apiConfig.bulkStudentsImport : apiConfig.bulkGroupsImport,
        payload,
        ...options
    )
