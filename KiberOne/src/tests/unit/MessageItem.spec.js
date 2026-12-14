import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import MessageItem from '@/features/chat/components/MessageItem.vue'
import { ref } from 'vue'

vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => ({
        naturalMediaMeta: {},
        attachmentSelectionState: {}
    })
}))

vi.mock('@/shared/lib/composables/useWindowSize.js', () => ({
    useWindowSize: () => ({ width: ref(1280) })
}))

vi.mock('@/features/chat/components/MessageMediaTile.vue', () => ({
    default: {
        template: '<div class="media-tile-stub">{{ att.name }}</div>',
        props: ['message', 'att', 'idx']
    }
}))

describe('MessageItem.vue', () => {
    it('renders message text and metadata correctly', () => {
        const message = {
            id: 42,
            direction: 'from',
            text: 'Hello world',
            date: '2026-06-20T12:00:00.000Z',
            attachments: []
        }

        const wrapper = mount(MessageItem, {
            props: {
                message,
                isSearchResultMessage: false,
                isActiveSearchMessage: false
            },
            global: {
                stubs: {
                    AppIcon: { template: '<i />' }
                }
            }
        })

        expect(wrapper.text()).toContain('Hello world')
    })

    it('renders quotes and forwarded labels', () => {
        const message = {
            id: 43,
            direction: 'to',
            text: 'I agree',
            date: '2026-06-20T12:05:00.000Z',
            reply_to: {
                id: 42,
                author: 'Jane Doe',
                text: 'Hello world'
            },
            forwarded_from: {
                author: 'John Smith',
                text: 'Forwarded text'
            },
            attachments: []
        }

        const wrapper = mount(MessageItem, {
            props: {
                message,
                isSearchResultMessage: false,
                isActiveSearchMessage: false
            },
            global: {
                stubs: {
                    AppIcon: { template: '<i />' }
                }
            }
        })

        expect(wrapper.text()).toContain('Jane Doe')
        expect(wrapper.text()).toContain('John Smith')
        expect(wrapper.text()).toContain('Переслано')
    })
})
