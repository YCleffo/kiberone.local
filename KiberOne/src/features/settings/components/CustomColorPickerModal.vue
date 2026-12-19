<template>
    <div class="custom-color-picker-modal f fdc g24">
        <div class="picker-tabs f faic g6 w-100">
            <AppTabs
                :model-value="activeTab"
                :items="[
                    { value: 'palette', label: 'Палитра' },
                    { value: 'sliders', label: 'Слайдеры' },
                    { value: 'presets', label: 'Готовые цвета' }
                ]"
                variant="pills"
                @update:model-value="(val) => (activeTab = val)"
                class="w-100"
            />
        </div>

        <div class="tab-body f-g-1">
            <div v-show="activeTab === 'palette'" class="palette-container f m_g_12 fdc g12">
                <div
                    class="sv-board relative pointer u__s"
                    ref="svBoardRef"
                    :style="{ backgroundColor: hueColor }"
                    @pointerdown="onSvPointerDown"
                    @mousedown="onSvMouseDown"
                    @touchstart="onSvTouchStart"
                >
                    <div class="sv-white-overlay" />
                    <div class="sv-black-overlay" />
                    <div
                        class="sv-cursor"
                        :style="{ left: svCursorPos.x + '%', top: svCursorPos.y + '%' }"
                    />
                </div>

                <div class="slider-container f fdc g6">
                    <div class="slider-label f fjcsb">
                        <span>Оттенок</span>
                        <span>{{ Math.round(hue) }}°</span>
                    </div>
                    <div
                        class="hue-slider relative pointer u__s"
                        ref="hueSliderRef"
                        @pointerdown="onHuePointerDown"
                        @mousedown="onHueMouseDown"
                        @touchstart="onHueTouchStart"
                    >
                        <div class="hue-cursor" :style="{ left: hueCursorPos + '%' }" />
                    </div>
                </div>
            </div>

            <div v-show="activeTab === 'sliders'" class="sliders-container f fdc g12">
                <div class="rgb-slider-row f fdc g6">
                    <div class="slider-label f fjcsb">
                        <span class="color-red">Красный</span>
                        <span>{{ rgb.r }}</span>
                    </div>
                    <AppSlider
                        id="color-picker-red"
                        name="color_picker_red"
                        min="0"
                        max="255"
                        v-model.number="rgb.r"
                        @input="updateFromRgb"
                        aria-label="Красный канал"
                        class="rgb-range-input red-slider"
                    />
                </div>
                <div class="rgb-slider-row f fdc g6">
                    <div class="slider-label f fjcsb">
                        <span class="color-green">Зеленый</span>
                        <span>{{ rgb.g }}</span>
                    </div>
                    <AppSlider
                        id="color-picker-green"
                        name="color_picker_green"
                        min="0"
                        max="255"
                        v-model.number="rgb.g"
                        @input="updateFromRgb"
                        aria-label="Зелёный канал"
                        class="rgb-range-input green-slider"
                    />
                </div>
                <div class="rgb-slider-row f fdc g6">
                    <div class="slider-label f fjcsb">
                        <span class="color-blue">Синий</span>
                        <span>{{ rgb.b }}</span>
                    </div>
                    <AppSlider
                        id="color-picker-blue"
                        name="color_picker_blue"
                        min="0"
                        max="255"
                        v-model.number="rgb.b"
                        @input="updateFromRgb"
                        aria-label="Синий канал"
                        class="rgb-range-input blue-slider"
                    />
                </div>
            </div>

            <div v-show="activeTab === 'presets'" class="presets-container f fdc g12 scrollbar">
                <div class="presets-section f fdc g12">
                    <span class="presets-title">Основные цвета</span>
                    <div class="presets-grid">
                        <div
                            v-for="color in themePresets"
                            :key="color"
                            class="preset-box pointer"
                            :style="{ backgroundColor: color }"
                            :class="{ selected: hex.toLowerCase() === color.toLowerCase() }"
                            @click="selectPreset(color)"
                        />
                    </div>
                </div>

                <div class="presets-section f fdc g12">
                    <span class="presets-title">Яркие неоновые</span>
                    <div class="presets-grid">
                        <div
                            v-for="color in neonPresets"
                            :key="color"
                            class="preset-box pointer"
                            :style="{ backgroundColor: color }"
                            :class="{ selected: hex.toLowerCase() === color.toLowerCase() }"
                            @click="selectPreset(color)"
                        />
                    </div>
                </div>
            </div>
        </div>

        <div class="picker-footer f fdc g12">
            <div class="preview-output-row f faic g12">
                <div class="color-preview-block f faic g6">
                    <div
                        class="preview-circle original"
                        :style="{ backgroundColor: initialColor }"
                        title="Исходный цвет"
                    />
                    <AppIcon name="arrow-down" class="rotated-right" size="14" />
                    <div
                        class="preview-circle current"
                        :style="{ backgroundColor: hex }"
                        title="Новый цвет"
                    />
                </div>

                <div class="inputs-block f-g-1 f faic g6">
                    <div class="input-wrapper f fdc g4">
                        <label class="input-lbl">HEX</label>
                        <AppInput
                            id="color-picker-hex"
                            name="color_picker_hex"
                            type="text"
                            v-model="hexInput"
                            @input="updateFromHexInput"
                            input-class="picker-text-input"
                            placeholder="#FFFFFF"
                            autocomplete="off"
                            aria-label="HEX цвет"
                            class="w-100"
                        />
                    </div>
                    <div class="input-wrapper f fdc g4">
                        <label class="input-lbl">RGB</label>
                        <AppInput
                            id="color-picker-rgb"
                            name="color_picker_rgb"
                            type="text"
                            v-model="rgbInput"
                            @input="updateFromRgbInput"
                            input-class="picker-text-input"
                            placeholder="255, 255, 255"
                            autocomplete="off"
                            aria-label="RGB цвет"
                            class="w-100"
                        />
                    </div>
                </div>
            </div>

            <div class="action-buttons f faic g12 fjce">
                <AppButton variant="danger" @click="closeModal">Отмена</AppButton>
                <AppButton variant="primary" @click="applyColor">Применить</AppButton>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { DEFAULT_ACCENT } from '@/app/theme/palette.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'

