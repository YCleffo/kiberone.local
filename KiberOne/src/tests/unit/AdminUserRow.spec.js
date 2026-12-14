import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AdminUserRow from '@/features/staff/components/AdminUserRow.vue'

describe('AdminUserRow.vue', () => {
    const mockUser = {
        id: 10,
        first_name: 'Иван',
        last_name: 'Петров',
        email: 'ivan@example.com',
        role: 'ADMIN'
    }

    const mockGroups = [
        { id: 1, name: 'Группа A' },
        { id: 2, name: 'Группа B' }
    ]

    it('renders desktop row layout with user info, role and groups', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'desktop',
                groups: mockGroups
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.find('.admin-user-row').exists()).toBe(true)
        expect(wrapper.find('.admin-profile-link').text()).toBe('Иван Петров')
        expect(wrapper.find('.user-id-text').text()).toBe('ID: 10')
        expect(wrapper.find('.admin-email-cell').text()).toBe('ivan@example.com')
        expect(wrapper.find('.role-badge').text()).toBe('Администратор')
        expect(wrapper.find('.avatar-initials').text()).toBe('ИП')

        const groupBadges = wrapper.findAll('.group-badge')
        expect(groupBadges.length).toBe(2)
        expect(groupBadges[0].text()).toBe('Группа A')
    })

    it('renders mobile card layout', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'mobile',
                groups: []
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.find('.mobile-card').exists()).toBe(true)
        expect(wrapper.find('.admin-profile-link').text()).toBe('Иван Петров')
        expect(wrapper.find('.user-email-text').text()).toBe('ivan@example.com')
        expect(wrapper.find('.no-groups-text').text()).toBe('Групп нет')
    })

    it('emits open-profile, edit and reset-password events in desktop mode', async () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'desktop',
                canManage: true
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        await wrapper.find('.admin-profile-link').trigger('click')
        expect(wrapper.emitted('open-profile')).toBeTruthy()
        expect(wrapper.emitted('open-profile')[0][0]).toEqual(mockUser)

        await wrapper.find('.edit-btn').trigger('click')
        expect(wrapper.emitted('edit')).toBeTruthy()
        expect(wrapper.emitted('edit')[0][0]).toEqual(mockUser)

        await wrapper.find('.reset-btn').trigger('click')
        expect(wrapper.emitted('reset-password')).toBeTruthy()
        expect(wrapper.emitted('reset-password')[0][0]).toEqual(mockUser)
    })

    it('renders protected staff note when canManage is false', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'desktop',
                canManage: false
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.find('.protected-staff-note').text()).toBe('Защищён')
        expect(wrapper.find('.edit-btn').exists()).toBe(false)
        expect(wrapper.find('.reset-btn').exists()).toBe(false)
    })

    it('displays avatar image when hasAvatar and avatarUrl are provided', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'desktop',
                hasAvatar: true,
                avatarUrl: 'https://example.com/avatar.jpg'
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        const img = wrapper.find('img.user-avatar')
        expect(img.exists()).toBe(true)
        expect(img.attributes('src')).toBe('https://example.com/avatar.jpg')
    })

    it('renders "В сети" badge when user is online in desktop mode', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'desktop',
                isOnline: true
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.find('.online-dot-badge').exists()).toBe(true)
        expect(wrapper.find('.online-dot-badge').text()).toBe('В сети')
    })

    it('renders formatted last visit when user is offline in desktop mode', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: {
                    ...mockUser,
                    last_visit: '2026-08-10 14:20:00'
                },
                mode: 'desktop',
                isOnline: false
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        const cell = wrapper.find('.admin-last-visit-cell')
        expect(cell.exists()).toBe(true)
        expect(cell.text()).toContain('10.08.2026')
        expect(cell.text()).toContain('14:20')
    })

    it('renders "Никогда" when user has no last visit date', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: mockUser,
                mode: 'desktop',
                isOnline: false,
                lastVisit: null
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        expect(wrapper.find('.last-visit-text').text()).toBe('Никогда')
    })

    it('renders last visit section in mobile card mode', () => {
        const wrapper = mount(AdminUserRow, {
            props: {
                user: {
                    ...mockUser,
                    last_visit: '2026-08-10 14:20:00'
                },
                mode: 'mobile',
                isOnline: false
            },
            global: {
                stubs: ['AppIcon']
            }
        })

        const mobileVisit = wrapper.find('.admin-mobile-last-visit')
        expect(mobileVisit.exists()).toBe(true)
        expect(mobileVisit.text()).toContain('Последний визит')
        expect(mobileVisit.text()).toContain('10.08.2026')
    })
})
