import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { useImageCropper } from '@/shared/lib/composables/useImageCropper.js'
import { useEmailCodeResend } from '@/shared/lib/composables/useEmailCodeResend.js'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useCalendarGrid } from '@/shared/ui/date-picker/composables/useCalendarGrid.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useAvatarUrl } from '@/shared/lib/composables/useAvatarUrl.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { toSchoolCalendarDate } from '@/shared/lib/dateHelpers.js'
import {
    PROFILE_IMAGE_PRESETS,
    getProfileImagePresetName,
    createProfileImageFilterStyle,
    sharpenProfileImageData
} from '@/features/profile/lib/profileImageFilters.js'

export function useProfileEditor({ props, emit }) {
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
    let uploadVersion = 0
    const croppedImage = ref(null)
    const imageRef = ref(null)
    const {
        init: initCropper,
        destroy: disposeCropper,
        getCroppedCanvas,
        rotate,
        zoom,
        flip,
        isReady: isCropperReady,
        reset: resetCropper
    } = useImageCropper(imageRef, { outputSize: 660 })

    const brightness = ref(100)
    const contrast = ref(100)
    const saturation = ref(100)
    const sepia = ref(0)
    const sharpness = ref(0)
    const blur = ref(0)
    const activePreset = ref('Original')

    const presets = PROFILE_IMAGE_PRESETS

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
        activePreset.value = getProfileImagePresetName({
            brightness: brightness.value,
            contrast: contrast.value,
            saturation: saturation.value,
            sepia: sepia.value,
            sharpness: sharpness.value,
            blur: blur.value
        })
    })

    const filterStyle = computed(() =>
        createProfileImageFilterStyle({
            brightness: brightness.value,
            contrast: contrast.value,
            saturation: saturation.value,
            sepia: sepia.value,
            blur: blur.value
        })
    )

    const rotateImage = (degree) => {
        rotate(degree)
    }

    const resetEditor = () => {
        applyPreset(presets[0])
        resetCropper()
    }

    // Role selector logic
    const chechkBoxRole = [
        { label: 'Тьютор', value: 'tutor' },
        { label: 'Администратор', value: 'admin' },
        { label: 'Помощник', value: 'assistant' }
    ]
    const selectedRole = ref('')

    const roleOptions = computed(() =>
        chechkBoxRole.map((r) => ({ value: r.label, label: r.label }))
    )

    const { getAvatarUrl } = useAvatarUrl()

    // Groups logic
    const groupsStore = useGroupsStore()
    const selectedGroups = ref([])

    // Calendar picker logic
    const selectedDate = ref(null)
    const calendar = useCalendarGrid()
    const { currentDate, viewMode } = calendar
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
            return (formattedDate.value || '') !== String(props.initialValue || '').slice(0, 10)
        }
        if (props.selectedField === 'password') {
            return !!newPassword.value || !!oldPassword.value || !!confirmPassword.value
        }
        if (props.selectedField === 'avatar') {
            return !!avatar.value
        }
        if (props.selectedField === 'email') {
            return (newEmail.value || '') !== (props.initialValue || '') || !!confirmCode.value
        }

        return (newValue.value ?? '') !== (props.initialValue ?? '')
    })

    // Setup form safety
    useFormSafety(isDirty, null, { guardModalClose: props.guardModalClose })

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
        uploadVersion += 1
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
        disposeCropper()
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
                    selectedDate.value = toSchoolCalendarDate(props.initialValue)
                    currentDate.value = selectedDate.value || new Date()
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
        const requestVersion = ++uploadVersion

        avatarValidationError.value = ''

        // 1. MIME validation
        if (!file.type.startsWith('image/')) {
            avatarValidationError.value =
                'Недопустимый формат файла. Пожалуйста, выберите изображение.'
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
            if (requestVersion !== uploadVersion) {
                URL.revokeObjectURL(tempUrl)
                return
            }
            disposeCropper()
            applyPreset(presets[0])
            if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
                URL.revokeObjectURL(imageUrl.value)
            }
            imageUrl.value = tempUrl
            event.target.value = ''
        }
        img.onerror = () => {
            URL.revokeObjectURL(tempUrl)
            if (requestVersion !== uploadVersion) return
            avatarValidationError.value = 'Файл поврежден или не является допустимым изображением.'
            event.target.value = ''
        }
        img.src = tempUrl
    }

    const cropImage = async () => {
        const rawCanvas = getCroppedCanvas()
        if (!rawCanvas || isBlobGenerating.value) return
        isBlobGenerating.value = true
        const sourceUrl = imageUrl.value
        try {
            // 2. Create target canvas to apply context filters
            const filteredCanvas = document.createElement('canvas')
            filteredCanvas.width = 660
            filteredCanvas.height = 660
            const ctx = filteredCanvas.getContext('2d')
            if (!ctx) throw new Error('Не удалось создать изображение')

            // 3. Set context filter
            ctx.filter = `brightness(${brightness.value}%) contrast(${contrast.value}%) saturate(${saturation.value}%) sepia(${sepia.value}%) blur(${blur.value}px)`

            // 4. Draw raw canvas onto filtered canvas
            ctx.drawImage(rawCanvas, 0, 0, 660, 660)

            // 5. Apply custom sharpening if active
            if (sharpness.value > 0) {
                const imgData = ctx.getImageData(0, 0, 660, 660)
                const sharpenedData = sharpenProfileImageData(imgData, sharpness.value / 100)
                ctx.putImageData(sharpenedData, 0, 0)
            }

            const blob = await new Promise((resolve) => filteredCanvas.toBlob(resolve, 'image/png'))
            if (imageUrl.value !== sourceUrl) return
            if (!blob) throw new Error('Не удалось обработать изображение')

            croppedImage.value = filteredCanvas.toDataURL('image/png')
            avatar.value = new File([blob], 'avatar.png', { type: 'image/png' })
            endCrop()
        } catch (error) {
            useErrorModalStore().openErrorModal(error.message || 'Не удалось обработать изображение')
        } finally {
            isBlobGenerating.value = false
        }
    }

    const endCrop = () => {
        applyPreset(presets[0])
        disposeCropper()
        if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
            URL.revokeObjectURL(imageUrl.value)
        }
        imageUrl.value = null
    }

    const destroyCropper = () => {
        applyPreset(presets[0])
        disposeCropper()
        // Revoke blob URL when destroying cropper
        if (imageUrl.value && imageUrl.value.startsWith('blob:')) {
            URL.revokeObjectURL(imageUrl.value)
        }
    }

    onBeforeUnmount(() => {
        uploadVersion += 1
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

    const getPayload = () => {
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
        return payload
    }

    const onSubmit = () => {
        if (isSubmitting.value || isBlobGenerating.value) return
        if (props.selectedField === 'password' && !validatePasswords()) return
        isSubmitting.value = true
        emit('save', getPayload())
        setTimeout(() => { isSubmitting.value = false }, 2000)
    }

    return {
        newValue,
        oldPassword,
        newPassword,
        confirmPassword,
        newEmail,
        confirmCode,
        avatar,
        oldPasswordError,
        newPasswordError,
        confirmPasswordError,
        avatarValidationError,
        emailCodeStatus,
        emailCodeError,
        isEmailCodeSending,
        isBlobGenerating,
        isSubmitting,
        hasAvatarError,
        handleAvatarLoadError,
        imageUrl,
        croppedImage,
        imageRef,
        initCropper,
        brightness,
        contrast,
        saturation,
        sepia,
        sharpness,
        blur,
        activePreset,
        presets,
        applyPreset,
        filterStyle,
        rotateImage,
        zoomImage: zoom,
        flipImage: flip,
        isCropperReady,
        resetEditor,
        selectedRole,
        roleOptions,
        getAvatarUrl,
        groupsStore,
        selectedGroups,
        calendar,
        selectDate,
        isSelected,
        isDirty,
        emailCodeCooldown,
        canResendEmailCode,
        emailCodeFormattedRemaining,
        isEmailCodeResending,
        resendEmailCode,
        resetFields,
        getPayload,
        validatePasswords,
        handleFileUpload,
        cropImage,
        endCrop,
        triggerSendCode,
        computedPlaceholder,
        onSubmit
    }
}
