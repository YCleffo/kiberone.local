import { describe, it, expect, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import {
    useSearchNavigation,
    getSearchResultTypeColor
} from '@/shared/lib/composables/useSearchNavigation.js'
import { createRouterMock } from '@/tests/helpers'

describe('useSearchNavigation', () => {
    it('selectResult routes correctly for different entity types', () => {
        const router = createRouterMock()
        const onSelect = vi.fn()
        const { selectResult } = useSearchNavigation({ router, onSelect })

        // Student
        selectResult({ type: 'student', id: 10, student_id: 10 })
        expect(router.push).toHaveBeenCalledWith({ name: 'students', query: { studentId: 10 } })

        // Parent (uses parent id as studentId fallback or parent's id)
        selectResult({ type: 'parent', id: 42 })
        expect(router.push).toHaveBeenCalledWith({ name: 'students', query: { studentId: 42 } })

        // Group
        selectResult({ type: 'group', id: 5 })
        expect(router.push).toHaveBeenCalledWith({ name: 'group', query: { id: 5 } })

        // Homework
        selectResult({ type: 'homework', id: 8 })
        expect(router.push).toHaveBeenCalledWith({ name: 'homework-tutor', query: { id: 8 } })

        // Admin
        selectResult({ type: 'admin', id: 99 })
        expect(router.push).toHaveBeenCalledWith({ name: 'staff-profile', params: { staffId: 99 } })

        // Task
        selectResult({ type: 'task', id: 77 })
        expect(router.push).toHaveBeenCalledWith({ name: 'home', query: { task_id: 77 } })

        // Module
        selectResult({ type: 'module', id: 3 })
        expect(router.push).toHaveBeenCalledWith({ name: 'module', query: { id: 3 } })

        expect(onSelect).toHaveBeenCalledTimes(7)
    })

    it('quickAction handles chat and call', () => {
        const router = createRouterMock()
        const onSelect = vi.fn()
        const { quickAction } = useSearchNavigation({ router, onSelect })

        // Chat
        quickAction({ type: 'student', id: 15, student_id: 15 }, 'chat')
        expect(router.push).toHaveBeenCalledWith({ name: 'chat-profile', params: { userId: 15 } })
        expect(onSelect).toHaveBeenCalled()

        // Call
        const originalLocation = window.location
        delete window.location
        window.location = { href: '' }

        quickAction({ type: 'parent', phone: '+79991234567' }, 'call')
        expect(window.location.href).toBe('tel:+79991234567')

        window.location = originalLocation
    })

    it('getSearchResultTypeColor returns expected colors', () => {
        expect(getSearchResultTypeColor('student')).toBe('var(--blue__white)')
        expect(getSearchResultTypeColor('group')).toBe('var(--main-color)')
        expect(getSearchResultTypeColor('unknown')).toBe('var(--main-color)')
    })
})

describe('SearchResultItem.vue', () => {
    const studentItem = {
        id: 1,
        type: 'student',
        title: 'Иван Иванов',
        subtitle: 'Группа Junior-1',
        avatar: 'https://example.com/avatar.jpg',
        is_online: true,
        phone: '+79991112233',
        roleLabel: 'Ученик'
    }

    it('renders avatar image, online indicator and title in view mode', () => {
        const wrapper = mount(SearchResultItem, {
            props: {
                item: studentItem,
                variant: 'view'
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.classes()).toContain('search-result-item--view')
        expect(wrapper.find('.search-result-avatar-img').exists()).toBe(true)
        expect(wrapper.find('.search-result-avatar-img').attributes('src')).toBe(studentItem.avatar)
        expect(wrapper.find('.search-result-online-indicator').exists()).toBe(true)
        expect(wrapper.find('.search-result-title').text()).toContain('Иван Иванов')
        expect(wrapper.find('.search-result-role-label').text()).toContain('(Ученик)')
        expect(wrapper.find('.search-result-subtitle').text()).toBe('Группа Junior-1')
    })

    it('renders type badge in spotlight mode', () => {
        const wrapper = mount(SearchResultItem, {
            props: {
                item: studentItem,
                variant: 'spotlight',
                isSelected: true
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.classes()).toContain('search-result-item--spotlight')
        expect(wrapper.classes()).toContain('is-selected')
        expect(wrapper.find('.search-result-type-badge').text()).toBe('Ученик')
    })

    it('emits select when clicked', async () => {
        const wrapper = mount(SearchResultItem, {
            props: {
                item: studentItem,
                variant: 'view'
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        await wrapper.trigger('click')
        expect(wrapper.emitted('select')).toBeTruthy()
        expect(wrapper.emitted('select')[0]).toEqual([studentItem])
    })

    it('emits quick-action on chat and call clicks without triggering select', async () => {
        const wrapper = mount(SearchResultItem, {
            props: {
                item: studentItem,
                variant: 'view'
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        const actionBtns = wrapper.findAll('.quick-action-btn')
        expect(actionBtns.length).toBe(2)

        // Chat button
        await actionBtns[0].trigger('click')
        expect(wrapper.emitted('quick-action')).toBeTruthy()
        expect(wrapper.emitted('quick-action')[0]).toEqual([{ item: studentItem, action: 'chat' }])

        // Call button
        await actionBtns[1].trigger('click')
        expect(wrapper.emitted('quick-action')[1]).toEqual([{ item: studentItem, action: 'call' }])

        // Select should NOT have been triggered because of @click.stop
        expect(wrapper.emitted('select')).toBeFalsy()
    })
})
