<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import { characterStateClass } from './typingEngine.js'

const props = defineProps({
    typedText: { type: String, default: '' },
    promptWords: { type: Array, default: () => [] },
    characterStates: { type: Array, default: () => [] },
    cursorIndex: { type: Number, default: 0 },
    isZen: { type: Boolean, default: false },
    language: { type: String, default: 'en' },
    hasStartedTyping: { type: Boolean, default: false },
    submittedLocally: { type: Boolean, default: false },
    sessionEpoch: { type: Number, default: 0 },
    isComposing: { type: Boolean, default: false },
    composingText: { type: String, default: '' }
})

const emit = defineEmits(['input', 'composition-start', 'composition-update', 'composition-end'])

const inputRef = ref(null)
const viewportRef = ref(null)
const focused = ref(false)
const caretPos = ref({ x: 0, y: 0, height: 0 })
const charRefs = new Map()
let endCharRef = null
let lineHeightPx = 0
let caretFrame = null
let resizeObserver = null

const setCharRef = (index, element) => {
    if (element) charRefs.set(index, element)
    else charRefs.delete(index)
}

const setEndCharRef = (element) => {
    endCharRef = element
}

const measureLineHeight = () => {
    const viewport = viewportRef.value
    if (!viewport) return
    const measured = parseFloat(getComputedStyle(viewport).lineHeight)
    if (Number.isFinite(measured) && measured > 0) lineHeightPx = measured
}

const updateCaretPosition = () => {
    caretFrame = null
    const viewport = viewportRef.value
    if (!viewport) return
    const indexed = charRefs.get(props.cursorIndex)
    const target =
        (indexed?.isConnected ? indexed : null) || (endCharRef?.isConnected ? endCharRef : null)
    if (!target) return
    const x = target.offsetLeft
    const y = target.offsetTop
    const lineHeight = lineHeightPx || parseFloat(getComputedStyle(viewport).lineHeight)
    const height = target.offsetHeight || lineHeight
    caretPos.value = { x, y, height }
    const leading = Math.max(0, lineHeight - height) / 2
    if (y < viewport.scrollTop + leading) {
        viewport.scrollTo({ top: Math.max(0, y - leading), behavior: 'smooth' })
    } else if (y + height + leading > viewport.scrollTop + viewport.clientHeight) {
        viewport.scrollTo({ top: Math.max(0, y - lineHeight - leading), behavior: 'smooth' })
    }
}

const scheduleCaretUpdate = () => {
    if (caretFrame !== null) return
    if (typeof requestAnimationFrame !== 'function') {
        void nextTick(updateCaretPosition)
        return
    }
    caretFrame = requestAnimationFrame(() => {
        caretFrame = null
        updateCaretPosition()
    })
}

const focusInput = () => {
    inputRef.value?.focus()
}

watch(
    () => [props.typedText, props.cursorIndex, props.sessionEpoch],
    () => {
        void nextTick(scheduleCaretUpdate)
    }
)

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined' && viewportRef.value) {
        resizeObserver = new ResizeObserver(() => {
            measureLineHeight()
            scheduleCaretUpdate()
        })
        resizeObserver.observe(viewportRef.value)
    }
    void nextTick(() => {
        measureLineHeight()
        scheduleCaretUpdate()
    })
})

onBeforeUnmount(() => {
    if (caretFrame !== null && typeof cancelAnimationFrame === 'function') {
        cancelAnimationFrame(caretFrame)
        caretFrame = null
    }
    resizeObserver?.disconnect()
})

defineExpose({ focusInput })
</script>

