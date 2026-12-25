import { describe, expect, it, vi, beforeEach } from 'vitest'
import { ref } from 'vue'
import {
    useStudentBulkActions,
    DEFAULT_BULK_ACTION_OPTIONS,
    FULL_BULK_ACTION_OPTIONS
} from '@/features/staff/composables/useStudentBulkActions.js'

const mocks = vi.hoisted(() => ({
    openErrorModal: vi.fn(),
    confirmAction: vi.fn(),
    updateStudentsGroup: vi.fn(),
    updateStudentsStatus: vi.fn(),
    updateStudentsContract: vi.fn(),
    removeStudents: vi.fn(),
    groups: [
        { id: 1, name: 'Group 1' },
        { id: 2, name: 'Group 2' },
        { id: 3, name: 'Group 3' }
    ]
}))

vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({
        openErrorModal: mocks.openErrorModal
    })
}))

vi.mock('@/shared/lib/composables/useConfirm.js', () => ({
    confirmAction: (args) => mocks.confirmAction(args)
}))

vi.mock('@/features/staff/stores/groupsStore.js', () => ({
    useGroupsStore: () => ({
        groups: mocks.groups
    })
}))

vi.mock('@/features/staff/stores/studentDirectoryStore.js', () => ({
    useStudentDirectoryStore: () => ({
        updateStudentsGroup: mocks.updateStudentsGroup,
        updateStudentsStatus: mocks.updateStudentsStatus,
        updateStudentsContract: mocks.updateStudentsContract,
        removeStudents: mocks.removeStudents
    })
}))

describe('useStudentBulkActions composable', () => {
    let mockSelection

    beforeEach(() => {
        vi.clearAllMocks()
        mockSelection = {
            selectedIds: ref([10, 20]),
            selectedCount: ref(2),
            clearSelection: vi.fn()
        }
    })

    it('initializes with default options and reactive values', () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })

        expect(bulk.bulkAction.value).toBe('')
        expect(bulk.bulkTargetGroupId.value).toBeNull()
        expect(bulk.selectedStudentIds.value).toEqual([10, 20])
        expect(bulk.selectedStudentCount.value).toBe(2)
        expect(bulk.bulkActionOptions).toEqual(FULL_BULK_ACTION_OPTIONS)
        expect(bulk.bulkGroupOptions.value).toHaveLength(3)
        expect(bulk.canApplyBulkAction.value).toBe(false)
    })

    it('filters out excludeGroupId when provided', () => {
        const excludeRef = ref(2)
        const bulk = useStudentBulkActions({
            selection: mockSelection,
            excludeGroupId: excludeRef,
            actionOptions: DEFAULT_BULK_ACTION_OPTIONS
        })

        expect(bulk.bulkActionOptions).toEqual(DEFAULT_BULK_ACTION_OPTIONS)
        expect(bulk.bulkGroupOptions.value).toEqual([
            { value: 1, label: 'Group 1' },
            { value: 3, label: 'Group 3' }
        ])
    })

    it('uses one contextual menu for action and target selection', () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })

        expect(bulk.bulkMenuOptions.value).toEqual(FULL_BULK_ACTION_OPTIONS)
        expect(bulk.bulkMenuLabel.value).toBe('Сначала выберите действие')
        expect(bulk.isBulkTargetSelection.value).toBe(false)

        bulk.bulkMenuValue.value = 'contract'

        expect(bulk.bulkAction.value).toBe('contract')
        expect(bulk.bulkMenuOptions.value).toEqual(bulk.bulkContractOptions)
        expect(bulk.bulkMenuLabel.value).toBe('Выберите договор')
        expect(bulk.isBulkTargetSelection.value).toBe(true)

        bulk.bulkMenuValue.value = 'да'

        expect(bulk.bulkAction.value).toBe('contract')
        expect(bulk.bulkTargetContract.value).toBe('да')

        bulk.resetBulkControls()

        expect(bulk.bulkMenuValue.value).toBe('')
        expect(bulk.isBulkTargetSelection.value).toBe(false)
    })

    it('evaluates canApplyBulkAction correctly for all action types', () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })

        bulk.bulkAction.value = 'clear'
        expect(bulk.canApplyBulkAction.value).toBe(true)

        bulk.bulkAction.value = 'move'
        expect(bulk.canApplyBulkAction.value).toBe(false)
        bulk.bulkTargetGroupId.value = 1
        expect(bulk.canApplyBulkAction.value).toBe(true)

        bulk.bulkAction.value = 'status'
        expect(bulk.canApplyBulkAction.value).toBe(false)
        bulk.bulkTargetStatus.value = 'Активный'
        expect(bulk.canApplyBulkAction.value).toBe(true)

        bulk.bulkAction.value = 'contract'
        expect(bulk.canApplyBulkAction.value).toBe(false)
        bulk.bulkTargetContract.value = 'да'
        expect(bulk.canApplyBulkAction.value).toBe(true)

        bulk.bulkAction.value = 'delete'
        expect(bulk.canApplyBulkAction.value).toBe(true)
    })

    it('resets controls and clears selection via clearSelectedStudents', () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })
        bulk.bulkAction.value = 'move'
        bulk.bulkTargetGroupId.value = 1

        bulk.clearSelectedStudents()

        expect(mockSelection.clearSelection).toHaveBeenCalledTimes(1)
        expect(bulk.bulkAction.value).toBe('')
        expect(bulk.bulkTargetGroupId.value).toBeNull()
    })

    it('shows error if applyBulkAction is called without action selected', () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })
        bulk.applyBulkAction()

        expect(mocks.openErrorModal).toHaveBeenCalledWith('Сначала выберите действие.')
    })

    it('calls confirmAction for bulk group move', async () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })
        bulk.bulkAction.value = 'move'
        bulk.bulkTargetGroupId.value = 1

        mocks.confirmAction.mockImplementation(async ({ action }) => {
            mocks.updateStudentsGroup.mockResolvedValue({ success: true, updated: 2 })
            return await action()
        })

        await bulk.applyBulkAction()

        expect(mocks.confirmAction).toHaveBeenCalledWith(
            expect.objectContaining({
                message: expect.stringContaining('на "Group 1"?')
            })
        )
        expect(mocks.updateStudentsGroup).toHaveBeenCalledWith([10, 20], 1)
        expect(mockSelection.clearSelection).toHaveBeenCalled()
    })

    it('calls confirmAction for bulk delete and executes removeStudents', async () => {
        const bulk = useStudentBulkActions({ selection: mockSelection })
        bulk.bulkAction.value = 'delete'

        mocks.confirmAction.mockImplementation(async ({ action }) => {
            mocks.removeStudents.mockResolvedValue({ success: true, deleted: 2 })
            return await action()
        })

        await bulk.applyBulkAction()

        expect(mocks.confirmAction).toHaveBeenCalledWith(
            expect.objectContaining({
                message: expect.stringContaining('Точно удалить выбранных учеников (2)?')
            })
        )
        expect(mocks.removeStudents).toHaveBeenCalledWith([10, 20])
        expect(mockSelection.clearSelection).toHaveBeenCalled()
    })
})
