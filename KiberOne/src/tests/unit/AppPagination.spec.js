import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppPagination from '@/shared/ui/navigation/controls/AppPagination.vue'
import { calculatePaginationPages, usePagination } from '@/shared/lib/composables/usePagination.js'
import { ref } from 'vue'

describe('usePagination and calculatePaginationPages', () => {
    it('returns all pages when totalPages <= maxVisible', () => {
        expect(calculatePaginationPages(1, 5, 7)).toEqual([1, 2, 3, 4, 5])
        expect(calculatePaginationPages(4, 7, 7)).toEqual([1, 2, 3, 4, 5, 6, 7])
    })

    it('returns start window with trailing ellipsis when current <= 4', () => {
        expect(calculatePaginationPages(2, 10, 7)).toEqual([1, 2, 3, 4, 5, '...', 10])
        expect(calculatePaginationPages(4, 10, 7)).toEqual([1, 2, 3, 4, 5, '...', 10])
    })

    it('returns end window with leading ellipsis when current >= total - 3', () => {
        expect(calculatePaginationPages(7, 10, 7)).toEqual([1, '...', 6, 7, 8, 9, 10])
        expect(calculatePaginationPages(10, 10, 7)).toEqual([1, '...', 6, 7, 8, 9, 10])
    })

    it('returns sliding window with both ellipses when in the middle', () => {
        expect(calculatePaginationPages(5, 10, 7)).toEqual([1, '...', 4, 5, 6, '...', 10])
    })

    it('composable exposes navigation functions and reactivity', () => {
        const currentPage = ref(3)
        const totalPages = ref(10)
        const { pages, hasPrev, hasNext, nextPage, prevPage, goToPage } = usePagination({
            currentPage,
            totalPages
        })

        expect(hasPrev.value).toBe(true)
        expect(hasNext.value).toBe(true)
        expect(pages.value).toEqual([1, 2, 3, 4, 5, '...', 10])

        nextPage()
        expect(currentPage.value).toBe(4)

        prevPage()
        expect(currentPage.value).toBe(3)

        goToPage(8)
        expect(currentPage.value).toBe(8)
        expect(pages.value).toEqual([1, '...', 6, 7, 8, 9, 10])
    })
})

describe('AppPagination.vue', () => {
    it('does not render when totalPages <= 1', () => {
        const wrapper = mount(AppPagination, {
            props: {
                currentPage: 1,
                totalPages: 1
            },
            global: {
                stubs: ['AppIcon']
            }
        })
        expect(wrapper.find('.pagination-container').exists()).toBe(false)
    })

    it('renders pagination buttons and handles page navigation', async () => {
        const wrapper = mount(AppPagination, {
            props: {
                currentPage: 3,
                totalPages: 10
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        const buttons = wrapper.findAll('button.pagination-btn')
        expect(buttons.map(button => button.text())).toEqual(['', '1', '2', '4', '5', '10', ''])
        expect(buttons[0].attributes('disabled')).toBeUndefined()
        const input = wrapper.get('input')
        expect(input.element.value).toBe('3')
        expect(input.attributes('aria-current')).toBe('page')
        expect(input.attributes('inputmode')).toBe('numeric')

        // Click next button
        const nextBtn = buttons[buttons.length - 1]
        await nextBtn.trigger('click')

        expect(wrapper.emitted('update:currentPage')).toBeTruthy()
        expect(wrapper.emitted('update:currentPage')[0]).toEqual([4])
        expect(wrapper.emitted('change')[0]).toEqual([4])

        // Click on page 5
        const page5Btn = buttons.find((b) => b.text() === '5')
        await page5Btn.trigger('click')
        expect(wrapper.emitted('update:currentPage')[1]).toEqual([5])

        expect(wrapper.get('.pagination-ellipsis').text()).toBe('…')
    })

    it('commits valid page numbers on Enter or blur and restores the current page on cancellation', async () => {
        const wrapper = mount(AppPagination, {
            props: { currentPage: 3, totalPages: 12 },
            global: { stubs: ['AppIcon'] }
        })
        const input = wrapper.get('input')
        await input.setValue('10')
        expect(wrapper.emitted('change')).toBeUndefined()
        await input.trigger('keydown.enter')
        expect(wrapper.emitted('update:currentPage')).toEqual([[10]])
        await wrapper.setProps({ currentPage: 10 })
        await input.trigger('blur')
        expect(wrapper.emitted('change')).toEqual([[10]])

        await input.setValue('99')
        await input.trigger('blur')
        expect(wrapper.emitted('change')).toEqual([[10], [12]])
        await wrapper.setProps({ currentPage: 12 })
        await input.setValue('')
        await input.trigger('blur')
        expect(input.element.value).toBe('12')
        await input.setValue('2')
        await input.trigger('keydown.esc')
        expect(input.element.value).toBe('12')
        await input.setValue('2.5')
        await input.trigger('keydown.enter')
        expect(input.element.value).toBe('12')
        expect(wrapper.emitted('change')).toHaveLength(2)
        await wrapper.setProps({ currentPage: 1, totalPages: 4 })
        expect(input.element.value).toBe('1')
    })

    it('disables prev button on page 1 and next button on last page', async () => {
        const wrapper1 = mount(AppPagination, {
            props: { currentPage: 1, totalPages: 5 },
            global: { stubs: ['AppIcon'] }
        })
        const buttons1 = wrapper1.findAll('button.pagination-btn')
        expect(buttons1[0].attributes('disabled')).toBeDefined()

        const wrapperLast = mount(AppPagination, {
            props: { currentPage: 5, totalPages: 5 },
            global: { stubs: ['AppIcon'] }
        })
        const buttonsLast = wrapperLast.findAll('button.pagination-btn')
        expect(buttonsLast[buttonsLast.length - 1].attributes('disabled')).toBeDefined()
    })
})
