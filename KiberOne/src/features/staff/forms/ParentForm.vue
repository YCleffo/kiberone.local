<script setup>
import { computed, onMounted, ref } from 'vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import { ShowPasswordModal } from '@/features/auth/public/credentials.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useParentsStore } from '@/features/staff/stores/parentsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import { ProfileEditorCore } from '@/features/profile/public/profileView.js'
import { withProfileAvatar } from '@/shared/lib/http/profilePayload.js'

const props = defineProps({
    mode: {
        type: String,
        default: '',
        validator: (value) => ['', 'create', 'edit'].includes(value)
    },
    parent: {
        type: Object,
        default: null
    },
    onSave: {
        type: Function,
        default: null
    }
})

const modalStore = useModalStore()
const toastStore = useToastStore()
const errorModalStore = useErrorModalStore()
const parentsStore = useParentsStore()
const studentDirectoryStore = useStudentDirectoryStore()

const effectiveParent = computed(() => props.parent || modalStore.params?.parent || null)
const isEditMode = computed(() => {
    if (props.mode === 'edit') return true
    if (props.mode === 'create') return false
    return Boolean(effectiveParent.value?.id)
})

const statusOptions = [
    { value: 'pending', label: 'Ожидает' },
    { value: 'active', label: 'Активный' },
    { value: 'blocked', label: 'Заблокирован' },
    { value: 'rejected', label: 'Отклонён' }
]

const first_name = ref(effectiveParent.value?.first_name || '')
const last_name = ref(effectiveParent.value?.last_name || '')
const email = ref(effectiveParent.value?.email || '')
const phone = ref(effectiveParent.value?.phone || '')
const status = ref(effectiveParent.value?.status || 'pending')
const password = ref('')
const avatarFile = ref(null)

const getChildId = (child) => Number(child?.student_id ?? child?.id ?? 0)

const initialChildIds = (effectiveParent.value?.children || [])
    .map(getChildId)
    .filter((id) => id > 0)

const selectedStudentIds = ref([...initialChildIds])

