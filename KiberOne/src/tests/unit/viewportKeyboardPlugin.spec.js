import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import {
    isEditableElement,
    isChatInputElement,
    scrollInputIntoView,
    setupVirtualKeyboard,
    useVirtualKeyboard
} from '../../shared/lib/plugins/viewportKeyboardPlugin.js'

describe('viewportKeyboardPlugin', () => {
    describe('isEditableElement', () => {
        it('identifies standard text inputs as editable', () => {
            const input = document.createElement('input')
            input.type = 'text'
            expect(isEditableElement(input)).toBe(true)

            input.type = 'password'
            expect(isEditableElement(input)).toBe(true)

            input.type = 'email'
            expect(isEditableElement(input)).toBe(true)

            input.type = 'number'
            expect(isEditableElement(input)).toBe(true)
        })

        it('identifies textarea and select as editable', () => {
            const textarea = document.createElement('textarea')
            expect(isEditableElement(textarea)).toBe(true)

            const select = document.createElement('select')
            expect(isEditableElement(select)).toBe(true)
        })

        it('identifies contenteditable elements', () => {
            const div = document.createElement('div')
            div.contentEditable = 'true'
            expect(isEditableElement(div)).toBe(true)
        })

        it('returns false for non-text inputs', () => {
            const input = document.createElement('input')
            input.type = 'checkbox'
            expect(isEditableElement(input)).toBe(false)

            input.type = 'radio'
            expect(isEditableElement(input)).toBe(false)

            input.type = 'button'
            expect(isEditableElement(input)).toBe(false)

            input.type = 'submit'
            expect(isEditableElement(input)).toBe(false)
        })

        it('returns false for disabled or readonly inputs', () => {
            const input = document.createElement('input')
            input.disabled = true
            expect(isEditableElement(input)).toBe(false)

            input.disabled = false
            input.readOnly = true
            expect(isEditableElement(input)).toBe(false)
        })

        it('returns false for non-editable elements', () => {
            expect(isEditableElement(null)).toBe(false)
            expect(isEditableElement(document.createElement('div'))).toBe(false)
            expect(isEditableElement(document.createElement('span'))).toBe(false)
        })
    })

    describe('isChatInputElement', () => {
        it('returns true when input is inside chat container', () => {
            const chatWindow = document.createElement('div')
            chatWindow.className = 'chat__window'
            const input = document.createElement('input')
            chatWindow.appendChild(input)
            document.body.appendChild(chatWindow)

            expect(isChatInputElement(input)).toBe(true)

            document.body.removeChild(chatWindow)
        })

        it('returns false for regular form inputs', () => {
            const form = document.createElement('form')
            form.className = 'student-form'
            const input = document.createElement('input')
            form.appendChild(input)
            document.body.appendChild(form)

            expect(isChatInputElement(input)).toBe(false)

            document.body.removeChild(form)
        })
    })

    describe('scrollInputIntoView', () => {
        it('scrolls with block: end for chat input', () => {
            const input = document.createElement('input')
            input.scrollIntoView = vi.fn()

            scrollInputIntoView(input, { isChat: true })
            expect(input.scrollIntoView).toHaveBeenCalledWith(
                expect.objectContaining({
                    block: 'end'
                })
            )
        })

        it('scrolls with block: center for form input', () => {
            const input = document.createElement('input')
            input.scrollIntoView = vi.fn()

            scrollInputIntoView(input, { isChat: false })
            expect(input.scrollIntoView).toHaveBeenCalledWith(
                expect.objectContaining({
                    block: 'center'
                })
            )
        })
    })

    describe('setupVirtualKeyboard', () => {
        let originalVisualViewport
        let originalInnerWidth
        let originalInnerHeight

        beforeEach(() => {
            originalVisualViewport = window.visualViewport
            originalInnerWidth = window.innerWidth
            originalInnerHeight = window.innerHeight

            // Симулируем мобильный экран
            window.innerWidth = 390
            window.innerHeight = 844

            document.documentElement.style.cssText = ''
            document.body.className = ''
        })

        afterEach(() => {
            window.visualViewport = originalVisualViewport
            window.innerWidth = originalInnerWidth
            window.innerHeight = originalInnerHeight
        })

        it('collapses height and sets CSS variables when keyboard opens on mobile', async () => {
            const input = document.createElement('input')
            input.type = 'text'
            document.body.appendChild(input)
            input.focus()

            // Мокаем visualViewport с высотой, уменьшенной клавиатурой (544px вместо 844px)
            const listeners = {}
            window.visualViewport = {
                height: 544,
                offsetTop: 0,
                addEventListener: vi.fn((event, cb) => {
                    listeners[event] = cb
                }),
                removeEventListener: vi.fn()
            }

            const manager = setupVirtualKeyboard()

            // Проверяем вычисленные значения
            expect(document.documentElement.style.getPropertyValue('--app-height')).toBe('544px')
            expect(document.documentElement.style.getPropertyValue('--keyboard-height')).toBe(
                '300px'
            )
            expect(document.body.classList.contains('keyboard-open')).toBe(true)

            const { isKeyboardOpen, keyboardHeight, viewportHeight } = useVirtualKeyboard()
            expect(isKeyboardOpen.value).toBe(true)
            expect(keyboardHeight.value).toBe(300)
            expect(viewportHeight.value).toBe(544)

            // Симулируем закрытие клавиатуры (блюр инпута + восстановление высоты)
            input.blur()
            window.visualViewport.height = 844
            listeners.resize?.()

            // Ждем завершения таймера
            await new Promise((resolve) => setTimeout(resolve, 150))

            expect(document.documentElement.style.getPropertyValue('--app-height')).toBe('100%')
            expect(document.documentElement.style.getPropertyValue('--keyboard-height')).toBe('0px')
            expect(document.body.classList.contains('keyboard-open')).toBe(false)
            expect(isKeyboardOpen.value).toBe(false)

            manager.cleanup()
            document.body.removeChild(input)
        })
    })
})