const props = defineProps({
    initialColor: {
        type: String,
        default: DEFAULT_ACCENT
    },
    onSelect: {
        type: Function,
        required: true
    }
})

const modalStore = useModalStore()
const activeTab = ref('palette')

const themePresets = [
    DEFAULT_ACCENT,
    '#5cdb95',
    '#ff4b4b',
    '#e0a96d',
    '#f44336',
    '#e91e63',
    '#9c27b0',
    '#673ab7',
    '#3f51b5',
    '#2196f3',
    '#03a9f4',
    '#00bcd4',
    '#009688',
    '#4caf50',
    '#ffeb3b'
]

const neonPresets = [
    '#00ffff',
    '#ff00ff',
    '#ffff00',
    '#39ff14',
    '#ff073a',
    '#b026ff',
    '#ff6600',
    '#00ff66',
    '#ff007f',
    '#3d5afe'
]

// State variables
const hue = ref(0)
const saturation = ref(100)
const value = ref(100)

const [defaultRed, defaultGreen, defaultBlue] = DEFAULT_ACCENT.slice(1).match(/../g).map((part) => parseInt(part, 16))
const rgb = reactive({ r: defaultRed, g: defaultGreen, b: defaultBlue })
const hex = ref(DEFAULT_ACCENT)
const hexInput = ref(DEFAULT_ACCENT)
const rgbInput = ref([defaultRed, defaultGreen, defaultBlue].join(', '))
const initialNormalizedHex = ref('')
const isDirty = computed(
    () =>
        initialNormalizedHex.value !== '' &&
        hex.value.toLowerCase() !== initialNormalizedHex.value.toLowerCase()
)
useFormSafety(isDirty)

// Refs
const svBoardRef = ref(null)
const hueSliderRef = ref(null)

// Computed
const hueColor = computed(() => `hsl(${hue.value}, 100%, 50%)`)
const svCursorPos = computed(() => ({
    x: saturation.value,
    y: 100 - value.value
}))
const hueCursorPos = computed(() => (hue.value / 360) * 100)

