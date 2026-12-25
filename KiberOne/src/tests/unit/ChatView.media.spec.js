import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick, ref } from 'vue'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import ChatView from '@/features/chat/components/ChatView.vue'
import { isAudioFileItem, isVideoFileItem } from '@/shared/media/useFileItems.js'

const testDir = dirname(fileURLToPath(import.meta.url))

const mocks = vi.hoisted(() => {
    const message = {
        id: 10,
        chat_id: 5,
        direction: 'from',
        text: '',
        date: '2026-06-20 12:00:00',
        created_at: '2026-06-20 12:00:00',
        attachments: [
            {
                id: 77,
                url: 'https://storage.kiberone.local/media/chat/video.mp4',
                name: 'video.mp4',
                mime: 'video/mp4',
                size: 1024
            }
        ]
    }

    return {
        message,
        chatStore: {
            currentChat: { id: 5, type: 'dialog', name: 'Student chat', icon: '' },
            messages: [message],
            chats: [{ id: 5 }],
            usersLastVisit: {},
            companionId: 12,
            isLoadingMessages: false,
            hasMoreMessages: false,
            hasMoreNewMessages: false,
            replyToMessage: null,
            editingMessage: null,
            getSelectedMessages: [],
            setReplyToMessage: vi.fn(),
            setForwardMessage: vi.fn(),
            setEditingMessage: vi.fn(),
            deleteMessages: vi.fn(() => Promise.resolve({ success: true })),
            loadMessages: vi.fn(() => Promise.resolve(false)),
            searchChatMedia: vi.fn(() => Promise.resolve([])),
            markMessagesAsRead: vi.fn(() => Promise.resolve()),
            setMessageRead: vi.fn(),
            resetSelection: vi.fn(),
            toggleSelection: vi.fn(),
            setDynamicRangeSelection: vi.fn(),
            loadMessageContext: vi.fn(() => Promise.resolve()),
            clearReplyToMessage: vi.fn(),
            resetChat: vi.fn(),
            clearChatHistory: vi.fn(() => Promise.resolve({ success: true })),
            deleteChat: vi.fn(() => Promise.resolve({ success: true })),
            addChatFormIsGroup: vi.fn(),
            retrySendMessage: vi.fn(),
            removeFailedMessage: vi.fn()
        },
        menuStore: {
            showMenu: vi.fn(),
            setMenuWidth: vi.fn()
        },
        modalStore: {
            openModal: vi.fn(),
            closeModal: vi.fn(),
            openPreview: vi.fn()
        },
        errorModalStore: { openErrorModal: vi.fn() },
        toastStore: { addToast: vi.fn() },
        globalAudioStore: {
            setTeleportTarget: vi.fn()
        },
        chatNotificationSettingsStore: {
            getStatusLabel: vi.fn(() => '')
        },
        router: {
            push: vi.fn()
        }
    }
})

vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => mocks.chatStore
}))
vi.mock('@/features/chat/stores/callStore.js', () => ({
    useCallStore: () => ({ busy: false, call: null, start: vi.fn() })
}))

vi.mock('@/shared/ui/navigation/stores/contextMenuStore.js', () => ({
    useContextMenuStore: () => mocks.menuStore
}))

vi.mock('@/shared/stores/interface/modalStore.js', () => ({
    useModalStore: () => mocks.modalStore
}))

vi.mock('@/shared/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => mocks.errorModalStore
}))

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
    useToastStore: () => mocks.toastStore
}))
vi.mock('@/features/chat/stores/chatGlobalAudioStore.js', () => ({
    useChatGlobalAudioStore: () => mocks.globalAudioStore
}))

vi.mock('@/features/chat/stores/chatNotificationSettingsStore.js', () => ({
    useChatNotificationSettingsStore: () => mocks.chatNotificationSettingsStore
}))

vi.mock('vue-router', () => ({
    createRouter: vi.fn(() => ({
        beforeEach: vi.fn(),
        afterEach: vi.fn(),
        push: vi.fn(),
        replace: vi.fn(),
        currentRoute: ref({ name: 'chat' })
    })),
    createWebHistory: vi.fn(),
    useRoute: () => ({ name: 'chat' }),
    useRouter: () => mocks.router
}))

