<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppFileInput from '@/shared/ui/forms/files/AppFileInput.vue'

const props = defineProps({
    isGroup: {
        type: [Boolean, Number],
        default: null
    },
    mode: {
        type: String,
        default: ''
    }
})

const router = useRouter()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const chatStore = useChatStore()

const isGroupComputed = computed(() => {
    if (props.isGroup !== null && props.isGroup !== undefined) {
        return Boolean(props.isGroup)
    }
    if (props.mode === 'group') return true
    if (props.mode === 'direct') return false
    return Boolean(chatStore.IsGroupAdd)
})

const students = computed(() => chatStore.students)
const isLoadingUsers = computed(() => chatStore.isLoadingUsers)

const step = ref(1)
const chatName = ref('')
const selectedStudents = ref([])
const searchQuery = ref('')
const iconFile = ref(null)
const iconPreviewUrl = ref('')
const isUploadingIcon = ref(false)
const iconInputRef = ref(null)

let searchTimer = null
let objectUrl = null

const snapshotForm = () => ({
    name: chatName.value,
    participants: [...selectedStudents.value].sort((a, b) => a - b),
    hasIcon: Boolean(iconFile.value)
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm, {
    customIsDirty: () => !!chatName.value || selectedStudents.value.length > 0 || !!iconFile.value
})

const canGoDetails = computed(() => selectedStudents.value.length >= 1)

useFormSafety(isDirty)

const loadUsers = async () => {
    await chatStore.loadStudents({
        query: searchQuery.value,
        role: 'all',
        limit: 200
    })
}

const scheduleLoadUsers = () => {
    if (searchTimer) {
        clearTimeout(searchTimer)
    }

    searchTimer = setTimeout(() => {
        loadUsers()
    }, 250)
}

watch(searchQuery, () => {
    scheduleLoadUsers()
})

watch(
    () => selectedStudents.value.length,
    (count) => {
        if (count < 1 && step.value === 2) {
            step.value = 1
        }
    }
)

const roleLabel = (user) => {
    if (user?.chat_role === 'teacher') return 'Учитель'
    if (user?.chat_role === 'student') return 'Ученик'
    return ''
}

const isSelected = (studentId) => selectedStudents.value.includes(studentId)

const toggleStudent = (studentId) => {
    if (selectedStudents.value.includes(studentId)) {
        selectedStudents.value = selectedStudents.value.filter((id) => id !== studentId)
    } else {
        selectedStudents.value = [...selectedStudents.value, studentId]
    }
}

const setStudentSelection = (studentId, checked) => {
    if (checked && !selectedStudents.value.includes(studentId)) {
        selectedStudents.value = [...selectedStudents.value, studentId]
    }

    if (!checked && selectedStudents.value.includes(studentId)) {
        selectedStudents.value = selectedStudents.value.filter((id) => id !== studentId)
    }
}

const selectDirectCompanion = async (student) => {
    if (!student?.id) return

    const studentFullName = `${student.first_name || ''} ${student.last_name || ''}`.trim()

    // 1. Check if a dialog with this companion already exists in chatStore.chats
    const existingChat = (chatStore.chats || []).find(
        (c) =>
            c.type === 'dialog' &&
            (Number(c.companion_id) === Number(student.id) ||
                (c.name && c.name.trim().toLowerCase() === studentFullName.toLowerCase()))
    )

    const currentRouteChatId = router?.currentRoute?.value?.params?.chatId

    if (existingChat) {
        closeForm({ skipHistory: true })
        await chatStore.setCurrentChat(existingChat)
        if (currentRouteChatId !== String(existingChat.id)) {
            await router.push({ name: 'chat', params: { chatId: String(existingChat.id) } })
        }
        return
    }

    // 2. Draft chat: virtual, not stored in DB, not in chats list, zero history until message sent
    const draftChat = {
        id: `draft_${student.id}`,
        is_draft: true,
        type: 'dialog',
        name: studentFullName,
        icon: student.avatar || null,
        unread_count: 0,
        companion_id: student.id,
        companion: {
            id: student.id,
            first_name: student.first_name || '',
            last_name: student.last_name || '',
            avatar: student.avatar || null,
            email: student.email || null,
            chat_role: student.chat_role || null
        }
    }

    closeForm({ skipHistory: true })
    await chatStore.setCurrentChat(draftChat)
    if (currentRouteChatId !== draftChat.id) {
        await router.push({ name: 'chat', params: { chatId: draftChat.id } })
    }
}

const openIconPicker = () => {
    iconInputRef.value?.click()
}

const clearIcon = () => {
    iconFile.value = null
    iconPreviewUrl.value = ''
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl)
        objectUrl = null
    }
    if (iconInputRef.value) {
        iconInputRef.value.clear?.()
    }
}