// HSV to RGB Converter
const updateRgbAndHex = () => {
    const s = saturation.value / 100
    const v = value.value / 100
    const h = hue.value

    let r = 0,
        g = 0,
        b = 0
    const i = Math.floor(h / 60) % 6
    const f = h / 60 - Math.floor(h / 60)
    const p = v * (1 - s)
    const q = v * (1 - f * s)
    const t = v * (1 - (1 - f) * s)

    switch (i) {
        case 0:
            r = v
            g = t
            b = p
            break
        case 1:
            r = q
            g = v
            b = p
            break
        case 2:
            r = p
            g = v
            b = t
            break
        case 3:
            r = p
            g = q
            b = v
            break
        case 4:
            r = t
            g = p
            b = v
            break
        case 5:
            r = v
            g = p
            b = q
            break
    }

    rgb.r = Math.round(r * 255)
    rgb.g = Math.round(g * 255)
    rgb.b = Math.round(b * 255)

    const toHex = (c) => {
        const hStr = c.toString(16)
        return hStr.length === 1 ? '0' + hStr : hStr
    }
    hex.value = '#' + toHex(rgb.r) + toHex(rgb.g) + toHex(rgb.b)

    // Update text fields only if they aren't active to avoid keyboard jumping
    if (document.activeElement !== hexInput.value) {
        hexInput.value = hex.value
    }
    if (document.activeElement !== rgbInput.value) {
        rgbInput.value = `${rgb.r}, ${rgb.g}, ${rgb.b}`
    }
}

// Set HSV from RGB
const setHsvFromRgb = (r, g, b) => {
    r /= 255
    g /= 255
    b /= 255

    const max = Math.max(r, g, b)
    const min = Math.min(r, g, b)
    let h = 0
    const v = max

    const d = max - min
    const s = max === 0 ? 0 : d / max

    if (max !== min) {
        switch (max) {
            case r:
                h = (g - b) / d + (g < b ? 6 : 0)
                break
            case g:
                h = (b - r) / d + 2
                break
            case b:
                h = (r - g) / d + 4
                break
        }
        h /= 6
    }

    hue.value = Math.round(h * 360)
    saturation.value = Math.round(s * 100)
    value.value = Math.round(v * 100)
}

// Parsing initial color
const initColor = () => {
    const norm = String(props.initialColor || '').trim()
    let r = 255,
        g = 255,
        b = 255

    if (norm.startsWith('#')) {
        const shorthandRegex = /^#?([a-f\d])([a-f\d])([a-f\d])$/i
        const fullHex = norm.replace(
            shorthandRegex,
            (m, rStr, gStr, bStr) => rStr + rStr + gStr + gStr + bStr + bStr
        )
        const result = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(fullHex)
        if (result) {
            r = parseInt(result[1], 16)
            g = parseInt(result[2], 16)
            b = parseInt(result[3], 16)
        }
    } else if (norm.startsWith('rgb')) {
        const match = norm.match(/rgba?\(([^)]+)\)/i)
        if (match) {
            const parts = match[1].split(',').map((p) => parseInt(p.trim()))
            if (parts.length >= 3) {
                r = parts[0]
                g = parts[1]
                b = parts[2]
            }
        }
    }

    rgb.r = r
    rgb.g = g
    rgb.b = b

    setHsvFromRgb(r, g, b)
    updateRgbAndHex()
    initialNormalizedHex.value = hex.value
}

// User Action Updates
const updateFromRgb = () => {
    setHsvFromRgb(rgb.r, rgb.g, rgb.b)
    const toHex = (c) => {
        const hStr = c.toString(16)
        return hStr.length === 1 ? '0' + hStr : hStr
    }
    hex.value = '#' + toHex(rgb.r) + toHex(rgb.g) + toHex(rgb.b)
    hexInput.value = hex.value
    rgbInput.value = `${rgb.r}, ${rgb.g}, ${rgb.b}`
}

const updateFromHexInput = () => {
    let val = hexInput.value.trim()
    if (!val.startsWith('#')) val = '#' + val
    if (/^#[0-9a-f]{6}$/i.test(val)) {
        const r = parseInt(val.substring(1, 3), 16)
        const g = parseInt(val.substring(3, 5), 16)
        const b = parseInt(val.substring(5, 7), 16)
        rgb.r = r
        rgb.g = g
        rgb.b = b
        hex.value = val
        rgbInput.value = `${r}, ${g}, ${b}`
        setHsvFromRgb(r, g, b)
    }
}

const updateFromRgbInput = () => {
    const parts = rgbInput.value.split(',').map((p) => parseInt(p.trim()))
    if (parts.length === 3 && parts.every((p) => !isNaN(p) && p >= 0 && p <= 255)) {
        rgb.r = parts[0]
        rgb.g = parts[1]
        rgb.b = parts[2]
        updateFromRgb()
    }
}

const selectPreset = (color) => {
    hex.value = color
    hexInput.value = color
    const r = parseInt(color.substring(1, 3), 16)
    const g = parseInt(color.substring(3, 5), 16)
    const b = parseInt(color.substring(5, 7), 16)
    rgb.r = r
    rgb.g = g
    rgb.b = b
    rgbInput.value = `${r}, ${g}, ${b}`
    setHsvFromRgb(r, g, b)
}

