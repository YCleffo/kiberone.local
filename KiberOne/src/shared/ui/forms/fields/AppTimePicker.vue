<template>
    <div class="time-picker-wrapper f fdc g6 w-100">
        <div class="time-picker f faic fjcc w-100 u__s g12" role="group" :aria-label="groupLabel">
            <div class="time-block f faic g6">
                <AppButton variant="primary" class="arrow-btn f faic fjcc pointer" @click="decrementHours">
                    <AppIcon name="arrow-down" class="rotate-90" size="14" color="var(--white)" />
                </AppButton>
                <input :id="`${inputId}-hours`" :name="`${inputName}_hours`" type="text" inputmode="numeric"
                    class="time-input" :value="hoursLocal" placeholder="ЧЧ" aria-label="Часы" autocomplete="off"
                    :aria-invalid="error ? 'true' : undefined"
                    :aria-describedby="error ? errorId : hint ? hintId : undefined"
                    @blur="onHoursBlur"
                    @input="onHoursInput" @keydown.enter.prevent maxlength="2" />
                <AppButton variant="primary" class="arrow-btn f faic fjcc pointer" @click="incrementHours">
                    <AppIcon name="arrow-down" class="rotate-270" size="14" color="var(--white)" />
                </AppButton>
            </div>

            <span class="separator f faic">:</span>

            <div class="time-block f faic g6">
                <AppButton variant="primary" class="arrow-btn f faic fjcc pointer" @click="decrementMinutes">
                    <AppIcon name="arrow-down" class="rotate-90" size="14" color="var(--white)" />
                </AppButton>
                <input :id="`${inputId}-minutes`" :name="`${inputName}_minutes`" type="text" inputmode="numeric"
                    class="time-input" :value="minutesLocal" placeholder="ММ" aria-label="Минуты" autocomplete="off"
                    :aria-invalid="error ? 'true' : undefined"
                    :aria-describedby="error ? errorId : hint ? hintId : undefined"
                    @blur="onMinutesBlur"
                    @input="onMinutesInput" @keydown.enter.prevent maxlength="2" />
                <AppButton variant="primary" class="arrow-btn f faic fjcc pointer" @click="incrementMinutes">
                    <AppIcon name="arrow-down" class="rotate-270" size="14" color="var(--white)" />
                </AppButton>
            </div>
        </div>
        <span v-if="error" :id="errorId" class="field-error time-picker-error">{{ error }}</span>
        <span v-else-if="hint" :id="hintId" class="time-picker-hint">{{ hint }}</span>
    </div>
</template>

<script setup>
import { computed, ref, watch, onMounted, useId } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    modelValue: {
        type: String,
        default: '12:00'
    },
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    error: {
        type: String,
        default: ''
    },
    hint: {
        type: String,
        default: ''
    },
    ariaLabel: {
        type: String,
        default: 'Время'
    }
})

const emit = defineEmits(['update:modelValue'])

const hours = ref(12)
const minutes = ref(0)

const hoursLocal = ref('12')
const minutesLocal = ref('00')
const generatedId = useId()
const inputId = computed(() => props.id || `time-picker-${generatedId}`)
const inputName = computed(() => props.name || inputId.value.replace(/-/g, '_'))
const errorId = computed(() => `${inputId.value}-error`)
const hintId = computed(() => `${inputId.value}-hint`)
const groupLabel = computed(() => props.ariaLabel || 'Время')

const formatNumber = (num) => num.toString().padStart(2, '0')

// Инициализация
const initFromValue = () => {
    if (props.modelValue) {
        const [h, m] = props.modelValue.split(':').map(Number)
        hours.value = isNaN(h) ? 12 : h
        minutes.value = isNaN(m) ? 0 : m
        hoursLocal.value = formatNumber(hours.value)
        minutesLocal.value = formatNumber(minutes.value)
    }
}

onMounted(initFromValue)

const emitTime = () => {
    const hStr = formatNumber(hours.value)
    const mStr = formatNumber(minutes.value)
    emit('update:modelValue', `${hStr}:${mStr}`)
}

const onHoursInput = (e) => {
    let cleaned = e.target.value.replace(/[^0-9]/g, '')
    if (cleaned.length > 2) {
        cleaned = cleaned.substring(0, 2)
    }
    hoursLocal.value = cleaned

    let val = parseInt(cleaned)
    if (!isNaN(val)) {
        if (val > 23) {
            val = 23
            hoursLocal.value = '23'
        }
        hours.value = val
        emitTime()
    }
}

const onMinutesInput = (e) => {
    let cleaned = e.target.value.replace(/[^0-9]/g, '')
    if (cleaned.length > 2) {
        cleaned = cleaned.substring(0, 2)
    }
    minutesLocal.value = cleaned

    let val = parseInt(cleaned)
    if (!isNaN(val)) {
        if (val > 59) {
            val = 59
            minutesLocal.value = '59'
        }
        minutes.value = val
        emitTime()
    }
}

const onHoursBlur = () => {
    let val = parseInt(hoursLocal.value)
    if (isNaN(val)) val = 12
    hours.value = Math.min(Math.max(val, 0), 23)
    hoursLocal.value = formatNumber(hours.value)
    emitTime()
}

const onMinutesBlur = () => {
    let val = parseInt(minutesLocal.value)
    if (isNaN(val)) val = 0
    minutes.value = Math.min(Math.max(val, 0), 59)
    minutesLocal.value = formatNumber(minutes.value)
    emitTime()
}

const incrementHours = () => {
    hours.value = (hours.value + 1) % 24
    hoursLocal.value = formatNumber(hours.value)
    emitTime()
}

const decrementHours = () => {
    hours.value = (hours.value - 1 + 24) % 24
    hoursLocal.value = formatNumber(hours.value)
    emitTime()
}

const incrementMinutes = () => {
    minutes.value = (minutes.value + 5) % 60
    minutesLocal.value = formatNumber(minutes.value)
    emitTime()
}

const decrementMinutes = () => {
    minutes.value = (minutes.value - 5 + 60) % 60
    minutesLocal.value = formatNumber(minutes.value)
    emitTime()
}

watch(
    () => props.modelValue,
    (newVal) => {
        if (newVal !== `${formatNumber(hours.value)}:${formatNumber(minutes.value)}`) {
            initFromValue()
        }
    }
)
</script>
<style scoped>
.time-input {
    all: unset;
    width: 60px;
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    font-size: 18px;
    font-weight: 700;
    background-color: var(--interactive-color) !important;
    color: var(--white) !important;
    border-radius: 50px !important;
    box-shadow: 0 0 0 1px var(--white-mutted-2) inset;
    cursor: text;
}

.time-input:focus {
    box-shadow: 0 0 10px var(--white-mutted-5);
}

.arrow-btn {
    width: 44px !important;
    height: 44px !important;
    padding: 0 !important;
    background-color: var(--interactive-color) !important;
    border-radius: 50px !important;
    box-shadow: 0 0 0 1px var(--white-mutted-1) inset !important;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
}

.separator {
    font-size: 28px;
    font-weight: 800;
    color: var(--interactive-color);
    margin: 0 10px;
}

.time-picker-error {
    color: var(--status-danger-text);
}

.time-picker-hint {
    color: var(--text-secondary);
}
</style>
