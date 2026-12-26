<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
    language: { type: String, default: 'en' },
    expectedChar: { type: String, default: '' },
    pressedCodes: { type: Array, default: () => [] },
    capsLock: { type: Boolean, default: false },
    isLearnMode: { type: Boolean, default: false }
})

const EN = {
    KeyQ: 'q',
    KeyW: 'w',
    KeyE: 'e',
    KeyR: 'r',
    KeyT: 't',
    KeyY: 'y',
    KeyU: 'u',
    KeyI: 'i',
    KeyO: 'o',
    KeyP: 'p',
    KeyA: 'a',
    KeyS: 's',
    KeyD: 'd',
    KeyF: 'f',
    KeyG: 'g',
    KeyH: 'h',
    KeyJ: 'j',
    KeyK: 'k',
    KeyL: 'l',
    KeyZ: 'z',
    KeyX: 'x',
    KeyC: 'c',
    KeyV: 'v',
    KeyB: 'b',
    KeyN: 'n',
    KeyM: 'm'
}

const RU = {
    KeyQ: 'й',
    KeyW: 'ц',
    KeyE: 'у',
    KeyR: 'к',
    KeyT: 'е',
    KeyY: 'н',
    KeyU: 'г',
    KeyI: 'ш',
    KeyO: 'щ',
    KeyP: 'з',
    KeyA: 'ф',
    KeyS: 'ы',
    KeyD: 'в',
    KeyF: 'а',
    KeyG: 'п',
    KeyH: 'р',
    KeyJ: 'о',
    KeyK: 'л',
    KeyL: 'д',
    KeyZ: 'я',
    KeyX: 'ч',
    KeyC: 'с',
    KeyV: 'м',
    KeyB: 'и',
    KeyN: 'т',
    KeyM: 'ь'
}

const SYMBOL_EN = {
    Backquote: ['`', '~'],
    Minus: ['-', '_'],
    Equal: ['=', '+'],
    BracketLeft: ['[', '{'],
    BracketRight: [']', '}'],
    Backslash: ['\\', '|'],
    Semicolon: [';', ':'],
    Quote: ["'", '"'],
    Comma: [',', '<'],
    Period: ['.', '>'],
    Slash: ['/', '?'],
    Space: [' ', ' ']
}

const SYMBOL_RU = {
    Backquote: ['ё', 'Ё'],
    Minus: ['-', '_'],
    Equal: ['=', '+'],
    BracketLeft: ['х', 'Х'],
    BracketRight: ['ъ', 'Ъ'],
    Backslash: ['\\', '|'],
    Semicolon: ['ж', 'Ж'],
    Quote: ['э', 'Э'],
    Comma: ['б', 'Б'],
    Period: ['ю', 'Ю'],
    Slash: ['.', ','],
    Space: [' ', ' ']
}

const DIGITS_EN = [
    ['1', '!'],
    ['2', '@'],
    ['3', '#'],
    ['4', '$'],
    ['5', '%'],
    ['6', '^'],
    ['7', '&'],
    ['8', '*'],
    ['9', '('],
    ['0', ')']
]

const DIGITS_RU = [
    ['1', '!'],
    ['2', '"'],
    ['3', '№'],
    ['4', ';'],
    ['5', '%'],
    ['6', ':'],
    ['7', '?'],
    ['8', '*'],
    ['9', '('],
    ['0', ')']
]