// 2D SV Palette Dragging
let isDraggingSv = false
const updateSvFromCoords = (clientX, clientY) => {
    if (!svBoardRef.value) return
    const rect = svBoardRef.value.getBoundingClientRect()
    if (rect.width <= 0 || rect.height <= 0) return
    const x = Math.max(0, Math.min(rect.width, clientX - rect.left))
    const y = Math.max(0, Math.min(rect.height, clientY - rect.top))

    saturation.value = (x / rect.width) * 100
    value.value = (1 - y / rect.height) * 100
    updateRgbAndHex()
}

const onSvPointerDown = (e) => {
    if (e.button !== undefined && e.button !== 0) return
    e.preventDefault()
    isDraggingSv = true
    if (e.target && typeof e.target.setPointerCapture === 'function') {
        try {
            e.target.setPointerCapture(e.pointerId)
        } catch (err) {
            void err
        }
    }
    updateSvFromCoords(e.clientX, e.clientY)
    window.addEventListener('pointermove', onSvPointerMove)
    window.addEventListener('pointerup', onSvPointerUp)
    window.addEventListener('pointercancel', onSvPointerUp)
}

const onSvPointerMove = (e) => {
    if (isDraggingSv) {
        updateSvFromCoords(e.clientX, e.clientY)
    }
}

const onSvPointerUp = (e) => {
    isDraggingSv = false
    if (
        e &&
        e.target &&
        typeof e.target.releasePointerCapture === 'function' &&
        e.pointerId !== undefined
    ) {
        try {
            e.target.releasePointerCapture(e.pointerId)
        } catch (err) {
            void err
        }
    }
    window.removeEventListener('pointermove', onSvPointerMove)
    window.removeEventListener('pointerup', onSvPointerUp)
    window.removeEventListener('pointercancel', onSvPointerUp)
}

const onSvMouseDown = (e) => {
    if (e.button !== undefined && e.button !== 0) return
    e.preventDefault()
    isDraggingSv = true
    updateSvFromCoords(e.clientX, e.clientY)
    window.addEventListener('mousemove', onSvMouseMove)
    window.addEventListener('mouseup', onSvMouseUp)
}

const onSvMouseMove = (e) => {
    if (isDraggingSv) {
        updateSvFromCoords(e.clientX, e.clientY)
    }
}

const onSvMouseUp = () => {
    isDraggingSv = false
    window.removeEventListener('mousemove', onSvMouseMove)
    window.removeEventListener('mouseup', onSvMouseUp)
}

const onSvTouchStart = (e) => {
    isDraggingSv = true
    const touch = e.touches[0]
    updateSvFromCoords(touch.clientX, touch.clientY)
    window.addEventListener('touchmove', onSvTouchMove, { passive: false })
    window.addEventListener('touchend', onSvTouchEnd)
}

const onSvTouchMove = (e) => {
    if (isDraggingSv) {
        e.preventDefault()
        const touch = e.touches[0]
        updateSvFromCoords(touch.clientX, touch.clientY)
    }
}

const onSvTouchEnd = () => {
    isDraggingSv = false
    window.removeEventListener('touchmove', onSvTouchMove)
    window.removeEventListener('touchend', onSvTouchEnd)
}

// Hue Slider Dragging
let isDraggingHue = false
const updateHueFromCoords = (clientX) => {
    if (!hueSliderRef.value) return
    const rect = hueSliderRef.value.getBoundingClientRect()
    if (rect.width <= 0) return
    const x = Math.max(0, Math.min(rect.width, clientX - rect.left))
    hue.value = (x / rect.width) * 360
    if (hue.value >= 360) hue.value = 0
    updateRgbAndHex()
}

const onHuePointerDown = (e) => {
    if (e.button !== undefined && e.button !== 0) return
    e.preventDefault()
    isDraggingHue = true
    if (e.target && typeof e.target.setPointerCapture === 'function') {
        try {
            e.target.setPointerCapture(e.pointerId)
        } catch (err) {
            void err
        }
    }
    updateHueFromCoords(e.clientX)
    window.addEventListener('pointermove', onHuePointerMove)
    window.addEventListener('pointerup', onHuePointerUp)
    window.addEventListener('pointercancel', onHuePointerUp)
}

const onHuePointerMove = (e) => {
    if (isDraggingHue) {
        updateHueFromCoords(e.clientX)
    }
}

