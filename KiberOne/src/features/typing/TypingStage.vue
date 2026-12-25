<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import { getUiScale } from '@/shared/lib/uiScale.js'
import { getMotionScrollBehavior } from '@/shared/lib/motion.js'
import { characterStateClass } from './public/typingEngine.js'

const props = defineProps({
    typedText: { type: String, default: '' },
    promptWords: { type: Array, default: () => [] },
    characterStates: { type: Array, default: () => [] },
    cursorIndex: { type: Number, default: 0 },
    isZen: { type: Boolean, default: false },
    language: { type: String, default: 'en' },
    hasStartedTyping: { type: Boolean, default: false },
    isRunning: { type: Boolean, default: false },
    submittedLocally: { type: Boolean, default: false },
    sessionEpoch: { type: Number, default: 0 },
    isComposing: { type: Boolean, default: false },
    composingText: { type: String, default: '' }
})

const emit = defineEmits(['input', 'composition-start', 'composition-update', 'composition-end', 'pause'])

const inputRef = ref(null)
const viewportRef = ref(null)
const stageRef = ref(null)
const zenWordRef = ref(null)
const caretRef = ref(null)
const focused = ref(false)
const instructionText = computed(() => {
    if (props.isRunning) return 'Esc — пауза'
    if (props.hasStartedTyping) return focused.value ? 'Пауза · продолжите печатать' : 'Пауза · нажмите на текст для продолжения'
    return focused.value ? 'Начните печатать' : 'Нажмите на текст и начните печатать'
})
const spotlightRect = ref(null)
const spotlightCaretRect = ref(null)
const spotlightScrollTop = ref(0)
const spotlightVisible = computed(() =>
    focused.value && props.isRunning && !props.submittedLocally && Boolean(spotlightRect.value || spotlightCaretRect.value)
)
const activeWord = computed(() =>
    props.promptWords.find((word) =>
        props.cursorIndex >= word.startIndex && props.cursorIndex < word.startIndex + word.chars.length
    )
)
const zenWord = computed(() => props.typedText.match(/\S*$/u)?.[0] ?? '')
const zenPrefix = computed(() => props.typedText.slice(0, props.typedText.length - zenWord.value.length))
const caretPos = ref({ x: 0, y: 0, height: 0 })
const charRefs = new Map()
let endCharRef = null
let lineHeightPx = 0
let caretFrame = null
let spotlightFrame = null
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

const getFocusRect = (target, bounds, pageBounds, scale) => {
    if (!target?.isConnected) return null
    const rect = target.getBoundingClientRect()
    const left = Math.max(bounds.left, pageBounds.left, rect.left, 0)
    const top = Math.max(bounds.top, pageBounds.top, rect.top, 0)
    const right = Math.min(bounds.right, pageBounds.right, rect.right, window.innerWidth)
    const bottom = Math.min(bounds.bottom, pageBounds.bottom, rect.bottom, window.innerHeight)
    if (right <= left || bottom <= top) return null

    return {
        left: `${rect.left / scale}px`,
        top: `${rect.top / scale}px`,
        width: `${rect.width / scale}px`,
        height: `${rect.height / scale}px`,
        clipPath: `inset(${(top - rect.top) / scale}px ${(rect.right - right) / scale}px ${(rect.bottom - bottom) / scale}px ${(left - rect.left) / scale}px)`
    }
}

const updateRect = (reference, nextRect) => {
    if (nextRect === null) {
        reference.value = null
    } else if (Object.keys(nextRect).some((key) => reference.value?.[key] !== nextRect[key])) {
        reference.value = nextRect
    }
}

const updateSpotlight = () => {
    spotlightFrame = null
    const stage = stageRef.value
    if (!focused.value || !props.isRunning || !stage || props.submittedLocally) {
        spotlightRect.value = null
        spotlightCaretRect.value = null
        return
    }
    scheduleSpotlightUpdate()
    const target = props.isZen ? zenWordRef.value : viewportRef.value
    const bounds = (viewportRef.value || stage).getBoundingClientRect()
    const pageBounds = stage.closest('.main')?.getBoundingClientRect() || bounds
    const scale = getUiScale()
    updateRect(spotlightRect, getFocusRect(target, bounds, pageBounds, scale))
    spotlightScrollTop.value = viewportRef.value?.scrollTop || 0
    updateRect(spotlightCaretRect, getFocusRect(caretRef.value, bounds, pageBounds, scale))
}

