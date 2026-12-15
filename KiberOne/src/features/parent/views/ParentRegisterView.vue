<script setup>
import { onMounted, ref, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'

const errorModalStore = useErrorModalStore()

const linkOptions = [
    { value: 'code', label: 'По коду' },
    { value: 'search', label: 'Найти по ФИО' },
    { value: 'skip', label: 'Пропустить' }
]

const form = ref({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    password: '',
    inviteCode: '',
    childNameHint: ''
})

const confirmPassword = ref('')
const isPendingScreen = ref(false)
const linkMethod = ref('code') // 'code', 'search', 'skip'
const searchQuery = ref('')

const { isDirty: isParentRegisterDirty, resetDirty: resetParentRegisterDirty } = useDirtySnapshot(
    () => ({
        form: form.value,
        confirmPassword: confirmPassword.value,
        linkMethod: linkMethod.value,
        searchQuery: searchQuery.value
    })
)
useFormSafety(isParentRegisterDirty)

const searchResults = ref([])
const selectedStudent = ref(null)
const isSearching = ref(false)
const isSubmitting = ref(false)

const captchaToken = ref('')
const captchaQuestion = ref('')
const captchaAnswer = ref('')
const captchaError = ref('')
const captchaAnswerError = ref('')
const isCaptchaLoading = ref(false)
const website = ref('')

watch(captchaAnswer, (value) => {
    if (String(value ?? '').trim() !== '' && captchaAnswerError.value) {
        captchaAnswerError.value = ''
    }
})

const fetchCaptcha = async () => {
    isCaptchaLoading.value = true
    captchaError.value = ''
    try {
        const { data } = await api.get(apiConfig.parentCaptcha, {
            suppressErrorModal: true
        })
        const payload = data?.data || data
        const token = payload?.captcha_token || payload?.captchaToken || data?.captcha_token || ''
        const question = payload?.question || data?.question || ''
        if (!token || !question) {
            throw new Error('Некорректный ответ сервера капчи')
        }
        captchaToken.value = token
        captchaQuestion.value = question
        captchaAnswer.value = ''
        captchaAnswerError.value = ''
    } catch {
        captchaToken.value = ''
        captchaQuestion.value = ''
        captchaError.value = 'Не удалось загрузить защитный вопрос. Попробуйте ещё раз.'
    } finally {
        isCaptchaLoading.value = false
    }
}

const resetCaptchaAttempt = async () => {
    captchaAnswer.value = ''
    captchaAnswerError.value = ''
    await fetchCaptcha()
}

const ensureCaptchaAnswer = () => {
    if (!String(captchaAnswer.value ?? '').trim()) {
        captchaAnswerError.value = 'Введите ответ на защитный вопрос'
        return false
    }
    if (!captchaToken.value) {
        captchaError.value = 'Защитный вопрос не загружен. Обновите вопрос.'
        return false
    }
    return true
}

const withCaptcha = (payload) => ({
    ...payload,
    captcha_token: captchaToken.value,
    captcha_answer: String(captchaAnswer.value ?? '').trim(),
    website: website.value
})

onMounted(fetchCaptcha)

const handleSearchChild = async () => {
    if (searchQuery.value.length < 3) {
        errorModalStore.openErrorModal('Введите минимум 3 символа для поиска')
        return
    }
    if (!ensureCaptchaAnswer()) {
        return
    }

    isSearching.value = true
    try {
        const { data } = await api.post(
            apiConfig.parentFindChild,
            withCaptcha({ query: searchQuery.value })
        )
        const payload = data?.data || data
        if (data.success) {
            searchResults.value = payload.results || payload.data || []
            if (searchResults.value.length === 0) {
                errorModalStore.openErrorModal('Ученик не найден')
            }
        } else {
            errorModalStore.openErrorModal(
                payload.message || data.error?.message || 'Ошибка поиска'
            )
        }
    } catch (error) {
        const status = error.response?.status
        const message =
            status === 429
                ? error.response?.data?.error?.message ||
                  'Слишком много запросов. Попробуйте позже.'
                : error.response?.data?.error?.message || 'Ошибка при поиске ученика'
        errorModalStore.openErrorModal(message)
    } finally {
        isSearching.value = false
        await resetCaptchaAttempt()
    }
}

const selectStudent = (student) => {
    selectedStudent.value = student
    form.value.childNameHint = `${student.first_name} ${student.last_name} (Группа: ${student.group || 'Нет'})`
}

const handleRegister = async () => {
    if (form.value.password !== confirmPassword.value) {
        errorModalStore.openErrorModal('Пароли не совпадают')
        return
    }
    if (!ensureCaptchaAnswer()) {
        return
    }
    isSubmitting.value = true
    try {
        // Если выбран поиск, но ученик не выбран, а строка поиска не пустая, можно передать строку поиска как хинт
        if (linkMethod.value === 'search' && !selectedStudent.value && searchQuery.value) {
            form.value.childNameHint = searchQuery.value
        }

        // Очищаем неактуальные поля
        if (linkMethod.value === 'skip') {
            form.value.inviteCode = ''
            form.value.childNameHint = ''
        }
        if (linkMethod.value === 'code') {
            form.value.childNameHint = ''
        }
        if (linkMethod.value === 'search') {
            form.value.inviteCode = ''
        }

        const { data } = await api.post(apiConfig.parentRegister, withCaptcha(form.value))
        const payload = data?.data || data

        if (data.success) {
            resetParentRegisterDirty({
                form: form.value,
                confirmPassword: confirmPassword.value,
                linkMethod: linkMethod.value,
                searchQuery: searchQuery.value
            })
            isPendingScreen.value = true
        } else {
            errorModalStore.openErrorModal(
                payload.message || data.error?.message || 'Ошибка регистрации'
            )
        }
    } catch (error) {
        const status = error.response?.status
        const msg =
            status === 429
                ? error.response?.data?.error?.message ||
                  'Слишком много запросов. Попробуйте позже.'
                : error.response?.data?.error?.message ||
                  error.response?.data?.message ||
                  'Ошибка регистрации'
        errorModalStore.openErrorModal(msg)
    } finally {
        isSubmitting.value = false
        await resetCaptchaAttempt()
    }
}
</script>

<template>
    <div class="parent-scope parent-register-page login f faic fjcc">
        <div v-if="isPendingScreen" class="parent-register-card f fdc faic g24 w-100">
            <div class="parent-register-icon f faic fjcc">
                <AppIcon name="user-check" color="var(--blue__white)" size="64" />
            </div>
            <h2>Заявка принята</h2>
            <p>
                Ваша заявка на регистрацию отправлена. Ожидайте подтверждения администратора. Как
                только ваша заявка будет одобрена, вы получите уведомление и доступ к дневнику
                ребёнка.
            </p>
            <AppButton to="/login" variant="primary" class="w-100 h-55 f faic fjcc">
                Вернуться к входу
            </AppButton>
        </div>

        <form v-else @submit.prevent="handleRegister" class="parent-register-card f fdc g24 w-100">
            <div class="f fdc g6">
                <h2>Регистрация родителя</h2>
                <p class="parent-register-subtitle">
                    Создайте аккаунт и привяжите ребёнка удобным способом.
                </p>
            </div>

            <div class="parent-register-row f g12">
                <AppInput
                    id="parent-first-name"
                    v-model="form.first_name"
                    name="parent_first_name"
                    type="text"
                    placeholder="Имя"
                    autocomplete="given-name"
                    aria-label="Имя родителя"
                    required
                    class="parent-field w-100"
                />
                <AppInput
                    id="parent-last-name"
                    v-model="form.last_name"
                    name="parent_last_name"
                    type="text"
                    placeholder="Фамилия"
                    autocomplete="family-name"
                    aria-label="Фамилия родителя"
                    required
                    class="parent-field w-100"
                />
            </div>

            <div class="parent-register-row f g12">
                <AppInput
                    id="parent-email"
                    v-model="form.email"
                    name="parent_email"
                    type="email"
                    placeholder="Эл. почта"
                    required
                    autocomplete="email"
                    aria-label="Эл. почта родителя"
                    class="parent-field w-100"
                />
                <AppInput
                    id="parent-phone"
                    v-model="form.phone"
                    name="parent_phone"
                    type="tel"
                    placeholder="Телефон"
                    required
                    autocomplete="tel"
                    aria-label="Телефон родителя"
                    class="parent-field w-100"
                />
            </div>

            <AppInput
                id="parent-password"
                v-model="form.password"
                name="parent_password"
                type="password"
                placeholder="***"
                required
                autocomplete="new-password"
                aria-label="Пароль родителя"
                class="parent-field parent-password-field"
            />

            <AppInput
                id="parent-confirm-password"
                v-model="confirmPassword"
                name="parent_confirm_password"
                type="password"
                placeholder="***"
                required
                autocomplete="new-password"
                aria-label="Подтверждение пароля"
                class="parent-field parent-password-field"
            />

            <div class="parent-link-section f fdc g12">
                <h3>Привязка к ученику</h3>
                <AppRadioGroup v-model="linkMethod" :options="linkOptions" />

                <div v-if="linkMethod === 'code'" class="f fdc g12">
                    <AppInput
                        id="parent-invite-code"
                        v-model="form.inviteCode"
                        name="parent_invite_code"
                        type="text"
                        placeholder="Введите код (например, KIB-1234)"
                        autocomplete="off"
                        aria-label="Код привязки ребёнка"
                        class="parent-field"
                    />
                    <p class="parent-register-hint">Код можно запросить у тьютора</p>
                </div>

                <div v-if="linkMethod === 'search'" class="f fdc g12">
                    <div class="parent-register-row f g12">
                        <AppInput
                            id="parent-child-search"
                            v-model="searchQuery"
                            name="parent_child_search"
                            type="search"
                            placeholder="ФИО ребёнка (минимум 3 буквы)"
                            autocomplete="off"
                            aria-label="Поиск ребёнка"
                            class="parent-field w-100"
                            @keyup.enter="handleSearchChild"
                        />
                        <AppButton
                            variant="primary"
                            class="parent-search-btn"
                            @click="handleSearchChild"
                            :disabled="isSearching"
                        >
                            Найти
                        </AppButton>
                    </div>

                    <div v-if="searchResults.length > 0" class="parent-search-results f fdc g6">
                        <div
                            v-for="student in searchResults"
                            :key="student.id"
                            class="parent-student-item f fjcsb faic g12 pointer"
                            :class="{ active: selectedStudent?.id === student.id }"
                            @click="selectStudent(student)"
                        >
                            <span>{{ student.first_name }} {{ student.last_name }}</span>
                            <span>Группа: {{ student.group || '—' }}</span>
                        </div>
                    </div>
                    <div v-if="selectedStudent" class="parent-selected-student">
                        Выбран ученик: {{ selectedStudent.first_name }}
                        {{ selectedStudent.last_name }}
                    </div>
                </div>
            </div>

            <div class="parent-captcha-section f fdc g12">
                <div class="parent-captcha-header f fjcsb faic g12">
                    <h3>Проверка безопасности</h3>
                    <AppButton
                        type="button"
                        variant="secondary"
                        size="sm"
                        aria-label="Обновить вопрос"
                        :disabled="isCaptchaLoading || isSubmitting || isSearching"
                        @click="fetchCaptcha"
                    >
                        Обновить вопрос
                    </AppButton>
                </div>

                <p v-if="isCaptchaLoading" class="parent-captcha-question" role="status">
                    Загрузка вопроса...
                </p>
                <template v-else-if="captchaError">
                    <p class="parent-captcha-error" role="alert">{{ captchaError }}</p>
                    <AppButton
                        type="button"
                        variant="secondary"
                        size="sm"
                        :disabled="isCaptchaLoading"
                        @click="fetchCaptcha"
                    >
                        Повторить
                    </AppButton>
                </template>
                <p v-else class="parent-captcha-question">{{ captchaQuestion }}</p>

                <AppInput
                    id="parent-captcha-answer"
                    v-model="captchaAnswer"
                    name="captcha_answer"
                    type="text"
                    inputmode="numeric"
                    label="Ответ на защитный вопрос"
                    placeholder="Введите ответ"
                    autocomplete="off"
                    required
                    :disabled="isCaptchaLoading || isSubmitting"
                    :error="captchaAnswerError"
                    class="parent-field"
                />

                <input
                    id="parent-honeypot-website"
                    v-model="website"
                    name="website"
                    type="text"
                    tabindex="-1"
                    autocomplete="off"
                    aria-hidden="true"
                    class="parent-honeypot"
                />
            </div>

            <AppButton
                type="submit"
                variant="primary"
                class="w-100 h-55"
                :disabled="isSubmitting || isCaptchaLoading"
            >
                {{ isSubmitting ? 'Отправка...' : 'Зарегистрироваться' }}
            </AppButton>
            <AppButton to="/login" variant="danger" class="f faic fjcc w-100"
                >Уже есть аккаунт? Войти
            </AppButton>
        </form>
    </div>
</template>

<style scoped>
.parent-scope {
    --parent-surface: var(--white__gray);
    --parent-surface-soft: var(--white-mutted-1);
    --parent-surface-muted: var(--white-mutted-2);
    --parent-text: var(--blue__white);
    --parent-text-muted: var(--white-mutted-3);
    --parent-accent: var(--main-color);
    --parent-danger: var(--red);
    --parent-on-accent: var(--white);
    color: var(--parent-text);
}

.parent-register-page {
    min-height: 100dvh;
    padding: var(--padding-24);
}

.parent-register-card {
    background: var(--parent-surface);
    color: var(--parent-text);
    box-shadow: 0 12px 28px var(--black-mutted-1);
    max-width: 620px;
    padding: var(--padding-24);
    border-radius: var(--border-radius-30);
    text-align: center;
}

.parent-register-page form.parent-register-card {
    text-align: left;
}

.parent-register-card > h2,
.parent-register-card .parent-register-icon + h2,
.parent-register-card > p {
    text-align: center;
}

.parent-register-card h2 {
    color: var(--parent-text);
}

.parent-register-card p {
    margin: 0;
    color: var(--parent-text-muted);
    line-height: 1.45;
}

.parent-register-icon {
    width: 88px;
    height: 88px;
    border-radius: var(--border-radius-100, 100px);
    background: var(--parent-surface-soft);
    color: var(--parent-text);
}

.parent-register-subtitle,
.parent-register-hint {
    color: var(--parent-text-muted);
}

.parent-register-row {
    min-width: 0;
}

.parent-field {
    position: relative;
    min-width: 0;
}

.parent-field input {
    width: 100%;
    min-height: 55px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-30);
    outline: none;
    background: var(--surface-raised);
    color: var(--interactive-color);
    font: inherit;
    box-shadow: 0 0 0 2px var(--parent-surface-soft) inset;
    transition:
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        background var(--app-transition-speed) var(--motion-ease-standard);
}