vi.mock('@/shared/lib/composables/useWindowSize.js', () => ({
    useWindowSize: () => ({ width: ref(1280), height: ref(820) })
}))

vi.mock('../MessageInput.vue', () => ({
    default: { template: '<div class="message-input-stub" />' }
}))

vi.mock('@/shared/ui/navigation/menus/ContextMenu.vue', () => ({
    default: { template: '<div />' }
}))

vi.mock('./ForwardModal.vue', () => ({
    default: { template: '<div />' }
}))

vi.mock('@/features/chat/forms/ChatForm.vue', () => ({
    default: { template: '<div />' }
}))

vi.mock('@/features/chat/components/ChatAudioPlayer.vue', () => ({
    default: { template: '<div />' }
}))

const mountChatView = async () => {
    const wrapper = mount(ChatView, {
        global: {
            stubs: {
                ChatForm: true,
                AppIcon: { template: '<i />' },
                ChatAudioPlayer: { template: '<div />' },
                ContextMenu: { template: '<div />' },
                ForwardModal: true,
                MessageInput: { template: '<div class="message-input-stub" />' }
            }
        }
    })
    await nextTick()
    return wrapper
}

describe('ChatView media interactions', () => {
    it('recognizes WebM voice messages as audio even when the server detects a video container', () => {
        const voice = { name: 'Голосовое сообщение.webm', mime: 'video/webm' }
        expect(isAudioFileItem(voice)).toBe(true)
        expect(isVideoFileItem(voice)).toBe(false)
        expect(isVideoFileItem({ name: 'video.webm', mime: 'video/webm' })).toBe(true)
    })
    beforeEach(() => {
        vi.useFakeTimers()
        vi.clearAllMocks()
        window.IntersectionObserver = vi.fn(function IntersectionObserver() {
            return {
                observe: vi.fn(),
                disconnect: vi.fn(),
                unobserve: vi.fn()
            }
        })
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('supports media download, double-click reply, and delayed video hover preview', async () => {
        const wrapper = await mountChatView()
        const tile = wrapper.find('.message-media-tile')
        expect(tile.exists()).toBe(true)

        await tile.trigger('contextmenu')
        const menuItems = mocks.menuStore.showMenu.mock.calls.at(-1)?.[1] || []
        expect(menuItems.map((item) => item.label)).toContain('Скачать')

        await tile.trigger('dblclick')
        expect(mocks.chatStore.setReplyToMessage).toHaveBeenCalledWith(mocks.message)

        const video = tile.find('video').element
        const play = vi.fn(() => Promise.resolve())
        const pause = vi.fn()
        Object.defineProperty(video, 'play', { configurable: true, value: play })
        Object.defineProperty(video, 'pause', { configurable: true, value: pause })

        await tile.trigger('mouseenter')
        vi.advanceTimersByTime(179)
        expect(play).not.toHaveBeenCalled()
        vi.advanceTimersByTime(1)
        expect(play).toHaveBeenCalledTimes(1)

        video.currentTime = 9
        await tile.trigger('mouseleave')
        expect(pause).toHaveBeenCalledTimes(1)
        // Бесшовное превью: пауза на текущем кадре, без seek-сброса в ноль.
        expect(video.currentTime).toBe(9)

        await tile.trigger('mouseenter')
        vi.advanceTimersByTime(180)
        expect(play).toHaveBeenCalledTimes(2)
        expect(video.currentTime).toBe(9)
    })

    it('sizes message media bubbles from tile context instead of fixed message width', () => {
        const chatCssSource = readFileSync(
            resolve(testDir, '../../features/chat/styles/chat.css'),
            'utf-8'
        )

        expect(chatCssSource).toContain('width: fit-content;')
        expect(chatCssSource).toContain('max-width: min(100%, max(70%, 7em), 720px);')
        expect(chatCssSource).toContain('min-width: min(100%, 7em);')
        expect(chatCssSource).toContain('max-width: min(100%, 520px, calc(72vw / var(--ui-scale, 1)));')
        expect(chatCssSource).toContain('min-width: 0;')
        expect(chatCssSource).not.toContain('min-width: 30%;')
        expect(chatCssSource).toContain('padding: 0 !important;')
        expect(chatCssSource).toContain('.message-media-img')
        expect(chatCssSource).toContain('.message-media-video')
        expect(chatCssSource).toContain('.message-media-play')
    })
})