const scheduleSpotlightUpdate = () => {
    if (focused.value && props.isRunning && spotlightFrame === null) {
        spotlightFrame = requestAnimationFrame(updateSpotlight)
    }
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
        viewport.scrollTo({ top: Math.max(0, y - leading), behavior: getMotionScrollBehavior() })
    } else if (y + height + leading > viewport.scrollTop + viewport.clientHeight) {
        viewport.scrollTo({ top: Math.max(0, y - lineHeight - leading), behavior: getMotionScrollBehavior() })
    }
    scheduleSpotlightUpdate()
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
    const textarea = inputRef.value?.textareaRef
    if (!focused.value && textarea && textarea.value !== props.typedText) textarea.value = props.typedText
    inputRef.value?.focus()
}

const blurInput = () => inputRef.value?.blur()

const handleBlur = () => {
    focused.value = false
    emit('pause')
}

const handleEscape = (event) => {
    if (event.isComposing) return
    event.preventDefault()
    event.stopPropagation()
    emit('pause')
    blurInput()
}

watch(
    () => [props.typedText, props.cursorIndex, props.sessionEpoch, props.isZen, props.submittedLocally],
    () => {
        void nextTick(() => {
            scheduleCaretUpdate()
            scheduleSpotlightUpdate()
        })
    }
)

watch([focused, () => props.isRunning], ([hasFocus, running]) => {
    if (hasFocus && running) void nextTick(scheduleSpotlightUpdate)
    else {
        if (spotlightFrame !== null) cancelAnimationFrame(spotlightFrame)
        spotlightFrame = null
        spotlightRect.value = null
        spotlightCaretRect.value = null
    }
})

watch(viewportRef, (current, previous) => {
    if (previous) resizeObserver?.unobserve(previous)
    if (current) resizeObserver?.observe(current)
    measureLineHeight()
    scheduleCaretUpdate()
})

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(() => {
            measureLineHeight()
            scheduleCaretUpdate()
            scheduleSpotlightUpdate()
        })
        if (stageRef.value) resizeObserver.observe(stageRef.value)
        if (viewportRef.value) resizeObserver.observe(viewportRef.value)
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
    if (spotlightFrame !== null) cancelAnimationFrame(spotlightFrame)
})

defineExpose({ focusInput, blurInput })
</script>

<template>
    <div ref="stageRef" class="typing-stage" @click="focusInput">
        <p class="typing-stage__instruction" aria-live="polite">
            {{ instructionText }}
        </p>
        <div v-if="!isZen" ref="viewportRef" class="typing-stage__viewport f" aria-hidden="true">
            <span
                v-if="!submittedLocally"
                ref="caretRef"
                class="typing-stage__caret"
                :class="{
                    'typing-stage__caret--idle': !hasStartedTyping,
                    'typing-stage__covered': spotlightVisible && spotlightCaretRect
                }"
                :style="{
                    transform: `translate3d(${caretPos.x}px, ${caretPos.y}px, 0)`,
                    height: `${caretPos.height}px`
                }"
            />
            <span
                v-for="word in promptWords"
                :key="word.startIndex"
                class="typing-stage__word if"
                :class="{
                    'typing-stage__word--current': focused && word === activeWord,
                    'typing-stage__covered': spotlightVisible && spotlightRect
                }"
            >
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
            <div class="typing-stage__zen-text">{{ zenPrefix }}<span
                ref="zenWordRef"
                class="typing-stage__zen-word"
                :class="{ 'typing-stage__covered': spotlightVisible && spotlightRect }"
            >{{ typedText ? zenWord || '\u00A0' : 'Начните печатать здесь...' }}</span></div>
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
            @input="(event) => focused && emit('input', event)"
            @compositionstart="focused && emit('composition-start')"
            @compositionupdate="(event) => focused && emit('composition-update', event)"
            @compositionend="(event) => focused && emit('composition-end', event)"
            @focus="focused = true"
            @blur="handleBlur"
            @keydown.esc="handleEscape"
        />

        <div v-if="isComposing" class="typing-stage__composing">IME-ввод: {{ composingText }}</div>
    </div>
    <Teleport to="body">
        <div v-if="spotlightVisible" class="typing-focus-backdrop" aria-hidden="true">
            <div
                v-if="spotlightRect"
                class="typing-focus-spotlight"
                :class="isZen ? 'typing-focus-spotlight--zen' : 'typing-focus-spotlight--prompt'"
                :style="spotlightRect"
            >
                <template v-if="isZen">
                    {{ typedText ? zenWord || '\u00A0' : 'Начните печатать здесь...' }}
                </template>
                <div
                    v-else
                    class="typing-focus-prompt-content f"
                    :style="{ transform: `translateY(-${spotlightScrollTop}px)` }"
                >
                    <span
                        v-for="word in promptWords"
                        :key="word.startIndex"
                        v-memo="[word, word === activeWord, word === activeWord ? typedText : '']"
                        class="typing-stage__word if"
                        :class="{ 'typing-focus-active-word': word === activeWord }"
                    >
                        <span
                            v-for="item in word.chars"
                            :key="item.index"
                            class="typing-char"
                            :class="word === activeWord ? characterStateClass(characterStates[item.index]) : ''"
                        >{{ item.char === ' ' ? '\u00A0' : item.char }}</span>
                    </span>
                    <span class="typing-char typing-char--end">&nbsp;</span>
                </div>
            </div>
            <span
                v-if="spotlightCaretRect && !isZen"
                class="typing-focus-caret"
                :class="{ 'typing-stage__caret--idle': !hasStartedTyping }"
                :style="spotlightCaretRect"
            />
        </div>
    </Teleport>
