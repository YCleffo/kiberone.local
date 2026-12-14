import { mount } from '@vue/test-utils'
import { describe, expect, it, vi, beforeEach } from 'vitest'
import ChatForm from '@/features/chat/forms/ChatForm.vue'
import { createErrorModalStoreMock, createModalStoreMock } from '@/tests/helpers'

const mockPush = vi.fn()
vi.mock('vue-router', async (importOriginal) => {
    const actual = await importOriginal()
    return {
        ...actual,
        useRouter: () => ({
            push: mockPush,
            replace: vi.fn(),
            currentRoute: { value: { params: {} } }
        })
    }
})

const mockModalStore = createModalStoreMock()
const mockErrorModalStore = createErrorModalStoreMock()

let mockIsGroupAdd = 0
let mockStudents = []
let mockChats = []
const mockSetCurrentChat = vi.fn()
const mockAddChat = vi.fn()
const mockLoadStudents = vi.fn()

vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => ({
        get IsGroupAdd() {
            return mockIsGroupAdd
        },
        get students() {
            return mockStudents
        },
        get chats() {
            return mockChats
        },
        isLoadingUsers: false,
        loadStudents: mockLoadStudents,
        setCurrentChat: mockSetCurrentChat,
        addChat: mockAddChat
    })
}))

vi.mock('@/app/stores/interface/modalStore.js', () => ({
    useModalStore: () => mockModalStore
}))

vi.mock('@/app/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => mockErrorModalStore
}))

vi.mock('@/shared/lib/composables/useFormSafety.js', () => ({
    useFormSafety: vi.fn()
}))

describe('ChatForm.vue tests', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        mockIsGroupAdd = 0
        mockStudents = [
            {
                id: 10,
                first_name: 'Анна',
                last_name: 'Смирнова',
                email: 'anna@kiberone.com',
                chat_role: 'student',
                avatar: null
            },
            {
                id: 20,
                first_name: 'Борис',
                last_name: 'Иванов',
                email: 'boris@kiberone.com',
                chat_role: 'teacher',
                avatar: null
            }
        ]
        mockChats = []
    })

    it('in direct mode (IsGroupAdd = 0): no radio buttons, no checkboxes, clicking row creates draft and routes', async () => {
        mockIsGroupAdd = 0
        const wrapper = mount(ChatForm, {
            global: {
                stubs: {
                    AvatarImage: { template: '<div class="stub-avatar"></div>' },
                    AppCheckbox: true
                }
            }
        })

        // No radio group
        expect(wrapper.find('.users-filter-row').exists()).toBe(false)
        expect(wrapper.findAll('input[type="radio"]')).toHaveLength(0)

        // Search input exists
        const searchInput = wrapper.find('input[type="search"]')
        expect(searchInput.exists()).toBe(true)

        // No checkboxes rendered in direct mode
        expect(wrapper.findAllComponents({ name: 'AppCheckbox' })).toHaveLength(0)

        // Bottom wizard action buttons should not be rendered in direct mode
        expect(wrapper.find('.wizard-actions').exists()).toBe(false)

        // Click on Anna Smirnova
        const userRows = wrapper.findAll('.groups__checkbox__item')
        expect(userRows).toHaveLength(2)

        await userRows[0].trigger('click')

        // Should set draft chat
        expect(mockSetCurrentChat).toHaveBeenCalledTimes(1)
        const draftChatArg = mockSetCurrentChat.mock.calls[0][0]
        expect(draftChatArg.id).toBe('draft_10')
        expect(draftChatArg.is_draft).toBe(true)
        expect(draftChatArg.companion.id).toBe(10)
        expect(draftChatArg.name).toBe('Анна Смирнова')

        // Should navigate to draft chat
        expect(mockPush).toHaveBeenCalledWith({
            name: 'chat',
            params: { chatId: 'draft_10' }
        })

        // Should close modal
        expect(mockModalStore.closeModal).toHaveBeenCalledTimes(1)
    })

    it('in direct mode: if existing dialog exists, routes to existing chat', async () => {
        mockIsGroupAdd = 0
        mockChats = [
            {
                id: 77,
                type: 'dialog',
                name: 'Анна Смирнова',
                companion_id: 10
            }
        ]

        const wrapper = mount(ChatForm, {
            global: {
                stubs: {
                    AvatarImage: true,
                    AppCheckbox: true
                }
            }
        })

        const userRows = wrapper.findAll('.groups__checkbox__item')
        await userRows[0].trigger('click')

        // Should navigate to existing chat 77 and set current chat
        expect(mockSetCurrentChat).toHaveBeenCalledWith(mockChats[0])
        expect(mockPush).toHaveBeenCalledWith({
            name: 'chat',
            params: { chatId: '77' }
        })
        expect(mockModalStore.closeModal).toHaveBeenCalledTimes(1)
    })

    it('in group mode (IsGroupAdd = 1): renders checkboxes and allows multi-selection', async () => {
        mockIsGroupAdd = 1
        const wrapper = mount(ChatForm, {
            global: {
                stubs: {
                    AvatarImage: true,
                    AppCheckbox: {
                        props: ['modelValue'],
                        template: '<div class="stub-checkbox" :data-checked="modelValue"></div>'
                    }
                }
            }
        })

        // Checkboxes should exist
        const checkboxes = wrapper.findAll('.stub-checkbox')
        expect(checkboxes).toHaveLength(2)

        // Wizard actions should exist
        const wizardActions = wrapper.find('.wizard-actions')
        expect(wizardActions.exists()).toBe(true)

        // Button "Далее" should be disabled initially
        const nextButton = wizardActions.find('button[type="submit"]')
        expect(nextButton.attributes('disabled')).toBeDefined()

        // Select first user
        const userRows = wrapper.findAll('.groups__checkbox__item')
        await userRows[0].trigger('click')

        // Next button should now be enabled
        expect(nextButton.attributes('disabled')).toBeUndefined()
        expect(nextButton.text()).toContain('Далее (1)')
    })
})
