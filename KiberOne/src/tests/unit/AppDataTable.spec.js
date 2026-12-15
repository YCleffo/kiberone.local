import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'

const columns = [
    { key: 'name', label: 'Имя' },
    { key: 'email', label: 'Почта' }
]

describe('AppDataTable', () => {
    it('renders unified rows, custom cell slots and emits header clicks', async () => {
        const wrapper = mount(AppDataTable, {
            props: {
                columns,
                rows: [
                    { id: 1, name: 'Иван', email: 'ivan@example.com' },
                    { id: 2, name: 'Пётр', email: 'petr@example.com' }
                ]
            },
            slots: {
                'cell-name':
                    '<template #cell-name="{ row }"><strong class="custom-name">{{ row.name }}</strong></template>'
            }
        })

        expect(wrapper.findAll('.app-data-table__row')).toHaveLength(3)
        expect(wrapper.find('.custom-name').text()).toBe('Иван')
        await wrapper.find('.app-data-table__cell--head').trigger('click')
        expect(wrapper.emitted('header-click')[0][0].key).toBe('name')
    })

    it('shows empty state and applies crosshair classes on hover without reactive rerender', async () => {
        const wrapper = mount(AppDataTable, {
            props: { columns, rows: [], emptyTitle: 'Пусто' }
        })
        expect(wrapper.text()).toContain('Пусто')

        const filled = mount(AppDataTable, {
            props: {
                columns,
                rows: [
                    { id: 1, name: 'A', email: 'a@b.c' },
                    { id: 2, name: 'B', email: 'b@b.c' }
                ]
            }
        })
        const row = filled.find('.app-data-table__row:not(.app-data-table__row--head)')
        const cells = filled.findAll(
            '.app-data-table__row:not(.app-data-table__row--head) .app-data-table__cell'
        )
        cells[0].element.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }))
        await filled.vm.$nextTick()
        expect(cells[0].classes()).toContain('is-crosshair')
        expect(row.classes()).toContain('is-row-hover')
        expect(filled.attributes('data-hover-col')).toBe('0')

        await row.trigger('contextmenu')
        expect(filled.emitted('row-contextmenu')?.[0]?.[0]).toMatchObject({ id: 1 })

        await filled.trigger('mouseleave')
        expect(cells[0].classes()).not.toContain('is-crosshair')
        expect(row.classes()).not.toContain('is-row-hover')
        expect(filled.attributes('data-hover-col')).toBeUndefined()
    })

    it('uses themed scrolling and keeps column min widths from collapsing', () => {
        const wrapper = mount(AppDataTable, {
            props: {
                columns: [
                    { key: 'name', label: 'Имя' },
                    { key: 'email', label: 'Почта', width: 'minmax(0, 1fr)' }
                ],
                rows: [{ id: 1, name: 'Иван', email: 'ivan@example.com' }]
            }
        })

        expect(wrapper.classes()).toContain('scrollbar')
        const style = wrapper.attributes('style') || ''
        expect(style).toContain('--data-table-min-width')
        expect(style).not.toContain('minmax(0')
        expect(style).toContain('minmax(120px, 1fr)')
    })
})
