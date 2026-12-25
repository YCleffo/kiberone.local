import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ChatHeader from '@/features/chat/components/ChatHeader.vue'
import {
    createErrorModalStoreMock,
    createModalStoreMock,
    createRouterMock,
    createToastStoreMock
} from '@/tests/helpers'

const mocks = {
    chatStore: {
        currentChat: { id: 5, type: 'dialog', name: 'Companion Name', icon: '' },
        messages: [],
        parkedSelection: [],
        get getSelectedMessages() {
            return [...this.messages.filter((message) => message.isSelected), ...this.parkedSelection]
        },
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
vi.mock('@/features/chat/stores/callStore.js', () => ({
    useCallStore: () => ({ busy: false, call: null, start: vi.fn() })
}))
vi.mock('@/shared/stores/interface/modalStore.js', () => ({
    useModalStore: () => createModalStoreMock()
}))

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
    useToastStore: () => createToastStoreMock()
}))

vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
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
    it('uses a cross to remove selection and keeps back navigation separate', async () => {
        mocks.chatStore.messages = [{ id: 1, isSelected: true }]
        const wrapper = mount(ChatHeader, { props: { isMobileTrue: true } })
        const reset = wrapper.get('[aria-label="Снять выделение сообщений"]')
        expect(reset.get('use').attributes('href')).toBe('#icon-cross')
        expect(wrapper.findAll('use').some((icon) => icon.attributes('href') === '#icon-back-arrow')).toBe(true)
        await reset.trigger('click')
        expect(mocks.chatStore.resetSelection).toHaveBeenCalledOnce()
        wrapper.unmount()
        mocks.chatStore.messages = []
    })

    it('keeps selection actions visible for messages outside the current history page', () => {
        mocks.chatStore.messages = []
        mocks.chatStore.parkedSelection = [{ id: 8, isSelected: true }, { id: 9, isSelected: true }]
        const wrapper = mount(ChatHeader, { props: { isMobileTrue: false } })
        try {
            expect(wrapper.get('[aria-label="Снять выделение сообщений"]').text()).toContain('2')
            expect(wrapper.get('[aria-label="Удалить выбранные сообщения"]').exists()).toBe(true)
        } finally {
            wrapper.unmount()
            mocks.chatStore.parkedSelection = []
        }
    })

    it('renders chat name and online status', () => {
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
                    AppIcon: { template: '<i />' }
                }
            }
        })

        expect(wrapper.text()).toContain('Companion Name')
        expect(wrapper.text()).toContain('В сети')
    })
})