const KEY_ROWS = [
    [
        { code: 'Backquote', flex: 1 },
        { code: 'Digit1', flex: 1 },
        { code: 'Digit2', flex: 1 },
        { code: 'Digit3', flex: 1 },
        { code: 'Digit4', flex: 1 },
        { code: 'Digit5', flex: 1 },
        { code: 'Digit6', flex: 1 },
        { code: 'Digit7', flex: 1 },
        { code: 'Digit8', flex: 1 },
        { code: 'Digit9', flex: 1 },
        { code: 'Digit0', flex: 1 },
        { code: 'Minus', flex: 1 },
        { code: 'Equal', flex: 1 },
        { code: 'Backspace', flex: 2, label: '⌫', wide: true }
    ],
    [
        { code: 'Tab', flex: 1.5, label: 'Tab', wide: true },
        { code: 'KeyQ', flex: 1 },
        { code: 'KeyW', flex: 1 },
        { code: 'KeyE', flex: 1 },
        { code: 'KeyR', flex: 1 },
        { code: 'KeyT', flex: 1 },
        { code: 'KeyY', flex: 1 },
        { code: 'KeyU', flex: 1 },
        { code: 'KeyI', flex: 1 },
        { code: 'KeyO', flex: 1 },
        { code: 'KeyP', flex: 1 },
        { code: 'BracketLeft', flex: 1 },
        { code: 'BracketRight', flex: 1 },
        { code: 'Backslash', flex: 1.5 }
    ],
    [
        { code: 'CapsLock', flex: 1.9, label: 'Caps Lock', wide: true },
        { code: 'KeyA', flex: 1 },
        { code: 'KeyS', flex: 1 },
        { code: 'KeyD', flex: 1 },
        { code: 'KeyF', flex: 1 },
        { code: 'KeyG', flex: 1 },
        { code: 'KeyH', flex: 1 },
        { code: 'KeyJ', flex: 1 },
        { code: 'KeyK', flex: 1 },
        { code: 'KeyL', flex: 1 },
        { code: 'Semicolon', flex: 1 },
        { code: 'Quote', flex: 1 },
        { code: 'Enter', flex: 2.1, label: 'Enter ↵', wide: true }
    ],
    [
        { code: 'ShiftLeft', flex: 2.3, label: 'Shift ⇧', wide: true, shift: true },
        { code: 'KeyZ', flex: 1 },
        { code: 'KeyX', flex: 1 },
        { code: 'KeyC', flex: 1 },
        { code: 'KeyV', flex: 1 },
        { code: 'KeyB', flex: 1 },
        { code: 'KeyN', flex: 1 },
        { code: 'KeyM', flex: 1 },
        { code: 'Comma', flex: 1 },
        { code: 'Period', flex: 1 },
        { code: 'Slash', flex: 1 },
        { code: 'ShiftRight', flex: 2.3, label: 'Shift ⇧', wide: true, shift: true }
    ],
    [
        { code: 'ControlLeft', flex: 1.4, label: 'Ctrl', wide: true },
        { code: 'AltLeft', flex: 1.2, label: 'Alt', wide: true },
        { code: 'MetaLeft', flex: 1.2, label: 'Win', wide: true },
        { code: 'Space', flex: 6.2, label: 'Пробел', wide: true },
        { code: 'MetaRight', flex: 1.2, label: 'Win', wide: true },
        { code: 'AltRight', flex: 1.2, label: 'Alt', wide: true },
        { code: 'ControlRight', flex: 1.4, label: 'Ctrl', wide: true }
    ]
]

const isRussian = computed(() => props.language === 'ru')
const letterMap = computed(() => (isRussian.value ? RU : EN))
const symbolMap = computed(() => (isRussian.value ? SYMBOL_RU : SYMBOL_EN))
const digitMap = computed(() => (isRussian.value ? DIGITS_RU : DIGITS_EN))

const getDigitIndex = (code) => {
    if (!code.startsWith('Digit')) return -1
    return Number(code.slice(5)) - 1
}

const getKeyLabels = (key) => {
    if (key.label) return { main: key.label, shift: null }
    const digitIndex = getDigitIndex(key.code)
    if (digitIndex >= 0) {
        const pair = digitMap.value[digitIndex] || ['', '']
        return { main: pair[0], shift: pair[1] }
    }
    if (Object.prototype.hasOwnProperty.call(letterMap.value, key.code)) {
        const letter = letterMap.value[key.code]
        return { main: letter, shift: letter.toUpperCase() }
    }
    const pair = symbolMap.value[key.code] || ['', '']
    return { main: pair[0], shift: pair[1] }
}

const expectedInfo = computed(() => {
    const char = props.expectedChar
    if (!char) return { code: null, requiresShift: false, isLetter: false, isUpper: false }
    if (char === ' ' || char === '\u00A0') {
        return { code: 'Space', requiresShift: false, isLetter: false, isUpper: false }
    }
    const lower = char.toLowerCase()
    const upper = char.toUpperCase()
    const isLetter = lower !== upper
    const isUpper = isLetter && char === upper && char !== lower

    const digitIndex = digitMap.value.findIndex((pair) => pair[0] === char || pair[1] === char)
    if (digitIndex >= 0) {
        const pair = digitMap.value[digitIndex]
        return {
            code: `Digit${digitIndex + 1}`,
            requiresShift: char === pair[1] && pair[0] !== pair[1],
            isLetter: false,
            isUpper: false
        }
    }

    for (const [code, value] of Object.entries(letterMap.value)) {
        if (value === lower) {
            return { code, requiresShift: isUpper, isLetter: true, isUpper }
        }
    }
    for (const [code, pair] of Object.entries(symbolMap.value)) {
        if (pair[0] === char || pair[1] === char) {
            const pairLower = pair[0].toLowerCase()
            const pairUpper = pair[0].toUpperCase()
            const letterKey = pairLower !== pairUpper
            return {
                code,
                requiresShift: char === pair[1] && pair[0] !== pair[1],
                isLetter: letterKey,
                isUpper: letterKey && char === pairUpper && char !== pairLower
            }
        }
    }
    return { code: null, requiresShift: false, isLetter: false, isUpper: false }
})

