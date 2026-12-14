import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'

describe('AppEmptyState.vue', () => {
    it('renders title and description correctly', () => {
        const wrapper = mount(AppEmptyState, {
            props: {
                title: 'Ничего не найдено',
                description: 'Попробуйте изменить параметры поиска'
            }
        })

        expect(wrapper.find('.app-empty-state__title').text()).toBe('Ничего не найдено')
        expect(wrapper.find('.app-empty-state__description').text()).toBe(
            'Попробуйте изменить параметры поиска'
        )
        expect(wrapper.classes()).toContain('app-empty-state')
    })

    it('renders icon when icon prop is provided', () => {
        const wrapper = mount(AppEmptyState, {
            props: {
                icon: 'search',
                title: 'Пусто'
            }
        })

        expect(wrapper.findComponent({ name: 'AppIcon' }).exists()).toBe(true)
        expect(wrapper.findComponent({ name: 'AppIcon' }).props('name')).toBe('search')
    })

    it('supports default slot and custom slots', () => {
        const wrapper = mount(AppEmptyState, {
            slots: {
                default: '<span class="custom-content">Кастомный контент</span>',
                title: '<h4 class="custom-title">Кастомный заголовок</h4>'
            }
        })

        expect(wrapper.find('.custom-content').text()).toBe('Кастомный контент')
        expect(wrapper.find('.custom-title').text()).toBe('Кастомный заголовок')
    })

    it('renders action button and emits action-click', async () => {
        const wrapper = mount(AppEmptyState, {
            props: {
                title: 'Нет данных',
                actionText: 'Создать запись',
                actionVariant: 'primary'
            }
        })

        const btn = wrapper.findComponent({ name: 'AppButton' })
        expect(btn.exists()).toBe(true)
        expect(btn.text()).toBe('Создать запись')

        await btn.trigger('click')
        expect(wrapper.emitted('action-click')).toBeTruthy()
    })
})