<template>
    <div class="typing-stage" :class="{ 'typing-stage--focused': focused }" @click="focusInput">
        <div v-if="!isZen" ref="viewportRef" class="typing-stage__viewport" aria-hidden="true">
            <span
                v-if="!submittedLocally"
                class="typing-stage__caret"
                :class="{ 'typing-stage__caret--idle': !hasStartedTyping }"
                :style="{
                    transform: `translate3d(${caretPos.x}px, ${caretPos.y}px, 0)`,
                    height: `${caretPos.height}px`
                }"
            />
            <span v-for="word in promptWords" :key="word.startIndex" class="typing-stage__word">
                <span
                    v-for="item in word.chars"
                    :key="item.index"
                    :ref="(element) => setCharRef(item.index, element)"
                    :data-idx="item.index"
                    class="typing-char"
                    :class="characterStateClass(characterStates[item.index])"
                >
                    {{ item.char === ' ' ? '\u00A0' : item.char }}
                </span>
            </span>
            <span
                :ref="setEndCharRef"
                data-idx="end"
                class="typing-char typing-char--end"
                >&nbsp;</span
            >
        </div>

        <div v-else class="typing-stage__zen">
            <p class="typing-stage__zen-hint">
                Свободный режим: печатайте в своём ритме и нажмите «Завершить», когда будете готовы.
            </p>
            <div class="typing-stage__zen-text">{{ typedText || 'Начните печатать здесь...' }}</div>
        </div>

        <div v-if="!focused" class="typing-stage__overlay">
            <span>Нажмите на область текста или начните вводить, чтобы продолжить</span>
        </div>

        <AppTextarea
            ref="inputRef"
            id="typing-stage-input"
            name="typing-stage-input"
            class="typing-stage__input-wrap"
            textarea-class="typing-stage__input"
            :model-value="typedText"
            aria-label="Поле ввода текста"
            :rows="3"
            :maxlength="4000"
            spellcheck="false"
            autocapitalize="off"
            autocomplete="off"
            autocorrect="off"
            :lang="language"
            @input="(event) => emit('input', event)"
            @compositionstart="emit('composition-start')"
            @compositionupdate="(event) => emit('composition-update', event)"
            @compositionend="(event) => emit('composition-end', event)"
            @focus="focused = true"
            @blur="focused = false"
        />

        <div v-if="isComposing" class="typing-stage__composing">IME-ввод: {{ composingText }}</div>
    </div>
</template>

<style scoped>
.typing-stage {
    position: relative;
    padding: var(--padding-26) var(--padding-30);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
    cursor: text;
    transition:
        border-color var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard);
}

.typing-stage--focused {
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.typing-stage__viewport {
    position: relative;
    height: 4lh;
    overflow: hidden;
    font-family: var(--kiberone-font-family, monospace);
    font-size: clamp(var(--font-size-20), calc(2.4vw / var(--ui-scale, 1)), var(--font-size-30));
    font-weight: 500;
    line-height: 1.65;
    letter-spacing: 0.01em;
    user-select: none;
    display: flex;
    flex-wrap: wrap;
    align-content: flex-start;
}

.typing-stage__word {
    display: inline-flex;
    max-inline-size: 100%;
    flex-wrap: wrap;
    white-space: pre;
}

.typing-char {
    color: var(--text-muted);
    transition: color var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-char--ok {
    color: var(--text-primary);
}

.typing-char--err {
    color: var(--red);
    text-decoration: underline;
    text-decoration-thickness: 2px;
}

.typing-char--end {
    inline-size: 1ch;
}

.typing-stage__caret {
    position: absolute;
    top: 0;
    left: 0;
    width: 2px;
    border-radius: var(--ui-radius);
    background: var(--interactive-color);
    pointer-events: none;
    transition: transform var(--motion-duration-fast) var(--motion-ease-standard);
    will-change: transform;
}

.typing-stage__caret--idle {
    animation: k-typing-blink var(--motion-duration-long) var(--motion-ease-standard) infinite;
}

.typing-stage__zen {
    min-height: 130px;
}

.typing-stage__zen-hint {
    margin-bottom: var(--padding-10);
    font-size: var(--font-size-13);
    color: var(--text-muted);
}

.typing-stage__zen-text {
    white-space: pre-wrap;
    word-break: break-word;
    font-size: clamp(var(--font-size-20), calc(2.4vw / var(--ui-scale, 1)), var(--font-size-30));
    line-height: 1.6;
    color: var(--text-primary);
}

.typing-stage__overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--padding-16);
    border-radius: inherit;
    background: color-mix(in srgb, var(--surface-primary) 72%, var(--transparent));
    color: var(--text-secondary);
    font-size: var(--font-size-14);
    font-weight: 500;
    text-align: center;
    backdrop-filter: blur(var(--blur-small));
    pointer-events: none;
}

.typing-stage__input-wrap {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    pointer-events: none;
}

.typing-stage__input-wrap :deep(.typing-stage__input) {
    width: 100%;
    height: 100%;
    resize: none;
    cursor: text;
}

.typing-stage__composing {
    position: absolute;
    right: 16px;
    bottom: 10px;
    padding: var(--padding-4) var(--padding-10);
    border-radius: var(--ui-pill-radius);
    background: var(--surface-selected);
    color: var(--interactive-color);
    font-size: var(--font-size-12);
}
</style>
