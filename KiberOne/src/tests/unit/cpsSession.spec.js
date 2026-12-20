import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { mount } from '@vue/test-utils'
import { useCpsSession } from '@/features/cps/useCpsSession.js'

describe('CPS test timing', () => {
    let wrapper
    let session
    let finished

    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'performance'] })
        finished = vi.fn()
        wrapper = mount(defineComponent({
            setup() {
                session = useCpsSession(finished)
                return () => h('div')
            }
        }))
    })

    afterEach(() => {
        wrapper.unmount()
        vi.useRealTimers()
    })

    it('counts the first click and stops precisely at the selected time', () => {
        session.setTarget(1)
        vi.advanceTimersByTime(2000)
        expect(session.status.value).toBe('ready')
        session.registerClick()
        vi.advanceTimersByTime(450)
        session.registerClick()
        vi.advanceTimersByTime(550)
        session.registerClick()
        expect(finished).toHaveBeenCalledTimes(1)
        expect(finished.mock.calls[0][0]).toMatchObject({
            mode: 'time', target: 1, elapsed_ms: 1000, clicks: 2
        })
    })

    it('finishes at the exact click target and never counts clicks after completion', () => {
        session.setMode('clicks')
        for (let index = 0; index < 10; index++) {
            session.registerClick()
            if (index < 9) vi.advanceTimersByTime(100)
        }
        session.registerClick()
        expect(finished).toHaveBeenCalledTimes(1)
        expect(finished.mock.calls[0][0]).toMatchObject({
            mode: 'clicks', target: 10, clicks: 10, elapsed_ms: 900
        })
    })

    it('reset discards a running attempt without saving it', () => {
        session.registerClick()
        vi.advanceTimersByTime(200)
        session.restart()
        vi.advanceTimersByTime(6000)
        expect(session.clicks.value).toBe(0)
        expect(session.elapsedMs.value).toBe(0)
        expect(finished).not.toHaveBeenCalled()
    })
})
