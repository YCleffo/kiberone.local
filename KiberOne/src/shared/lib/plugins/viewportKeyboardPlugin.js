import { ref, readonly } from 'vue'

const EDITABLE_TAGS = new Set(['INPUT', 'TEXTAREA', 'SELECT'])
const NON_TEXT_INPUT_TYPES = new Set([
    'checkbox',
    'radio',
    'button',
    'submit',
    'reset',
    'file',
    'image',
    'color',
    'range'
])

export function isEditableElement(element) {
    if (!element || typeof element !== 'object') return false
    const tag = element.tagName ? String(element.tagName).toUpperCase() : ''
    if (EDITABLE_TAGS.has(tag)) {
        if (tag === 'INPUT') {
            const inputType = String(element.type || 'text').toLowerCase()
            if (NON_TEXT_INPUT_TYPES.has(inputType)) return false
        }
        return !element.disabled && !element.readOnly
    }
    return Boolean(
        element.isContentEditable ||
        element.contentEditable === 'true' ||
        element.getAttribute?.('contenteditable') === 'true'
    )
}

export function isChatInputElement(element) {
    if (!element || typeof element.closest !== 'function') return false
    return Boolean(
        element.closest(
            '.chat__window, .chat__view, .message-input, .message-input-container, .message__input__cont, #chat-editor, [data-chat-input]'
        )
    )
}

export function scrollInputIntoView(element, { isChat = false, smooth = true } = {}) {
    if (!element || typeof element.scrollIntoView !== 'function') return

    const behavior = smooth ? 'smooth' : 'auto'

    if (isChat) {
        // В чате поле ввода поджимается к нижней границе экрана над клавиатурой
        element.scrollIntoView({
            block: 'end',
            inline: 'nearest',
            behavior
        })

        // Дополнительно прокручиваем список сообщений вниз при открытии клавиатуры
        const chatWindow = element.closest?.('.chat__window')
        if (chatWindow) {
            const messageList = chatWindow.querySelector?.(
                '.message__list, .messages-list-container, .chat-messages'
            )
            if (messageList && typeof messageList.scrollTo === 'function') {
                messageList.scrollTo({
                    top: messageList.scrollHeight,
                    behavior
                })
            }
        }
    } else {
        // В формах, модальных окнах и настройках поле центрируется в видимой области окна
        element.scrollIntoView({
            block: 'center',
            inline: 'nearest',
            behavior
        })
    }
}

const isKeyboardOpenRef = ref(false)
const keyboardHeightRef = ref(0)
const viewportHeightRef = ref(typeof window !== 'undefined' ? window.innerHeight : 768)

export function useVirtualKeyboard() {
    return {
        isKeyboardOpen: readonly(isKeyboardOpenRef),
        keyboardHeight: readonly(keyboardHeightRef),
        viewportHeight: readonly(viewportHeightRef)
    }
}