const snapshotForm = () => ({
    first_name: first_name.value,
    last_name: last_name.value,
    email: email.value,
    phone: phone.value,
    status: status.value,
    password: password.value,
    avatar: avatarFile.value ? avatarFile.value.name : null,
    students: [...selectedStudentIds.value].map(Number).sort((a, b) => a - b)
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm)
useFormSafety(isDirty)

const isStudentSelected = (studentId) =>
    selectedStudentIds.value.some((id) => Number(id) === Number(studentId))

const toggleStudent = (studentId) => {
    const numericId = Number(studentId)
    if (!numericId) return
    const index = selectedStudentIds.value.findIndex((id) => Number(id) === numericId)
    if (index === -1) {
        selectedStudentIds.value = [...selectedStudentIds.value, numericId]
    } else {
        selectedStudentIds.value = selectedStudentIds.value.filter(
            (id) => Number(id) !== numericId
        )
    }
}

const getStudentName = (student) => {
    const fullName = `${student?.first_name || ''} ${student?.last_name || ''}`.trim()
    return fullName || student?.email || `ID: ${student?.id}`
}

const handleSave = async () => {
    const trimmedFirstName = first_name.value.trim()
    const trimmedLastName = last_name.value.trim()
    const trimmedEmail = email.value.trim()
    if (!trimmedFirstName || !trimmedLastName) {
        errorModalStore.openErrorModal('Укажите имя и фамилию родителя.')
        return
    }
    if (!trimmedEmail) {
        errorModalStore.openErrorModal('Укажите email родителя.')
        return
    }
    if (!isEditMode.value && password.value && password.value.length < 8) {
        errorModalStore.openErrorModal('Пароль должен быть не короче 8 символов.')
        return
    }

    const payload = {
        first_name: trimmedFirstName,
        last_name: trimmedLastName,
        email: trimmedEmail,
        phone: phone.value.trim(),
        status: status.value
    }
    if (!isEditMode.value && password.value) {
        payload.password = password.value
    }

    const result = isEditMode.value
        ? await parentsStore.updateParent(effectiveParent.value.id, withProfileAvatar(payload, avatarFile.value))
        : await parentsStore.createParent(withProfileAvatar(payload, avatarFile.value))

    if (!result?.success) {
        errorModalStore.openErrorModal(
            result?.message || 'Не удалось сохранить данные родителя.'
        )
        return
    }

    const parentId = isEditMode.value
        ? effectiveParent.value.id
        : result.data?.parent?.id || result.data?.id || null

    const linkErrors = []
    if (parentId) {
        const nextIds = new Set(selectedStudentIds.value.map(Number))
        const previousIds = new Set(initialChildIds.map(Number))
        for (const studentId of nextIds) {
            if (!previousIds.has(studentId)) {
                const linkResult = await parentsStore.linkParentStudent(parentId, studentId)
                if (!linkResult?.success) {
                    linkErrors.push(
                        linkResult?.message || `Не удалось привязать ученика #${studentId}.`
                    )
                }
            }
        }
        for (const studentId of previousIds) {
            if (!nextIds.has(studentId)) {
                const unlinkResult = await parentsStore.unlinkParentStudent(parentId, studentId)
                if (!unlinkResult?.success) {
                    linkErrors.push(
                        unlinkResult?.message || `Не удалось отвязать ученика #${studentId}.`
                    )
                }
            }
        }
    }

    const tempPassword = result.tempPassword || result.data?.tempPassword || ''
    resetDirty()
    const callback = props.onSave || modalStore.params?.onSave
    if (typeof callback === 'function') {
        await callback()
    }
    modalStore.resetBeforeClose()
    modalStore.closeModal()

    if (linkErrors.length > 0) {
        errorModalStore.openErrorModal(
            `Родитель сохранён, но не все связи с учениками обновлены: ${linkErrors.join(' ')}`
        )
    } else {
        toastStore.addToast({
            message: isEditMode.value ? 'Родитель обновлён' : 'Родитель создан'
        })
    }

    if (!isEditMode.value && tempPassword) {
        modalStore.openModal('Новый пароль', ShowPasswordModal, {
            generatedPassword: tempPassword
        })
    }
}

const { isLoading: isSubmitting, execute: executeSave } = useAsyncAction(handleSave, {
    onError: () => {
        errorModalStore.openErrorModal('Ошибка сети или сервера при сохранении родителя.')
    }
})

const saveParent = async () => {
    if (isSubmitting.value) return
    await executeSave()
}

onMounted(async () => {
    if (!studentDirectoryStore.students || studentDirectoryStore.students.length === 0) {
        try {
            await studentDirectoryStore.loadStudents()
        } catch {
            // safe ignore
        }
    }
})
</script>

<template>
    <AppForm
        class="parent-form f fdc g12 w-100 blue-white-text"
        @submit="saveParent"
    >
        <ProfileEditorCore v-model:avatar="avatarFile" selected-field="avatar" :initial-value="effectiveParent?.avatar || ''" embedded :guard-modal-close="false" />
        <div class="f g12 falis w-100 mobile__vertical__gap">
            <AppInput
                id="parent-first-name"
                v-model="first_name"
                name="parent_first_name"
                label="Имя"
                placeholder="Имя"
                autocomplete="given-name"
                :required="true"
                aria-label="Имя родителя"
            />
            <AppInput
                id="parent-last-name"
                v-model="last_name"
                name="parent_last_name"
                label="Фамилия"
                placeholder="Фамилия"
                autocomplete="family-name"
                :required="true"
                aria-label="Фамилия родителя"
            />
        </div>

        <AppInput
            id="parent-email"
            v-model="email"
            name="parent_email"
            type="email"
            label="Эл. почта"
            placeholder="email@example.com"
            autocomplete="email"
            :required="true"
            aria-label="Эл. почта родителя"
        />

        <AppInput
            id="parent-phone"
            v-model="phone"
            name="parent_phone"
            type="tel"
            label="Телефон"
            placeholder="+7 999 000-00-00"
            autocomplete="tel"
            aria-label="Телефон родителя"
        />

        <AppSelect
            id="parent-status"
            v-model="status"
            label="Статус"
            placeholder="Выберите статус"
            :options="statusOptions"
            :searchable="false"
        />

        <AppInput
            v-if="!isEditMode"
            id="parent-password"
            v-model="password"
            name="parent_password"
            type="password"
            label="Пароль (необязательно)"
            autocomplete="new-password"
            hint="Если оставить пустым, будет сгенерирован временный пароль."
            aria-label="Пароль родителя"
        />

        <div class="f fdc g6">
            <div class="f faic fjcsb g12 w-100">
                <span class="parent-students-title"
                    >Дети ({{ selectedStudentIds.length }})</span
                >
                <AppButton
                    v-if="selectedStudentIds.length > 0"
                    type="button"
                    variant="danger"
                    icon-only
                    aria-label="Сбросить выбранных детей"
                    hint-u="Сбросить выбранных детей"
                    @click="selectedStudentIds = []"
                >
                    <AppIcon name="reset-icon" size="18" color="var(--white)" />
                </AppButton>
            </div>
            <div class="scrollbar parent-students-list f fw g6">
                <AppButton
                    v-for="student in studentDirectoryStore.students"
                    :key="student.id"
                    type="button"
                    size="sm"
                    :variant="isStudentSelected(student.id) ? 'primary' : 'secondary'"
                    :aria-pressed="isStudentSelected(student.id)"
                    @click="toggleStudent(student.id)"
                >
                    {{ getStudentName(student) }}
                </AppButton>
                <div
                    v-if="studentDirectoryStore.students.length === 0"
                    class="f-s-13 text-muted"
                >
                    Ученики не найдены
                </div>
            </div>
        </div>

        <AppFormActions
            :loading="isSubmitting"
            cancel-text="Отмена"
            :submit-text="isEditMode ? 'Сохранить' : 'Создать'"
            height="44"
            @cancel="modalStore.closeModal"
        />
    </AppForm>
</template>

<style scoped>
.parent-form {
    text-align: left;
}

.parent-students-title {
    color: var(--text-primary);
    font-size: var(--font-size-15);
    font-weight: 600;
}

.parent-students-list {
    max-height: 240px;
    overflow-y: auto;
    align-content: flex-start;
}
</style>
