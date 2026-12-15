import { describe, it, expect, beforeEach, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import allData from '@/vendor/emoji-mart/data/all.json'
import SkinsComponent from '@/vendor/emoji-mart/src/components/skinsComponent.vue'
import PickerComponent from '@/vendor/emoji-mart/src/components/PickerComponent.vue'
import { EmojiIndex } from '@/vendor/emoji-mart/src/utils/emoji-data'

describe('EmojiMart Enhanced & Optimization Tests', () => {
    const emojiIndex = new EmojiIndex(allData)

    describe('all.json Database Integrity', () => {
        it('has categories and contains over 1,800 base emojis', () => {
            expect(allData.categories.length).toBeGreaterThan(0)
            const emojiKeys = Object.keys(allData.emojis)
            expect(emojiKeys.length).toBeGreaterThan(1890)
        })

        it('includes newly enriched directional and variation emojis', () => {
            expect(allData.emojis.person_running_facing_right).toBeDefined()
            expect(allData.emojis.person_walking_facing_right).toBeDefined()
            expect(allData.emojis.person_kneeling_facing_right).toBeDefined()
            expect(allData.emojis.person_with_white_cane_facing_right).toBeDefined()
            expect(allData.emojis.person_in_motorized_wheelchair_facing_right).toBeDefined()
            expect(allData.emojis.person_in_manual_wheelchair_facing_right).toBeDefined()
        })

        it('links skin variations to directional emojis', () => {
            const runnerRight = allData.emojis.person_running_facing_right
            expect(runnerRight.skin_variations).toBeDefined()
            expect(runnerRight.skin_variations['1F3FB']).toBeDefined()
            expect(runnerRight.skin_variations['1F3FF']).toBeDefined()
            expect(runnerRight.skin_variations['1F3FB'].unified.toLowerCase()).toBe(
                '1f3c3-1f3fb-200d-27a1-fe0f'
            )
        })

        it('includes skin tone swatches and hair style components', () => {
            expect(allData.emojis['skin-tone-2']).toBeDefined()
            expect(allData.emojis['skin-tone-6']).toBeDefined()
            expect(allData.emojis.curly_hair).toBeDefined()
            expect(allData.emojis.bald).toBeDefined()
        })
    })

    describe('EmojiData Skin Resolution', () => {
        it('resolves skin tone correctly via getSkin(tone)', () => {
            const thumbsUp = emojiIndex.emoji('+1')
            expect(thumbsUp).toBeDefined()

            const defaultSkin = thumbsUp.getSkin(1)
            expect(defaultSkin.unified.toLowerCase()).toBe(
                '+1' in allData.aliases ? allData.aliases['+1'] : thumbsUp.unified.toLowerCase()
            )

            const lightSkin = thumbsUp.getSkin(2)
            expect(lightSkin.unified.toLowerCase()).toBe('1f44d-1f3fb')

            const darkSkin = thumbsUp.getSkin(6)
            expect(darkSkin.unified.toLowerCase()).toBe('1f44d-1f3ff')
        })

        it('falls back to default emoji when skin variation does not exist', () => {
            const pizza = emojiIndex.emoji('pizza')
            expect(pizza).toBeDefined()

            const attemptSkin = pizza.getSkin(3)
            expect(attemptSkin.unified.toLowerCase()).toBe(pizza.unified.toLowerCase())
        })
    })

    describe('SkinsComponent.vue', () => {
        it('renders skin swatches and emits change on click', async () => {
            const wrapper = mount(SkinsComponent, {
                props: {
                    skin: 1
                }
            })

            const swatches = wrapper.findAll('.emoji-mart-skin-swatch')
            expect(swatches.length).toBe(6)

            // First click opens dropdown if closed
            await swatches[1].trigger('click')
            // Second click selects skin tone
            await swatches[1].trigger('click')

            expect(wrapper.emitted('change')).toBeTruthy()
            expect(wrapper.emitted('change')[0]).toEqual([2])
        })
    })

    describe('PickerComponent.vue Integration', () => {
        beforeEach(() => {
            localStorage.clear()
        })

        afterEach(() => {
            localStorage.clear()
        })

        it('initializes activeSkin from localStorage if available', () => {
            localStorage.setItem('kiberone_emoji_skin', '4')

            const wrapper = mount(PickerComponent, {
                props: {
                    data: emojiIndex
                }
            })

            expect(wrapper.vm.activeSkin).toBe(4)
        })

        it('emits skin-change and updates localStorage when skin changes', async () => {
            const wrapper = mount(PickerComponent, {
                props: {
                    data: emojiIndex
                }
            })

            wrapper.vm.onSkinChange(3)
            expect(wrapper.vm.activeSkin).toBe(3)
            expect(localStorage.getItem('kiberone_emoji_skin')).toBe('3')
            expect(wrapper.emitted('skin-change')).toBeTruthy()
            expect(wrapper.emitted('skin-change')[0]).toEqual([3])
        })
    })
})
