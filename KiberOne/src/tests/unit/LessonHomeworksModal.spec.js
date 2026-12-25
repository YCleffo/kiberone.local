import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { setupTestPinia } from '@/tests/helpers'

const { openModal, confirmAction } = vi.hoisted(() => ({
    openModal: vi.fn(),
    confirmAction: vi.fn()
}))

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

vi.mock('@/shared/stores/interface/modalStore.js', () => ({
    useModalStore: () => ({ openModal })
}))

vi.mock('@/shared/lib/composables/useConfirm.js', () => ({
    confirmAction
}))

import api from '@/shared/lib/http/axios.js'
import LessonHomeworksModal from '@/features/staff/forms/LessonHomeworksModal.vue'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'

const mockHomework = {
    id: 5,
    title: 'Домашнее задание по модулю',
    deadline_at: '2026-01-20 10:00:00',
    assigned_count: 3,
    submissions_count: 1,
    accepted_count: 0,
    pending_count: 1
}

describe('LessonHomeworksModal.vue', () => {
    beforeEach(() => {
        setupTestPinia()
        vi.clearAllMocks()
    })

    it('opens homework actions through the shared context menu', async () => {
        api.get.mockResolvedValueOnce({
            data: { data: { homeworks: [mockHomework] } }
        })

        const wrapper = mount(LessonHomeworksModal, {
            props: { lessonId: 77, lessonNumber: 2 }
        })
        await flushPromises()

        const trigger = wrapper.find('.row-actions-btn')
        expect(trigger.exists()).toBe(true)
        expect(trigger.classes()).toContain('btn--icon-only')
        expect(trigger.attributes('type')).toBe('button')
        expect(trigger.find('.icon-dots-horizontal').exists()).toBe(true)
        await trigger.trigger('click')

        const menuStore = useContextMenuStore()
        expect(menuStore.isVisible).toBe(true)
        expect(menuStore.menuItems.map((item) => item.label)).toEqual([
            'Проверить ответы',
            'Редактировать задание',
            'Удалить задание'
        ])

        menuStore.menuItems[0].action()
        expect(openModal).toHaveBeenCalledWith(
            expect.stringContaining('Домашнее задание по модулю'),
            expect.anything(),
            expect.objectContaining({ homework: expect.objectContaining({ id: 5 }) })
        )

        menuStore.menuItems[2].action()
        expect(confirmAction).toHaveBeenCalledWith(
            expect.objectContaining({
                title: 'Удалить домашнее задание?',
                confirmText: 'Удалить'
            })
        )
    })
})
