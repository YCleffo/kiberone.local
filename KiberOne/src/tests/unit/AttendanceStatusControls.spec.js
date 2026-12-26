import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import AttendanceStatusControls from '@/features/staff/components/AttendanceStatusControls.vue'
import { ATTENDANCE_STATUS } from '@/shared/lib/attendanceStatus.js'

describe('shared attendance status controls', () => {
    it.each(['mobile', 'desktop'])('starts new %s rows as present and respects saved absences', async variant => {
        const wrapper = mount(AttendanceStatusControls, {
            props: { variant, attendance: {} }
        })
        const present = wrapper.get('.quick-btn-present')
        const absent = wrapper.get('.quick-btn-absent')
        const activeClass = 'active'
        expect(wrapper.get('[role=tablist]').classes()).toContain('app-tabs--pills')
        expect(present.classes()).toContain(activeClass)
        expect(present.get('use').attributes('href')).toBe('#icon-check')
        expect(absent.get('use').attributes('href')).toBe('#icon-close')
        await wrapper.setProps({ attendance: { present: 0, absent: 0 } })
        expect(present.classes()).toContain(activeClass)
        await wrapper.setProps({ attendance: { status: ATTENDANCE_STATUS.ABSENT } })
        expect(absent.classes()).toContain(activeClass)
        wrapper.unmount()
    })

    it('emits the same boolean attendance value from both mobile actions', async () => {
        const wrapper = mount(AttendanceStatusControls, {
            props: { variant: 'mobile', attendance: { status: ATTENDANCE_STATUS.LATE } }
        })
        expect(wrapper.find('.quick-btn-present').classes()).toContain('active')
        await wrapper.find('.quick-btn-present').trigger('click')
        await wrapper.find('.quick-btn-absent').trigger('click')
        await wrapper.setProps({ attendance: { status: ATTENDANCE_STATUS.ABSENT } })
        await wrapper.find('.quick-btn-present').trigger('click')
        expect(wrapper.emitted('change')).toEqual([[false], [true]])
        await wrapper.setProps({ attendance: { status: ATTENDANCE_STATUS.EXCUSED } })
        expect(wrapper.find('.quick-btn-absent').classes()).toContain('active')
        wrapper.unmount()
    })
})
