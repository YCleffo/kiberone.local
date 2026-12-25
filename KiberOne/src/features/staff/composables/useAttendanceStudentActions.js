import { computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { ViewStudent, StudentForm } from '@/features/student/public/studentEditor.js'
import LoginLinkModal from '@/features/staff/components/LoginLinkModal.vue'

export function useAttendanceStudentActions() {
    const authStore = useAuthStore()
    const modalStore = useModalStore()
    const errorModalStore = useErrorModalStore()
    const studentDirectoryStore = useStudentDirectoryStore()

    const canGenerateLoginLink = computed(
        () => authStore.account?.actor_type === 'staff' && authStore.account?.isSuperAdmin === true
    )

    const openViewStudent = (student) => {
        if (!student) return
        studentDirectoryStore.setCurrentStudent(student)
        modalStore.openModal(
            `${student.first_name || ''} ${student.last_name || ''}`.trim() + ' | Просмотр',
            ViewStudent,
            { modalClass: 'modal-content--student-profile' }
        )
    }

    const openEditStudent = (student) => {
        if (!student) return
        studentDirectoryStore.setCurrentStudent(student)
        modalStore.openModal(
            `${student.first_name || ''} ${student.last_name || ''}`.trim() + ' | Редактирование',
            StudentForm,
            { mode: 'edit', student }
        )
    }

    const generateStudentLoginLink = async (student) => {
        if (!student || !canGenerateLoginLink.value) return
        const fullName =
            `${student.first_name || ''} ${student.last_name || ''}`.trim() || `ID: ${student.id}`

        try {
            const response = await api.post(
                apiConfig.studentLoginLink,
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
                    studentName: fullName,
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
        }
    }

    return {
        canGenerateLoginLink,
        openViewStudent,
        openEditStudent,
        generateStudentLoginLink
    }
}
