import { describe, it, expect, vi } from 'vitest'
import { ref, reactive, nextTick } from 'vue'
import {
    formatBirthdateRu,
    useUserProfileState,
    FIELD_TRANSLATIONS,
    FIELD_TRANSLATION_PLACEHOLDERS
} from '@/features/profile/composables/useUserProfileState.js'

describe('useUserProfileState and formatBirthdateRu', () => {
    describe('formatBirthdateRu', () => {
        it('returns empty string for null, undefined, or empty values', () => {
            expect(formatBirthdateRu(null)).toBe('')
            expect(formatBirthdateRu(undefined)).toBe('')
            expect(formatBirthdateRu('')).toBe('')
        })

        it('returns empty string for invalid date values', () => {
            expect(formatBirthdateRu('not-a-date')).toBe('')
        })

        it('formats ISO date strings correctly into Russian format', () => {
            const formatted = formatBirthdateRu('2010-05-15')
            expect(formatted).toContain('2010')
            expect(formatted).toContain('15')
        })
    })

    describe('useUserProfileState', () => {
        it('exposes computed properties from userStore', () => {
            const userStore = reactive({
                user: {
                    id: 1,
                    first_name: 'Анна',
                    last_name: 'Смирнова',
                    email: 'anna@kiber.one',
                    birthdate: '2005-10-20',
                    avatar: '/path/avatar.png',
                    role: 'ADMIN',
                    online: true,
                    admin_groups: [{ id: 10, name: 'Group 1' }],
                    last_visit: '2026-09-08'
                }
            })

            const modalStore = reactive({
                isModalVisible: false,
                openModal: vi.fn(),
                closeModal: vi.fn()
            })

            const profileState = useUserProfileState({ userStore, modalStore })

            expect(profileState.first_name.value).toBe('Анна')
            expect(profileState.last_name.value).toBe('Смирнова')
            expect(profileState.email.value).toBe('anna@kiber.one')
            expect(profileState.role.value).toBe('ADMIN')
            expect(profileState.userGroups.value.length).toBe(1)
            expect(profileState.isOnline.value).toBe(true)
            expect(profileState.formattedDateRu.value).toContain('2005')
            expect(profileState.fieldTranslations).toEqual(FIELD_TRANSLATIONS)
            expect(profileState.fieldTranslationPlaceholders).toEqual(
                FIELD_TRANSLATION_PLACEHOLDERS
            )
        })

        it('openFieldEditor configures modalStore and selectedField', () => {
            const userStore = reactive({
                user: {
                    first_name: 'Анна',
                    email: 'anna@kiber.one',
                    birthdate: '2005-10-20'
                }
            })

            const modalStore = reactive({
                isModalVisible: true,
                openModal: vi.fn()
            })

            const { openFieldEditor, selectedField, fieldLabel, fieldLabelPlaceholder } =
                useUserProfileState({ userStore, modalStore })

            openFieldEditor('first_name', 'Анна', { customProp: 123 })

            expect(selectedField.value).toBe('first_name')
            expect(fieldLabel.value).toBe('Имени')
            expect(fieldLabelPlaceholder.value).toBe('Имя')
            expect(modalStore.openModal).toHaveBeenCalled()
            const callArgs = modalStore.openModal.mock.calls[0]
            expect(callArgs[0]).toBe('Редактирование Имени')
            expect(callArgs[2].selectedField).toBe('first_name')
            expect(callArgs[2].initialValue).toBe('Анна')
            expect(callArgs[2].customProp).toBe(123)
        })

        it('resets selectedField when modal is closed', async () => {
            const userStore = reactive({ user: {} })
            const isModalVisible = ref(true)
            const modalStore = reactive({
                isModalVisible,
                openModal: vi.fn()
            })

            const { selectedField, openFieldEditor } = useUserProfileState({
                userStore,
                modalStore
            })
            openFieldEditor('email', 'test@example.com')
            expect(selectedField.value).toBe('email')

            isModalVisible.value = false
            await nextTick()

            expect(selectedField.value).toBeNull()
        })

        it('manages inline editing state with startInlineEdit and cancelInlineEdit', () => {
            const userStore = reactive({ user: {} })
            const modalStore = reactive({ isModalVisible: false })

            const { inlineEditField, inlineEditValue, startInlineEdit, cancelInlineEdit } =
                useUserProfileState({ userStore, modalStore })

            expect(inlineEditField.value).toBeNull()
            expect(inlineEditValue.value).toBe('')

            startInlineEdit('first_name', 'Иван')
            expect(inlineEditField.value).toBe('first_name')
            expect(inlineEditValue.value).toBe('Иван')

            cancelInlineEdit()
            expect(inlineEditField.value).toBeNull()
            expect(inlineEditValue.value).toBe('')
        })
    })
})
