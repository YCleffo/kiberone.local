import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import ProfileViewBase from '../../features/profile/components/ProfileViewBase.vue'

const mountProfile = (props = {}) =>
    mount(ProfileViewBase, {
        props: {
            firstName: 'Юрий',
            lastName: 'Никогосян',
            email: 'ura@example.test',
            roleLabel: 'Суперадминистратор',
            activeSessionsCount: 5,
            showNameFields: true,
            showGroups: true,
            userGroups: [{ group_id: 7, group_name: 'ВС 11:00' }],
            ...props
        },
        global: {
            stubs: {
                ClockDate: true,
                AppIcon: true
            }
        }
    })

describe('ProfileViewBase', () => {
    it('renders profile identity and account fields', () => {
        const wrapper = mountProfile()

        expect(wrapper.text()).toContain('Юрий Никогосян')
        expect(wrapper.text()).toContain('Юрий')
        expect(wrapper.text()).toContain('Никогосян')
        expect(wrapper.text()).toContain('ura@example.test')
        expect(wrapper.text()).toContain('Суперадминистратор')
        expect(wrapper.text()).toContain('5')
    })

    it('opens the selected group without starting group editing', async () => {
        const wrapper = mountProfile()

        await wrapper.get('.profile-group-card:not(.profile-group-card--all)').trigger('click')

        expect(wrapper.emitted('open-group')).toEqual([[{ group_id: 7, group_name: 'ВС 11:00' }]])
        expect(wrapper.emitted('edit-field')).toBeUndefined()
    })

    it('renders a safe read-only staff profile without sensitive controls', async () => {
        const wrapper = mountProfile({
            canEdit: false,
            showPassword: false,
            showSessions: false,
            showLogout: false,
            isOnline: true
        })

        expect(wrapper.text()).toContain('Онлайн')
        expect(wrapper.find('.password-tile').exists()).toBe(false)
        expect(wrapper.find('.sessions-tile').exists()).toBe(false)
        expect(wrapper.find('.profile-logout-panel').exists()).toBe(false)
        expect(wrapper.find('.avatar__change').exists()).toBe(false)
        expect(wrapper.find('.profile-groups-edit').exists()).toBe(false)

        await wrapper.get('.email-tile .u__title').trigger('click')
        expect(wrapper.emitted('edit-field')).toBeUndefined()
    })
})
