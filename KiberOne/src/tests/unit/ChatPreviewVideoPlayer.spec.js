import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import ChatPreviewVideoPlayer from '../../features/media/components/video/ChatPreviewVideoPlayer.vue'

const sourceUrl = 'https://storage.kiberone.local/files/chat/video.mp4?download=1#preview'

describe('ChatPreviewVideoPlayer', () => {
    beforeEach(() => {
        Object.defineProperty(window.HTMLMediaElement.prototype, 'load', {
            configurable: true,
            value: vi.fn()
        })
        Object.defineProperty(window.HTMLMediaElement.prototype, 'play', {
            configurable: true,
            value: vi.fn(() => Promise.resolve())
        })
        Object.defineProperty(window.HTMLMediaElement.prototype, 'pause', {
            configurable: true,
            value: vi.fn()
        })
    })

    it('switches video quality without changing timeline preview source', async () => {
        const wrapper = mount(ChatPreviewVideoPlayer, {
            props: {
                source: sourceUrl,
                title: 'Lesson preview'
            },
            global: {
                stubs: {
                    AppIcon: { template: '<i />' },
                    VideoViewerControls: {
                        props: ['onSetQuality', 'sourceUrl', 'previewSourceUrl', 'quality'],
                        template: `
                            <div
                                data-test="controls"
                                :data-source-url="sourceUrl"
                                :data-preview-source-url="previewSourceUrl"
                                :data-quality="quality"
                            >
                                <button data-test="quality-720" @click="onSetQuality('720')">720</button>
                                <button data-test="quality-auto" @click="onSetQuality('auto')">auto</button>
                            </div>
                        `
                    }
                }
            }
        })

        expect(wrapper.find('source').attributes('src')).toBe(sourceUrl)
        expect(wrapper.find('[data-test="controls"]').attributes('data-preview-source-url')).toBe(
            sourceUrl
        )

        await wrapper.find('[data-test="quality-720"]').trigger('click')
        await nextTick()

        expect(wrapper.find('source').attributes('src')).toContain('vq=720')
        expect(wrapper.find('[data-test="controls"]').attributes('data-source-url')).toContain(
            'vq=720'
        )
        expect(wrapper.find('[data-test="controls"]').attributes('data-preview-source-url')).toBe(
            sourceUrl
        )

        await wrapper.find('[data-test="quality-auto"]').trigger('click')
        await nextTick()

        expect(wrapper.find('source').attributes('src')).not.toContain('vq=')
        expect(wrapper.find('[data-test="controls"]').attributes('data-preview-source-url')).toBe(
            sourceUrl
        )
    })
})
