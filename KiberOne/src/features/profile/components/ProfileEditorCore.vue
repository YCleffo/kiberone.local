<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppEmailCodeInput from '@/shared/ui/forms/fields/AppEmailCodeInput.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import { useEmailCodeResend } from '@/shared/lib/composables/useEmailCodeResend.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppFileInput from '@/shared/ui/forms/files/AppFileInput.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

const props = defineProps({
    selectedField: {
        type: String,
        default: ''
    },
    fieldLabel: {
        type: String,
        default: ''
    },
    fieldLabelPlaceholder: {
        type: String,
        default: ''
    },
    initialValue: {
        type: [String, Number, Array, Object],
        default: ''
    },
    step: {
        type: Number,
        default: 1
    },
    btnVisible: {
        type: Boolean,
        default: true
    },
    sendCodeRequest: {
        type: Function,
        default: null
    }
})

const emit = defineEmits(['close', 'send-code', 'save'])

const newValue = ref('')
const oldPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const newEmail = ref('')
const confirmCode = ref('')
const avatar = ref(null)

const oldPasswordError = ref('')
const newPasswordError = ref('')
const confirmPasswordError = ref('')
const avatarValidationError = ref('')
const emailCodeStatus = ref('')
const emailCodeError = ref('')
const isEmailCodeSending = ref(false)
const isBlobGenerating = ref(false)
const isSubmitting = ref(false)

const hasAvatarError = ref(false)
const handleAvatarLoadError = () => {
    hasAvatarError.value = true
}

const imageUrl = ref(null)
const croppedImage = ref(null)
const imageRef = ref(null)
let cropper = null

const brightness = ref(100)
const contrast = ref(100)
const saturation = ref(100)
const sepia = ref(0)
const sharpness = ref(0)
const blur = ref(0)
const activePreset = ref('Original')

const presets = [
    {
        name: 'Original',
        label: 'Оригинал',
        brightness: 100,
        contrast: 100,
        saturation: 100,
        sepia: 0,
        sharpness: 0,
        blur: 0
    },
    {
        name: 'Chrome',
        label: 'Хром',
        brightness: 105,
        contrast: 120,
        saturation: 125,
        sepia: 0,
        sharpness: 10,
        blur: 0
    },
    {
        name: 'Vintage',
        label: 'Винтаж',
        brightness: 95,
        contrast: 90,
        saturation: 80,
        sepia: 35,
        sharpness: 0,
        blur: 0
    },
    {
        name: 'B&W',
        label: 'Ч/Б',
        brightness: 100,
        contrast: 115,
        saturation: 0,
        sepia: 0,
        sharpness: 15,
        blur: 0
    },
    {
        name: 'Dramatic',
        label: 'Драматичный',
        brightness: 90,
        contrast: 130,
        saturation: 75,
        sepia: 10,
        sharpness: 25,
        blur: 0
    },
    {
        name: 'Warm',
        label: 'Теплый',
        brightness: 100,
        contrast: 95,
        saturation: 110,
        sepia: 20,
        sharpness: 5,
        blur: 0
    },
    {
        name: 'Cold',
        label: 'Холодный',
        brightness: 100,
        contrast: 105,
        saturation: 90,
        sepia: 0,
        sharpness: 10,
        blur: 0
    }
]

const applyPreset = (preset) => {
    activePreset.value = preset.name
    brightness.value = preset.brightness
    contrast.value = preset.contrast
    saturation.value = preset.saturation
    sepia.value = preset.sepia
    sharpness.value = preset.sharpness
    blur.value = preset.blur
}

watch([brightness, contrast, saturation, sepia, sharpness, blur], () => {
    const matched = presets.find(
        (p) =>
            p.brightness === brightness.value &&
            p.contrast === contrast.value &&
            p.saturation === saturation.value &&
            p.sepia === sepia.value &&
            p.sharpness === sharpness.value &&
            p.blur === blur.value
    )
    if (matched) {
        activePreset.value = matched.name
    } else {
        activePreset.value = 'Custom'
    }
})

const filterStyle = computed(() => {
    return `brightness(${brightness.value}%) contrast(${contrast.value}%) saturate(${saturation.value}%) sepia(${sepia.value}%) blur(${blur.value}px)`
})

const rotateImage = (degree) => {
    if (cropper) {
        cropper.rotate(degree)
    }
}

const resetEditor = () => {
    applyPreset(presets[0])
    if (cropper) {
        cropper.reset()
        cropper.rotateTo(0)
    }
}

