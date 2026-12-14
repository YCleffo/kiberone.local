import { computed, ref, watch, nextTick } from 'vue'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import ProfileEditorCore from '@/features/profile/components/ProfileEditorCore.vue'

export const FIELD_TRANSLATIONS = {
    first_name: 'Имени',
    last_name: 'Фамилии',
    avatar: 'Аватарки',
    email: 'Электронной почты',
    password: 'Пароля',
    birthdate: 'Даты рождения'
}

export const FIELD_TRANSLATION_PLACEHOLDERS = {
    first_name: 'Имя',
    last_name: 'Фамилия',
    avatar: 'Аватарка',
    email: 'Электронная почта',
    password: 'Пароль',
    birthdate: 'Дата рождения'
}

export function formatBirthdateRu(birthdate) {
    if (!birthdate) return ''
    const date = new Date(birthdate)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleDateString('ru-RU', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    })
}

export function useUserProfileState(options = {}) {
    const userStore = options.userStore || useUserStore()
    const modalStore = options.modalStore || useModalStore()

    const error = ref(null)
    const selectedField = ref(null)
    const fieldLabel = ref('')
    const fieldLabelPlaceholder = ref('')

    const inlineEditField = ref(null)
    const inlineEditValue = ref('')

    const first_name = computed(() => userStore.user?.first_name || '')
    const last_name = computed(() => userStore.user?.last_name || '')
    const avatars = computed(() => userStore.user?.avatar || '')
    const email = computed(() => userStore.user?.email || '')
    const birthdate = computed(() => userStore.user?.birthdate || null)
    const role = computed(() => userStore.user?.role || '')
    const userGroups = computed(() => userStore.user?.admin_groups || [])
    const lastVisit = computed(() => userStore.user?.last_visit || null)
    const isOnline = computed(() => Boolean(userStore.user?.online))

    const formattedDateRu = computed(() => formatBirthdateRu(birthdate.value))

    watch(
        () => modalStore.isModalVisible,
        (visible) => {
            if (!visible) {
                selectedField.value = null
            }
        }
    )

    const openFieldEditor = (field, value, editorOptions = {}) => {
        selectedField.value = field
        fieldLabel.value = FIELD_TRANSLATIONS[field] || field
        fieldLabelPlaceholder.value = FIELD_TRANSLATION_PLACEHOLDERS[field] || field

        let btnVisibleVal = true
        if (field === 'email') {
            btnVisibleVal = false
        }

        const initialValue = field === 'birthdate' ? birthdate.value : value

        modalStore.openModal('Редактирование ' + fieldLabel.value, ProfileEditorCore, {
            selectedField: field,
            fieldLabel: fieldLabel.value,
            fieldLabelPlaceholder: fieldLabelPlaceholder.value,
            initialValue,
            btnVisible: btnVisibleVal,
            ...editorOptions
        })
    }

    const startInlineEdit = (field, value) => {
        inlineEditField.value = field
        inlineEditValue.value = value
        nextTick(() => {
            const input = document.getElementById(`inline-input-${field}`)
            if (input) {
                input.focus()
                if (typeof input.select === 'function') {
                    input.select()
                }
            }
        })
    }

    const cancelInlineEdit = () => {
        inlineEditField.value = null
        inlineEditValue.value = ''
    }

    return {
        error,
        selectedField,
        fieldLabel,
        fieldLabelPlaceholder,
        inlineEditField,
        inlineEditValue,
        first_name,
        last_name,
        avatars,
        email,
        birthdate,
        role,
        userGroups,
        lastVisit,
        isOnline,
        formattedDateRu,
        fieldTranslations: FIELD_TRANSLATIONS,
        fieldTranslationPlaceholders: FIELD_TRANSLATION_PLACEHOLDERS,
        openFieldEditor,
        selectFieldToEdit: openFieldEditor,
        startInlineEdit,
        cancelInlineEdit
    }
}