const isPressed = (code) => props.pressedCodes.includes(code)

const hintState = computed(() => {
    const info = expectedInfo.value
    if (!info.code) return { targetCode: null, shiftNeeded: false, capsWarning: false }
    const capsWarning = props.capsLock && info.isLetter && !info.isUpper
    const shiftNeeded = info.requiresShift && !(props.capsLock && info.isLetter && info.isUpper)
    return { targetCode: info.code, shiftNeeded, capsWarning }
})

const keyClasses = (key) => ({
    'typing-key--next': hintState.value.targetCode === key.code,
    'typing-key--shift':
        hintState.value.shiftNeeded && (key.code === 'ShiftLeft' || key.code === 'ShiftRight'),
    'typing-key--caps': key.code === 'CapsLock' && props.capsLock,
    'typing-key--caps-warning': key.code === 'CapsLock' && hintState.value.capsWarning,
    'typing-key--pressed': isPressed(key.code),
    'typing-key--wide': Boolean(key.wide),
    'typing-key--home':
        key.code === 'KeyF' ||
        key.code === 'KeyJ' ||
        key.code === 'KeyA' ||
        key.code === 'Semicolon'
})
const viewportRef = ref(null)
const keyboardRef = ref(null)
let keyboardResizeObserver = null

const fitKeyboard = () => {
    const viewport = viewportRef.value
    const keyboard = keyboardRef.value
    if (!viewport || !keyboard) return
    keyboard.style.transform = ''
    keyboard.style.width = ''
    viewport.style.height = ''
    const available = viewport.clientWidth
    if (!available) return
    // Требуемая ширина = самая широкая строка + горизонтальные отступы карточки.
    const styles = getComputedStyle(keyboard)
    const paddingX =
        (parseFloat(styles.paddingLeft) || 0) + (parseFloat(styles.paddingRight) || 0)
    let contentWidth = 0
    for (const row of keyboard.querySelectorAll('.typing-keyboard__row')) {
        contentWidth = Math.max(contentWidth, row.offsetWidth)
    }
    const needed = contentWidth + paddingX
    const scale = Math.min(1, available / needed)
    // Карточка должна быть не уже контента, иначе клавиши « торчат» за её пределы.
    if (scale < 1) keyboard.style.width = `${needed}px`
    keyboard.style.transform = `scale(${scale})`
    viewport.style.height = `${keyboard.offsetHeight * scale}px`
}

onMounted(() => {
    fitKeyboard()
    if (typeof ResizeObserver !== 'undefined') {
        keyboardResizeObserver = new ResizeObserver(fitKeyboard)
        keyboardResizeObserver.observe(viewportRef.value)
    }
    // Шрифты подгружаются асинхронно: после них метрики текста меняются — перемеряем.
    document.fonts?.ready?.then(fitKeyboard)
})

onBeforeUnmount(() => keyboardResizeObserver?.disconnect())
</script>

