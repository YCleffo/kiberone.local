import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { setupTestPinia } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

import api from '@/shared/lib/http/axios.js'
import ModuleLessonsPanel from '@/features/staff/components/ModuleLessonsPanel.vue'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'

const mockLesson = {
    id: 11,
    lesson_number: 3,
    starts_at: '2026-01-15 10:00:00',
    status: 'planned',
    homework_count: 2,
    present_count: 1,
    attendance_count: 2,
    absent_count: 1
}

describe('ModuleLessonsPanel.vue', () => {
    beforeEach(() => {
        setupTestPinia()
        vi.clearAllMocks()
    })

    it('opens lesson actions through the shared context menu and emits handlers', async () => {
        api.get.mockResolvedValueOnce({ data: { data: [mockLesson] } })

        const wrapper = mount(ModuleLessonsPanel, {
            props: { groupModule: { id: 10 } }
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
            'Домашние задания (2)',
            'Изменить занятие',
            'Отменить занятие',
            'Удалить занятие'
        ])

        menuStore.menuItems[0].action()
        expect(wrapper.emitted('open-homeworks')?.[0]?.[0]).toMatchObject({ id: 11 })

        menuStore.menuItems[1].action()
        expect(wrapper.emitted('edit-lesson')?.[0]?.[0]).toMatchObject({ id: 11 })

        menuStore.menuItems[2].action()
        expect(wrapper.emitted('cancel-lesson')?.[0]?.[0]).toMatchObject({ id: 11 })

        menuStore.menuItems[3].action()
        expect(wrapper.emitted('delete-lesson')?.[0]?.[0]).toMatchObject({ id: 11 })
    })
})
