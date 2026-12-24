import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import { initOverlayScrollbars } from '@/shared/lib/overlayScrollbars.js'

if (!globalThis.ResizeObserver) {
    globalThis.ResizeObserver = class ResizeObserverStub {
        observe() {}
        unobserve() {}
        disconnect() {}
    }
}

const waitFor = async (predicate, timeoutMs = 3000) => {
    const start = performance.now()
    while (performance.now() - start < timeoutMs) {
        if (predicate()) return performance.now() - start
        await new Promise((resolve) => setTimeout(resolve, 25))
    }
    return -1
}

const makeScrollBox = (host) => {
    const box = document.createElement('div')
    box.className = 'scrollbar'
    box.style.overflowY = 'auto'
    box.style.overflowX = 'auto'
    Object.defineProperty(box, 'scrollHeight', { value: 2000, configurable: true })
    Object.defineProperty(box, 'clientHeight', { value: 200, configurable: true })
    Object.defineProperty(box, 'scrollWidth', { value: 400, configurable: true })
    Object.defineProperty(box, 'clientWidth', { value: 200, configurable: true })
    host.appendChild(box)
    return box
}

describe('Нагрузочные тесты', () => {
    it('навешивает оверлейные полосы на 200 скролл-контейнеров в пределах тайминга', async () => {
        initOverlayScrollbars()
        const host = document.createElement('div')
        document.body.appendChild(host)
        for (let i = 0; i < 200; i += 1) makeScrollBox(host)

        const elapsed = await waitFor(
            () => document.querySelectorAll('.overlay-scrollbar--y').length === 200
        )
        expect(elapsed).toBeGreaterThanOrEqual(0)
        expect(elapsed).toBeLessThan(2000)

        host.remove()
    })

    it('синхронизирует 200 полос при прокрутке в пределах тайминга', async () => {
        initOverlayScrollbars()
        const host = document.createElement('div')
        document.body.appendChild(host)
        const boxes = Array.from({ length: 200 }, () => makeScrollBox(host))
        await waitFor(() => document.querySelectorAll('.overlay-scrollbar--y').length === 200)

        const start = performance.now()
        boxes.forEach((box) => {
            box.scrollTop = 123
            box.dispatchEvent(new Event('scroll'))
        })
        const elapsed = performance.now() - start
        expect(elapsed).toBeLessThan(1500)

        host.remove()
    })

    it('рендерит таблицу на 1000 строк в пределах тайминга', async () => {
        const columns = [
            { key: 'name', label: 'Имя' },
            { key: 'email', label: 'Почта' }
        ]
        const rows = Array.from({ length: 1000 }, (_, index) => ({
            id: index + 1,
            name: `Сотрудник ${index + 1}`,
            email: `user${index + 1}@example.com`
        }))

        const start = performance.now()
        const wrapper = mount(AppDataTable, { props: { columns, rows } })
        const elapsed = performance.now() - start

        expect(wrapper.findAll('.app-data-table__row')).toHaveLength(1001)
        expect(elapsed).toBeLessThan(5000)

        wrapper.unmount()
    })
})