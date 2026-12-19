<script setup>
import { computed, onMounted, ref, shallowRef } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { copyToClipboard } from '@/shared/lib/clipboard.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import AppForm from '@/shared/ui/forms/AppForm.vue'

const qrModules = import.meta.glob('../../../shared/ui/system/AppQrCode.vue')
const qrComponent = shallowRef(null)

const userStore = useUserStore()

const isLoading = ref(false)
const isEnabled = ref(false)
const statusMessage = ref('')
const actionError = ref('')

const isSettingUp = ref(false)
const setupData = ref(null)
const confirmCode = ref('')
const isConfirming = ref(false)
const confirmError = ref('')
const recoveryCodes = ref([])

const isDisabling = ref(false)
const showDisableForm = ref(false)
const disableCode = ref('')
const disablePassword = ref('')
const disableError = ref('')

const copyFeedback = ref('')

const statusLabel = computed(() => (isEnabled.value ? 'Включена' : 'Отключена'))
const email = computed(() => userStore.user?.email || '')

const normalizeStatus = (payload) => {
    const source = payload?.two_factor || payload?.status || payload || {}
    const enabledCandidate =
        source.enabled ??
        source.is_enabled ??
        source.isEnabled ??
        source.two_factor_enabled ??
        source.twoFactorEnabled ??
        source.confirmed ??
        source.is_confirmed ??
        source.active
    return Boolean(enabledCandidate)
}

const buildOtpauthUri = (secret) => {
    if (!secret) return ''
    const label = encodeURIComponent(`KiberOne:${email.value || 'account'}`)
    return `otpauth://totp/${label}?secret=${encodeURIComponent(secret)}&issuer=KiberOne`
}

const loadStatus = async () => {
    isLoading.value = true
    actionError.value = ''
    try {
        const response = await api.get(apiConfig.twoFactorStatus, { suppressErrorModal: true })
        const data = unwrapApiData(response, {})
        isEnabled.value = normalizeStatus(data)
    } catch (error) {
        actionError.value = getApiErrorMessage(
            error,
            'Не удалось загрузить статус двухфакторной аутентификации.'
        )
    } finally {
        isLoading.value = false
    }
}

const loadQrComponent = async () => {
    const loader = Object.values(qrModules)[0]
    if (!loader) return
    try {
        const module = await loader()
        qrComponent.value = module?.default || null
    } catch {
        qrComponent.value = null
    }
}

const startSetup = async () => {
    if (isSettingUp.value) return
    isSettingUp.value = true
    actionError.value = ''
    statusMessage.value = ''
    confirmError.value = ''
    recoveryCodes.value = []
    try {
        const response = await api.post(apiConfig.twoFactorSetup, {}, { suppressErrorModal: true })
        const data = unwrapApiData(response, {}) || {}
        const secret = data.secret || data.totp_secret || data.totpSecret || ''
        const otpauthUri =
            data.otpauth_uri ||
            data.otpauth_url ||
            data.provisioning_uri ||
            data.uri ||
            buildOtpauthUri(secret)
        setupData.value = {
            secret,
            otpauthUri,
            qrImage: data.qr_code || data.qr || data.qr_image || '',
            manualEntry: data.manual_entry || ''
        }
        confirmCode.value = ''
    } catch (error) {
        actionError.value = getApiErrorMessage(error, 'Не удалось запустить подключение 2FA.')
    } finally {
        isSettingUp.value = false
    }
}

const confirmSetup = async () => {
    if (isConfirming.value) return
    const code = String(confirmCode.value || '').trim()
    if (!/^\d{6}$/.test(code)) {
        confirmError.value = 'Введите 6-значный код из приложения-аутентификатора.'
        return
    }
    isConfirming.value = true
    confirmError.value = ''
    actionError.value = ''
    try {
        const response = await api.post(
            apiConfig.twoFactorConfirm,
            { code },
            { suppressErrorModal: true }
        )
        const data = unwrapApiData(response, {}) || {}
        const codes = data.recovery_codes || data.recoveryCodes || data.codes || []
        recoveryCodes.value = Array.isArray(codes) ? codes.map(String) : []
        isEnabled.value = true
        setupData.value = null
        confirmCode.value = ''
        statusMessage.value = 'Двухфакторная аутентификация включена.'
    } catch (error) {
        confirmError.value = getApiErrorMessage(
            error,
            'Не удалось подтвердить код. Проверьте код и время на устройстве.'
        )
    } finally {
        isConfirming.value = false
    }
}

