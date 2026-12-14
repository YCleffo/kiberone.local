import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppCard from '@/shared/ui/display/AppCard.vue'

describe('AppCard.vue', () => {
    it('renders default slot content', () => {
        const wrapper = mount(AppCard, {
            slots: {
                default: '<span class="test-content">Контент карточки</span>'
            }
        })

        expect(wrapper.find('.test-content').exists()).toBe(true)
        expect(wrapper.text()).toContain('Контент карточки')
    })

    it('renders title and subtitle when provided', () => {
        const wrapper = mount(AppCard, {
            props: {
                title: 'Список пользователей',
                subtitle: 'Всего 42 человека'
            }
        })

        expect(wrapper.find('.app-card__title').text()).toBe('Список пользователей')
        expect(wrapper.find('.app-card__subtitle').text()).toBe('Всего 42 человека')
    })

    it('renders custom header, title, actions and footer slots', () => {
        const wrapper = mount(AppCard, {
            props: {
                title: 'Дефолтный тайтл'
            },
            slots: {
                title: '<h3>Кастомный заголовок</h3>',
                actions: '<button class="test-action-btn">Действие</button>',
                footer: '<div class="test-footer">Пагинация</div>'
            }
        })

        expect(wrapper.text()).toContain('Кастомный заголовок')
        expect(wrapper.find('.test-action-btn').exists()).toBe(true)
        expect(wrapper.find('.test-footer').exists()).toBe(true)
    })

    it('applies variant classes correctly', () => {
        const panelWrapper = mount(AppCard, {
            props: { variant: 'panel' }
        })
        expect(panelWrapper.classes()).toContain('app-card--panel')

        const cardWrapper = mount(AppCard, {
            props: { variant: 'card' }
        })
        expect(cardWrapper.classes()).toContain('app-card--card')

        const outlineWrapper = mount(AppCard, {
            props: { variant: 'outline' }
        })
        expect(outlineWrapper.classes()).toContain('app-card--outline')
    })

    it('applies padding and radius classes', () => {
        const wrapper = mount(AppCard, {
            props: {
                padding: 'sm',
                radius: 'md'
            }
        })

        expect(wrapper.classes()).toContain('app-card--pad-sm')
        expect(wrapper.classes()).toContain('app-card--radius-md')
    })

    it('displays loading indicator and hides content when loading is true', () => {
        const wrapper = mount(AppCard, {
            props: {
                loading: true,
                loadingText: 'Идет загрузка данных...'
            },
            slots: {
                default: '<span class="hidden-content">Контент</span>'
            }
        })

        expect(wrapper.find('.hidden-content').exists()).toBe(false)
        expect(wrapper.find('.app-card__loading-wrap').exists()).toBe(true)
        expect(wrapper.text()).toContain('Идет загрузка данных...')
    })

    it('displays AppEmptyState when empty is true', () => {
        const wrapper = mount(AppCard, {
            props: {
                empty: true,
                emptyTitle: 'Ничего не найдено',
                emptyDescription: 'Попробуйте сбросить фильтры',
                emptyIcon: 'search'
            },
            slots: {
                default: '<span class="hidden-content">Контент</span>'
            }
        })

        expect(wrapper.find('.hidden-content').exists()).toBe(false)
        expect(wrapper.text()).toContain('Ничего не найдено')
        expect(wrapper.text()).toContain('Попробуйте сбросить фильтры')
    })

    it('renders as custom HTML tag via as prop', () => {
        const wrapper = mount(AppCard, {
            props: { as: 'section' }
        })

        expect(wrapper.element.tagName.toLowerCase()).toBe('section')
    })
})
