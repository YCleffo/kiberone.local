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

        // Parent directory and the linked student for a scoped tutor result
        selectResult({ type: 'parent', id: 42 })
        expect(router.push).toHaveBeenCalledWith({ name: 'administration-parents', query: { parentId: 42 } })
        selectResult({ type: 'parent', id: 42, student_id: 10 })
        expect(router.push).toHaveBeenCalledWith({ name: 'students', query: { studentId: 10 } })

        // Group
        selectResult({ type: 'group', id: 5 })
        expect(router.push).toHaveBeenCalledWith({ name: 'group', query: { group: 5 } })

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
        expect(router.push).toHaveBeenCalledWith({ name: 'module', query: { tab: 'catalog', catalogId: 3 } })

        expect(onSelect).toHaveBeenCalledTimes(8)
    })

    it('opens a dialog only for an available chat user', () => {
        const router = createRouterMock()
        const onSelect = vi.fn()
        const { openChat } = useSearchNavigation({ router, onSelect })

        openChat({ type: 'student', id: 15, chat_user_id: 15 })
        expect(router.push).toHaveBeenCalledWith({ name: 'chat', query: { to: 15 } })
        openChat({ type: 'admin', id: 15, chat_user_id: 1000000015 })
        expect(router.push).toHaveBeenCalledWith({ name: 'chat', query: { to: 1000000015 } })
        openChat({ type: 'parent', id: 15 })
        expect(router.push).toHaveBeenCalledTimes(2)
        expect(onSelect).toHaveBeenCalledTimes(2)
    })

    it('getSearchResultTypeColor returns expected colors', () => {
        expect(getSearchResultTypeColor('student')).toBe('var(--interactive-color)')
        expect(getSearchResultTypeColor('group')).toBe('var(--main-color)')
        expect(getSearchResultTypeColor('unknown')).toBe('var(--main-color)')
    })
})

describe('SearchResultItem.vue', () => {
    const studentItem = {
        id: 1,
        chat_user_id: 1,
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

    it('renders only chat quick action and emits it without triggering select', async () => {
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
        expect(actionBtns.length).toBe(1)
        expect(wrapper.find('[aria-label="Позвонить"]').exists()).toBe(false)

        await actionBtns[0].trigger('click')
        expect(wrapper.emitted('chat')).toBeTruthy()
        expect(wrapper.emitted('chat')[0]).toEqual([studentItem])

        // Select should NOT have been triggered because of @click.stop
        expect(wrapper.emitted('select')).toBeFalsy()
    })

    it('does not render a chat button for a parent without a chat identity', () => {
        const wrapper = mount(SearchResultItem, {
            props: {
                item: { type: 'parent', id: 10, title: 'Родитель', phone: '+79991112233' },
                variant: 'spotlight'
            },
            global: { stubs: ['AppIcon'] }
        })
        expect(wrapper.find('.quick-action-btn').exists()).toBe(false)
    })
})