function sharpenImageData(imageData, amount) {
    if (amount <= 0) return imageData
    const w = imageData.width
    const h = imageData.height
    const src = imageData.data
    const output = new ImageData(w, h)
    const dst = output.data

    const a = -amount
    const b = 1 + 4 * amount

    for (let y = 1; y < h - 1; y++) {
        const yOffset = y * w
        const prevYOffset = (y - 1) * w
        const nextYOffset = (y + 1) * w

        for (let x = 1; x < w - 1; x++) {
            const center = (yOffset + x) * 4
            const top = (prevYOffset + x) * 4
            const bottom = (nextYOffset + x) * 4
            const left = (yOffset + x - 1) * 4
            const right = (yOffset + x + 1) * 4

            for (let c = 0; c < 3; c++) {
                const val =
                    src[center + c] * b +
                    (src[top + c] + src[bottom + c] + src[left + c] + src[right + c]) * a
                dst[center + c] = val < 0 ? 0 : val > 255 ? 255 : val
            }
            dst[center + 3] = src[center + 3]
        }
    }

    for (let x = 0; x < w; x++) {
        const topIdx = x * 4
        dst[topIdx] = src[topIdx]
        dst[topIdx + 1] = src[topIdx + 1]
        dst[topIdx + 2] = src[topIdx + 2]
        dst[topIdx + 3] = src[topIdx + 3]

        const botIdx = ((h - 1) * w + x) * 4
        dst[botIdx] = src[botIdx]
        dst[botIdx + 1] = src[botIdx + 1]
        dst[botIdx + 2] = src[botIdx + 2]
        dst[botIdx + 3] = src[botIdx + 3]
    }
    for (let y = 1; y < h - 1; y++) {
        const leftIdx = y * w * 4
        dst[leftIdx] = src[leftIdx]
        dst[leftIdx + 1] = src[leftIdx + 1]
        dst[leftIdx + 2] = src[leftIdx + 2]
        dst[leftIdx + 3] = src[leftIdx + 3]

        const rightIdx = (y * w + w - 1) * 4
        dst[rightIdx] = src[rightIdx]
        dst[rightIdx + 1] = src[rightIdx + 1]
        dst[rightIdx + 2] = src[rightIdx + 2]
        dst[rightIdx + 3] = src[rightIdx + 3]
    }
    return output
}

// Role selector logic
const chechkBoxRole = [
    { label: 'Тьютор', value: 'tutor' },
    { label: 'Администратор', value: 'admin' },
    { label: 'Помощник', value: 'assistant' }
]
const selectedRole = ref('')

const roleOptions = computed(() => chechkBoxRole.map((r) => ({ value: r.label, label: r.label })))

const { getAvatarUrl } = useAvatarUrl()

// Groups logic
const groupsStore = useGroupsStore()
const selectedGroups = ref([])

// Calendar picker logic
const selectedDate = ref(null)
const {
    currentDate,
    localizedDaysOfWeek,
    localizedMonths,
    currentMonthName,
    currentYear,
    dates,
    isToday,
    viewMode,
    years,
    yearsRangeTitle,
    selectMonth,
    selectYear,
    prevBtnAction,
    nextBtnAction,
    goToToday
} = useCalendarGrid()
viewMode.value = 'years'

const formattedDate = computed(() => {
    if (selectedDate.value) {
        const year = selectedDate.value.getFullYear()
        const month = String(selectedDate.value.getMonth() + 1).padStart(2, '0')
        const day = String(selectedDate.value.getDate()).padStart(2, '0')
        return `${year}-${month}-${day}`
    }
    return null
})

const selectToday = () => {
    goToToday()
    viewMode.value = 'days'
}

const toggleViewMode = (mode) => {
    viewMode.value = mode
}

const selectDate = (dateObj) => {
    selectedDate.value = dateObj.date
    currentDate.value = new Date(dateObj.date)
    viewMode.value = 'days'
}

const isSelected = (dateObj) => {
    return selectedDate.value && dateObj.date.getTime() === selectedDate.value.getTime()
}

// Dirty checking logic
const isDirty = computed(() => {
    if (!props.selectedField) return false

    if (props.selectedField === 'role') {
        return selectedRole.value !== props.initialValue
    }
    if (props.selectedField === 'groups') {
        const initialGroups = (Array.isArray(props.initialValue) ? props.initialValue : []).map(
            Number
        )
        return (
            JSON.stringify([...selectedGroups.value].map(Number).sort()) !==
            JSON.stringify([...initialGroups].sort())
        )
    }
    if (props.selectedField === 'birthdate') {
        return formattedDate.value !== props.initialValue
    }
    if (props.selectedField === 'password') {
        return !!newPassword.value || !!oldPassword.value || !!confirmPassword.value
    }
    if (props.selectedField === 'avatar') {
        return !!avatar.value
    }
    if (props.selectedField === 'email') {
        return newEmail.value !== props.initialValue || !!confirmCode.value
    }

    return newValue.value !== props.initialValue
})

// Setup form safety
useFormSafety(isDirty)

async function sendEmailCodeRequest(email, successMessage) {
    emailCodeError.value = ''
    emailCodeStatus.value = ''
    try {
        if (props.sendCodeRequest) {
            await props.sendCodeRequest(email)
        } else {
            emit('send-code', email)
        }
        emailCodeStatus.value = successMessage
        return true
    } catch (error) {
        emailCodeError.value =
            error?._normalizedMessage ||
            error?.response?.data?.error?.message ||
            error?.response?.data?.message ||
            error?.message ||
            'Не удалось отправить код'
        return false
    }
}

