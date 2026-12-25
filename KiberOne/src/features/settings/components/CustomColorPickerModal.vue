<template>
    <div class="custom-color-picker-modal f fdc g12">
        <div class="picker-tabs f faic g6 w-100">
            <AppTabs
                :model-value="activeTab"
                :items="[
                    { value: 'palette', label: 'Палитра' },
                    { value: 'sliders', label: 'Слайдеры' }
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
                    @pointermove="onSvPointerMove"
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
                        @pointermove="onHuePointerMove"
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
                        <label class="input-lbl" for="color-picker-hex">HEX</label>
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
                        <label class="input-lbl" for="color-picker-rgb">RGB</label>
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

            <AppFormActions
                submit-text="Применить"
                submit-type="button"
                height="44"
                @submit="applyColor"
            />
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { DEFAULT_ACCENT } from '@/shared/theme/palette.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'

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

// State variables
const hue = ref(0)
const saturation = ref(100)
const value = ref(100)

const [defaultRed, defaultGreen, defaultBlue] = DEFAULT_ACCENT.slice(1).match(/../g).map((part) => parseInt(part, 16))
const rgb = reactive({ r: defaultRed, g: defaultGreen, b: defaultBlue })
const hex = ref(DEFAULT_ACCENT)
const hexInput = ref(DEFAULT_ACCENT)
const rgbInput = ref([defaultRed, defaultGreen, defaultBlue].join(', '))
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

    hexInput.value = hex.value
    rgbInput.value = `${rgb.r}, ${rgb.g}, ${rgb.b}`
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

    hue.value = h * 360
    saturation.value = s * 100
    value.value = v * 100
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

    updateFromRgb()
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

function updateSvFromCoords(clientX, clientY) {
    const rect = svBoardRef.value?.getBoundingClientRect()
    if (!rect?.width || !rect.height) return
    const x = Math.max(0, Math.min(rect.width, clientX - rect.left))
    const y = Math.max(0, Math.min(rect.height, clientY - rect.top))
    saturation.value = (x / rect.width) * 100
    value.value = (1 - y / rect.height) * 100
    updateRgbAndHex()
}

function updateHueFromCoords(clientX) {
    const rect = hueSliderRef.value?.getBoundingClientRect()
    if (!rect?.width) return
    const x = Math.max(0, Math.min(rect.width, clientX - rect.left))
    hue.value = (x / rect.width) * 360
    updateRgbAndHex()
}

function onSvPointerDown(event) {
    if (event.button !== 0 || !event.isPrimary) return
    event.preventDefault()
    event.currentTarget.setPointerCapture(event.pointerId)
    updateSvFromCoords(event.clientX, event.clientY)
}

function onSvPointerMove(event) {
    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
        updateSvFromCoords(event.clientX, event.clientY)
    }
}

function onHuePointerDown(event) {
    if (event.button !== 0 || !event.isPrimary) return
    event.preventDefault()
    event.currentTarget.setPointerCapture(event.pointerId)
    updateHueFromCoords(event.clientX)
}

function onHuePointerMove(event) {
    if (event.currentTarget.hasPointerCapture(event.pointerId)) updateHueFromCoords(event.clientX)
}

function applyColor() {
    props.onSelect(hex.value)
    modalStore.closeModal()
}

onMounted(initColor)
</script>
<style scoped src="./CustomColorPickerModal-scoped.css"></style>
