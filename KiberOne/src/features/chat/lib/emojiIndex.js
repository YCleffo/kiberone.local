import { markRaw } from 'vue'
import { EmojiIndex } from '@/vendor/emoji-mart/src'
import dataUrl from '@/vendor/emoji-mart/data/all.json?url'

let indexRequest = null

export const loadEmojiIndex = () => {
    if (!indexRequest) {
        indexRequest = fetch(dataUrl)
            .then((response) => {
                if (!response.ok) throw new Error('Emoji data request failed')
                return response.json()
            })
            .then((data) => markRaw(new EmojiIndex(data)))
            .catch((error) => {
                indexRequest = null
                throw error
            })
    }
    return indexRequest
}
