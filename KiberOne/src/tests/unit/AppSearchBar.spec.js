import { describe, it, expect, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

describe('AppSearchBar.vue', () => {
    const defaultGlobal = {
        components: {
            AppIcon
        }
    }

    it('renders input with default placeholder and search icon', () => {
        const wrapper = mount(AppSearchBar, {
            props: {
                placeholder: 'Поиск...'
            },
            global: defaultGlobal
        })

        const input = wrapper.find('input[type="search"]')
        expect(input.exists()).toBe(true)
        expect(input.attributes('placeholder')).toBe('Поиск...')
        expect(wrapper.findComponent(AppIcon).exists()).toBe(true)
    })

    it('updates v-model immediately when debounce is 0', async () => {
        const wrapper = mount(AppSearchBar, {
            props: {
                modelValue: ''
            },
            global: defaultGlobal
        })

        const input = wrapper.find('input[type="search"]')
        await input.setValue('test search')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')[0]).toEqual(['test search'])
        expect(wrapper.emitted('search')).toBeTruthy()
        expect(wrapper.emitted('search')[0]).toEqual(['test search'])
    })

    it('debounces input when debounce > 0', async () => {
        vi.useFakeTimers()
        try {
            const wrapper = mount(AppSearchBar, {
                props: {
                    modelValue: '',
                    debounce: 300
                },
                global: defaultGlobal
            })

            const input = wrapper.find('input[type="search"]')
            await input.setValue('query')

            // Not emitted immediately
            expect(wrapper.emitted('update:modelValue')).toBeFalsy()

            // Advance time
            vi.advanceTimersByTime(300)

            expect(wrapper.emitted('update:modelValue')).toBeTruthy()
            expect(wrapper.emitted('update:modelValue')[0]).toEqual(['query'])
        } finally {
            vi.useRealTimers()
        }
    })

    it('flushes debounced search immediately on Enter keydown', async () => {
        vi.useFakeTimers()
        try {
            const wrapper = mount(AppSearchBar, {
                props: {
                    modelValue: '',
                    debounce: 500
                },
                global: defaultGlobal
            })

            const input = wrapper.find('input[type="search"]')
            await input.setValue('instant')

            expect(wrapper.emitted('update:modelValue')).toBeFalsy()

            await input.trigger('keydown', { key: 'Enter' })

            expect(wrapper.emitted('update:modelValue')).toBeTruthy()
            expect(wrapper.emitted('update:modelValue')[0]).toEqual(['instant'])
        } finally {
            vi.useRealTimers()
        }
    })

    it('shows clear button when input has value, and clicking it clears value and emits clear', async () => {
        const wrapper = mount(AppSearchBar, {
            props: {
                modelValue: 'hello',
                clearable: true
            },
            global: defaultGlobal
        })

        const clearBtn = wrapper.find('.clear-btn')
        expect(clearBtn.exists()).toBe(true)

        await clearBtn.trigger('click')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue').at(-1)).toEqual([''])
        expect(wrapper.emitted('clear')).toBeTruthy()
        expect(wrapper.emitted('search')).toBeTruthy()
        expect(wrapper.emitted('search').at(-1)).toEqual([''])
    })

    it('hides clear button when clearable is false', () => {
        const wrapper = mount(AppSearchBar, {
            props: {
                modelValue: 'hello',
                clearable: false
            },
            global: defaultGlobal
        })

        expect(wrapper.find('.clear-btn').exists()).toBe(false)
    })

    it('supports slots: actions, suffix, prefix', () => {
        const wrapper = mount(AppSearchBar, {
            slots: {
                actions: '<button class="custom-action">Фильтр</button>',
                prefix: '<span class="custom-prefix">#</span>'
            },
            global: defaultGlobal
        })

        expect(wrapper.find('.custom-action').exists()).toBe(true)
        expect(wrapper.find('.custom-prefix').exists()).toBe(true)
    })

    it('passes id and aria-label to input', () => {
        const wrapper = mount(AppSearchBar, {
            props: {
                id: 'custom-search-id',
                ariaLabel: 'Кастомный поиск'
            },
            global: defaultGlobal
        })

        const input = wrapper.find('input')
        expect(input.attributes('id')).toBe('custom-search-id')
        expect(input.attributes('aria-label')).toBe('Кастомный поиск')
    })
})
