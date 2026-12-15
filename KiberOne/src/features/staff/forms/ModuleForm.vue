<script setup>
import { ref, computed, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const props = defineProps({
    mode: {
        type: String,
        default: '',
        validator: (val) => ['', 'create', 'edit'].includes(val)
    },
    module: {
        type: Object,
        default: null
    }
})

const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const modulesStore = useModulesStore()

const currentModule = computed(() => props.module || modulesStore.currentModule)

const isEditMode = computed(() => {
    if (props.mode === 'edit') return true
    if (props.mode === 'create') return false
    return Boolean(currentModule.value?.id)
})

const moduleName = ref('')
const moduleDescription = ref('')
const selectedLessonsCount = ref(8)

const updateLessonsCount = (value) => {
    selectedLessonsCount.value = value === '' ? '' : Number(value)
}

const snapshotForm = () => ({
    name: moduleName.value || '',
    description: moduleDescription.value || '',
    lessons_count: selectedLessonsCount.value
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm, {
    customIsDirty: (current, initial) => {
        if (!isEditMode.value) {
            return (
                !!moduleName.value || !!moduleDescription.value || selectedLessonsCount.value !== 8
            )
        }
        return JSON.stringify(current) !== initial
    }
})

useFormSafety(isDirty)

watch(
    () => [isEditMode.value, currentModule.value],
    () => {
        if (isEditMode.value && currentModule.value) {
            const m = currentModule.value
            moduleName.value = m.name || ''
            moduleDescription.value = m.description || ''
            selectedLessonsCount.value = m.lessons_count || m.total_lessons || 8
            resetDirty()
        } else if (!isEditMode.value) {
            moduleName.value = ''
            moduleDescription.value = ''
            selectedLessonsCount.value = 8
            resetDirty({})
        }
    },
    { immediate: true }
)

const { isLoading: isSubmitting, execute: executeSubmit } = useAsyncAction(
    async () => {
        const payload = {
            name: moduleName.value,
            description: moduleDescription.value,
            lessons_count: selectedLessonsCount.value
        }

        if (isEditMode.value) {
            const moduleId = currentModule.value?.id
            if (!moduleId) {
                errorModalStore.openErrorModal('Модуль не найден.')
                return
            }

            const result = await modulesStore.updateModule(moduleId, payload)
            if (result) {
                await modulesStore.loadModules(true)
                resetDirty()
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                successModalStore.opensuccessModal('Успех', 'Модуль каталога обновлен!')
            }
        } else {
            const result = await modulesStore.addModule(payload)
            if (result) {
                await modulesStore.loadModules(true)
                resetDirty()
                modalStore.resetBeforeClose()
                modalStore.closeModal()
                successModalStore.opensuccessModal('Успех', 'Модуль добавлен в каталог!')
            }
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка сети или сервера.')
        }
    }
)

const handleSubmit = async () => {
    if (!isDirty.value) {
        modalStore.resetBeforeClose()
        modalStore.closeModal()
        return
    }

    if (!moduleName.value.trim()) {
        errorModalStore.openErrorModal('Пожалуйста, введите название модуля.')
        return
    }

    await executeSubmit()
}

const { confirmAndDelete } = useEntityDelete({
    deleteAction: async (id) => {
        const result = await modulesStore.removeModule(id)
        if (result) {
            await modulesStore.loadModules(true)
            return result
        }
        return false
    },
    title: 'Удалить модуль?',
    message:
        'Вы уверены, что хотите удалить модуль из каталога? Это действие нельзя будет отменить.',
    successTitle: 'Модуль удален',
    successMessage: 'Модуль успешно удален из каталога.'
})

const handleDelete = async () => {
    const moduleId = currentModule.value?.id
    if (!moduleId) return

    await confirmAndDelete(moduleId, {
        onSuccess: () => {
            resetDirty()
            modalStore.resetBeforeClose()
            modalStore.closeModal()
        }
    })
}
</script>

<template>
    <AppForm class="f fdc g24 form scrollbar" @submit="handleSubmit">
        <div class="f fdc g12 falis w-100">
            <span>Название модуля</span>
            <AppInput
                id="module-name"
                v-model="moduleName"
                name="module_name"
                type="text"
                placeholder="Введите название модуля"
                autocomplete="off"
                aria-label="Название модуля"
                class="w-100"
            />
        </div>

        <div class="f fdc g12 falis w-100">
            <span>Количество уроков</span>
            <div class="f fdc g6 w-100">
                <AppNumberInput
                    id="module-lessons-count"
                    :model-value="selectedLessonsCount"
                    name="lessons_count"
                    :min="1"
                    :max="100"
                    :maxlength="3"
                    controls
                    placeholder="Количество уроков"
                    aria-label="Количество уроков"
                    @update:model-value="updateLessonsCount"
                />
            </div>
        </div>

        <div class="f fdc g12 falis w-100">
            <span>Описание модуля</span>
            <AppTextarea
                id="module-description"
                v-model="moduleDescription"
                name="module_description"
                placeholder="Краткое описание программы модуля"
                class="w-100"
                rows="4"
            />
        </div>

        <div class="f faic fjcsb g12 w-100 m_t_12">
            <AppButton
                v-if="isEditMode"
                type="button"
                variant="danger"
                class="h-44 px-20"
                @click="handleDelete"
            >
                Удалить
            </AppButton>
            <div class="f faic g12 m-l-auto">
                <AppButton
                    type="button"
                    variant="outline"
                    class="h-44 px-20"
                    @click="modalStore.closeModal()"
                >
                    Отмена
                </AppButton>
                <AppButton
                    type="submit"
                    variant="primary"
                    class="h-44 px-24"
                    :disabled="isSubmitting || !moduleName.trim()"
                >
                    {{ isEditMode ? 'Сохранить' : 'Создать' }}
                </AppButton>
            </div>
        </div>
    </AppForm>
</template>