const onHuePointerUp = (e) => {
    isDraggingHue = false
    if (
        e &&
        e.target &&
        typeof e.target.releasePointerCapture === 'function' &&
        e.pointerId !== undefined
    ) {
        try {
            e.target.releasePointerCapture(e.pointerId)
        } catch (err) {
            void err
        }
    }
    window.removeEventListener('pointermove', onHuePointerMove)
    window.removeEventListener('pointerup', onHuePointerUp)
    window.removeEventListener('pointercancel', onHuePointerUp)
}

const onHueMouseDown = (e) => {
    if (e.button !== undefined && e.button !== 0) return
    e.preventDefault()
    isDraggingHue = true
    updateHueFromCoords(e.clientX)
    window.addEventListener('mousemove', onHueMouseMove)
    window.addEventListener('mouseup', onHueMouseUp)
}

const onHueMouseMove = (e) => {
    if (isDraggingHue) {
        updateHueFromCoords(e.clientX)
    }
}

const onHueMouseUp = () => {
    isDraggingHue = false
    window.removeEventListener('mousemove', onHueMouseMove)
    window.removeEventListener('mouseup', onHueMouseUp)
}

const onHueTouchStart = (e) => {
    isDraggingHue = true
    const touch = e.touches[0]
    updateHueFromCoords(touch.clientX)
    window.addEventListener('touchmove', onHueTouchMove, { passive: false })
    window.addEventListener('touchend', onHueTouchEnd)
}

const onHueTouchMove = (e) => {
    if (isDraggingHue) {
        e.preventDefault()
        const touch = e.touches[0]
        updateHueFromCoords(touch.clientX)
    }
}

const onHueTouchEnd = () => {
    isDraggingHue = false
    window.removeEventListener('touchmove', onHueTouchMove)
    window.removeEventListener('touchend', onHueTouchEnd)
}

// Close and Apply
const closeModal = () => {
    modalStore.closeModal()
}

const applyColor = () => {
    props.onSelect(hex.value)
    modalStore.resetBeforeClose()
    modalStore.closeModal()
}

onMounted(() => {
    initColor()
})

onBeforeUnmount(() => {
    window.removeEventListener('pointermove', onSvPointerMove)
    window.removeEventListener('pointerup', onSvPointerUp)
    window.removeEventListener('pointercancel', onSvPointerUp)
    window.removeEventListener('mousemove', onSvMouseMove)
    window.removeEventListener('mouseup', onSvMouseUp)
    window.removeEventListener('touchmove', onSvTouchMove)
    window.removeEventListener('touchend', onSvTouchEnd)

    window.removeEventListener('pointermove', onHuePointerMove)
    window.removeEventListener('pointerup', onHuePointerUp)
    window.removeEventListener('pointercancel', onHuePointerUp)
    window.removeEventListener('mousemove', onHueMouseMove)
    window.removeEventListener('mouseup', onHueMouseUp)
    window.removeEventListener('touchmove', onHueTouchMove)
    window.removeEventListener('touchend', onHueTouchEnd)
})
</script>
<style scoped>
.tab-body {
    min-height: 250px;
}

.sv-board {
    height: 200px;
    border-radius: var(--ui-radius);
    overflow: hidden;
    box-shadow:
        inset 0 0 1px var(--black-solid-mutted-5),
        0 4px 12px var(--black-solid-mutted-15);
    touch-action: none;
}

.sv-white-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(to right, var(--white), var(--transparent));
}

.sv-black-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(to bottom, var(--transparent), var(--black-solid));
}

.sv-cursor {
    position: absolute;
    width: 14px;
    height: 14px;
    border-radius: 100%;
    box-shadow:
        inset 0 0 0 2px var(--white),
        0 0 4px var(--black-solid-mutted-6);
    transform: translate(-7px, -7px);
    pointer-events: none;
    transition: none;
    will-change: left, top;
}

.slider-label {
    font-size: var(--font-size-12);
    color: var(--text-color);
    font-weight: 500;
}

.hue-slider {
    height: 12px;
    border-radius: var(--ui-radius);
    background: linear-gradient(
        to right,
        var(--spectrum-red),
        var(--spectrum-yellow),
        var(--spectrum-green),
        var(--spectrum-cyan),
        var(--spectrum-blue),
        var(--spectrum-magenta),
        var(--spectrum-red)
    );
    box-shadow: 0 2px 4px var(--black-solid-mutted-1);
    touch-action: none;
}

