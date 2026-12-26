import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import AppQuickActions from '@/app/app-shell/AppQuickActions.vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'

const BlankRoute = { render: () => null }

const setViewport = (width, height) => {
    Object.defineProperty(window, 'innerWidth', { value: width, configurable: true })
    Object.defineProperty(window, 'innerHeight', { value: height, configurable: true })
}

const flush = async () => {
    await new Promise((resolve) => setTimeout(resolve, 60))
}

let wrapper = null

const mountQuickActions = async () => {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/home', component: BlankRoute }]
    })
    router.push('/home')
    await router.isReady()
    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(AppQuickActions, { global: { plugins: [router, pinia] } })
    return wrapper
}

describe('AppQuickActions.vue', () => {
    beforeEach(() => {
        setViewport(1440, 900)
        vi.clearAllMocks()
    })

    afterEach(() => {
        wrapper?.unmount()
        wrapper = null
        document.body.innerHTML = ''
    })

    it('открывает попап над кнопкой с зазором и без шапки «Действия»', async () => {
        await mountQuickActions()
        const quickActions = useQuickActionsStore()
        for (const id of ['a1', 'a2', 'a3', 'a4', 'a5']) {
            quickActions.registerAction({
                id,
                label: `Действие ${id}`,
                icon: 'edit',
                action: vi.fn()
            })
        }

        const button = document.querySelector('.quick-actions-btn')
        expect(button).toBeTruthy()
        // Кнопка у нижнего края: попап флипается вверх, низ меню = верх кнопки минус зазор.
        button.getBoundingClientRect = () => ({
            top: 800,
            right: 1400,
            bottom: 848,
            left: 1352,
            width: 48,
            height: 48,
            x: 1352,
            y: 800
        })

        button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
        await flush()

        const store = useContextMenuStore()
        expect(store.isVisible).toBe(true)
        expect(store.menuTitle).toBe('')
        expect(store.menuItems.map(item => item.label)).toEqual([
            'Действие a1', 'Действие a2', 'Действие a3', 'Действие a4', 'Действие a5', 'Открыть меню'
        ])
        expect(store.anchorBottom).toBe(900 - 800 + 8)
        expect(button.getAttribute('aria-expanded')).toBe('true')
        expect(store.position.y + store.menuItems.length * 40).toBe(800 - 8)
        button.click()
        await flush()
        expect(store.isVisible).toBe(false)
        expect(button.getAttribute('aria-expanded')).toBe('false')
    })

    it('сохраняет кнопку при открытии и закрытии правого меню', async () => {
        await mountQuickActions()
        const modalStore = useModalStore()
        const cluster = document.querySelector('#app-quick-actions')
        expect(cluster).toBeTruthy()
        expect(cluster.style.display).not.toBe('none')

        modalStore.isMenuOpenRight = true
        await flush()
        expect(cluster.style.display).not.toBe('none')

        modalStore.isMenuOpenRight = false
        await flush()
        expect(cluster.style.display).not.toBe('none')
    })
})