async function performEmailCodeResend() {
    if (isEmailCodeSending.value) return false
    const email = String(newEmail.value || '').trim()
    if (!email) {
        emailCodeError.value = 'Введите новый адрес эл. почты'
        emailCodeStatus.value = ''
        return false
    }
    return sendEmailCodeRequest(email, 'Код отправлен повторно. Проверьте новую почту.')
}

const {
    remainingSeconds: emailCodeCooldown,
    canResend: canResendEmailCode,
    formattedRemaining: emailCodeFormattedRemaining,
    isResending: isEmailCodeResending,
    startCooldown: startEmailCodeCooldown,
    resetCooldown: clearEmailCodeCooldown,
    resend: resendEmailCode
} = useEmailCodeResend({ onResend: performEmailCodeResend })

const validatePasswords = () => {
    let isValid = true
    oldPasswordError.value = ''
    newPasswordError.value = ''
    confirmPasswordError.value = ''

    if (!oldPassword.value) {
        oldPasswordError.value = 'Пожалуйста, введите старый пароль'
        isValid = false
    }
    if (!newPassword.value) {
        newPasswordError.value = 'Пожалуйста, введите новый пароль'
        isValid = false
    } else if (newPassword.value.length < 6) {
        newPasswordError.value = 'Новый пароль должен быть не менее 6 символов'
        isValid = false
    }
    if (!confirmPassword.value) {
        confirmPasswordError.value = 'Пожалуйста, подтвердите новый пароль'
        isValid = false
    } else if (confirmPassword.value !== newPassword.value) {
        confirmPasswordError.value = 'Пароли не совпадают'
        isValid = false
    }
    return isValid
}

const resetFields = () => {
    newValue.value = props.initialValue
    oldPassword.value = ''
    newPassword.value = ''
    confirmPassword.value = ''
    newEmail.value = props.selectedField === 'email' ? props.initialValue : ''
    confirmCode.value = ''

    oldPasswordError.value = ''
    newPasswordError.value = ''
    confirmPasswordError.value = ''
    avatarValidationError.value = ''
    clearEmailCodeCooldown()
    emailCodeStatus.value = ''
    emailCodeError.value = ''
    isEmailCodeSending.value = false
    isBlobGenerating.value = false
    isSubmitting.value = false
    hasAvatarError.value = false

    // Revoke blob URLs before clearing
    if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(imageUrl.value)
    }

    applyPreset(presets[0])
    avatar.value = null
    imageUrl.value = null
    croppedImage.value = null
    if (cropper) {
        cropper.destroy()
        cropper = null
    }
}

watch(
    () => props.initialValue,
    () => {
        hasAvatarError.value = false
    }
)

watch(
    () => props.selectedField,
    (newField) => {
        resetFields()
        if (newField === 'role') {
            selectedRole.value = props.initialValue
        } else if (newField === 'groups') {
            selectedGroups.value = (
                Array.isArray(props.initialValue) ? [...props.initialValue] : []
            ).map(Number)
        } else if (newField === 'birthdate') {
            if (props.initialValue) {
                selectedDate.value = new Date(props.initialValue)
                currentDate.value = new Date(props.initialValue)
            } else {
                selectedDate.value = null
                currentDate.value = new Date()
            }
            viewMode.value = 'years'
        }
    },
    { immediate: true }
)

const handleFileUpload = (event) => {
    const file = event.target.files[0]
    if (!file) return

    avatarValidationError.value = ''

    // 1. MIME validation
    if (!file.type.startsWith('image/')) {
        avatarValidationError.value = 'Недопустимый формат файла. Пожалуйста, выберите изображение.'
        event.target.value = ''
        return
    }

    // 2. Size validation (max 5MB)
    if (file.size > 5 * 1024 * 1024) {
        avatarValidationError.value = 'Размер файла превышает 5 МБ.'
        event.target.value = ''
        return
    }

    // 3. Decode validation
    const tempUrl = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
        if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
            URL.revokeObjectURL(imageUrl.value)
        }
        imageUrl.value = tempUrl
        avatar.value = file
    }
    img.onerror = () => {
        URL.revokeObjectURL(tempUrl)
        avatarValidationError.value = 'Файл поврежден или не является допустимым изображением.'
        event.target.value = ''
    }
    img.src = tempUrl
}

const initCropper = () => {
    if (imageRef.value) {
        if (cropper) cropper.destroy()
        cropper = new Cropper(imageRef.value, {
            aspectRatio: 1,
            viewMode: 1,
            dragMode: 'move',
            autoCropArea: 1
        })
    }
}

