import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import StaffForm from '@/features/staff/forms/StaffForm.vue'
import apiConfig from '@/apiConfig'
import api from '@/shared/lib/http/axios.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }
}))

describe('StaffForm create mode', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
        vi.clearAllMocks()
        api.get.mockResolvedValue({ data: { success: true, data: [] } })
    })

    it('submits create-staff payload and opens generated password modal', async () => {
        const onSave = vi.fn().mockResolvedValue(undefined)
        api.post.mockResolvedValue({
            data: {
                success: true,
                staff: { id: 55, first_name: 'Иван', last_name: 'Петров' },
                tempPassword: 'TempPass123'
            }
        })

        const wrapper = mount(StaffForm, {
            props: { mode: 'create', onSave }
        })

        await flushPromises()

        await wrapper.find('#csf-first_name').setValue('Иван')
        await wrapper.find('#csf-last_name').setValue('Петров')
        await wrapper.find('#csf-email').setValue('ivan@example.com')
        await wrapper.find('#csf-password').setValue('Secret123')

        await wrapper.find('form').trigger('submit')
        await flushPromises()

        expect(api.post).toHaveBeenCalledWith(apiConfig.createStaff, {
            first_name: 'Иван',
            last_name: 'Петров',
            email: 'ivan@example.com',
            birthdate: null,
            role: 'assistant',
            group_ids: [],
            groups: [],
            password: 'Secret123'
        })
        expect(onSave).toHaveBeenCalledTimes(1)
        const modalStore = useModalStore()
        expect(modalStore.modalTitle).toBe('Новый пароль')
        expect(modalStore.params).toMatchObject({ generatedPassword: 'TempPass123' })
    })

    it('omits password from payload when left blank', async () => {
        const onSave = vi.fn().mockResolvedValue(undefined)
        api.post.mockResolvedValue({ data: { success: true, staff: { id: 56 } } })

        const wrapper = mount(StaffForm, {
            props: { mode: 'create', onSave }
        })
        await flushPromises()

        await wrapper.find('#csf-first_name').setValue('Анна')
        await wrapper.find('#csf-last_name').setValue('Сидорова')
        await wrapper.find('#csf-email').setValue('anna@example.com')
        await wrapper.find('form').trigger('submit')
        await flushPromises()

        const payload = api.post.mock.calls[0][1]
        expect(payload).not.toHaveProperty('password')
        expect(payload.email).toBe('anna@example.com')
        expect(onSave).toHaveBeenCalledTimes(1)
    })
})
