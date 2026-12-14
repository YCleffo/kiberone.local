import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ChatHeader from '@/features/chat/components/ChatHeader.vue'
import {
    createErrorModalStoreMock,
    createModalStoreMock,
    createRouterMock,
    createSuccessModalStoreMock
} from '@/tests/helpers'

const mocks = {
    chatStore: {
        currentChat: { id: 5, type: 'dialog', name: 'Companion Name', icon: '' },
        messages: [],
        usersLastVisit: {
            12: { is_online: true }
        },
        companionId: '12',
        resetSelection: vi.fn()
    },
    chatNotificationSettingsStore: {
        getStatusLabel: vi.fn(() => 'Включены')
    },
    globalAudioStore: {
        setTeleportTarget: vi.fn()
    }
}

vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => mocks.chatStore
}))
vi.mock('@/app/stores/interface/modalStore.js', () => ({
    useModalStore: () => createModalStoreMock()
}))

vi.mock('@/app/stores/interface/successModalStore.js', () => ({
    useSuccessModalStore: () => createSuccessModalStoreMock()
}))

vi.mock('@/app/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => createErrorModalStoreMock()
}))

vi.mock('@/features/chat/stores/chatNotificationSettingsStore.js', () => ({
    useChatNotificationSettingsStore: () => mocks.chatNotificationSettingsStore
}))

vi.mock('@/features/chat/stores/chatGlobalAudioStore.js', () => ({
    useChatGlobalAudioStore: () => mocks.globalAudioStore
}))

vi.mock('vue-router', () => ({
    useRouter: () => createRouterMock()
}))

describe('ChatHeader.vue', () => {
    it('renders chat name and online status without call actions', () => {
        const wrapper = mount(ChatHeader, {
            props: {
                isMobileTrue: false,
                isSearchVisible: false,
                searchQuery: '',
                searchStatusText: '',
                searchResultsCount: 0
            },
            global: {
                stubs: {
                    AppIcon: { template: '<i />' },
                    AvatarImage: { template: '<span />' }
                }
            }
        })

        expect(wrapper.text()).toContain('Companion Name')
        expect(wrapper.text()).toContain('В сети')

        expect(wrapper.findAll('.chat__call__btn').length).toBe(0)
    })
})