const enableDisableForm = () => {
    showDisableForm.value = true
    disableCode.value = ''
    disablePassword.value = ''
    disableError.value = ''
    actionError.value = ''
}

const cancelDisable = () => {
    showDisableForm.value = false
    disableCode.value = ''
    disablePassword.value = ''
    disableError.value = ''
}

const disableTwoFactor = async () => {
    if (isDisabling.value) return
    const code = String(disableCode.value || '').trim()
    const password = String(disablePassword.value || '')
    if (!code) {
        disableError.value = 'Введите код из приложения-аутентификатора или резервный код.'
        return
    }
    if (!password) {
        disableError.value = 'Введите текущий пароль для отключения двухфакторной аутентификации.'
        return
    }
    isDisabling.value = true
    disableError.value = ''
    actionError.value = ''
    try {
        const payload = { code, password }
        await api.post(apiConfig.twoFactorDisable, payload, { suppressErrorModal: true })
        isEnabled.value = false
        setupData.value = null
        recoveryCodes.value = []
        showDisableForm.value = false
        disableCode.value = ''
        disablePassword.value = ''
        statusMessage.value = 'Двухфакторная аутентификация отключена.'
    } catch (error) {
        disableError.value = getApiErrorMessage(
            error,
            'Не удалось отключить двухфакторную аутентификацию.'
        )
    } finally {
        isDisabling.value = false
    }
}

const copyText = async (value, label = 'Скопировано') => {
    if (!value) return
    const copied = await copyToClipboard(value)
    const message = copied ? label : 'Не удалось скопировать. Скопируйте значение вручную.'
    copyFeedback.value = message
    setTimeout(() => {
        if (copyFeedback.value === message) copyFeedback.value = ''
    }, 2500)
}

const copyRecoveryCodes = () => {
    if (recoveryCodes.value.length === 0) return
    void copyText(recoveryCodes.value.join('\n'), 'Резервные коды скопированы')
}

onMounted(() => {
    void loadStatus()
    void loadQrComponent()
})
</script>