.parent-field input:focus {
    box-shadow: 0 0 0 2px var(--parent-accent) inset;
}

.parent-password-field input {
    padding-right: 58px;
}

.parent-eye-btn {
    position: absolute;
    top: 50%;
    right: 8px;
    width: 42px;
    height: 42px;
    border-radius: var(--border-radius-100, 100px);
    background: var(--parent-surface-soft);
    transform: translateY(-50%);
}

.parent-link-section {
    padding: var(--padding-12);
    border-radius: var(--border-radius-20, 20px);
    background: var(--parent-surface-soft);
}

.parent-link-section h3,
.parent-captcha-header h3 {
    margin: 0;
    color: var(--parent-text);
    font-size: 18px;
}

.parent-captcha-section {
    padding: var(--padding-12);
    border-radius: var(--border-radius-20, 20px);
    background: var(--parent-surface-soft);
}

.parent-captcha-question {
    margin: 0;
    color: var(--parent-text);
    font-weight: 600;
}

.parent-captcha-error {
    margin: 0;
    color: var(--parent-danger);
}

.parent-honeypot {
    position: absolute;
    left: -10000px;
    width: 1px;
    height: 1px;
    overflow: hidden;
    opacity: 0;
    pointer-events: none;
}

.parent-search-btn {
    min-width: 112px;
    min-height: 55px;
}

.parent-search-results {
    max-height: 220px;
    overflow: auto;
    padding-right: var(--padding-6);
}

.parent-student-item {
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-16, 16px);
    background: var(--parent-surface);
    color: var(--parent-text);
    transition:
        background var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.parent-student-item:hover,
.parent-student-item.active {
    background: var(--parent-accent);
    color: var(--parent-on-accent);
}

.parent-selected-student {
    color: var(--parent-text-muted);
    padding: var(--padding-12) var(--padding-12);
    border-radius: var(--border-radius-16, 16px);
    background: var(--parent-surface);
    font-size: 14px;
}

@media (max-width: 768px) {
    .parent-register-page .parent-register-row {
        flex-direction: column;
    }

    .parent-register-page .parent-register-card {
        padding: var(--padding-24);
        border-radius: var(--border-radius-20, 20px);
    }
}
</style>
