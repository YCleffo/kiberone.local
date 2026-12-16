<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import DateTimeComboPicker from '@/shared/ui/date-picker/DateTimeComboPicker.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import CropImageModal from '@/features/profile/components/CropImageModal.vue'
import { useFileValidation } from '@/shared/media/useFileValidation.js'
import DragAndDrop from '@/shared/media/DragAndDrop.vue'
import FileUploadStatus from '@/shared/ui/feedback/status/FileUploadStatus.vue'
import AttachedFilesList from '@/shared/media/AttachedFilesList.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const props = defineProps({
    mode: {
        type: String,
        default: '',
        validator: (value) => ['', 'create', 'edit'].includes(value)
    },
    homework: {
        type: Object,
        default: null
    },
    lesson_id: {
        type: [String, Number],
        default: null
    },
    group_id: {
        type: [String, Number],
        default: null
    },
    group_module_id: {
        type: [String, Number],
        default: null
    },
    onCreated: {
        type: Function,
        default: null
    },
    onSaved: {
        type: Function,
        default: null
    }
})

const modalStore = useModalStore()
const homeworkStore = useHomeworkStore()
const groupsStore = useGroupsStore()
const groupModulesStore = useGroupModulesStore()
const lessonsStore = useLessonsStore()
const errorModalStore = useErrorModalStore()

const formatPickerDate = (value) => {
    if (!value) return ''
    return String(value).replace(' ', 'T').slice(0, 16)
}

const effectiveHomework = computed(() => props.homework || modalStore.params?.homework || null)
const isEditMode = computed(() => props.mode === 'edit' || Boolean(effectiveHomework.value?.id))

const initialTitle = effectiveHomework.value?.title || ''
const initialDescription = effectiveHomework.value?.description || ''
const initialDeadline = formatPickerDate(effectiveHomework.value?.deadline_at)

// Cascading selectors if lesson_id is not passed directly
const selectedGroupId = ref(props.group_id || modalStore.params?.group_id || null)
const selectedGroupModuleId = ref(
    props.group_module_id || modalStore.params?.group_module_id || null
)
const selectedLessonId = ref(
    effectiveHomework.value?.lesson_id || props.lesson_id || modalStore.params?.lesson_id || null
)

const newHw = ref({
    title: initialTitle,
    description: initialDescription,
    deadline_at: initialDeadline
})

const attachments = ref([])
const uploadProgress = ref(0)
const isFilesView = ref(false)

const lessonInfoLabel = computed(() => {
    const hw = effectiveHomework.value
    if (!hw) return ''
    const lessonNumber = hw.lesson?.lesson_number
    const groupName = hw.group?.name || hw.group_name || ''
    const moduleName = hw.module?.name || hw.module_name || ''
    const parts = []
    if (lessonNumber) {
        parts.push(`занятию №${lessonNumber}`)
    } else if (hw.lesson_id) {
        parts.push(`занятию (ID: ${hw.lesson_id})`)
    }
    if (groupName) parts.push(groupName)
    if (moduleName) parts.push(moduleName)
    return parts.length > 0 ? parts.join(' • ') : 'выбранному занятию'
})