const onIconPicked = (event) => {
    const file = event.target.files?.[0]
    if (!file) return

    const allowedIconTypes = ['image/png', 'image/jpeg', 'image/webp']
    if (!allowedIconTypes.includes(file.type)) {
        errorModalStore.openErrorModal('Допустимы только изображения PNG/JPG/WEBP.')
        return
    }

    if (file.size > 5 * 1024 * 1024) {
        errorModalStore.openErrorModal('Максимальный размер иконки 5 МБ.')
        return
    }

    iconFile.value = file

    if (objectUrl) {
        URL.revokeObjectURL(objectUrl)
    }
    objectUrl = URL.createObjectURL(file)
    iconPreviewUrl.value = objectUrl
}

const uploadIconIfNeeded = async () => {
    if (!iconFile.value) return null

    isUploadingIcon.value = true
    try {
        const formData = new FormData()
        formData.append('file', iconFile.value)

        const response = await api.post(apiConfig.uploadChatIcon, formData, {
            headers: { 'Content-Type': 'multipart/form-data' }
        })

        const payload = response.data?.data || response.data
        if (!response.data?.success || (!payload?.url && !payload?.asset_id)) {
            throw new Error(
                response.data?.error?.message ||
                    response.data?.message ||
                    'Не удалось загрузить иконку чата.'
            )
        }

        return {
            url: payload.url,
            asset_id: payload.asset_id || payload.media_id
        }
    } finally {
        isUploadingIcon.value = false
    }
}

const createGroupChat = async () => {
    const title = chatName.value.trim()
    if (!title) {
        errorModalStore.openErrorModal('Введите название беседы.')
        return null
    }

    let uploadResult
    try {
        uploadResult = await uploadIconIfNeeded()
    } catch (error) {
        errorModalStore.openErrorModal(error.message || 'Не удалось загрузить иконку беседы.')
        return null
    }

    const result = await chatStore.addChat({
        isGroup: true,
        title,
        icon: uploadResult?.url || null,
        iconAssetId: uploadResult?.asset_id || null,
        userIds: selectedStudents.value
    })

    if (!result?.success) {
        errorModalStore.openErrorModal(result?.message || 'Не удалось создать беседу.')
        return null
    }

    return result
}

const resetForm = () => {
    step.value = 1
    chatName.value = ''
    selectedStudents.value = []
    searchQuery.value = ''
    clearIcon()
    resetDirty()
}

const closeForm = (options = {}) => {
    modalStore.resetBeforeClose?.()
    modalStore.closeModal(options)
    resetForm()
}

const { isLoading: isSubmitting, execute: executeSubmitChat } = useAsyncAction(
    async () => {
        const result = await createGroupChat()
        if (!result || !result.success) return

        resetDirty()
        closeForm({ skipHistory: true })
        if (result.chatId) {
            await router.push({ name: 'chat', params: { chatId: String(result.chatId) } })
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка сети или сервера.')
        }
    }
)

const submitChat = async () => {
    if (!isGroupComputed.value) return

    if (step.value === 1) {
        if (!canGoDetails.value) {
            errorModalStore.openErrorModal('Выберите хотя бы одного участника.')
            return
        }
        step.value = 2
        return
    }

    if (isSubmitting.value) return
    await executeSubmitChat()
}

