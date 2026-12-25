import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import TempPasswordModal from '@/features/staff/components/TempPasswordModal.vue'
import { createStorageMock } from '@/tests/helpers'

vi.mock('@/shared/stores/interface/modalStore.js', () => ({
    useModalStore: () => ({
        closeModal: vi.fn()
    })
}))

const stubs = {
    AppButton: {
        inheritAttrs: true,
        emits: ['click'],
        template: '<button type="button" @click="$emit(\'click\')"><slot /></button>'
    },
    AppBadge: {
        template: '<span class="app-badge"><slot /></span>'
    },
    AppIcon: {
        template: '<span class="app-icon" />'
    },
    AppFormActions: {
        template: '<div class="form-actions"><slot /></div>'
    }
}

describe('TempPasswordModal.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
    })

    it('shows placeholder email warning, password, QR code and must-change note', () => {
        const wrapper = mount(TempPasswordModal, {
            props: {
                studentName: 'Иван Иванов',
                login: 'student-1@kiberone.local',
                tempPassword: 'Kb1-TempPass123',
                emailed: false,
                mustChangePassword: true,
                placeholderEmail: true
            },
            global: { stubs }
        })

        const text = wrapper.text()
        expect(text).toContain('Email-заглушка')
        expect(text).toContain('Письмо не отправлено — передайте пароль лично.')
        expect(text).toContain('student-1@kiberone.local')
        expect(text).toContain('Kb1-TempPass123')
        expect(text).toContain('сменить временный пароль')
        expect(wrapper.find('.app-qr-code svg').exists()).toBe(true)
        expect(JSON.stringify({ ...localStorage })).not.toContain('Kb1-TempPass123')
    })

    it('copies the temporary password without storing it', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined)
        Object.defineProperty(navigator, 'clipboard', {
            value: { writeText },
            configurable: true
        })
        const wrapper = mount(TempPasswordModal, {
            props: {
                login: 'student@example.com',
                tempPassword: 'Kb1-TempPass123',
                emailed: true,
                mustChangePassword: false
            },
            global: { stubs }
        })

        const copyButton = wrapper.find('button[aria-label="Скопировать временный пароль"]')
        expect(copyButton.exists()).toBe(true)
        await copyButton.trigger('click')

        expect(writeText).toHaveBeenCalledWith('Kb1-TempPass123')
        expect(wrapper.text()).not.toContain('Письмо не отправлено — передайте пароль лично.')
        expect(wrapper.text()).not.toContain('сменить временный пароль')
    })
})
