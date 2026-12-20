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
            showBirthdate: true,
            formattedBirthdate: '18 ноября 2004 г.',
            showGroups: true,
            userGroups: [{ group_id: 7, group_name: 'ВС 11:00' }],
            ...props
        },
        global: {
            stubs: {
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
        expect(wrapper.text()).toContain('u••@example.test')
        expect(wrapper.text()).not.toContain('ura@example.test')
        expect(wrapper.text()).toContain('18 ноября 2004 г.')
        expect(wrapper.find('.profile-identity-card').exists()).toBe(true)
        expect(wrapper.text()).toContain('Суперадминистратор')
        expect(wrapper.text()).toContain('5')
    })

    it('opens the single profile editor from the card', async () => {
        const wrapper = mountProfile()
        const edit = wrapper.findAll('button').find(button => button.text().includes('Редактировать'))
        await edit.trigger('click')
        expect(wrapper.emitted('edit-field')).toEqual([['profile', null]])
    })

    it('opens the selected group without starting group editing', async () => {
        const wrapper = mountProfile()

        await wrapper.get('.profile-group-card:not(.profile-group-card--all)').trigger('click')

        expect(wrapper.emitted('open-group')).toEqual([[{ group_id: 7, group_name: 'ВС 11:00' }]])
        expect(wrapper.emitted('edit-field')).toBeUndefined()
    })

    it('offers group assignment from the empty state only when editable', async () => {
        const editable = mountProfile({ userGroups: [], canEdit: true, canEditGroups: true })
        expect(editable.text()).toContain('Выберите группы для этого профиля.')
        expect(editable.find('.profile-groups-edit').exists()).toBe(false)
        await editable.get('.profile-groups-empty button').trigger('click')
        expect(editable.emitted('edit-field')).toEqual([['groups', []]])
        editable.unmount()
        const readonly = mountProfile({ userGroups: [], canEdit: false, canEditGroups: false })
        expect(readonly.text()).toContain('Группы появятся после назначения.')
        expect(readonly.find('.profile-groups-empty button').exists()).toBe(false)
        readonly.unmount()
    })

    it('renders a safe read-only staff profile without sensitive controls', async () => {
        const wrapper = mountProfile({
            canEdit: false,
            showSessions: false,
            showLogout: false,
            isOnline: true
        })

        expect(wrapper.text()).toContain('Онлайн')
        expect(wrapper.find('.password-tile').exists()).toBe(false)
        expect(wrapper.find('.sessions-tile').exists()).toBe(false)
        expect(wrapper.find('.profile-logout-button').exists()).toBe(false)
        expect(wrapper.findAll('button').some(button => button.text().includes('Редактировать'))).toBe(false)
        expect(wrapper.find('.profile-groups-edit').exists()).toBe(false)

        expect(wrapper.emitted('edit-field')).toBeUndefined()
    })
})