const cropImage = async () => {
    if (cropper) {
        isBlobGenerating.value = true

        // 1. Get raw cropped canvas
        const rawCanvas = cropper.getCroppedCanvas({
            width: 660,
            height: 660
        })

        // 2. Create target canvas to apply context filters
        const filteredCanvas = document.createElement('canvas')
        filteredCanvas.width = 660
        filteredCanvas.height = 660
        const ctx = filteredCanvas.getContext('2d')

        // 3. Set context filter
        ctx.filter = `brightness(${brightness.value}%) contrast(${contrast.value}%) saturate(${saturation.value}%) sepia(${sepia.value}%) blur(${blur.value}px)`

        // 4. Draw raw canvas onto filtered canvas
        ctx.drawImage(rawCanvas, 0, 0, 660, 660)

        // 5. Apply custom sharpening if active
        if (sharpness.value > 0) {
            const imgData = ctx.getImageData(0, 0, 660, 660)
            const sharpenedData = sharpenImageData(imgData, sharpness.value / 100)
            ctx.putImageData(sharpenedData, 0, 0)
        }

        croppedImage.value = filteredCanvas.toDataURL('image/png')

        await new Promise((resolve) => {
            filteredCanvas.toBlob((blob) => {
                if (blob) {
                    avatar.value = new File([blob], 'avatar.png', { type: 'image/png' })
                }
                resolve()
            }, 'image/png')
        })

        isBlobGenerating.value = false
        cropper.destroy()
        cropper = null
        if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
            URL.revokeObjectURL(imageUrl.value)
        }
        imageUrl.value = null
        applyPreset(presets[0])
    }
}

const endCrop = () => {
    applyPreset(presets[0])
    if (cropper) {
        cropper.destroy()
        cropper = null
    }
    if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(imageUrl.value)
    }
    imageUrl.value = null
    avatar.value = null
    croppedImage.value = null
}

const destroyCropper = () => {
    applyPreset(presets[0])
    if (cropper) {
        cropper.destroy()
        cropper = null
    }
    // Revoke blob URL when destroying cropper
    if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(imageUrl.value)
    }
}

onBeforeUnmount(() => {
    destroyCropper()
    // Final cleanup of any remaining blob URLs
    if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(imageUrl.value)
    }
    if (croppedImage.value && croppedImage.value.startsWith('blob:')) {
        URL.revokeObjectURL(croppedImage.value)
    }
})

const triggerSendCode = async () => {
    const email = String(newEmail.value || '').trim()
    if (isEmailCodeSending.value || isEmailCodeResending.value || emailCodeCooldown.value > 0) {
        return
    }
    if (!email) {
        emailCodeError.value = 'Введите новый адрес эл. почты'
        emailCodeStatus.value = ''
        return
    }

    isEmailCodeSending.value = true
    try {
        const sent = await sendEmailCodeRequest(email, 'Код отправлен. Проверьте новую почту.')
        if (sent) startEmailCodeCooldown()
    } finally {
        isEmailCodeSending.value = false
    }
}

const computedPlaceholder = computed(() => {
    return props.fieldLabelPlaceholder ? props.fieldLabelPlaceholder : 'Введите значение'
})

const onSubmit = () => {
    if (isSubmitting.value || isBlobGenerating.value) {
        return
    }

    if (props.selectedField === 'password') {
        if (!validatePasswords()) {
            return
        }
    }

    isSubmitting.value = true
    setTimeout(() => {
        isSubmitting.value = false
    }, 2000)

    const payload = {
        field: props.selectedField
    }
    if (props.selectedField === 'password') {
        payload.oldPassword = oldPassword.value
        payload.newPassword = newPassword.value
        payload.confirmPassword = confirmPassword.value
    } else if (props.selectedField === 'email') {
        payload.newEmail = newEmail.value
        payload.confirmCode = confirmCode.value
    } else if (props.selectedField === 'avatar') {
        payload.avatar = avatar.value
    } else if (props.selectedField === 'role') {
        payload.value = selectedRole.value
    } else if (props.selectedField === 'groups') {
        payload.value = selectedGroups.value
    } else if (props.selectedField === 'birthdate') {
        payload.value = formattedDate.value
    } else {
        payload.value = newValue.value
    }
    emit('save', payload)
}

defineExpose({
    isDirty,
    resetFields
})
</script>

