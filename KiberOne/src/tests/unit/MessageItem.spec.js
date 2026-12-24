import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import MessageItem from '@/features/chat/components/MessageItem.vue'
import { ref } from 'vue'
import { buildMessageReference, describeMessageReference, getMessageReferenceAuthor } from '@/features/chat/lib/messagePayload.js'

vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => ({
        naturalMediaMeta: {},
        attachmentSelectionState: {}
    })
}))

vi.mock('@/shared/lib/composables/useWindowSize.js', () => ({
    useWindowSize: () => ({ width: ref(1280), height: ref(820) })
}))

vi.mock('@/features/chat/components/MessageMediaTile.vue', () => ({
    default: {
        template: '<div class="media-tile-stub">{{ att.name }}</div>',
        props: ['message', 'att', 'idx']
    }
}))

describe('MessageItem.vue', () => {
    it('replies on double click of a text bubble', async () => {
        const message = { id: 46, direction: 'to', text: 'Reply target', attachments: [] }
        const wrapper = mount(MessageItem, { props: { message } })
        await wrapper.get('.message__item__content__text').trigger('dblclick')
        expect(wrapper.emitted('reply-to-message')).toEqual([[message]])
        wrapper.unmount()
    })

    it('keeps reference types and sender names when serializing attachments', () => {
        const types = [
            [{ url: '/photo.png' }, 'attach-image', 'Фото'],
            [{ url: '/clip.mp4' }, 'attach-video', 'Видео'],
            [{ url: '/song.mp3', name: 'Artist - Song.mp3' }, 'attach-audio', 'Artist — Song'],
            [{ url: '/voice.webm', name: 'Голосовое сообщение.webm', type: 'voice' }, 'call-mic', 'Голосовое сообщение'],
            [{ url: '/log.txt' }, 'attach-doc', 'log.txt']
        ]
        for (const [file, icon, text] of types) {
            const reference = buildMessageReference({ id: 7, sender_id: 12, sender_name: 'Sender', attachments: [file] })
            expect(describeMessageReference(reference)).toEqual({ icon, text })
            expect(getMessageReferenceAuthor(reference, { type: 'group' })).toBe('Sender')
        }
        const album = buildMessageReference({ attachments: [{ url: '/photo.png' }, { url: '/song.mp3' }] })
        expect(describeMessageReference(album)).toEqual({ icon: 'paperclip', text: 'Вложения · 2' })
        expect(getMessageReferenceAuthor({ author: 'Вы', chat_id: 5 }, { id: 5, type: 'dialog', name: 'Companion' }, 'from')).toBe('Companion')
    })

    it('uses the same transparent message layout for standalone music and albums', async () => {
        const music = { url: '/music.mp3', name: 'music.mp3', type: 'audio/mpeg' }
        const message = { id: 45, direction: 'to', text: '', attachments: [music] }
        const wrapper = mount(MessageItem, { props: { message } })
        expect(wrapper.get('.message__item').classes()).toContain('message__item--media-only')

        await wrapper.setProps({
            message: {
                ...message,
                attachments: [music, { url: '/photo.png', name: 'photo.png', type: 'image/png' }]
            }
        })
        expect(wrapper.get('.message__item').classes()).toContain('message__item--media-only')
        await wrapper.setProps({ message: { ...message, text: 'Caption' } })
        expect(wrapper.get('.message__item').classes()).not.toContain('message__item--media-only')
        wrapper.unmount()
    })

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

    it('updates memoized delivery, selection, text and media layout', async () => {
        const message = ref({ id: 44, direction: 'to', text: 'Before', _pending: true, attachments: [] })
        const wrapper = mount(MessageItem, { props: { message: message.value } })
        expect(wrapper.find('.message__item__content__check').classes()).toContain('pending')
        message.value._pending = false
        message.value.read = true
        message.value.isSelected = true
        message.value.text = 'After'
        await wrapper.vm.$nextTick()
        expect(wrapper.text()).toContain('After')
        expect(wrapper.classes()).toContain('selected')
        expect(wrapper.find('.message-selection-check input').element.checked).toBe(true)
        expect(wrapper.find('.message__item__content__check').classes()).toContain('read')
        wrapper.unmount()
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
