import { describe, it, expect, vi, beforeEach } from 'vitest'
import { ref } from 'vue'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'

const mocks = vi.hoisted(() => ({
    confirmAction: vi.fn(),
    openErrorModal: vi.fn(),
    closeModal: vi.fn()
}))

vi.mock('@/shared/lib/composables/useConfirm.js', () => ({
    confirmAction: (args) => mocks.confirmAction(args)
}))

vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({ openErrorModal: mocks.openErrorModal })
}))

vi.mock('@/shared/stores/interface/modalStore.js', () => ({
    useModalStore: () => ({ closeModal: mocks.closeModal })
}))

describe('useDirtySnapshot', () => {
    it('detects changes between current state and snapshot', () => {
        const state = ref({ name: 'Alpha', age: 10 })
        const { isDirty, resetDirty } = useDirtySnapshot(() => state.value)

        expect(isDirty.value).toBe(false)

        state.value = { name: 'Beta', age: 10 }
        expect(isDirty.value).toBe(true)

        resetDirty()
        expect(isDirty.value).toBe(false)
    })
})

describe('useAsyncAction', () => {
    it('tracks loading and error state properly', async () => {
        const operation = vi.fn().mockResolvedValue('success')
        const { isLoading, error, execute } = useAsyncAction(operation)

        expect(isLoading.value).toBe(false)
        const promise = execute('arg1')
        expect(isLoading.value).toBe(true)
        const result = await promise
        expect(isLoading.value).toBe(false)
        expect(result).toBe('success')
        expect(error.value).toBeNull()
    })

    it('captures errors and resets loading in finally', async () => {
        const failingOp = vi.fn().mockRejectedValue(new Error('boom'))
        const { isLoading, error, execute } = useAsyncAction(failingOp, {
            onError: (err) => err
        })

        await execute()
        expect(isLoading.value).toBe(false)
        expect(error.value?.message).toBe('boom')
    })
})

describe('useEntityDelete', () => {
    beforeEach(() => {
        vi.clearAllMocks()
    })

    it('shows error if entity ID is missing', async () => {
        const deleteAction = vi.fn()
        const { confirmAndDelete } = useEntityDelete({ deleteAction })

        const res = await confirmAndDelete(null)
        expect(res).toBe(false)
        expect(mocks.openErrorModal).toHaveBeenCalledWith(
            expect.stringContaining('идентификатор не указан')
        )
    })

    it('triggers confirmAction and executes deleteAction on confirmation', async () => {
        const deleteAction = vi.fn().mockResolvedValue({ success: true })
        const onSuccess = vi.fn()
        const { confirmAndDelete } = useEntityDelete({
            deleteAction,
            title: 'Удалить задачу?',
            onSuccess
        })

        mocks.confirmAction.mockImplementation(async ({ action }) => {
            return await action()
        })

        await confirmAndDelete({ id: 42, name: 'Task 42' })

        expect(mocks.confirmAction).toHaveBeenCalledWith(
            expect.objectContaining({
                title: 'Удалить задачу?',
                variant: 'danger'
            })
        )
        expect(deleteAction).toHaveBeenCalledWith(42, { id: 42, name: 'Task 42' })
        expect(mocks.closeModal).toHaveBeenCalled()
        expect(onSuccess).toHaveBeenCalled()
    })
})