<template>
    <div ref="viewportRef" class="typing-keyboard-viewport">
    <section
        ref="keyboardRef"
        class="typing-keyboard f fdc g12"
        aria-label="Экранная клавиатура"
    >
        <div
            v-if="hintState.capsWarning || expectedInfo.isUpper || isLearnMode"
            class="typing-keyboard__bar f faic fjcsb g12 fw"
        >
            <div v-if="hintState.capsWarning" class="typing-keyboard__warning" role="status">
                Caps Lock включён — выключи его, чтобы печатать маленькие буквы
            </div>
            <div
                v-else-if="expectedInfo.isUpper && capsLock"
                class="typing-keyboard__tip"
                role="status"
            >
                Caps Lock включён — можно печатать заглавную букву
            </div>
            <div
                v-else-if="expectedInfo.isUpper && expectedInfo.isLetter"
                class="typing-keyboard__tip"
            >
                Заглавная буква: зажми Shift и нажми подсвеченную клавишу
            </div>
            <div v-else-if="isLearnMode" class="typing-keyboard__tip">
                Смотри на подсвеченную клавишу — она подсказывает, что нажать дальше
            </div>
        </div>

        <div class="typing-keyboard__rows scrollbar f fdc g6">
            <div v-for="(row, rowIndex) in KEY_ROWS" :key="rowIndex" class="typing-keyboard__row f g6">
                <div
                    v-for="key in row"
                    :key="key.code"
                    class="typing-key f fdc faic fjcc"
                    :class="keyClasses(key)"
                    :style="{ flexGrow: key.flex }"
                >
                    <span
                        v-if="
                            getKeyLabels(key).shift &&
                            getKeyLabels(key).shift !== getKeyLabels(key).main
                        "
                        class="typing-key__shift-label"
                    >
                        {{ getKeyLabels(key).shift }}
                    </span>
                    <span class="typing-key__label">{{ getKeyLabels(key).main }}</span>
                </div>
            </div>
        </div>
    </section>
    </div>
</template>

<style scoped>
.typing-keyboard {
    padding: var(--padding-16) var(--padding-16);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
}

.typing-keyboard__bar {
    font-size: var(--font-size-12);
}

.typing-keyboard__warning {
    color: var(--red);
    font-weight: 700;
}

.typing-keyboard__tip {
    color: var(--text-secondary);
    font-weight: 500;
}

.typing-keyboard__rows {
    overflow-x: auto;
    padding-bottom: var(--padding-4);
}

.typing-keyboard__row {
    align-items: stretch;
    min-width: 760px;
}

.typing-key {
    position: relative;
    flex: 1 1 0;
    min-width: 34px;
    height: 44px;
    padding: var(--padding-4);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    color: var(--text-primary);
    font-size: var(--font-size-16);
    font-weight: 600;
    line-height: 1;
    /* Символы не должны выходить за границы клавиши ни при каком масштабе. */
    overflow: hidden;
    user-select: none;
    transition:
        transform var(--motion-duration-fast) var(--motion-ease-standard),
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        color var(--motion-duration-fast) var(--motion-ease-standard),
        box-shadow var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-key--wide {
    font-size: var(--font-size-11);
    font-weight: 700;
    color: var(--text-secondary);
}

.typing-key--home::after {
    content: '';
    position: absolute;
    bottom: 5px;
    width: 8px;
    height: 2px;
    border-radius: var(--ui-radius);
    background: var(--interactive-color);
    opacity: 0.55;
}

.typing-key__shift-label {
    position: absolute;
    /* Отступы за пределами скруглённого угла клавиши, иначе символ режется углом. */
    top: 8px;
    right: 12px;
    font-size: var(--font-size-9);
    font-weight: 700;
    color: var(--text-muted);
    line-height: 1;
}

.typing-key__label {
    margin-top: var(--padding-4);
    white-space: nowrap;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
}

.typing-key--next {
    background: var(--accent-color);
    box-shadow: 0 0 0 3px var(--surface-selected);
    color: var(--text-on-accent);
    transform: translateY(-2px) scale(1.03);
}

.typing-key--next .typing-key__shift-label {
    color: var(--text-on-accent);
    opacity: 0.8;
}

.typing-key--shift {
    background: var(--surface-selected);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--interactive-color);
}

.typing-key--caps {
    background: var(--surface-selected);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--interactive-color);
}

.typing-key--caps-warning {
    background: var(--red);
    box-shadow: inset 0 0 0 1px var(--red);
    color: var(--white);
    animation: k-caps-pulse var(--motion-duration-long) var(--motion-ease-standard) infinite;
}

.typing-key--pressed {
    transform: translateY(1px) scale(0.97);
    background: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--white);
}

@container page (max-width: 768px) {
    .typing-keyboard-viewport {
        display: none;
    }

    .typing-keyboard {
        padding: var(--padding-12);
    }

    .typing-keyboard__row {
        min-width: 660px;
    }

    .typing-key {
        height: 38px;
        min-width: 28px;
        font-size: var(--font-size-14);
    }
}

.typing-keyboard-viewport {
    overflow: hidden;
}

.typing-keyboard {
    transform-origin: top left;
}

.typing-keyboard .typing-keyboard__rows {
    overflow: visible;
}
</style>