<template>
    <section class="two-factor-panel f fdc g12" aria-labelledby="two-factor-title">
        <header class="two-factor-header f fjcsb faic g12 fw-w">
            <div class="f fdc g6">
                <h3 id="two-factor-title" class="two-factor-title">Двухфакторная аутентификация</h3>
                <p class="two-factor-subtitle">
                    Дополнительная защита входа с помощью приложения-аутентификатора (TOTP).
                </p>
            </div>
            <AppBadge :variant="isEnabled ? 'success' : 'default'" class="two-factor-status">
                {{ isLoading ? 'Загрузка...' : statusLabel }}
            </AppBadge>
        </header>

        <div v-if="actionError" class="two-factor-alert two-factor-alert--error" role="alert">
            {{ actionError }}
        </div>
        <div v-if="statusMessage" class="two-factor-alert two-factor-alert--success" role="status">
            {{ statusMessage }}
        </div>
        <div v-if="copyFeedback" class="two-factor-alert" role="status" aria-live="polite">
            {{ copyFeedback }}
        </div>

        <div v-if="isLoading" class="f fdc g12">
            <AppLoading text="Проверяем статус 2FA..." />
        </div>

        <template v-else>
            <div v-if="!isEnabled && !setupData" class="f fdc g12">
                <p class="two-factor-text">
                    Двухфакторная аутентификация отключена. Подключите её, чтобы при входе
                    требовался 6-значный код из приложения-аутентификатора.
                </p>
                <div class="f faic g12 fw-w">
                    <AppButton
                        variant="primary"
                        class="h-44 px-24"
                        :loading="isSettingUp"
                        @click="startSetup"
                    >
                        Подключить 2FA
                    </AppButton>
                </div>
            </div>

            <div v-if="setupData" class="two-factor-setup f fdc g12">
                <h4 class="two-factor-step-title">Шаг 1. Добавьте аккаунт в приложение</h4>
                <p class="two-factor-text">
                    Отсканируйте QR-код или введите секретный ключ вручную в приложении Google
                    Authenticator, Authy или аналоге.
                </p>

                <div class="two-factor-qr-row f faic g24 fw-w">
                    <div v-if="qrComponent" class="two-factor-qr f faic fjcc">
                        <component
                            :is="qrComponent"
                            :value="setupData.otpauthUri"
                            label="QR-код для подключения двухфакторной аутентификации"
                        />
                    </div>
                    <img
                        v-else-if="setupData.qrImage"
                        :src="setupData.qrImage"
                        alt="QR-код для подключения двухфакторной аутентификации"
                        class="two-factor-qr-image"
                    />
                    <div class="f fdc g6 min-w-0">
                        <span class="two-factor-label">Секретный ключ</span>
                        <code class="two-factor-code">{{ setupData.secret || '—' }}</code>
                        <span v-if="setupData.otpauthUri" class="two-factor-label"
                            >Ссылка otpauth://</span
                        >
                        <code
                            v-if="setupData.otpauthUri"
                            class="two-factor-code two-factor-code--wrap"
                        >
                            {{ setupData.otpauthUri }}
                        </code>
                        <div class="f faic g12 fw-w">
                            <AppButton
                                v-if="setupData.secret"
                                variant="secondary"
                                class="h-36 px-12 f-s-13"
                                @click="copyText(setupData.secret, 'Секретный ключ скопирован')"
                            >
                                Копировать ключ
                            </AppButton>
                            <AppButton
                                v-if="setupData.otpauthUri"
                                variant="outline"
                                class="h-36 px-12 f-s-13"
                                @click="
                                    copyText(setupData.otpauthUri, 'Ссылка otpauth:// скопирована')
                                "
                            >
                                Копировать ссылку
                            </AppButton>
                        </div>
                    </div>
                </div>

                <AppForm class="two-factor-form f fdc g12" @submit="confirmSetup">
                    <h4 class="two-factor-step-title">Шаг 2. Подтвердите код</h4>
                    <AppInput
                        id="two-factor-confirm-code"
                        v-model="confirmCode"
                        name="totp_code"
                        label="6-значный код из приложения"
                        placeholder="000000"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        :maxlength="6"
                        :error="confirmError"
                        :disabled="isConfirming"
                        required
                    />
                    <div class="f faic g12 fw-w">
                        <AppButton
                            type="submit"
                            variant="primary"
                            class="h-44 px-24"
                            :loading="isConfirming"
                            :disabled="isConfirming"
                        >
                            Подтвердить и включить
                        </AppButton>
                        <AppButton
                            variant="outline"
                            class="h-44 px-24"
                            :disabled="isConfirming"
                            @click="setupData = null"
                        >
                            Отмена
                        </AppButton>
                    </div>
                </AppForm>
            </div>

            <div
                v-if="recoveryCodes.length > 0"
                class="two-factor-recovery f fdc g12"
                role="region"
                aria-labelledby="two-factor-recovery-title"
            >
                <h4 id="two-factor-recovery-title" class="two-factor-step-title">
                    Резервные коды доступа
                </h4>
                <p class="two-factor-text">
                    Сохраните эти коды в безопасном месте. Они показываются один раз и используются,
                    если нет доступа к приложению-аутентификатору.
                </p>
                <ul class="two-factor-codes-list f fw g6">
                    <li v-for="code in recoveryCodes" :key="code" class="two-factor-recovery-code">
                        {{ code }}
                    </li>
                </ul>
                <div class="f faic g12 fw-w">
                    <AppButton variant="secondary" class="h-40 px-16" @click="copyRecoveryCodes">
                        Копировать все коды
                    </AppButton>
                    <AppButton variant="outline" class="h-40 px-16" @click="recoveryCodes = []">
                        Скрыть коды
                    </AppButton>
                </div>
            </div>

            <div v-if="isEnabled && !setupData" class="two-factor-disable f fdc g12">
                <p class="two-factor-text">
                    Двухфакторная аутентификация активна. Для отключения потребуется код из
                    приложения или резервный код.
                </p>
                <div v-if="!showDisableForm" class="f faic g12 fw-w">
                    <AppButton variant="danger" class="h-44 px-24" @click="enableDisableForm">
                        Отключить 2FA
                    </AppButton>
                </div>
                <AppForm v-else class="two-factor-form f fdc g12" @submit="disableTwoFactor">
                    <AppInput
                        id="two-factor-disable-code"
                        v-model="disableCode"
                        name="totp_code"
                        label="Код из приложения или резервный код"
                        placeholder="000000"
                        autocomplete="one-time-code"
                        :error="disableError"
                        :disabled="isDisabling"
                        required
                    />
                    <AppInput
                        id="two-factor-disable-password"
                        v-model="disablePassword"
                        type="password"
                        name="password"
                        label="Текущий пароль"
                        placeholder="Текущий пароль"
                        autocomplete="current-password"
                        :disabled="isDisabling"
                        required
                    />
                    <div class="f faic g12 fw-w">
                        <AppButton
                            type="submit"
                            variant="danger"
                            class="h-44 px-24"
                            :loading="isDisabling"
                            :disabled="isDisabling"
                        >
                            Подтвердить отключение
                        </AppButton>
                        <AppButton
                            variant="outline"
                            class="h-44 px-24"
                            :disabled="isDisabling"
                            @click="cancelDisable"
                        >
                            Отмена
                        </AppButton>
                    </div>
                </AppForm>
            </div>
        </template>
    </section>
