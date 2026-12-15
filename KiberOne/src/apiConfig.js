import { sharedHosting } from '@/app/sharedHosting.js'

const rawApiBaseUrl = sharedHosting
    ? `${globalThis.location.origin}/backend`
    : import.meta.env.VITE_API_BASE_URL || ''
export const API_BASE_URL = rawApiBaseUrl.replace(/\/+$/, '')

const apiUrl = (path) => `${API_BASE_URL}${path}`
const apiV1Url = (path) => apiUrl(`/api/v1${path}`)

export default {
    base: API_BASE_URL,
    authLoginV1: apiV1Url('/auth/login'),
    authLogoutV1: apiV1Url('/auth/logout'),
    authLogoutAllV1: apiV1Url('/auth/logout-all'),
    authMeV1: apiV1Url('/auth/me'),
    authSessionsV1: apiV1Url('/auth/sessions'),
    authRevokeOtherSessionsV1: apiV1Url('/auth/sessions/revoke-others'),
    privacySettings: apiV1Url('/me/settings'),
    studentTypingResults: apiV1Url('/students/me/typing-results'),
    login: apiV1Url('/auth/login'),
    parentLogin: apiV1Url('/auth/login'),
    restorePassword: apiV1Url('/auth/restore-password'),
    confirmPasswordReset: apiV1Url('/auth/password-reset/confirm'),
    logout: apiV1Url('/auth/logout'),

    groups: apiV1Url('/staff/groups'),
    addGroup: apiV1Url('/staff/groups'),
    updateGroup: (id) => apiV1Url(`/staff/groups/${id}`),
    delGroup: (id) => apiV1Url(`/staff/groups/${id}`),
    assignStudentsToGroup: apiV1Url('/staff/groups/assign-students'),
    transferStudent: apiV1Url('/staff/students/transfer'),
    groupModules: (groupId) => apiV1Url(`/staff/groups/${groupId}/modules`),
    assignGroupModule: (groupId) => apiV1Url(`/staff/groups/${groupId}/modules`),
    activateGroupModule: (id) => apiV1Url(`/staff/group-modules/${id}/activate`),
    completeGroupModule: (id) => apiV1Url(`/staff/group-modules/${id}/complete`),
    updateGroupModule: (id) => apiV1Url(`/staff/group-modules/${id}`),

    groupModuleLessons: (groupModuleId) =>
        apiV1Url(`/staff/group-modules/${groupModuleId}/lessons`),
    createGroupModuleLesson: (groupModuleId) =>
        apiV1Url(`/staff/group-modules/${groupModuleId}/lessons`),
    groupLessons: (groupId) => apiV1Url(`/staff/groups/${groupId}/lessons`),
    lessons: apiV1Url('/staff/lessons'),
    createLesson: apiV1Url('/staff/lessons'),
    lessonDetails: (id) => apiV1Url(`/staff/lessons/${id}`),
    updateLesson: (id) => apiV1Url(`/staff/lessons/${id}`),
    deleteLesson: (id) => apiV1Url(`/staff/lessons/${id}`),
    lessonAttendance: (id) => apiV1Url(`/staff/lessons/${id}/attendance`),
    saveLessonAttendance: (id) => apiV1Url(`/staff/lessons/${id}/attendance`),

    users: apiV1Url('/staff/users'),
    addStudent: apiV1Url('/staff/students'),
    updateStudent: apiV1Url('/staff/students/update'),
    delStudent: apiV1Url('/staff/students/delete'),
    generateInvite: apiV1Url('/staff/students/generate-invite'),

    updateUser: apiV1Url('/staff/me/update'),
    updateUserAvatar: apiV1Url('/staff/me/avatar'),
    updatePassword: apiV1Url('/staff/me/password'),
    sendConfirmCode: apiV1Url('/staff/me/email-confirmation'),
    updateEmail: apiV1Url('/staff/me/email'),
    updateUsersGroups: apiV1Url('/staff/users/groups'),
    updateUserGroups: apiV1Url('/staff/users/groups'),
    updateUsersRole: apiV1Url('/staff/users/role'),
    saveSettings: apiV1Url('/staff/me/settings'),
    staffList: apiV1Url('/staff/users/staff-list'),
    staffProfile: (id) => apiV1Url(`/staff/users/${id}/profile`),
    updateStaff: apiV1Url('/staff/users/update-staff'),
    resetStaffPassword: apiV1Url('/staff/users/reset-staff-password'),
    resetAccountPassword: apiV1Url('/staff/users/reset-password'),
    deleteStaff: apiV1Url('/staff/users/delete-staff'),

    modules: apiV1Url('/staff/modules'),
    addModules: apiV1Url('/staff/modules'),
    updateModules: apiV1Url('/staff/modules/update'),
    delModules: apiV1Url('/staff/modules/delete'),

    addTask: apiV1Url('/staff/tasks'),
    loadTask: apiV1Url('/staff/tasks/load'),
    delTask: apiV1Url('/staff/tasks/delete'),
    updateTask: apiV1Url('/staff/tasks/update'),
    getBirthdays: apiV1Url('/staff/tasks/birthdays'),

    attendance: apiV1Url('/staff/attendance'),
    getAttendance: apiV1Url('/staff/attendance/by-date'),
    addAttendance: apiV1Url('/staff/attendance'),
    addRestorative: apiV1Url('/staff/attendance/restorative'),
    records: apiV1Url('/staff/attendance/records'),
    recordsSelect: apiV1Url('/staff/attendance/records/select'),
    adminGroups: apiV1Url('/staff/admin-groups'),
    trainers: apiV1Url('/staff/trainers'),
    staffSearch: apiV1Url('/staff/search'),
    auditEvents: apiV1Url('/staff/audit-events'),
    auditEventDetail: (id) => apiV1Url(`/staff/audit-events/${id}`),

    getAttendanceLoginUser: apiV1Url('/students/me/attendance'),
    updateStudentProfile: apiV1Url('/students/me/update'),
    sendConfirmCodeUser: apiV1Url('/students/me/email-confirmation'),
    updateStudentEmail: apiV1Url('/students/me/email'),
    updateStudentAvatar: apiV1Url('/students/me/avatar'),
    updateStudentPassword: apiV1Url('/students/me/password'),
    updateParentPassword: apiV1Url('/parents/me/password'),
    saveStudentSettings: apiV1Url('/students/me/settings'),

    getChats: apiV1Url('/chats'),
    addChat: apiV1Url('/chats'),
    deleteChat: apiV1Url('/chats/delete'),
    clearChatHistory: apiV1Url('/chats/history/clear'),
    assignUsersToChat: apiV1Url('/chats/participants'),
    sendMessage: apiV1Url('/chats/messages'),
    getMessages: apiV1Url('/chats/messages'),
    getMessagesBefore: apiV1Url('/chats/messages/before'),
    getMessagesAfter: apiV1Url('/chats/messages/after'),
    getMessageContext: apiV1Url('/chats/messages/context'),
    deleteMessages: apiV1Url('/chats/messages/delete'),
    markAsRead: apiV1Url('/chats/messages/read'),
    getLastMessage: apiV1Url('/chats/messages/last'),
    searchChatMedia: apiV1Url('/chats/media/search'),
    uploadChatMessageFile: apiV1Url('/chat-files'),
    deleteChatMessageFile: apiV1Url('/chat-files/delete'),
    uploadChatIcon: apiV1Url('/chat-icons'),
    getSudents: apiV1Url('/chat-users'),
    companion: apiV1Url('/chat-users/companion'),
    chatUserProfile: (id) => apiV1Url(`/chat-users/${id}`),
    getLastVisit: apiV1Url('/presence/last-visit'),
    updateLastVisit: apiV1Url('/presence/last-visit'),

    parentChildData: apiV1Url('/parents/me/children'),
    parentRegister: apiV1Url('/parents/register'),
    parentFindChild: apiV1Url('/parents/find-child'),
    parentCaptcha: apiV1Url('/parents/captcha'),
    homeworkIndex: apiV1Url('/staff/homeworks'),
    homeworkCreate: apiV1Url('/staff/homeworks'),
    lessonHomeworkCreate: (lessonId) => apiV1Url(`/staff/lessons/${lessonId}/homeworks`),
    homeworkDelete: (id) => apiV1Url(`/staff/homeworks/${id}`),
    homeworkSubmissions: (homeworkId) => apiV1Url(`/staff/homeworks/${homeworkId}/submissions`),
    homeworkGrade: (submissionId) => apiV1Url(`/staff/homework-submissions/${submissionId}`),
    homeworkIndexStudent: apiV1Url('/students/me/homeworks'),
    homeworkIndexParent: apiV1Url('/parents/me/children/homeworks'),
    homeworkSubmit: (assignmentId) =>
        apiV1Url(
            assignmentId
                ? `/students/me/homework-assignments/${assignmentId}/submission`
                : '/students/me/homeworks/submit'
        ),
    notifications: apiV1Url('/staff/notifications'),
    readNotification: apiV1Url('/staff/notifications/read'),
    notificationsUser: apiV1Url('/notifications'),
    readNotificationUser: apiV1Url('/notifications/read'),

    progressStudent: apiV1Url('/students/me/progress'),
    progressParent: (studentId) => apiV1Url(`/parents/me/children/${studentId}/progress`),
    progressParentQuery: apiV1Url('/parents/me/children/progress'),

    staffReports: apiV1Url('/staff/reports'),
    bulkStudentsExport: apiV1Url('/staff/bulk/students/export'),
    bulkGroupsExport: apiV1Url('/staff/bulk/groups/export'),
    bulkStudentsImport: apiV1Url('/staff/bulk/students/import'),
    bulkGroupsImport: apiV1Url('/staff/bulk/groups/import'),
    bulkResetPasswords: apiV1Url('/staff/bulk/reset-passwords'),

    twoFactorStatus: apiV1Url('/staff/me/2fa/status'),
    twoFactorSetup: apiV1Url('/staff/me/2fa/setup'),
    twoFactorConfirm: apiV1Url('/staff/me/2fa/confirm'),
    twoFactorDisable: apiV1Url('/staff/me/2fa/disable'),

    lessonReschedule: (id) => apiV1Url(`/staff/lessons/${id}/reschedule`),
    cancelLessonsBatch: apiV1Url('/staff/lessons/cancel-batch')
}
