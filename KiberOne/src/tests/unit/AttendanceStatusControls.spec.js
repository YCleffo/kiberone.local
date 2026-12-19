import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import AttendanceStatusControls from '@/features/staff/components/AttendanceStatusControls.vue'
import { ATTENDANCE_STATUS } from '@/shared/lib/attendanceStatus.js'

describe('shared attendance status controls', () => {
    it('emits the same boolean attendance value from both mobile actions', async () => {
        const wrapper = mount(AttendanceStatusControls, {
            props: { studentId: 12, variant: 'mobile', attendance: { status: ATTENDANCE_STATUS.LATE } }
        })
        expect(wrapper.find('.quick-btn-present').classes()).toContain('active')
        await wrapper.find('.quick-btn-present').trigger('click')
        await wrapper.find('.quick-btn-absent').trigger('click')
        expect(wrapper.emitted('change')).toEqual([[true], [false]])
        await wrapper.setProps({ attendance: { status: ATTENDANCE_STATUS.EXCUSED } })
        expect(wrapper.find('.quick-btn-absent').classes()).toContain('active')
        wrapper.unmount()
    })
})
