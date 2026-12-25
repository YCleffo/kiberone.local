import { computed, ref, unref } from 'vue'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'

const BULK_STATUS_OPTIONS = [
    { value: 'Активный', label: 'Активный' },
    { value: 'Неактивный', label: 'Неактивный' }
]

const BULK_CONTRACT_OPTIONS = [
    { value: 'да', label: 'Да' },
    { value: 'Нет', label: 'Нет' }
]

export const DEFAULT_BULK_ACTION_OPTIONS = [
    { value: 'move', label: 'Перенести в группу' },
    { value: 'clear', label: 'Сбросить группу' }
]

export const FULL_BULK_ACTION_OPTIONS = [
    { value: 'move', label: 'Перенести в группу' },
    { value: 'clear', label: 'Сбросить группу' },
    { value: 'status', label: 'Изменить статус' },
    { value: 'contract', label: 'Изменить договор' },
    { value: 'delete', label: 'Удалить выбранных' }
]

/**
 * Composable for bulk actions on students (move group, clear group, change status/contract, delete).
 *
 * @param {Object} options
 * @param {import('vue').Ref<Array> | Object} options.selection - selection manager from useSelectionSet (with selectedIds, selectedCount, clearSelection)
 * @param {import('vue').Ref<number|string|null>|Function} [options.excludeGroupId] - optional group id to exclude from target group options (e.g. currently opened group)
 * @param {Array} [options.actionOptions] - list of available bulk actions (defaults to FULL_BULK_ACTION_OPTIONS)
 * @param {Function} [options.onSuccess] - optional hook called after any bulk action completes successfully
 */