<template>
    <AppForm
        v-if="selectedField"
        @submit="onSubmit"
        class="form f fdc faic g24 w-100 fjcc user__info__change__form over__a__y"
    >
        <template v-if="selectedField === 'role'">
            <div class="f fdc g6 w-100 falis">
                <span>Выберите роль</span>
                <AppSelect
                    v-model="selectedRole"
                    :options="roleOptions"
                    placeholder="Выберите роль"
                    :searchable="false"
                    aria-label="Выберите роль"
                    class="w-100"
                />
            </div>
        </template>

        <template v-else-if="selectedField === 'birthdate'">
            <CalendarPickerPanel
                class="w-100"
                :current-date="currentDate"
                :view-mode="viewMode"
                :current-month-name="currentMonthName"
                :current-year="currentYear"
                :years-range-title="yearsRangeTitle"
                :localized-months="localizedMonths"
                :localized-days-of-week="localizedDaysOfWeek"
                :dates="dates"
                :years="years"
                :is-selected="isSelected"
                :is-today="isToday"
                @update:view-mode="toggleViewMode"
                @select-date="selectDate"
                @select-today="selectToday"
                @select-month="selectMonth"
                @select-year="selectYear"
                @previous="prevBtnAction"
                @next="nextBtnAction"
            />
        </template>

        <template v-else-if="selectedField === 'groups'">
            <div class="f fdc g6 w-100 falis">
                <span>Выберите группы</span>
                <div
                    class="f fdc g6 w-100 over__a__y scrollbar border__radius__30 groups__lk__height"
                >
                    <AppCheckboxGroup
                        v-model="selectedGroups"
                        :items="groupsStore.groups"
                        empty-title="Группы не найдены"
                    />
                </div>
            </div>
        </template>

        <template v-else-if="selectedField === 'password'">
            <div class="f fdc g6 w-100 falis">
                <AppInput
                    id="oldPassword"
                    v-model="oldPassword"
                    type="password"
                    name="old_password"
                    label="Старый пароль"
                    placeholder="********"
                    autocomplete="current-password"
                    aria-label="Старый пароль"
                    :error="oldPasswordError"
                    required
                />
                <AppInput
                    id="newPassword"
                    v-model="newPassword"
                    type="password"
                    name="new_password"
                    label="Новый пароль"
                    placeholder="********"
                    autocomplete="new-password"
                    aria-label="Новый пароль"
                    :error="newPasswordError"
                    required
                />
                <AppInput
                    id="confirmPassword"
                    v-model="confirmPassword"
                    type="password"
                    name="confirm_password"
                    label="Подтверждение пароля"
                    placeholder="********"
                    autocomplete="new-password"
                    aria-label="Подтверждение нового пароля"
                    :error="confirmPasswordError"
                    required
                />
            </div>
        </template>

        <template v-else-if="selectedField === 'email'">
            <div v-if="step === 1" class="f fdc g12 w-100">
                <AppInput
                    id="newEmail"
                    v-model="newEmail"
                    type="email"
                    name="new_email"
                    label="Новая эл. почта"
                    placeholder="Новая эл. почта"
                    autocomplete="email"
                    aria-label="Новая эл. почта"
                    required
                />
                <AppButton
                    variant="secondary"
                    class="h-55 w-100"
                    :disabled="!canResendEmailCode"
                    :loading="isEmailCodeSending"
                    @click="triggerSendCode"
                >
                    {{
                        !canResendEmailCode
                            ? `Повтор через ${emailCodeFormattedRemaining}`
                            : 'Отправить код'
                    }}
                </AppButton>
                <span v-if="emailCodeStatus" class="field-success">{{ emailCodeStatus }}</span>
                <span v-if="emailCodeError" class="field-error">{{ emailCodeError }}</span>
            </div>
            <div v-if="step === 2" class="f fdc g10 w-100">
                <AppEmailCodeInput
                    id="confirmCode"
                    v-model="confirmCode"
                    name="confirm_code"
                    label="Код подтверждения"
                    autocomplete="one-time-code"
                    :disabled="isSubmitting || isEmailCodeSending || isEmailCodeResending"
                    :error="emailCodeError"
                />
                <div class="email-code-resend">
                    <p v-if="emailCodeCooldown > 0" class="email-code-resend__timer">
                        Прислать код повторно можно через {{ emailCodeFormattedRemaining }}
                    </p>
                    <AppButton
                        v-else
                        id="profile-email-resend"
                        type="button"
                        class="email-code-resend__button"
                        :disabled="isEmailCodeSending || isEmailCodeResending || isSubmitting"
                        @click="resendEmailCode"
                    >
                        {{ isEmailCodeResending ? 'Отправляем...' : 'Прислать код повторно' }}
                    </AppButton>
                </div>
                <span v-if="emailCodeStatus" class="field-success">{{ emailCodeStatus }}</span>
            </div>
        </template>

        <template v-else-if="selectedField === 'avatar'">
            <div class="avatar-editor-grid w-100">
                <div class="avatar-preview-card f fdc g12">
                    <div class="f fjcsb faic">
                        <span>{{ croppedImage ? 'Новая аватарка' : 'Текущая аватарка' }}</span>
                    </div>
                    <div class="avatar-preview-surface f faic fjcc">
                        <img v-if="croppedImage" :src="croppedImage" class="final-avatar" />
                        <template v-else-if="initialValue && !hasAvatarError">
                            <img
                                :src="getAvatarUrl(initialValue)"
                                class="avatar-preview-img"
                                @error="handleAvatarLoadError"
                            />
                        </template>
                        <div v-else class="avatar-placeholder f fdc faic fjcc g6">
                            <AppIcon name="lk" size="76" color="var(--white)" stroke-width="1.5" />
                            <span>Фото не загружено</span>
                        </div>
                    </div>
                </div>
                <div class="avatar-upload-card f fdc fjcsb g12">
                    <div class="f fdc g6">
                        <span>Выбор аватарки</span>
                        <p>
                            Выберите изображение, затем обрежьте его в квадрат. Поддерживаются JPG,
                            PNG и WEBP до 5 МБ.
                        </p>
                    </div>
                    <label for="avatar" class="avatar-upload-zone pointer w-100">
                        <span class="avatar-file-name">{{
                            avatar ? avatar.name : 'Выберите файл'
                        }}</span>
                        <span class="avatar-file-action">{{
                            avatar ? 'Заменить' : 'Загрузить'
                        }}</span>
                        <AppFileInput
                            id="avatar"
                            name="avatar"
                            accept="image/*"
                            aria-label="Аватар"
                            required
                            class="d__none__important"
                            @change="handleFileUpload"
                        />
                    </label>
                    <span v-if="avatarValidationError" class="field-error avatar-error">{{
                        avatarValidationError
                    }}</span>
                </div>

                <teleport to="body">
                    <transition name="scale-2">
                        <div
                            v-if="imageUrl"
                            class="f image__crop_wrapper image__crop"
                            :style="{
                                '--cropper-filter': filterStyle,
                                zIndex: 2147483000,
                                position: 'fixed'
                            }"
                        >
                            <div class="crop-editor-layout">
                                <div class="crop-editor-topbar f fjcsb faic">
                                    <div class="f fdc">
                                        <h3>Редактирование аватарки</h3>
                                        <span
                                            >Перетащите кадр, настройте изображение и нажмите
                                            «Обрезать».</span
                                        >
                                    </div>
                                    <AppButton
                                        type="button"
                                        @click="endCrop"
                                        class="crop-close-btn f faic fjcc pointer"
                                    >
                                        <AppIcon name="cross" size="22" color="var(--white)" />
                                    </AppButton>
                                </div>

                                <div class="crop-editor-preview-pane">
                                    <div class="cropper-container">
                                        <img
                                            ref="imageRef"
                                            :src="imageUrl"
                                            class="cropper-image"
                                            @load="initCropper"
                                        />
                                    </div>

                                    <div class="f faic fjcc g12">
                                        <AppButton
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="pointer f faic fjcc g6 rotate-btn"
                                            @click="rotateImage(-90)"
                                            title="Повернуть против часовой"
                                        >
                                            <svg
                                                width="18"
                                                height="18"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                            >
                                                <path
                                                    d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"
                                                />
                                                <path d="M3 3v5h5" />
                                            </svg>
                                            <span>-90°</span>
                                        </AppButton>
                                        <AppButton
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="pointer f faic fjcc g6 rotate-btn"
                                            @click="rotateImage(90)"
                                            title="Повернуть по часовой"
                                        >
                                            <svg
                                                width="18"
                                                height="18"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                            >
                                                <path
                                                    d="M21 12a9 9 0 1 1-9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"
                                                />
                                                <path d="M21 3v5h-5" />
                                            </svg>
                                            <span>+90°</span>
                                        </AppButton>
                                    </div>
                                </div>

                                <div class="crop-editor-side-panel scrollbar">
                                    <h4>Редактирование</h4>

                                    <div class="f fdc g12 editor-section-divider">
                                        <span class="editor-section-title">Фильтры (Пресеты)</span>
                                        <div class="presets-grid">
                                            <AppButton
                                                v-for="preset in presets"
                                                :key="preset.name"
                                                type="button"
                                                size="sm"
                                                class="pointer preset-btn"
                                                :variant="
                                                    activePreset === preset.name
                                                        ? 'outline'
                                                        : 'primary'
                                                "
                                                @click="applyPreset(preset)"
                                            >
                                                <span>{{ preset.label }}</span>
                                            </AppButton>
                                        </div>
                                    </div>

                                    <div class="f fdc g12 editor-section-divider">
                                        <span class="editor-section-title">Коррекция</span>

                                        <div class="f fdc g6 w-100">
                                            <div class="f fjcsb faic w-100">
                                                <span class="slider-label">Яркость</span>
                                                <span class="slider-value">{{ brightness }}%</span>
                                            </div>
                                            <AppSlider
                                                id="avatar-brightness"
                                                name="avatar_brightness"
                                                v-model.number="brightness"
                                                min="50"
                                                max="150"
                                                aria-label="Яркость аватарки"
                                                class="settings-slider-input w-100"
                                            />
                                        </div>

                                        <div class="f fdc g6 w-100">
                                            <div class="f fjcsb faic w-100">
                                                <span class="slider-label">Контрастность</span>
                                                <span class="slider-value">{{ contrast }}%</span>
                                            </div>
                                            <AppSlider
                                                id="avatar-contrast"
                                                name="avatar_contrast"
                                                v-model.number="contrast"
                                                min="50"
                                                max="150"
                                                aria-label="Контрастность аватарки"
                                                class="settings-slider-input w-100"
                                            />
                                        </div>

                                        <div class="f fdc g6 w-100">
                                            <div class="f fjcsb faic w-100">
                                                <span class="slider-label">Насыщенность</span>
                                                <span class="slider-value">{{ saturation }}%</span>
                                            </div>
                                            <AppSlider
                                                id="avatar-saturation"
                                                name="avatar_saturation"
                                                v-model.number="saturation"
                                                min="0"
                                                max="200"
                                                aria-label="Насыщенность аватарки"
                                                class="settings-slider-input w-100"
                                            />
                                        </div>

                                        <div class="f fdc g6 w-100">
                                            <div class="f fjcsb faic w-100">
                                                <span class="slider-label">Сепия</span>
                                                <span class="slider-value">{{ sepia }}%</span>
                                            </div>
                                            <AppSlider
                                                id="avatar-sepia"
                                                name="avatar_sepia"
                                                v-model.number="sepia"
                                                min="0"
                                                max="100"
                                                aria-label="Сепия аватарки"
                                                class="settings-slider-input w-100"
                                            />
                                        </div>

                                        <div class="f fdc g6 w-100">
                                            <div class="f fjcsb faic w-100">
                                                <span class="slider-label">Резкость</span>
                                                <span class="slider-value">{{ sharpness }}%</span>
                                            </div>
                                            <AppSlider
                                                id="avatar-sharpness"
                                                name="avatar_sharpness"
                                                v-model.number="sharpness"
                                                min="0"
                                                max="100"
                                                aria-label="Резкость аватарки"
                                                class="settings-slider-input w-100"
                                            />
                                        </div>

                                        <div class="f fdc g6 w-100">
                                            <div class="f fjcsb faic w-100">
                                                <span class="slider-label">Размытие</span>
                                                <span class="slider-value">{{ blur }}px</span>
                                            </div>
                                            <AppSlider
                                                id="avatar-blur"
                                                name="avatar_blur"
                                                v-model.number="blur"
                                                min="0"
                                                max="10"
                                                step="0.5"
                                                aria-label="Размытие аватарки"
                                                class="settings-slider-input w-100"
                                            />
                                        </div>
                                    </div>

                                    <div class="f fdc g12">
                                        <AppButton
                                            variant="primary"
                                            class="w-100 h-55 f-s-16"
                                            @click="cropImage"
                                        >
                                            Обрезать
                                        </AppButton>
                                        <AppButton
                                            variant="danger"
                                            class="w-100 h-55 f-s-16"
                                            @click="resetEditor"
                                        >
                                            Сбросить
                                        </AppButton>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </transition>
                </teleport>
            </div>
        </template>

        <template v-else>
            <AppInput
                :id="selectedField"
                v-model="newValue"
                :name="`profile_${selectedField}`"
                :placeholder="computedPlaceholder"
                :aria-label="computedPlaceholder"
                autocomplete="off"
                required
            />
        </template>

        <div v-if="btnVisible" class="f fdc g6 sticky__bottom w-100">
            <AppButton
                type="submit"
                variant="primary"
                :disabled="isBlobGenerating"
                :loading="isSubmitting"
                class="w-100 h-55 f-s-16"
            >
                Сохранить
            </AppButton>
        </div>
    </AppForm>