.hue-cursor {
    position: absolute;
    top: 50%;
    width: 16px;
    height: 16px;
    border-radius: 100%;
    background: var(--surface-raised);
    box-shadow:
        inset 0 0 0 2px var(--white),
        0 1px 4px var(--black-solid-mutted-5);
    transform: translate(-8px, -50%);
    pointer-events: none;
    transition: none;
    will-change: left;
}

.rgb-range-input {
    -webkit-appearance: none;
    appearance: none;
    width: 100%;
    height: 6px;
    border-radius: var(--ui-radius);
    background: var(--main-color-mutted-2) !important;
    outline: none;
}

.rgb-range-input::-webkit-slider-thumb {
    -webkit-appearance: none;
    width: 16px;
    height: 16px;
    border-radius: 100%;
    background: var(--surface-raised);
    cursor: pointer;
    box-shadow: 0 1px 4px var(--black-solid-mutted-4);
    margin-top: calc(-1 * var(--padding-5));
}

.rgb-range-input::-moz-range-thumb {
    width: 16px;
    height: 16px;
    border-radius: 100%;
    background: var(--surface-raised);
    cursor: pointer;
    box-shadow: 0 1px 4px var(--black-solid-mutted-4);
}

.red-slider::-webkit-slider-runnable-track {
    background: linear-gradient(to right, var(--spectrum-red-dark), var(--spectrum-red));
    height: 6px;
    border-radius: var(--ui-radius);
}

.red-slider::-moz-range-track {
    background: linear-gradient(to right, var(--spectrum-red-dark), var(--spectrum-red));
    height: 6px;
    border-radius: var(--ui-radius);
}

.green-slider::-webkit-slider-runnable-track {
    background: linear-gradient(to right, var(--spectrum-green-dark), var(--spectrum-green));
    height: 6px;
    border-radius: var(--ui-radius);
}

.green-slider::-moz-range-track {
    background: linear-gradient(to right, var(--spectrum-green-dark), var(--spectrum-green));
    height: 6px;
    border-radius: var(--ui-radius);
}

.blue-slider::-webkit-slider-runnable-track {
    background: linear-gradient(to right, var(--spectrum-blue-dark), var(--spectrum-blue));
    height: 6px;
    border-radius: var(--ui-radius);
}

.blue-slider::-moz-range-track {
    background: linear-gradient(to right, var(--spectrum-blue-dark), var(--spectrum-blue));
    height: 6px;
    border-radius: var(--ui-radius);
}

.color-red {
    color: var(--status-danger-text);
}

.color-green {
    color: var(--status-success-text);
}

.color-blue {
    color: var(--interactive-color);
}

.presets-container {
    max-height: 220px;
}

.presets-title {
    font-size: var(--font-size-12);
    color: var(--text-color);
    font-weight: 600;
}

.presets-grid {
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    gap: var(--gap-6);
}

.preset-box {
    aspect-ratio: 1;
    border-radius: var(--ui-radius);
    box-shadow: 0 1px 3px var(--black-solid-mutted-1);
    transition: box-shadow var(--app-transition-speed);
}

.preset-box.selected {
    box-shadow: inset 0 0 0 4px var(--surface-primary);
    border-radius: 0;
}

.picker-tabs :deep(.btn-radio) {
    height: 38px !important;
    padding: 0 var(--padding-12) !important;
    font-size: var(--font-size-13) !important;
}

.preview-output-row {
    padding-top: var(--padding-12);
}

.color-preview-block {
    width: 100px;
}

.preview-circle {
    width: 36px;
    height: 36px;
    border-radius: 100%;
    box-shadow: 0 2px 6px var(--black-solid-mutted-2);
}

.inputs-block {
    display: flex;
}

.input-wrapper {
    flex: 1;
    min-width: 0;
}

.input-lbl {
    font-size: var(--font-size-10);
    color: var(--text-color);
    font-weight: 600;
    text-transform: uppercase;
}

.picker-text-input {
    background: var(--main-color-mutted-1) !important;
    border-radius: var(--ui-radius);
    color: var(--interactive-color) !important;
    padding: var(--padding-12) var(--padding-12);
    font-size: var(--font-size-14);
    width: 100%;
    box-sizing: border-box;
    font-family: monospace;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 2px var(--main-color-mutted-2) !important;
}

.picker-text-input:focus {
    outline: none;
    box-shadow: inset 0 0 0 1px var(--main-color-site) !important;
}
</style>