export function useStudentBulkActions({
    selection,
    excludeGroupId = null,
    actionOptions = FULL_BULK_ACTION_OPTIONS,
    onSuccess = null
} = {}) {
    const errorModalStore = useErrorModalStore()
    const groupsStore = useGroupsStore()
    const studentDirectoryStore = useStudentDirectoryStore()

    const bulkAction = ref('')
    const bulkTargetGroupId = ref(null)
    const bulkTargetStatus = ref('')
    const bulkTargetContract = ref('')

    const selectedStudentIds = computed(() => {
        if (!selection) return []
        const ids = unref(selection.selectedIds)
        return Array.isArray(ids) ? ids : [...(ids || [])]
    })

    const selectedStudentCount = computed(() => {
        if (!selection) return 0
        return unref(selection.selectedCount) || selectedStudentIds.value.length
    })

    const bulkActionOptions = actionOptions

    const bulkGroupOptions = computed(() => {
        const excluded = Number(unref(excludeGroupId))
        return groupsStore.groups
            .filter((group) => !excluded || Number(group.id) !== excluded)
            .map((group) => ({
                value: group.id,
                label: group.name
            }))
    })

    const bulkStatusOptions = BULK_STATUS_OPTIONS
    const bulkContractOptions = BULK_CONTRACT_OPTIONS

    const shouldShowBulkGroupPicker = computed(() => bulkAction.value === 'move')
    const shouldShowBulkStatusPicker = computed(() => bulkAction.value === 'status')
    const shouldShowBulkContractPicker = computed(() => bulkAction.value === 'contract')
    const isBulkTargetSelection = computed(
        () =>
            shouldShowBulkGroupPicker.value ||
            shouldShowBulkStatusPicker.value ||
            shouldShowBulkContractPicker.value
    )

    const bulkMenuOptions = computed(() => {
        if (shouldShowBulkGroupPicker.value) return bulkGroupOptions.value
        if (shouldShowBulkStatusPicker.value) return bulkStatusOptions
        if (shouldShowBulkContractPicker.value) return bulkContractOptions
        return bulkActionOptions
    })

    const bulkMenuLabel = computed(() => {
        if (shouldShowBulkGroupPicker.value) return 'Выберите группу'
        if (shouldShowBulkStatusPicker.value) return 'Выберите статус'
        if (shouldShowBulkContractPicker.value) return 'Выберите договор'
        return 'Сначала выберите действие'
    })

    const bulkMenuValue = computed({
        get() {
            if (shouldShowBulkGroupPicker.value) return bulkTargetGroupId.value
            if (shouldShowBulkStatusPicker.value) return bulkTargetStatus.value
            if (shouldShowBulkContractPicker.value) return bulkTargetContract.value
            return bulkAction.value
        },
        set(value) {
            if (shouldShowBulkGroupPicker.value) {
                bulkTargetGroupId.value = value
                return
            }
            if (shouldShowBulkStatusPicker.value) {
                bulkTargetStatus.value = value
                return
            }
            if (shouldShowBulkContractPicker.value) {
                bulkTargetContract.value = value
                return
            }
            bulkAction.value = value
        }
    })

    const canApplyBulkAction = computed(() => {
        if (selectedStudentCount.value === 0) return false
        if (bulkAction.value === 'clear') return true
        if (bulkAction.value === 'move') return Number(bulkTargetGroupId.value) > 0
        if (bulkAction.value === 'status') return Boolean(bulkTargetStatus.value)
        if (bulkAction.value === 'contract') return Boolean(bulkTargetContract.value)
        if (bulkAction.value === 'delete') return true
        return false
    })

    function resetBulkControls() {
        bulkAction.value = ''
        bulkTargetGroupId.value = null
        bulkTargetStatus.value = ''
        bulkTargetContract.value = ''
    }

    function clearSelectedStudents() {
        if (selection?.clearSelection) {
            selection.clearSelection()
        }
        resetBulkControls()
    }

    const applyBulkGroupChange = async (targetGroupId = bulkTargetGroupId.value) => {
        if (selectedStudentIds.value.length === 0) {
            errorModalStore.openErrorModal('Выберите учеников для изменения группы.')
            return
        }

        const targetGroup =
            Number(targetGroupId) > 0
                ? groupsStore.groups.find((group) => Number(group.id) === Number(targetGroupId))
                : null
        const targetTitle = targetGroup ? `"${targetGroup.name}"` : 'Без группы'

        await confirmAction({
            title: 'Изменить группу учеников?',
            variant: 'warning',
            confirmText: 'Изменить группу',
            message: `Изменить группу для выбранных учеников (${selectedStudentCount.value}) на ${targetTitle}?`,
            action: async () => {
                const result = await studentDirectoryStore.updateStudentsGroup(
                    selectedStudentIds.value,
                    targetGroupId
                )
                if (!result?.success) {
                    errorModalStore.openErrorModal(
                        result?.message || 'Не удалось изменить группу выбранных учеников.'
                    )
                    return false
                }

                clearSelectedStudents()
                if (typeof onSuccess === 'function') {
                    onSuccess('group', result)
                }
                return result
            },
            successTitle: 'Готово',
            successMessage: (result) =>
                `Обновлено учеников: ${result?.updated || selectedStudentCount.value}`
        })
    }

    const applyBulkFieldChange = async (field, value, label) => {
        if (selectedStudentIds.value.length === 0) {
            errorModalStore.openErrorModal('Выберите учеников для массового изменения.')
            return
        }

        await confirmAction({
            title: 'Изменить данные учеников?',
            variant: 'warning',
            confirmText: 'Изменить',
            message: `Точно изменить ${label} для выбранных учеников (${selectedStudentCount.value}) на "${value}"?`,
            action: async () => {
                const updater =
                    field === 'status'
                        ? studentDirectoryStore.updateStudentsStatus
                        : studentDirectoryStore.updateStudentsContract
                const result = await updater(selectedStudentIds.value, value)
                if (!result?.success) {
                    errorModalStore.openErrorModal(
                        result?.message || `Не удалось изменить ${label} выбранных учеников.`
                    )
                    return false
                }

                clearSelectedStudents()
                if (typeof onSuccess === 'function') {
                    onSuccess(field, result)
                }
                return result
            },
            successTitle: 'Готово',
            successMessage: (result) => `Обновлено учеников: ${result?.updated || 0}`
        })
    }

    const applyBulkDelete = async () => {
        if (selectedStudentIds.value.length === 0) {
            errorModalStore.openErrorModal('Выберите учеников для удаления.')
            return
        }

        await confirmAction({
            title: 'Удалить выбранных учеников?',
            variant: 'danger',
            confirmText: 'Удалить',
            message: `Точно удалить выбранных учеников (${selectedStudentCount.value})? Это действие нельзя отменить.`,
            action: async () => {
                const result = await studentDirectoryStore.removeStudents(selectedStudentIds.value)
                if (!result?.success) {
                    errorModalStore.openErrorModal(
                        result?.message || 'Не удалось удалить выбранных учеников.'
                    )
                    return false
                }

                clearSelectedStudents()
                if (typeof onSuccess === 'function') {
                    onSuccess('delete', result)
                }
                return result
            },
            successTitle: 'Готово',
            successMessage: (result) => `Удалено учеников: ${result?.deleted || 0}`
        })
    }

    const applyBulkAction = async () => {
        if (!bulkAction.value) {
            errorModalStore.openErrorModal('Сначала выберите действие.')
            return
        }

        if (bulkAction.value === 'clear') {
            return await applyBulkGroupChange(0)
        }

        if (bulkAction.value === 'move') {
            return await applyBulkGroupChange(bulkTargetGroupId.value)
        }

        if (bulkAction.value === 'status') {
            return await applyBulkFieldChange('status', bulkTargetStatus.value, 'статус')
        }

        if (bulkAction.value === 'contract') {
            return await applyBulkFieldChange('contract', bulkTargetContract.value, 'договор')
        }

        if (bulkAction.value === 'delete') {
            return await applyBulkDelete()
        }
    }

    return {
        bulkAction,
        bulkTargetGroupId,
        bulkTargetStatus,
        bulkTargetContract,
        selectedStudentIds,
        selectedStudentCount,
        bulkActionOptions,
        bulkGroupOptions,
        bulkStatusOptions,
        bulkContractOptions,
        shouldShowBulkGroupPicker,
        shouldShowBulkStatusPicker,
        shouldShowBulkContractPicker,
        isBulkTargetSelection,
        bulkMenuOptions,
        bulkMenuLabel,
        bulkMenuValue,
        canApplyBulkAction,
        resetBulkControls,
        clearSelectedStudents,
        applyBulkAction,
        applyBulkGroupChange,
        applyBulkFieldChange,
        applyBulkDelete
    }
}
