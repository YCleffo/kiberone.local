import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import AppFileDropzone from '@/shared/ui/forms/files/AppFileDropzone.vue'

describe('AppFileDropzone.vue', () => {
    it('renders default dropzone with title and hint', () => {
        const wrapper = mount(AppFileDropzone, {
            props: {
                title: 'Загрузите документ',
                hint: 'До 20 МБ'
            }
        })

        expect(wrapper.find('.app-file-dropzone__zone').exists()).toBe(true)
        expect(wrapper.text()).toContain('Загрузите документ')
        expect(wrapper.text()).toContain('До 20 МБ')
        expect(wrapper.find('input[type="file"]').exists()).toBe(true)
    })

    it('supports compact variant', () => {
        const wrapper = mount(AppFileDropzone, {
            props: {
                variant: 'compact',
                placeholder: 'Прикрепить решение'
            }
        })

        expect(wrapper.find('.app-file-dropzone__compact').exists()).toBe(true)
        expect(wrapper.text()).toContain('Прикрепить решение')
    })

    it('processes file selection and emits update:modelValue', async () => {
        const wrapper = mount(AppFileDropzone, {
            props: {
                maxSizeMb: 10
            }
        })

        const file = new File(['file content'], 'document.pdf', { type: 'application/pdf' })
        const input = wrapper.find('input[type="file"]')

        Object.defineProperty(input.element, 'files', {
            value: [file]
        })

        await input.trigger('change')

        expect(wrapper.emitted('update:modelValue')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')?.[0][0]).toBe(file)
        expect(wrapper.emitted('change')?.[0][0]).toBe(file)
        expect(wrapper.emitted('files-dropped')?.[0][0]).toEqual([file])
    })

    it('renders file card preview and removes file on click', async () => {
        const file = new File(['content'], 'test.png', { type: 'image/png' })
        const wrapper = mount(AppFileDropzone, {
            props: {
                modelValue: file
            }
        })

        expect(wrapper.find('.app-file-dropzone__card').exists()).toBe(true)
        expect(wrapper.text()).toContain('test.png')

        const removeBtn = wrapper.find('.app-file-dropzone__card-remove')
        expect(removeBtn.exists()).toBe(true)

        await removeBtn.trigger('click')
        expect(wrapper.emitted('remove')).toBeTruthy()
        expect(wrapper.emitted('update:modelValue')?.[0][0]).toBeNull()
    })

    it('validates file size against maxSizeMb and emits error', async () => {
        const wrapper = mount(AppFileDropzone, {
            props: {
                maxSizeMb: 1
            }
        })

        // Create a 2MB file
        const largeFile = new File([new ArrayBuffer(2 * 1024 * 1024)], 'big-video.mp4', {
            type: 'video/mp4'
        })
        const input = wrapper.find('input[type="file"]')

        Object.defineProperty(input.element, 'files', {
            value: [largeFile]
        })

        await input.trigger('change')

        expect(wrapper.emitted('error')).toBeTruthy()
        expect(wrapper.text()).toContain('превышает лимит 1 МБ')
        expect(wrapper.emitted('update:modelValue')).toBeFalsy()
    })

    it('validates accept filter and emits error for unsupported formats', async () => {
        const wrapper = mount(AppFileDropzone, {
            props: {
                accept: '.png,.jpg,image/*'
            }
        })

        const textFile = new File(['hello'], 'script.js', { type: 'application/javascript' })
        const input = wrapper.find('input[type="file"]')

        Object.defineProperty(input.element, 'files', {
            value: [textFile]
        })

        await input.trigger('change')

        expect(wrapper.emitted('error')).toBeTruthy()
        expect(wrapper.text()).toContain('Формат файла «script.js» не поддерживается')
        expect(wrapper.emitted('update:modelValue')).toBeFalsy()
    })

    it('toggles drag active class on dragenter and dragleave', async () => {
        const wrapper = mount(AppFileDropzone)
        const zone = wrapper.find('.app-file-dropzone__zone')

        await zone.trigger('dragenter')
        expect(wrapper.classes()).toContain('app-file-dropzone--drag-active')

        await zone.trigger('dragleave')
        expect(wrapper.classes()).not.toContain('app-file-dropzone--drag-active')
    })

    it('handles multiple files mode', async () => {
        const file1 = new File(['1'], 'file1.txt', { type: 'text/plain' })
        const file2 = new File(['2'], 'file2.txt', { type: 'text/plain' })

        const wrapper = mount(AppFileDropzone, {
            props: {
                multiple: true,
                maxFiles: 5,
                modelValue: [file1]
            }
        })

        expect(wrapper.findAll('.app-file-dropzone__card').length).toBe(1)

        const input = wrapper.find('input[type="file"]')
        Object.defineProperty(input.element, 'files', {
            value: [file2]
        })

        await input.trigger('change')

        expect(wrapper.emitted('update:modelValue')?.[0][0]).toEqual([file1, file2])
    })

    it('respects disabled state and prevents click trigger', async () => {
        const wrapper = mount(AppFileDropzone, {
            props: {
                disabled: true
            }
        })

        const input = wrapper.find('input[type="file"]')
        const clickSpy = vi.spyOn(input.element, 'click')

        await wrapper.find('.app-file-dropzone__zone').trigger('click')
        expect(clickSpy).not.toHaveBeenCalled()
    })
})
