import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'

describe('AppAvatar.vue', () => {
    it('renders image when valid src is provided', () => {
        const wrapper = mount(AppAvatar, {
            props: {
                src: 'https://example.com/avatar.jpg',
                name: 'Иван Иванов'
            }
        })

        const img = wrapper.find('img.user-avatar')
        expect(img.exists()).toBe(true)
        expect(img.attributes('src')).toBe('https://example.com/avatar.jpg')
        expect(img.attributes('alt')).toBe('Иван Иванов')
        expect(wrapper.find('.avatar-initials').exists()).toBe(false)
    })

    it('computes initials from two-part name when no src is provided', () => {
        const wrapper = mount(AppAvatar, {
            props: {
                name: 'Иван Иванов'
            }
        })

        expect(wrapper.find('img.user-avatar').exists()).toBe(false)
        const initials = wrapper.find('.avatar-initials')
        expect(initials.exists()).toBe(true)
        expect(initials.text()).toBe('ИИ')
    })

    it('computes initials from single-part name', () => {
        const wrapper = mount(AppAvatar, {
            props: {
                name: 'Алексей'
            }
        })

        expect(wrapper.find('.avatar-initials').text()).toBe('АЛ')
    })

    it('prioritizes explicit initials prop over name calculation', () => {
        const wrapper = mount(AppAvatar, {
            props: {
                name: 'Иван Иванов',
                initials: 'VIP'
            }
        })

        expect(wrapper.find('.avatar-initials').text()).toBe('VIP')
    })

    it('switches to initials and emits error on image load failure', async () => {
        const wrapper = mount(AppAvatar, {
            props: {
                src: 'https://example.com/broken.jpg',
                name: 'Петр Сидоров'
            }
        })

        expect(wrapper.find('img.user-avatar').exists()).toBe(true)
        await wrapper.find('img.user-avatar').trigger('error')

        expect(wrapper.emitted('error')).toBeTruthy()
        expect(wrapper.find('img.user-avatar').exists()).toBe(false)
        expect(wrapper.find('.avatar-initials').text()).toBe('ПС')
    })

    it('displays online dot when online is true, and offline dot when false', async () => {
        const wrapper = mount(AppAvatar, {
            props: {
                name: 'Тест',
                online: true
            }
        })

        const dot = wrapper.find('.online-indicator-dot')
        expect(dot.exists()).toBe(true)
        expect(dot.classes()).toContain('is-online')

        await wrapper.setProps({ online: false })
        expect(dot.classes()).toContain('is-offline')
        await wrapper.setProps({ online: '0' })
        expect(dot.classes()).toContain('is-offline')
        expect(dot.classes()).not.toContain('is-online')
        expect(wrapper.classes()).toContain('app-avatar--with-dot')
    })

    it('supports size classes (sm, md, lg) and adds .small class for sm', () => {
        const wrapperSm = mount(AppAvatar, {
            props: {
                name: 'Тест',
                size: 'sm'
            }
        })
        expect(wrapperSm.classes()).toContain('app-avatar--sm')
        expect(wrapperSm.classes()).toContain('small')

        const wrapperLg = mount(AppAvatar, {
            props: {
                name: 'Тест',
                size: 'lg'
            }
        })
        expect(wrapperLg.classes()).toContain('app-avatar--lg')
    })

    it('supports numeric size and applies pixel inline styles', () => {
        const wrapper = mount(AppAvatar, {
            props: {
                name: 'Тест',
                size: 42
            }
        })

        expect(wrapper.attributes('style')).toContain('width: 42px')
        expect(wrapper.attributes('style')).toContain('height: 42px')
    })

    it('extracts avatar, name, and online status from user object prop', () => {
        const mockUser = {
            first_name: 'Ольга',
            last_name: 'Ковалева',
            avatar: 'https://example.com/olga.png',
            online: true
        }

        const wrapper = mount(AppAvatar, {
            props: {
                user: mockUser
            }
        })

        const img = wrapper.find('img.user-avatar')
        expect(img.exists()).toBe(true)
        expect(img.attributes('src')).toBe('https://example.com/olga.png')
        expect(img.attributes('alt')).toBe('Ольга Ковалева')
        expect(wrapper.find('.online-indicator-dot').classes()).toContain('is-online')
    })

    it('renders fallback icon when neither image nor name/initials are provided', () => {
        const wrapper = mount(AppAvatar, {
            props: {
                src: '',
                name: ''
            }
        })

        expect(wrapper.find('.app-avatar-fallback').exists()).toBe(true)
        expect(wrapper.findComponent({ name: 'AppIcon' }).exists()).toBe(true)
    })
})