export function setupVirtualKeyboard(options = {}) {
    const { minKeyboardHeight = 80 } = options

    if (typeof window === 'undefined') {
        return {
            updateViewport: () => {},
            cleanup: () => {}
        }
    }

    const isMobileDevice = () => {
        const isTouch =
            'ontouchstart' in window || (navigator.maxTouchPoints && navigator.maxTouchPoints > 0)
        const isNarrow = window.innerWidth <= 1040
        return isTouch || isNarrow
    }

    let resizeTimer = null
    let scrollTimer = null
    let focusTimer = null

    const updateViewport = () => {
        const visualViewport = window.visualViewport
        const currentInnerHeight = window.innerHeight
        const currentHeight = visualViewport
            ? Math.round(visualViewport.height)
            : currentInnerHeight
        const keyboardHeight = Math.max(0, currentInnerHeight - currentHeight)
        const activeEl = document.activeElement
        const hasFocusedInput = isEditableElement(activeEl)

        // Клавиатура считается открытой при уменьшении видимой высоты более чем на minKeyboardHeight
        // при условии, что фокус находится в текстовом поле на мобильном устройстве
        const keyboardDetected = Boolean(
            isMobileDevice() && hasFocusedInput && keyboardHeight > minKeyboardHeight
        )

        isKeyboardOpenRef.value = keyboardDetected
        keyboardHeightRef.value = keyboardDetected ? keyboardHeight : 0
        viewportHeightRef.value = currentHeight

        const root = document.documentElement
        const body = document.body

        if (keyboardDetected) {
            // Изменяем ТОЛЬКО вертикальный размер:
            // сайт складывается по высоте, горизонтальная ширина не схлопывается
            root.style.setProperty('--app-height', `${currentHeight}px`)
            root.style.setProperty('--visual-viewport-height', `${currentHeight}px`)
            root.style.setProperty('--keyboard-height', `${keyboardHeight}px`)
            root.style.setProperty(
                '--keyboard-offset-top',
                `${Math.round(visualViewport?.offsetTop || 0)}px`
            )

            body?.classList.add('keyboard-open')
            root?.classList.add('keyboard-open')

            // Автоскролл активного инпута в поле зрения
            if (activeEl) {
                const isChat = isChatInputElement(activeEl)
                clearTimeout(scrollTimer)
                scrollTimer = setTimeout(() => {
                    scrollInputIntoView(activeEl, { isChat, smooth: true })
                }, 100)
            }
        } else {
            // Клавиатура скрыта — восстанавливаем полную высоту сайта
            root.style.setProperty('--app-height', '100%')
            root.style.setProperty('--visual-viewport-height', '100%')
            root.style.setProperty('--keyboard-height', '0px')
            root.style.setProperty('--keyboard-offset-top', '0px')

            body?.classList.remove('keyboard-open')
            root?.classList.remove('keyboard-open')

            // Сброс артефактов скролла страницы в Safari
            if (window.scrollY !== 0) {
                window.scrollTo({ top: 0, left: 0, behavior: 'auto' })
            }
        }
    }

    const handleFocusIn = (event) => {
        const target = event.target
        if (isEditableElement(target)) {
            clearTimeout(focusTimer)
            focusTimer = setTimeout(updateViewport, 60)
            setTimeout(updateViewport, 250)
            setTimeout(updateViewport, 450)
        }
    }

    const handleFocusOut = () => {
        setTimeout(updateViewport, 100)
    }

    const handleViewportResize = () => {
        clearTimeout(resizeTimer)
        resizeTimer = setTimeout(updateViewport, 30)
    }

    const handleOrientationChange = () => {
        setTimeout(() => {
            updateViewport()
        }, 150)
    }

    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', handleViewportResize)
        window.visualViewport.addEventListener('scroll', handleViewportResize)
    } else {
        window.addEventListener('resize', handleViewportResize)
    }

    window.addEventListener('orientationchange', handleOrientationChange)
    document.addEventListener('focusin', handleFocusIn, { passive: true })
    document.addEventListener('focusout', handleFocusOut, { passive: true })

    // Начальный расчет
    updateViewport()

    return {
        updateViewport,
        cleanup() {
            if (window.visualViewport) {
                window.visualViewport.removeEventListener('resize', handleViewportResize)
                window.visualViewport.removeEventListener('scroll', handleViewportResize)
            } else {
                window.removeEventListener('resize', handleViewportResize)
            }
            window.removeEventListener('orientationchange', handleOrientationChange)
            document.removeEventListener('focusin', handleFocusIn)
            document.removeEventListener('focusout', handleFocusOut)
            clearTimeout(resizeTimer)
            clearTimeout(scrollTimer)
            clearTimeout(focusTimer)
        }
    }
}

export default {
    install(app) {
        const keyboardManager = setupVirtualKeyboard()
        app.provide('virtualKeyboard', useVirtualKeyboard())
        app.config.globalProperties.$virtualKeyboard = useVirtualKeyboard()
        return keyboardManager
    }
}
