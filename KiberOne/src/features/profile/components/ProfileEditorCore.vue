<script setup>
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import AppFormDialog from '@/shared/ui/feedback/dialogs/AppFormDialog.vue'
import { useProfileEditor } from '../composables/useProfileEditor.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppEmailCodeInput from '@/shared/ui/forms/fields/AppEmailCodeInput.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'

import CalendarPickerPanel from '@/shared/ui/date-picker/CalendarPickerPanel.vue'

import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppFileInput from '@/shared/ui/forms/files/AppFileInput.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import { watch } from 'vue'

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
    },
    embedded: Boolean,
    guardModalClose: { type: Boolean, default: true }
})

const emit = defineEmits(['close', 'send-code', 'save', 'update:avatar'])

const {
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
} = useProfileEditor({
    props,
    emit
})

watch(avatar, (value) => emit('update:avatar', value))

defineExpose({
    isDirty,
    resetFields,
    getPayload,
    validatePasswords
})
</script>

<template>
    <component
        :is="embedded ? 'div' : AppForm"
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
                :calendar="calendar"
                class="w-100"
                :is-selected="isSelected"
                @select-date="selectDate"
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
                    :required="!embedded"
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
                    :required="!embedded"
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
                    :required="!embedded"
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
                    :required="!embedded"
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
            <div
                class="avatar-editor-grid w-100"
                :class="{ 'avatar-editor-grid--embedded': embedded }"
            >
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
                        <p v-if="!embedded">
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
                            :required="!embedded"
                            class="d__none__important"
                            @change="handleFileUpload"
                        />
                    </label>
                    <span v-if="avatarValidationError" class="field-error avatar-error">{{
                        avatarValidationError
                    }}</span>
                </div>

                <teleport :to="getDialogPortalTarget()">
                    <transition name="k-modal">
                        <AppFormDialog
                            v-if="imageUrl"
                            class="image__crop_wrapper"
                            title="Редактирование аватарки"
                            width="1200px"
                            :close-on-backdrop="false"
                            :style="{ '--cropper-filter': filterStyle }"
                            @close="endCrop"
                        >
                            <div class="crop-editor-layout">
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
                                        <span class="editor-section-title"
                                            >Фильтры (Пресеты)</span
                                        >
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
                                                <span class="slider-value"
                                                    >{{ brightness }}%</span
                                                >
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
                                                <span class="slider-value"
                                                    >{{ contrast }}%</span
                                                >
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
                                                <span class="slider-value"
                                                    >{{ saturation }}%</span
                                                >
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
                                                <span class="slider-value"
                                                    >{{ sharpness }}%</span
                                                >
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
                        </AppFormDialog>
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

        <div v-if="btnVisible && !embedded" class="f fdc g6 sticky__bottom w-100">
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
    </component>
</template>
<style scoped src="./ProfileEditorCore-scoped.css"></style>

<style src="./ProfileEditorCore-global.css"></style>
