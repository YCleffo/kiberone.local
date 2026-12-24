import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { reactive, ref } from 'vue'
import { useChatPolling } from '@/features/chat/composables/useChatPolling.js'

describe('HTTP chat polling', () => {
    let wrapper
    let hidden

    const start = (chatId = 5) => {
        const store = reactive({
            currentUser: 1,
            fetchChats: vi.fn().mockResolvedValue(true),
            pollCurrentChat: vi.fn().mockResolvedValue(false)
        })
        const activeChatId = ref(chatId)
        let state
        wrapper = mount({
            setup() {
                state = useChatPolling(store, activeChatId)
                return () => null
            }
        })
        return { store, state, activeChatId }
    }

    beforeEach(() => {
        vi.useFakeTimers()
        vi.spyOn(Math, 'random').mockReturnValue(0)
        hidden = false
        vi.spyOn(document, 'hidden', 'get').mockImplementation(() => hidden)
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true)
    })

    afterEach(() => {
        wrapper.unmount()
        vi.restoreAllMocks()
        vi.useRealTimers()
    })

    it('updates messages more often than the list and pauses hidden tabs', async () => {
        const { store } = start()
        await vi.advanceTimersByTimeAsync(6000)
        expect(store.fetchChats).toHaveBeenCalledTimes(1)
        expect(store.pollCurrentChat).toHaveBeenCalledTimes(2)

        hidden = true
        document.dispatchEvent(new Event('visibilitychange'))
        await vi.advanceTimersByTimeAsync(60000)
        expect(store.pollCurrentChat).toHaveBeenCalledTimes(2)

        hidden = false
        document.dispatchEvent(new Event('visibilitychange'))
        await vi.advanceTimersByTimeAsync(0)
        expect(store.fetchChats).toHaveBeenCalledTimes(2)
        expect(store.pollCurrentChat).toHaveBeenCalledTimes(3)
    })

    it('backs off after failure and immediately catches up on reconnect', async () => {
        const { store, state } = start()
        store.pollCurrentChat.mockRejectedValueOnce(new Error('Offline'))
        await vi.advanceTimersByTimeAsync(0)
        expect(state.connectionInterrupted.value).toBe(true)

        window.dispatchEvent(new Event('online'))
        await vi.advanceTimersByTimeAsync(0)
        expect(state.connectionInterrupted.value).toBe(false)
        expect(store.pollCurrentChat).toHaveBeenCalledTimes(2)
    })

    it('uses the message interval when fetching the list opens a linked chat', async () => {
        const { store, activeChatId } = start(null)
        activeChatId.value = 5
        await vi.advanceTimersByTimeAsync(6000)
        expect(store.fetchChats).toHaveBeenCalledTimes(1)
        expect(store.pollCurrentChat).toHaveBeenCalledTimes(2)
    })
})
