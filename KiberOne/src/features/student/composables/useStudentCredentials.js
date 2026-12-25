import { createStudentLoginLink, resetAccountPassword } from '@/app/services/accountApi.js'
import { ref, computed } from 'vue'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { TempPasswordModal, LoginLinkModal } from '@/features/staff/public/studentCredentials.js'
import { isAdminRole } from '@/shared/lib/roleLabels.js'
import { isPlaceholderEmail } from '@/shared/lib/email.js'

export function useStudentCredentials({
    authStore,
    modalStore,
    errorModalStore,
    currentStudent,
    currentStudentName
}) {
    const currentStudentIsPlaceholder = computed(() =>
        isPlaceholderEmail(currentStudent.value?.email)
    )
    const canIssueTemporaryPassword = computed(
        () => authStore.account?.actor_type === 'staff' && isAdminRole(authStore.account?.role)
    )
    const canGenerateLoginLink = computed(
        () => authStore.account?.actor_type === 'staff' && authStore.account?.isSuperAdmin === true
    )
    const isIssuingPassword = ref(false)
    const isGeneratingLoginLink = ref(false)
    const generateLoginLink = async () => {
        const student = currentStudent.value
        if (!student?.id || !canGenerateLoginLink.value || isGeneratingLoginLink.value) return
        isGeneratingLoginLink.value = true
        try {
            const response = await createStudentLoginLink(
                { student_id: student.id },
                { suppressErrorModal: true }
            )
            const responseData = response.data || {}
            const payload =
                responseData.data && typeof responseData.data === 'object'
                    ? responseData.data
                    : responseData
            if (responseData.success && payload.url) {
                modalStore.openModal('Ссылка для входа', LoginLinkModal, {
                    studentName: currentStudentName.value,
                    url: payload.url,
                    expiresAt: payload.expires_at || ''
                })
                useToastStore().addToast({ message: 'Ссылка для входа создана' })
                return
            }
            errorModalStore.openErrorModal(
                responseData?.error?.message ||
                    responseData?.message ||
                    'Не удалось создать ссылку для входа.'
            )
        } catch (error) {
            errorModalStore.openErrorModal(
                error?._normalizedMessage ||
                    error?.response?.data?.error?.message ||
                    error?.response?.data?.message ||
                    'Не удалось создать ссылку для входа.'
            )
        } finally {
            isGeneratingLoginLink.value = false
        }
    }
    const executeIssueTemporaryPassword = async () => {
        const student = currentStudent.value
        if (!student?.id) return
        try {
            const response = await resetAccountPassword({
                id: student.id,
                actor_type: 'student'
            })
            const responseData = response.data || {}
            const payload =
                responseData.data && typeof responseData.data === 'object'
                    ? responseData.data
                    : responseData
            if (responseData.success) {
                const tempPassword = payload.tempPassword || responseData.tempPassword
                if (!tempPassword) {
                    errorModalStore.openErrorModal('Не удалось сбросить пароль.')
                    return
                }
                const login =
                    payload.login ||
                    payload.email ||
                    responseData.login ||
                    responseData.email ||
                    student.email ||
                    ''
                const placeholderEmail = Boolean(
                    payload.placeholderEmail ??
                    responseData.placeholderEmail ??
                    isPlaceholderEmail(login)
                )
                modalStore.openModal('Временный пароль', TempPasswordModal, {
                    studentName: currentStudentName.value,
                    login,
                    tempPassword,
                    emailed: Boolean(payload.emailed ?? responseData.emailed),
                    mustChangePassword: Boolean(
                        payload.mustChangePassword ?? responseData.mustChangePassword ?? true
                    ),
                    placeholderEmail,
                    message: payload.message || responseData.message || ''
                })
                useToastStore().addToast({ message: 'Временный пароль выдан' })
                return
            }
            errorModalStore.openErrorModal(
                responseData?.error?.message ||
                    responseData?.message ||
                    'Не удалось сбросить пароль.'
            )
        } catch (error) {
            errorModalStore.openErrorModal(
                error?._normalizedMessage ||
                    error?.response?.data?.error?.message ||
                    error?.response?.data?.message ||
                    'Ошибка при сбросе пароля.'
            )
        }
    }

    const issueTemporaryPassword = async () => {
        if (!currentStudent.value?.id || isIssuingPassword.value) return
        await confirmAction({
            title: 'Выдать временный пароль?',
            variant: 'warning',
            confirmText: 'Выдать пароль',
            message: `Выдать временный пароль ученику ${currentStudentName.value}? Все текущие сессии будут завершены, при входе ученик должен будет сменить временный пароль.`,
            action: async () => {
                if (isIssuingPassword.value) return
                isIssuingPassword.value = true
                try {
                    await executeIssueTemporaryPassword()
                } finally {
                    isIssuingPassword.value = false
                }
            }
        })
    }

    return {
        currentStudentIsPlaceholder,
        canIssueTemporaryPassword,
        canGenerateLoginLink,
        isIssuingPassword,
        isGeneratingLoginLink,
        generateLoginLink,
        issueTemporaryPassword
    }
}