const backToParticipants = () => {
    step.value = 1
}

onMounted(() => {
    loadUsers()
})

onBeforeUnmount(() => {
    if (searchTimer) {
        clearTimeout(searchTimer)
        searchTimer = null
    }
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl)
        objectUrl = null
    }
})
</script>

<template>
    <AppForm @submit="submitChat" class="f fdc g24 form__container form chat-wizard">
        <div v-show="step === 1" class="f fdc g12 wizard-panel">
            <AppSearchBar
                id="chat-user-search"
                v-model="searchQuery"
                aria-label="Поиск по имени или эл. почте"
                placeholder="Поиск по имени или эл. почте"
                class="w-100 search-wrapper"
            />

            <div class="f fdc g6 w-100 over__a__y scrollbar border__radius__30">
                <AppLoading v-if="isLoadingUsers" text="Загрузка..." class="users-placeholder" />

                <template v-else>
                    <div
                        v-for="student in students"
                        :key="student.id"
                        class="f fjcsb faic g12 w-100 checkBoxActive groups__checkbox__item pointer"
                        :class="[isGroupComputed && isSelected(student.id) ? 'active' : '']"
                        @click="
                            isGroupComputed
                                ? toggleStudent(student.id)
                                : selectDirectCompanion(student)
                        "
                    >
                        <div class="f faic g12 user-info-block">
                            <AppAvatar
                                :src="student.avatar"
                                :name="
                                    `${student.first_name || ''} ${student.last_name || ''}`.trim()
                                "
                                :size="38"
                                avatar-class="user-avatar-img"
                                class="f faic fjcc"
                            />
                            <div class="f fdc g2 user-text-block">
                                <span class="user-full-name">{{
                                    student.first_name + ' ' + student.last_name
                                }}</span>
                                <div class="f faic g6 user-meta">
                                    <AppBadge
                                        v-if="roleLabel(student)"
                                        size="sm"
                                        :variant="
                                            student.chat_role === 'teacher'
                                                ? 'primary'
                                                : 'secondary'
                                        "
                                        class="role-badge"
                                    >
                                        {{ roleLabel(student) }}
                                    </AppBadge>
                                    <small class="user-email" v-if="student.email">{{
                                        student.email
                                    }}</small>
                                </div>
                            </div>
                        </div>

                        <div v-if="isGroupComputed" class="checkbox-control" @click.stop>
                            <AppCheckbox
                                :id="'student-' + student.id"
                                :model-value="isSelected(student.id)"
                                :stroke-color="
                                    isSelected(student.id) ? 'var(--white)' : 'var(--main-color)'
                                "
                                @update:model-value="setStudentSelection(student.id, $event)"
                            />
                        </div>
                    </div>

                    <AppEmptyState
                        v-if="students.length === 0"
                        title="Никого не найдено"
                        class="users-placeholder"
                    />
                </template>
            </div>
        </div>

        <div v-if="step === 2" class="f fdc g12 wizard-panel">
            <span>Параметры беседы</span>

            <AppInput
                id="chatName"
                v-model="chatName"
                name="chat_name"
                type="text"
                required
                autocomplete="off"
                aria-label="Название беседы"
                placeholder="Введите название беседы"
                class="f-s-16"
            />

            <AppFileInput
                id="chat-icon-file"
                ref="iconInputRef"
                name="chat_icon"
                accept="image/png,image/jpeg,image/webp"
                class="d__none__important"
                aria-label="Иконка беседы"
                @change="onIconPicked"
            />

            <div class="f faic g12 icon-row">
                <div class="chat-icon-preview f faic fjcc" :class="{ empty: !iconPreviewUrl }">
                    <img v-if="iconPreviewUrl" :src="iconPreviewUrl" alt="Иконка беседы" />
                    <span v-else>Нет фото</span>
                </div>

                <div class="f fdc g6 icon-actions">
                    <AppButton variant="primary" class="h-55" @click="openIconPicker">
                        Выбрать фото
                    </AppButton>
                    <AppButton
                        v-if="iconPreviewUrl"
                        variant="secondary"
                        class="h-55"
                        @click="clearIcon"
                    >
                        Убрать
                    </AppButton>
                </div>
            </div>
        </div>

        <AppFormActions
            v-if="isGroupComputed"
            actions-class="wizard-actions"
            :loading="isSubmitting"
            :submit-text="
                step === 1
                    ? `Далее${selectedStudents.length ? ' (' + selectedStudents.length + ')' : ''}`
                    : 'Создать беседу'
            "
            :disabled="step === 1 ? !canGoDetails : isUploadingIcon || isSubmitting"
        >
            <template v-if="step === 2" #prepend>
                <AppButton
                    variant="secondary"
                    class="f-s-16 h-80 w-100"
                    @click="backToParticipants"
                >
                    Назад
                </AppButton>
            </template>
        </AppFormActions>
    </AppForm>
