import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import HomeworkList from '@/features/homework/components/HomeworkList.vue'

describe('HomeworkList empty state', () => {
    it('uses the supplied explanation and renders the shared empty state', () => {
        const wrapper = mount(HomeworkList, {
            props: {
                homeworks: [],
                emptyText: 'Заданий пока нет',
                emptyDescription: 'Новые задания появятся здесь позже.'
            }
        })
        expect(wrapper.get('.app-empty-state__title').text()).toBe('Заданий пока нет')
        expect(wrapper.get('.app-empty-state__description').text()).toBe('Новые задания появятся здесь позже.')
        wrapper.unmount()
    })

    it('preserves a custom empty-state action for assigned roles', () => {
        const wrapper = mount(HomeworkList, {
            props: { homeworks: [] },
            slots: { empty: '<button>Добавить задание</button>' }
        })
        expect(wrapper.get('button').text()).toBe('Добавить задание')
        expect(wrapper.find('.app-empty-state__title').exists()).toBe(false)
        wrapper.unmount()
    })
})