</template>

<style scoped>
.two-factor-panel {
    padding: var(--padding-12) var(--padding-14);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.two-factor-title {
    margin: 0;
    font-size: var(--font-size-13);
    font-weight: 700;
    color: var(--interactive-color);
}

.two-factor-subtitle,
.two-factor-text {
    margin: 0;
    font-size: var(--font-size-12);
    color: var(--blue__white-mutted-7);
    line-height: 1.4;
}

.two-factor-step-title {
    margin: 0;
    font-size: var(--font-size-13);
    font-weight: 700;
    color: var(--interactive-color);
}

.two-factor-alert {
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    color: var(--interactive-color);
    font-size: var(--font-size-12);
}

.two-factor-alert--error {
    background: var(--surface-selected);
    color: var(--status-danger-text);
}

.two-factor-alert--success {
    background: var(--surface-selected);
    color: var(--status-success-text);
}

.two-factor-qr-row {
    align-items: flex-start;
}

.two-factor-qr {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.two-factor-qr-image {
    width: 200px;
    height: 200px;
    border-radius: var(--ui-radius);
    background: var(--white);
    object-fit: contain;
}

.two-factor-label {
    font-size: var(--font-size-10);
    font-weight: 700;
    color: var(--blue__white-mutted-6);
    text-transform: uppercase;
}

.two-factor-code {
    padding: var(--padding-6) var(--padding-10);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    color: var(--interactive-color);
    font-family: monospace;
    font-size: var(--font-size-12);
    overflow-wrap: anywhere;
}

.two-factor-code--wrap {
    max-width: 100%;
}

.two-factor-codes-list {
    margin: 0;
    padding: 0;
    list-style: none;
}

.two-factor-recovery-code {
    padding: var(--padding-6) var(--padding-10);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    color: var(--interactive-color);
    font-family: monospace;
    font-size: var(--font-size-12);
}

@media (prefers-reduced-motion: reduce) {
    .two-factor-panel * {
        transition: none !important;
        animation: none !important;
    }
}
</style>
