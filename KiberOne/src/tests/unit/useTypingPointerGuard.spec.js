import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { useTypingPointerGuard } from '@/features/typing/useTypingPointerGuard.js'

describe('typing pointer protection', () => {
    it('pauses the session on Escape and restores protection on a fresh input', () => {
        localStorage.setItem('kiberone.typing.pointerGuard.v1', 'on')
        const typing = ref(true)
        const epoch = ref(0)
        let guard
        const pause = vi.fn(() => { typing.value = false })
        const wrapper = mount({
            setup() {
                guard = useTypingPointerGuard(typing, epoch, pause)
            },
            template: '<div />'
        })
        try {
            expect(guard.active.value).toBe(true)
            window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', cancelable: true }))
            expect(pause).toHaveBeenCalledOnce()
            expect(guard.active.value).toBe(false)
            typing.value = true
            expect(guard.active.value).toBe(true)
        } finally {
            wrapper.unmount()
            localStorage.removeItem('kiberone.typing.pointerGuard.v1')
        }
    })
    it('blocks mouse actions only while typing and releases them on Escape or completion', () => {
        localStorage.removeItem('kiberone.typing.pointerGuard.v1')
        const typing = ref(false)
        const epoch = ref(0)
        let guard
        const wrapper = mount({
            setup() {
                guard = useTypingPointerGuard(typing, epoch)
                return {}
            },
            template: '<div />'
        }, { attachTo: document.body })
        const click = vi.fn()
        const menu = vi.fn()
        document.addEventListener('click', click)
        document.addEventListener('contextmenu', menu)
        const dispatch = (type, options = {}) => wrapper.element.dispatchEvent(new MouseEvent(type, {
            bubbles: true, cancelable: true, detail: 1, ...options
        }))

        try {
            guard.toggle()
            expect(dispatch('click')).toBe(true)
            typing.value = true
            expect(guard.active.value).toBe(true)
            expect(dispatch('click')).toBe(false)
            expect(dispatch('contextmenu')).toBe(false)
            expect(click).toHaveBeenCalledTimes(1)
            expect(menu).not.toHaveBeenCalled()
            expect(dispatch('click', { detail: 0 })).toBe(true)

            window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', cancelable: true }))
            expect(guard.active.value).toBe(false)
            expect(dispatch('contextmenu')).toBe(true)
            expect(menu).toHaveBeenCalledTimes(1)

            epoch.value++
            expect(guard.active.value).toBe(true)
            typing.value = false
            expect(guard.active.value).toBe(false)
            expect(dispatch('click')).toBe(true)
            typing.value = true
        } finally {
            wrapper.unmount()
            document.removeEventListener('click', click)
            document.removeEventListener('contextmenu', menu)
            localStorage.removeItem('kiberone.typing.pointerGuard.v1')
        }
        expect(document.body.classList.contains('typing-pointer-guard')).toBe(false)
    })
})