</template>

<style scoped>
.chat-wizard {
    min-height: 560px;
}

.chat-wizard .wizard-panel {
    min-height: 430px;
}

.chat-wizard .scrollbar {
    height: auto;
    max-height: none;
    flex: 1 1 auto;
    min-height: 0;
    border-radius: var(--ui-radius);
}

.chat-wizard .search-wrapper {
    width: 100%;
}

.chat-wizard .search-input {
    width: 100%;
    height: 48px;
    outline: none;
    background: var(--white-mutted-1);
    border-radius: var(--ui-radius);
    padding: 0 var(--padding-12);
    color: var(--white);
}

.chat-wizard .search-input::placeholder {
    color: var(--gray-light);
}

.chat-wizard .users-placeholder {
    color: var(--gray-light);
    text-align: center;
    padding: var(--padding-12) var(--padding-6);
}

.chat-wizard .role-badge {
    opacity: 0.8;
    white-space: nowrap;
}

.chat-wizard .user-email {
    opacity: 0.6;
    max-width: 360px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.chat-wizard .checkBoxActive {
    transition: all var(--app-transition-speed);
}

.chat-wizard .checkBoxActive.active {
    background-color: var(--interactive-color) !important;
    color: var(--white);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.chat-wizard .checkbox-control {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
}

.chat-wizard .groups__checkbox__item {
    min-height: 56px;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    transition: background-color var(--app-transition-speed);
}

.chat-wizard .groups__checkbox__item:hover {
    background-color: var(--text-secondary);
}

.chat-wizard .user-info-block {
    min-width: 0;
    flex: 1;
}

.chat-wizard .user-avatar-wrap {
    width: 38px;
    height: 38px;
    border-radius: 100%;
    overflow: hidden;
    flex-shrink: 0;
    background: var(--white-mutted-2);
}

.chat-wizard .user-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 100%;
}

.chat-wizard .user-initials-fallback {
    width: 100%;
    height: 100%;
    border-radius: 100%;
    background: var(--main-color);
    color: var(--white);
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.5px;
}

.chat-wizard .user-text-block {
    min-width: 0;
}

.chat-wizard .user-full-name {
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.chat-wizard .user-meta {
    min-width: 0;
}

.chat-wizard .icon-row {
    align-items: stretch;
}

.chat-wizard .chat-icon-preview {
    width: 96px;
    height: 96px;
    border-radius: var(--ui-radius);
    overflow: hidden;
    box-shadow: 0 0 0 2px var(--main-color) inset;
    background: var(--white-mutted-1);
    flex: 0 0 auto;
}

.chat-wizard .chat-icon-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.chat-wizard .chat-icon-preview.empty span {
    color: var(--gray-light);
    font-size: 12px;
    text-transform: uppercase;
}

.chat-wizard .icon-actions {
    flex: 1;
}

.chat-wizard .wizard-actions {
    margin-top: auto;
}

.chat-wizard .btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

@media (max-width: 1040px) {
    .chat-wizard .user-email {
        max-width: 200px;
    }

    .chat-wizard .icon-row {
        flex-direction: column;
    }

    .chat-wizard .chat-icon-preview {
        width: 84px;
        height: 84px;
    }
}
</style>