</template>

<style scoped>
.typing-stage {
    position: relative;
    padding: var(--padding-24) var(--padding-24);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    cursor: text;
}

.typing-focus-backdrop {
    position: fixed;
    inset: 0;
    z-index: var(--z-typing-focus);
    pointer-events: none;
    background: color-mix(in srgb, var(--black-solid) 64%, var(--transparent));
    background: light-dark(
        color-mix(in srgb, var(--black-solid) 72%, var(--transparent)),
        color-mix(in srgb, var(--black-solid) 55%, var(--transparent))
    );
    --typing-focus-ink: color-mix(in srgb, var(--white-solid) 82%, var(--interactive-color));
    --typing-focus-ink: light-dark(
        color-mix(in srgb, var(--white-solid) 82%, var(--interactive-color)),
        color-mix(in srgb, var(--white-solid) 85%, var(--text-primary))
    );
    --typing-focus-pending: light-dark(
        color-mix(in srgb, var(--white-solid) 60%, var(--black-solid)),
        color-mix(in srgb, var(--white-solid) 46%, var(--black-solid))
    );
}

:global(body:has(.typing-focus-backdrop) .app-tooltip) {
    visibility: hidden;
}

.typing-stage__covered {
    visibility: hidden;
}

.typing-focus-spotlight,
.typing-focus-caret {
    position: fixed;
    color: var(--typing-focus-ink);
    background: var(--transparent);
}

.typing-focus-spotlight .typing-char {
    color: var(--typing-focus-pending);
    transition: none;
}

.typing-focus-spotlight .typing-char--ok {
    color: var(--typing-focus-ink);
}

.typing-focus-spotlight .typing-char--err {
    color: color-mix(in srgb, var(--red) 60%, var(--white-solid));
}

.typing-focus-caret {
    background: var(--typing-focus-ink);
    border-radius: var(--ui-radius);
}

.typing-stage__viewport,
.typing-focus-spotlight--prompt {
    font-family: var(--kiberone-font-family, monospace);
    font-size: clamp(var(--font-size-20), calc(2.4vw / var(--ui-scale, 1)), var(--font-size-30));
    font-weight: 500;
    line-height: 1.65;
    letter-spacing: 0.01em;
}

.typing-stage__viewport {
    position: relative;
    height: 4lh;
    overflow: hidden;
    user-select: none;
    flex-wrap: wrap;
    align-content: flex-start;
}

.typing-stage__word {
    max-inline-size: 100%;
    flex-wrap: wrap;
    white-space: pre;
}

.typing-focus-spotlight--prompt {
    overflow: hidden;
}

.typing-focus-prompt-content {
    flex-wrap: wrap;
    align-content: flex-start;
}

.typing-char {
    color: var(--text-muted);
    transition: color var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-char--ok {
    /* Верное слово не выделяется: остаётся светлым, как не набранный текст.
       Прогресс показывает курсор, а не подсветка символов. */
    color: var(--text-muted);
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
    margin-bottom: var(--padding-12);
    font-size: var(--font-size-13);
    color: var(--text-muted);
}

.typing-stage__zen-text,
.typing-focus-spotlight--zen {
    white-space: pre-wrap;
    word-break: break-word;
    font-size: clamp(var(--font-size-20), calc(2.4vw / var(--ui-scale, 1)), var(--font-size-30));
    line-height: 1.6;
}

.typing-stage__zen-text {
    color: var(--text-primary);
}

.typing-stage__zen-word {
    display: inline-block;
    max-width: 100%;
}

.typing-stage__instruction {
    margin: 0 0 var(--gap-6);
    color: var(--text-secondary);
    font-size: var(--font-size-14);
    font-weight: 500;
    line-height: 1.4;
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
    padding: var(--padding-4) var(--padding-12);
    border-radius: var(--ui-pill-radius);
    background: var(--surface-selected);
    color: var(--interactive-color);
    font-size: var(--font-size-12);
}
</style>