</template>
<style scoped>
.checkBoxActive.active path {
    stroke: var(--white);
}

.checkBoxActive {
    transition: all var(--app-transition-speed);
}

.checkBoxActive.active {
    background-color: var(--interactive-color);
    color: var(--white);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.checkbox-control {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
}

.groups-empty-state {
    color: var(--blue__white);
    opacity: 0.6;
    text-align: center;
    padding: var(--padding-12) var(--padding-6);
    font-size: 14px;
}

.image__crop .close__btn {
    position: absolute;
    top: 30px;
    right: 30px;
}

.image__crop {
    position: fixed;
    z-index: 2147483000;
    background: var(--main-color);
    width: calc(100dvw / var(--ui-scale, 1));
    height: calc(100dvh / var(--ui-scale, 1));
    top: 0;
    left: 0;
}

.cropper-container {
    max-width: min(100%, calc(85vw / var(--ui-scale, 1)));
    max-height: min(100%, calc(80dvh / var(--ui-scale, 1)));
    overflow: hidden;
}

.cropper-image {
    max-width: 100%;
    display: block;
}

.final-avatar {
    width: 100%;
    height: 100%;
    border-radius: var(--ui-radius);
    object-fit: cover;
    overflow: hidden;
}

.avatar-editor-grid {
    display: grid;
    grid-template-columns: minmax(260px, 360px) minmax(280px, 1fr);
    gap: var(--gap-12);
    align-items: stretch;
}

.avatar-preview-card,
.avatar-upload-card {
    min-height: 300px;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.avatar-preview-card span,
.avatar-upload-card span {
    font-weight: 600;
}

.avatar-ready-badge {
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-raised);
    color: var(--interactive-color);
    font-size: 12px;
}

.avatar-preview-surface {
    flex: 1;
    min-height: 230px;
    border-radius: var(--ui-radius);
    overflow: hidden;
    background-color: var(--main-color-mutted-8);
    box-shadow: 0 0 0 2px var(--white-mutted-3) inset;
}

.avatar-preview-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.avatar-placeholder {
    width: 100%;
    height: 100%;
    min-height: 230px;
    color: var(--white);
    text-align: center;
}

.avatar-placeholder span {
    font-size: 14px;
}

.avatar-upload-card p {
    line-height: 1.45;
}

.avatar-upload-zone {
    min-height: 120px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-raised);
    color: var(--interactive-color);
}

