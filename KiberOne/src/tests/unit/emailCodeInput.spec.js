import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { useEmailCodeResend } from '@/shared/lib/composables/useEmailCodeResend.js'
import AppEmailCodeInput from '@/shared/ui/forms/fields/AppEmailCodeInput.vue'

describe('useEmailCodeResend', () => {
    beforeEach(() => {
        vi.useFakeTimers()
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('uses 1, 2 and then 5 minute cooldown delays', async () => {
        const onResend = vi.fn().mockResolvedValue(true)
        const resend = useEmailCodeResend({ onResend })

        resend.startCooldown()
        expect(resend.remainingSeconds.value).toBe(60)
        expect(resend.canResend.value).toBe(false)

        vi.advanceTimersByTime(60000)
        await vi.runOnlyPendingTimersAsync()
        expect(resend.canResend.value).toBe(true)

        await resend.resend()
        expect(onResend).toHaveBeenCalledTimes(1)
        expect(resend.remainingSeconds.value).toBe(120)

        vi.advanceTimersByTime(120000)
        await vi.runOnlyPendingTimersAsync()
        expect(resend.canResend.value).toBe(true)

        await resend.resend()
        expect(resend.remainingSeconds.value).toBe(300)

        vi.advanceTimersByTime(300000)
        await vi.runOnlyPendingTimersAsync()
        await resend.resend()
        expect(resend.remainingSeconds.value).toBe(300)
        expect(onResend).toHaveBeenCalledTimes(3)
    })
})

describe('AppEmailCodeInput', () => {
    it('renders six boxes, distributes digits and emits complete code', async () => {
        const wrapper = mount(AppEmailCodeInput, {
            props: { modelValue: '', id: 'code-input', name: 'code' }
        })
        const boxes = wrapper.findAll('.email-code-input__box')
        expect(boxes).toHaveLength(6)

        await boxes[0].setValue('123456')
        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['123456'])
        expect(wrapper.emitted('complete')?.at(-1)).toEqual(['123456'])
        expect(boxes.map((box) => box.element.value)).toEqual([...'123456'])
    })

    it('handles paste and backspace navigation', async () => {
        const wrapper = mount(AppEmailCodeInput, {
            props: { modelValue: '', id: 'paste-code', name: 'code' }
        })
        const boxes = wrapper.findAll('.email-code-input__box')

        await boxes[0].trigger('paste', {
            clipboardData: { getData: () => '12-34-56' }
        })
        expect(wrapper.emitted('complete')?.at(-1)).toEqual(['123456'])

        await boxes[5].trigger('keydown', { key: 'Backspace' })
        expect(boxes[5].element.value).toBe('')
        await boxes[5].trigger('keydown', { key: 'Backspace' })
        expect(boxes[4].element.value).toBe('')
    })
})