const snapshotForm = () => ({
    lesson_id: selectedLessonId.value || '',
    title: newHw.value.title || '',
    description: newHw.value.description || '',
    deadline_at: newHw.value.deadline_at || '',
    attachmentsCount: attachments.value.length
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm, {
    customIsDirty: () => {
        if (isEditMode.value) {
            return (
                newHw.value.title !== initialTitle ||
                newHw.value.description !== initialDescription ||
                newHw.value.deadline_at !== initialDeadline ||
                attachments.value.length > 0
            )
        }
        return (
            newHw.value.title !== '' ||
            newHw.value.description !== '' ||
            newHw.value.deadline_at !== '' ||
            attachments.value.length > 0
        )
    }
})

const handleCustomBeforeClose = () => {
    if (isFilesView.value) {
        if (attachments.value.length > 0) {
            confirmAction({
                title: 'Прикрепленные файлы',
                message:
                    'У вас есть прикрепленные файлы. Вы уверены, что хотите закрыть режим загрузки?',
                variant: 'warning',
                confirmText: 'Закрыть',
                action: () => {
                    isFilesView.value = false
                }
            })
            return false
        } else {
            isFilesView.value = false
            return false
        }
    }
}

useFormSafety(isDirty, handleCustomBeforeClose)

const optionsGroup = computed(() => {
    return groupsStore.groups.map((group) => ({
        label: group.name,
        value: group.id
    }))
})

const optionsGroupModules = computed(() => {
    if (!selectedGroupId.value) return []
    const modules = groupModulesStore.getModulesByGroup(selectedGroupId.value)
    return modules.map((m) => ({
        label: `${m.module_name || m.name || 'Модуль'} (${m.status})`,
        value: m.id
    }))
})

const optionsLessons = computed(() => {
    if (!selectedGroupModuleId.value) return []
    const list = lessonsStore.getLessons(selectedGroupModuleId.value)
    return list.map((l) => ({
        label: `Занятие №${l.lesson_number} (${l.starts_at ? l.starts_at.slice(0, 16) : ''})`,
        value: l.id
    }))
})

watch(
    () => selectedGroupId.value,
    async (newGid) => {
        if (!isEditMode.value && newGid && !props.lesson_id) {
            selectedGroupModuleId.value = null
            selectedLessonId.value = null
            const list = await groupModulesStore.loadGroupModules(newGid)
            if (list && list.length > 0) {
                const active = list.find((m) => m.status === 'active') || list[0]
                selectedGroupModuleId.value = active.id
            }
        }
    }
)

watch(
    () => selectedGroupModuleId.value,
    async (newGmid) => {
        if (!isEditMode.value && newGmid && !props.lesson_id) {
            selectedLessonId.value = null
            const lessons = await lessonsStore.loadLessons(newGmid)
            if (lessons && lessons.length > 0) {
                selectedLessonId.value = lessons[lessons.length - 1].id
            }
        }
    }
)

const { validateFiles } = useFileValidation({
    maxFileSizeMB: 500,
    maxFilesCount: 10
})

const editingFileObj = ref(null)

const handleFilesDropped = (files) => {
    if (!files || files.length === 0) return
    const { validFiles } = validateFiles(files, attachments.value.length)
    if (validFiles.length === 0) return

    validFiles.forEach((file) => {
        let type = 'document'
        if (file.type.startsWith('image/')) type = 'image'
        else if (file.type.startsWith('video/')) type = 'video'
        else if (file.type.startsWith('audio/')) type = 'audio'

        const preview =
            type === 'image' || type === 'video' || type === 'audio'
                ? URL.createObjectURL(file)
                : null

        attachments.value.push({
            file,
            name: file.name,
            size: (file.size / 1024 / 1024).toFixed(2),
            type,
            preview
        })
    })
}

const removeAttachment = (index) => {
    if (attachments.value[index]?.preview) {
        URL.revokeObjectURL(attachments.value[index].preview)
    }
    attachments.value.splice(index, 1)
}

const openCropper = (attachment) => {
    editingFileObj.value = attachment
}

const saveCroppedImage = (blob) => {
    if (!editingFileObj.value) return
    const file = new File([blob], editingFileObj.value.name, { type: 'image/jpeg' })
    const index = attachments.value.findIndex((att) => att === editingFileObj.value)
    if (index !== -1) {
        if (attachments.value[index].preview) {
            URL.revokeObjectURL(attachments.value[index].preview)
        }
        attachments.value[index] = {
            file,
            name: file.name,
            size: (file.size / 1024 / 1024).toFixed(2),
            type: 'image',
            preview: URL.createObjectURL(file)
        }
    }
    editingFileObj.value = null
}

const handleUploadProgress = (progressEvent) => {
    if (progressEvent.total) {
        uploadProgress.value = Math.round((progressEvent.loaded * 100) / progressEvent.total)
    }
}

const { isLoading: isUploading, execute: executeSubmitHomework } = useAsyncAction(
    async (hwData) => {
        const editingId = effectiveHomework.value?.id
        const success = isEditMode.value
            ? await homeworkStore.updateHomework(editingId, hwData, handleUploadProgress)
            : await homeworkStore.createHomework(hwData, handleUploadProgress)

        if (success) {
            resetDirty()
            const callback = isEditMode.value
                ? props.onSaved || props.onCreated
                : props.onCreated
            if (typeof callback === 'function') {
                await callback()
            }
            modalStore.resetBeforeClose()
            modalStore.closeModal()
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка сети или сервера при отправке задания.')
        }
    }
)

const submitHomework = async () => {
    if (!isEditMode.value && !selectedLessonId.value) {
        errorModalStore.openErrorModal('Необходимо выбрать занятие для домашнего задания!')
        return
    }

    if (!newHw.value.title.trim()) {
        errorModalStore.openErrorModal('Заполните тему задания!')
        return
    }

    if (isUploading.value) return

    const hwData = new FormData()
    if (selectedLessonId.value) {
        hwData.append('lesson_id', selectedLessonId.value)
    }
    hwData.append('title', newHw.value.title.trim())
    if (isEditMode.value || newHw.value.description) {
        hwData.append('description', newHw.value.description || '')
    }
    if (isEditMode.value || newHw.value.deadline_at) {
        hwData.append(
            'deadline_at',
            newHw.value.deadline_at ? newHw.value.deadline_at.replace('T', ' ') + ':00' : ''
        )
    }
    if (attachments.value.length > 0) {
        attachments.value.forEach((att) => {
            hwData.append('file[]', att.file, att.name)
        })
    }

    await executeSubmitHomework(hwData)
}

const revokeAllAttachmentURLs = () => {
    attachments.value.forEach((attachment) => {
        if (attachment.preview) {
            URL.revokeObjectURL(attachment.preview)
        }
    })
}

onMounted(async () => {
    if (isEditMode.value) return
    try {
        if (!groupsStore.groups || groupsStore.groups.length === 0) {
            await groupsStore.loadGroups()
        }
        if (selectedGroupId.value && !props.lesson_id) {
            const gms = await groupModulesStore.loadGroupModules(selectedGroupId.value)
            if (gms && gms.length > 0) {
                const preselected = selectedGroupModuleId.value
                    ? gms.find((m) => Number(m.id) === Number(selectedGroupModuleId.value))
                    : null
                const active = preselected || gms.find((m) => m.status === 'active') || gms[0]
                selectedGroupModuleId.value = active.id
                const lessons = await lessonsStore.loadLessons(active.id)
                if (lessons && lessons.length > 0) {
                    selectedLessonId.value = lessons[lessons.length - 1].id
                }
            }
        }
    } catch {
        // safe ignore
    }
})

onBeforeUnmount(() => {
    revokeAllAttachmentURLs()
})
</script>

<template>
    <AppForm @submit="submitHomework" class="homework-form f fdc g24 form__container scrollbar form">
        <template v-if="!isFilesView">
            <div class="f fdc g6 falis w-100">
                <span class="app-select-label">Дедлайн</span>
                <DateTimeComboPicker v-model="newHw.deadline_at" />
            </div>

            <!-- Edit mode: lesson is fixed, show read-only info -->
            <div v-if="isEditMode" class="homework-lesson-info">
                Задание привязано к {{ lessonInfoLabel }}
            </div>

            <!-- Cascading selectors if lesson_id was not passed directly -->
            <template v-else>
                <AppSelect
                    id="hwGroup"
                    v-model="selectedGroupId"
                    label="Выберите группу"
                    placeholder="Выберите группу"
                    :options="optionsGroup"
                    :searchable="false"
                />

                <AppSelect
                    v-if="selectedGroupId"
                    id="hwGroupModule"
                    v-model="selectedGroupModuleId"
                    label="Учебный модуль группы"
                    placeholder="Выберите модуль группы"
                    :options="optionsGroupModules"
                    :searchable="false"
                />

                <AppSelect
                    v-if="selectedGroupModuleId"
                    id="hwLesson"
                    v-model="selectedLessonId"
                    label="Занятие"
                    placeholder="Выберите занятие"
                    :options="optionsLessons"
                    :searchable="false"
                />
                <div
                    v-if="selectedGroupModuleId && optionsLessons.length === 0"
                    class="homework-lesson-info"
                >
                    В выбранном модуле ещё нет занятий. Создайте занятие во вкладке «Модули» или
                    через посещаемость.
                </div>
            </template>

            <AppInput
                id="hwTitle"
                v-model="newHw.title"
                name="homework_title"
                label="Тема задания"
                placeholder="Тема задания"
                autocomplete="off"
                aria-label="Тема задания"
            />

            <AppTextarea
                id="hwDescription"
                v-model="newHw.description"
                name="homework_description"
                label="Текст задания"
                placeholder="Текст задания..."
                :rows="4"
                autocomplete="off"
                aria-label="Текст задания"
            />

            <div class="f fdc g12 falis w-100">
                <AppButton
                    type="button"
                    variant="secondary"
                    class="h-55 w-100 f faic fjcc g6"
                    @click="isFilesView = true"
                >
                    <AppIcon name="paperclip" size="20" />
                    <span v-if="attachments.length > 0" class="homework-attachment-name">
                        Файл: {{ attachments[0].name }}
                    </span>
                    <span v-else>Прикрепить файл</span>
                </AppButton>
            </div>

            <FileUploadStatus
                :progress="uploadProgress"
                :is-uploading="isUploading"
                :file-name="attachments.length > 0 ? attachments[0].name : ''"
            />

            <AppFormActions
                :loading="isUploading"
                :sticky="false"
                :submit-text="isUploading ? 'Отправка...' : 'Сохранить'"
            />
        </template>

        <template v-else>
            <div class="f faic fjcsb w-100">
                <AppButton variant="secondary" class="h-44 f faic g6" @click="isFilesView = false">
                    <AppIcon name="arrow-down" style="transform: rotate(90deg)" />
                    <span>Назад</span>
                </AppButton>
                <h3 class="homework-files-title">Файлы задания</h3>
            </div>

            <div class="w-100">
                <DragAndDrop
                    @files-dropped="handleFilesDropped"
                    accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.rar"
                />
            </div>

            <AttachedFilesList
                :attachments="attachments"
                @remove="removeAttachment"
                @edit-image="openCropper"
            />

            <teleport to="body">
                <CropImageModal
                    v-if="editingFileObj"
                    :file-obj="editingFileObj"
                    @save="saveCroppedImage"
                    @close="editingFileObj = null"
                />
            </teleport>

            <div class="f g12 4">
                <AppButton variant="primary" class="f-s-16 h-80 w-100" @click="isFilesView = false">
                    Готово
                </AppButton>
            </div>
        </template>
    </AppForm>
</template>

<style scoped>
.homework-form {
    padding: var(--padding-12) var(--padding-12);
}

.homework-lesson-info {
    display: flex;
    align-items: center;
    width: 100%;
    padding: var(--padding-12) var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    line-height: 1.4;
    text-align: left;
}

.homework-attachment-name {
    max-width: 100%;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.homework-files-title {
    margin: 0;
    color: var(--text-primary);
    font-size: var(--font-size-16);
    font-weight: 700;
}
</style>