.avatar-file-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.avatar-file-action {
    flex-shrink: 0;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--interactive-color);
    color: var(--white);
    font-size: 13px;
}

.groups__lk__height {
    height: 100%;
    min-height: 0;
    max-height: 250px;
}

.groups__checkbox__item {
    padding: var(--padding-12) var(--padding-24);
    border-radius: var(--ui-radius);
    background-color: var(--main-color-mutted-2);
    color: var(--blue__white);
    transition: all var(--app-transition-speed);
}

.groups__checkbox__item.active {
    box-shadow: inset 0 0 0 1px var(--white) !important;
}

.image__crop_wrapper {
    display: flex;
    align-items: center;
    justify-content: center;
}

.crop-editor-layout {
    display: grid;
    grid-template-columns: minmax(420px, 1fr) 380px;
    grid-template-rows: auto minmax(0, 1fr);
    width: 100%;
    height: 100%;
    max-width: 1200px;
    padding: var(--padding-24) var(--padding-24);
    box-sizing: border-box;
    gap: var(--gap-24) var(--gap-24);
    align-items: center;
    justify-content: center;
}

.crop-editor-topbar {
    grid-column: 1 / -1;
    width: 100%;
    color: var(--white);
}

.crop-editor-topbar h3 {
    margin: 0;
    font-size: 22px;
}

