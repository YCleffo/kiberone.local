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
    authLinkLoginV1: apiV1Url('/auth/link-login'),
    authLogoutV1: apiV1Url('/auth/logout'),
    authMeV1: apiV1Url('/auth/me'),
    mafiaState: apiV1Url('/mafia'),
    mafiaAction: apiV1Url('/mafia/action'),
    gamesGarticState: (params) => {
        const gameId = Number(params?.game_id ?? 0)
        const query =
            Number.isInteger(gameId) && gameId > 0 ? `?game_id=${gameId}` : ''
        return apiV1Url('/games/gartic') + query
    },
    gamesGarticAction: () => apiV1Url('/games/gartic/action'),
    cpsResults: apiV1Url('/cps-results'),
    deleteCpsResult: (id) => apiV1Url(`/cps-results/${id}`),
    authSessionsV1: apiV1Url('/auth/sessions'),
    authRevokeOtherSessionsV1: apiV1Url('/auth/sessions/revoke-others'),
    privacySettings: apiV1Url('/me/settings'),
    studentTypingResults: apiV1Url('/students/me/typing-results'),
    deleteTypingResult: (id) => apiV1Url(`/students/me/typing-results/${id}`),
    restorePassword: apiV1Url('/auth/restore-password'),
    confirmPasswordReset: apiV1Url('/auth/password-reset/confirm'),

    groups: apiV1Url('/staff/groups'),
    addGroup: apiV1Url('/staff/groups'),
    updateGroup: (id) => apiV1Url(`/staff/groups/${id}`),
    delGroup: (id) => apiV1Url(`/staff/groups/${id}`),
    groupModules: (groupId) => apiV1Url(`/staff/groups/${groupId}/modules`),
    assignGroupModule: (groupId) => apiV1Url(`/staff/groups/${groupId}/modules`),
    activateGroupModule: (id) => apiV1Url(`/staff/group-modules/${id}/activate`),
    completeGroupModule: (id) => apiV1Url(`/staff/group-modules/${id}/complete`),
    deleteGroupModule: (id) => apiV1Url(`/staff/group-modules/${id}`),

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
    studentLoginLink: apiV1Url('/staff/students/login-link'),

    updateUser: apiV1Url('/staff/me/update'),
    updateUserAvatar: apiV1Url('/staff/me/avatar'),
    updatePassword: apiV1Url('/staff/me/password'),
    sendConfirmCode: apiV1Url('/staff/me/email-confirmation'),
    updateEmail: apiV1Url('/staff/me/email'),
    updateUserGroups: apiV1Url('/staff/users/groups'),
    updateUsersRole: apiV1Url('/staff/users/role'),
    saveSettings: apiV1Url('/staff/me/settings'),
    staffList: apiV1Url('/staff/users/staff-list'),
    staffProfile: (id) => apiV1Url(`/staff/users/${id}/profile`),
    staffStudentTypingResults: (id) => apiV1Url(`/staff/students/${id}/typing-results`),
    updateStaff: apiV1Url('/staff/users/update-staff'),
    createStaff: apiV1Url('/staff/users/create-staff'),
    resetStaffPassword: apiV1Url('/staff/users/reset-staff-password'),
    resetAccountPassword: apiV1Url('/staff/users/reset-password'),
    deleteStaff: apiV1Url('/staff/users/delete-staff'),

    modules: apiV1Url('/staff/modules'),
    addModules: apiV1Url('/staff/modules'),
    updateModules: apiV1Url('/staff/modules/update'),

    addTask: apiV1Url('/staff/tasks'),
    loadTask: apiV1Url('/staff/tasks/load'),
    delTask: apiV1Url('/staff/tasks/delete'),
    updateTask: apiV1Url('/staff/tasks/update'),
    getBirthdays: apiV1Url('/staff/tasks/birthdays'),

    attendance: apiV1Url('/staff/attendance'),
    deleteAttendanceRecord: (id) => apiV1Url(`/staff/attendance/${id}`),
    addRestorative: apiV1Url('/staff/attendance/restorative'),
    adminGroups: apiV1Url('/staff/admin-groups'),
    parents: apiV1Url('/staff/parents'),
    parent: (id) => apiV1Url(`/staff/parents/${id}`),
    parentUpdate: (id) => apiV1Url(`/staff/parents/${id}/update`),
    parentStatus: (id) => apiV1Url(`/staff/parents/${id}/status`),
    parentStudents: (id) => apiV1Url(`/staff/parents/${id}/students`),
    parentStudent: (id, studentId) =>
        apiV1Url(`/staff/parents/${id}/students/${studentId}`),
    parentInvites: apiV1Url('/staff/parent-invites'),
    parentInvite: (id) => apiV1Url(`/staff/parent-invites/${id}`),
    revokeParentInvite: (id) => apiV1Url(`/staff/parent-invites/${id}/revoke`),
    staffSearch: apiV1Url('/staff/search'),
    auditEvents: apiV1Url('/staff/audit-events'),

    getAttendanceLoginUser: apiV1Url('/students/me/attendance'),
    updateStudentProfile: apiV1Url('/students/me/update'),
    sendConfirmCodeUser: apiV1Url('/students/me/email-confirmation'),
    updateStudentEmail: apiV1Url('/students/me/email'),
    updateStudentAvatar: apiV1Url('/students/me/avatar'),
    updateStudentPassword: apiV1Url('/students/me/password'),
    updateParentPassword: apiV1Url('/parents/me/password'),
    updateParentProfile: apiV1Url('/parents/me/update'),
    sendConfirmCodeParent: apiV1Url('/parents/me/email-confirmation'),
    updateParentEmail: apiV1Url('/parents/me/email'),
    saveStudentSettings: apiV1Url('/students/me/settings'),

    getChats: apiV1Url('/chats'),
    chatCalls: apiV1Url('/chats/calls'),
    chatCallAction: apiV1Url('/chats/calls/action'),
    addChat: apiV1Url('/chats'),
    deleteChat: apiV1Url('/chats/delete'),
    clearChatHistory: apiV1Url('/chats/history/clear'),
    assignUsersToChat: apiV1Url('/chats/participants'),
    sendMessage: apiV1Url('/chats/messages'),
    updateMessage: (id) => apiV1Url(`/chats/messages/${id}`),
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
    getStudents: apiV1Url('/chat-users'),
    companion: apiV1Url('/chat-users/companion'),
    chatUserProfile: (id) => apiV1Url(`/chat-users/${id}`),
    getLastVisit: apiV1Url('/presence/last-visit'),
    getPresenceBatch: apiV1Url('/presence/batch'),
    updateLastVisit: apiV1Url('/presence/last-visit'),

    parentChildData: apiV1Url('/parents/me/children'),
    parentRegister: apiV1Url('/parents/register'),
    parentFindChild: apiV1Url('/parents/find-child'),
    parentCaptcha: apiV1Url('/parents/captcha'),
    homeworkIndex: apiV1Url('/staff/homeworks'),
    homeworkCreate: apiV1Url('/staff/homeworks'),
    homeworkUpdate: (id) => apiV1Url(`/staff/homeworks/${id}/update`),
    homeworkDelete: (id) => apiV1Url(`/staff/homeworks/${id}`),
    deleteHomeworkSubmission: (id) => apiV1Url(`/staff/homework-submissions/${id}`),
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
