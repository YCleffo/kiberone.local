import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppStatCard from '@/shared/ui/display/AppStatCard.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'

describe('AppStatCard.vue', () => {
    it('renders label, value, and note correctly', () => {
        const wrapper = mount(AppStatCard, {
            props: {
                label: 'Всего сотрудников',
                value: 42,
                note: 'Активных 38'
            }
        })

        expect(wrapper.find('.admin-summary-card__label').text()).toBe('Всего сотрудников')
        expect(wrapper.find('.admin-summary-card__value').text()).toBe('42')
        expect(wrapper.find('.admin-summary-card__note').text()).toBe('Активных 38')
        expect(wrapper.classes()).toContain('admin-summary-card')
    })

    it('supports custom slots for prefix and suffix', () => {
        const wrapper = mount(AppStatCard, {
            props: {
                label: 'Баланс',
                value: 1000
            },
            slots: {
                'value-prefix': '<span class="prefix">₽</span>',
                'value-suffix': '<span class="suffix">.00</span>'
            }
        })

        expect(wrapper.find('.prefix').text()).toBe('₽')
        expect(wrapper.find('.suffix').text()).toBe('.00')
    })

    it('applies custom classes and active state', () => {
        const wrapper = mount(AppStatCard, {
            props: {
                label: 'Тест',
                value: 10,
                isActive: true,
                cardClass: 'custom-card',
                valueClass: 'custom-value',
                labelClass: 'custom-label'
            }
        })

        expect(wrapper.classes()).toContain('custom-card')
        expect(wrapper.classes()).toContain('is-active')
        expect(wrapper.find('.custom-value').exists()).toBe(true)
        expect(wrapper.find('.custom-label').exists()).toBe(true)
    })
})

describe('AppStatSummaryGrid.vue', () => {
    it('renders default slot content', () => {
        const wrapper = mount(AppStatSummaryGrid, {
            slots: {
                default: '<div class="slot-item">Item 1</div>'
            }
        })

        expect(wrapper.find('.admin-summary-grid').exists()).toBe(true)
        expect(wrapper.find('.slot-item').text()).toBe('Item 1')
    })

    it('renders cards from items prop and emits item-click', async () => {
        const items = [
            { id: 'all', label: 'Все', value: 10 },
            { id: 'teachers', label: 'Тьюторы', value: 5 }
        ]

        const wrapper = mount(AppStatSummaryGrid, {
            props: {
                items,
                activeId: 'teachers'
            }
        })

        const cards = wrapper.findAllComponents(AppStatCard)
        expect(cards.length).toBe(2)
        expect(cards[0].props('isActive')).toBe(false)
        expect(cards[1].props('isActive')).toBe(true)

        await cards[0].trigger('click')
        expect(wrapper.emitted('item-click')).toBeTruthy()
        expect(wrapper.emitted('item-click')[0][0]).toEqual(items[0])
    })
})