.crop-editor-topbar span {
    opacity: 0.72;
}

.crop-close-btn {
    width: 44px;
    height: 44px;
    border-radius: var(--ui-radius);
    background-color: var(--text-secondary);
}

.crop-editor-preview-pane {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: var(--gap-24);
    min-width: 0;
}

.crop-editor-preview-pane .cropper-container {
    width: 100%;
    max-width: 600px;
    aspect-ratio: 1;
    background: var(--black-solid-mutted-25);
    border-radius: var(--ui-radius);
    overflow: hidden;
    box-shadow: 0 12px 40px var(--black-solid-mutted-4);
}

.crop-editor-side-panel {
    width: 380px;
    background: var(--surface-raised);
    border-radius: var(--ui-radius);
    padding: var(--padding-24);
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    gap: var(--gap-24);
    max-height: calc(85dvh / var(--ui-scale, 1));
    overflow-y: auto;
    color: var(--interactive-color);
}

.presets-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: var(--gap-6);
}

@media (max-width: 1040px) {
    .avatar-editor-grid {
        grid-template-columns: 1fr;
    }

    .crop-editor-layout {
        grid-template-columns: 1fr;
        grid-template-rows: auto auto auto;
        align-items: center;
        overflow-y: auto;
        padding: var(--padding-80) var(--padding-12) var(--padding-24) var(--padding-12);
        gap: var(--gap-24);
        justify-content: flex-start;
    }

    .crop-editor-preview-pane {
        width: 100%;
        max-width: 450px;
    }

    .crop-editor-side-panel {
        width: 100%;
        max-width: 450px;
        max-height: none;
        overflow-y: visible;
        padding: var(--padding-24);
    }
}

.field-error {
    color: var(--status-danger-text);
    font-size: 12px;
    margin-top: -2px;
    margin-bottom: 4px;
}

.email-code-resend {
    display: flex;
    justify-content: center;
    width: 100%;
    min-height: 22px;
    text-align: center;
}

.email-code-resend__timer {
    color: var(--text-secondary);
    font-size: 13px;
    line-height: 1.4;
}

.email-code-resend__button {
    border: none;
    padding: 0;
    background: var(--transparent);
    color: var(--interactive-color);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.4;
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 3px;
}

.email-code-resend__button:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.field-success {
    color: var(--interactive-color);
    font-size: 12px;
    margin-top: -2px;
    margin-bottom: 4px;
}

.avatar-error {
    margin-top: 4px;
}

.rotate-btn {
    padding: var(--padding-6) var(--padding-12);
    height: 44px;
    width: auto;
}

.editor-section-divider {
    padding-bottom: var(--padding-24);
}

.editor-section-title {
    font-size: 13px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: var(--interactive-color);
    opacity: 0.5;
}

.preset-btn {
    padding: var(--padding-6) var(--padding-6);
    height: 36px;
}

.slider-label {
    font-size: 14px;
    font-weight: 500;
}

.slider-value {
    font-size: 14px;
    font-weight: 600;
}
</style>

<style>
.image__crop_wrapper .cropper-view-box img,
.image__crop_wrapper .cropper-canvas img {
    filter: var(--cropper-filter, none) !important;
}
</style>
