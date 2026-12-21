<script setup>
import { computed, ref } from 'vue'
import SettingsChoiceOverlay from '@/shared/ui/navigation/controls/SettingsChoiceOverlay.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'

const props = defineProps({ currentDuration: { type: Number, default: 3000 } })
const emit = defineEmits(['select', 'close'])

const isCustomOpen = ref(false)
const customInput = ref(
    props.currentDuration === 0 || ![3000, 5000, 8000].includes(props.currentDuration)
        ? props.currentDuration / 1000
        : ''
)

const openCustom = () => {
    isCustomOpen.value = true
    customInput.value =
        props.currentDuration === 0 || ![3000, 5000, 8000].includes(props.currentDuration)
            ? props.currentDuration / 1000
            : ''
}

const applyCustom = () => {
    let val = Number(customInput.value)
    if (isNaN(val) || val < 0) val = 0
    emit('select', Math.min(60, val) * 1000)
    isCustomOpen.value = false
}

const durationOptions = computed(() => [
    { value: 3000, label: '3 секунды (Быстро)' },
    { value: 5000, label: '5 секунд (Обычно)' },
    { value: 8000, label: '8 секунд (Долго)' },
    { value: 0, label: 'Не скрывать (Вручную)' },
    {
        value: 'custom',
        label:
            props.currentDuration === 0 || [3000, 5000, 8000].includes(props.currentDuration)
                ? 'Указать вручную...'
                : `${props.currentDuration / 1000} сек (свой)`,
        active: (value) => ![0, 3000, 5000, 8000].includes(value)
    }
])

const handleSelect = (value) => {
    if (value === 'custom') {
        openCustom()
        return
    }
    emit('select', value)
}
</script>

<template>
    <SettingsChoiceOverlay
        title="Время всплывающих уведомлений"
        section-title="Продолжительность"
        :model-value="currentDuration"
        :options="durationOptions"
        @select="handleSelect"
        @close="emit('close')"
    >
        <Transition name="k-scale">
            <div v-if="isCustomOpen" class="custom-duration-input g24">
                <label class="input__label" for="notification-duration-custom">
                    Укажите время в секундах
                </label>
                <AppNumberInput
                    id="notification-duration-custom"
                    name="notification_duration_custom"
                    type="number"
                    v-model="customInput"
                    placeholder="0"
                    :min="0"
                    :max="60"
                    :maxlength="3"
                    controls
                    autocomplete="off"
                    aria-label="Своя длительность уведомлений"
                    class="w-100"
                />
                <AppButton variant="primary" class="custom-duration-apply-btn" @click="applyCustom">
                    Применить
                </AppButton>
                <span class="settings-description custom-duration-hint"
                    >0 = не закрывать автоматически</span
                >
            </div>
        </Transition>
    </SettingsChoiceOverlay>
</template>
