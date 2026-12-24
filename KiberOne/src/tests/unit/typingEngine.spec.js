import { describe, expect, it } from 'vitest'
import {
    buildPromptWords,
    buildWpmChartGeometry,
    calculateTypingStats,
    computeCharacterStates,
    defaultTypingConfig,
    generateTypingPrompt,
    NUMBERS,
    splitGraphemes,
    WORDS
} from '@/features/typing/public/typingEngine.js'

describe('typingEngine', () => {
    it('uses a valid default word count', () => {
        expect(defaultTypingConfig().wordCount).toBe(25)
        expect(defaultTypingConfig({ wordCount: 30 }).wordCount).toBe(25)
    })

    it('generates English and Russian prompts in every practice mode', () => {
        const enTime = generateTypingPrompt(
            defaultTypingConfig({ language: 'en', submode: 'time', timeLimitSeconds: 60 }),
            42
        )
        expect(enTime.split(' ').length).toBeGreaterThan(80)

        const ruWords = generateTypingPrompt(
            defaultTypingConfig({ language: 'ru', submode: 'words', wordCount: 10 }),
            7
        )
        expect(ruWords.split(' ')).toHaveLength(10)
        expect(/[а-яё]/iu.test(ruWords)).toBe(true)

        const quote = generateTypingPrompt(
            defaultTypingConfig({ language: 'ru', submode: 'quote' }),
            3
        )
        expect(quote.length).toBeGreaterThan(20)

        const custom = generateTypingPrompt(
            defaultTypingConfig({ submode: 'custom', customText: '  свой   текст  ' }),
            1
        )
        expect(custom).toBe('свой текст')
        expect(generateTypingPrompt(defaultTypingConfig({ submode: 'zen' }), 1)).toBe('')

        const keysRu = generateTypingPrompt(
            defaultTypingConfig({ language: 'ru', submode: 'keys', difficulty: 2 }),
            5
        )
        const tokens = keysRu.split(' ')
        expect(tokens).toHaveLength(24)
        expect(tokens.some((token) => /[А-ЯЁ]/u.test(token))).toBe(true)
        expect(tokens.some((token) => /[а-яё]/u.test(token))).toBe(true)
        expect(tokens.some((token) => /\d/u.test(token))).toBe(true)
    })

    it('generates Python and JavaScript snippets for all levels', () => {
        for (const submode of ['python', 'js']) {
            for (const difficulty of [1, 2, 3]) {
                const prompt = generateTypingPrompt(
                    defaultTypingConfig({ submode, difficulty }),
                    11 + difficulty
                )
                expect(prompt.length).toBeGreaterThan(8)
                if (submode === 'python') {
                    expect(/print|def|class|range|for|import|return|async|\[/.test(prompt)).toBe(
                        true
                    )
                } else {
                    expect(/const|let|console|function|=>|for|if/.test(prompt)).toBe(true)
                }
            }
        }
    })

    it('adds punctuation and numbers and respects difficulty', () => {
        const prompt = generateTypingPrompt(
            defaultTypingConfig({
                language: 'en',
                submode: 'words',
                wordCount: 25,
                difficulty: 3,
                punctuation: true,
                numbers: true
            }),
            15
        )
        expect(/[.,!?;:]/u.test(prompt)).toBe(true)
        expect(/\d/u.test(prompt)).toBe(true)
    })

    it('draws number tokens from the exported NUMBERS pool of the selected difficulty', () => {
        const prompt = generateTypingPrompt(
            defaultTypingConfig({
                language: 'en',
                submode: 'words',
                wordCount: 100,
                difficulty: 2,
                numbers: true
            }),
            21
        )
        const tokens = prompt.split(' ')
        const wordPool = new Set(WORDS.en[2])
        const numberPool = new Set(NUMBERS[2].join(' ').split(/\s+/u))
        expect(tokens.length).toBe(100)
        for (const token of tokens) {
            expect(wordPool.has(token) || numberPool.has(token)).toBe(true)
        }
        expect(tokens.some((token) => !wordPool.has(token))).toBe(true)
    })

    it('splits graphemes, marks character states and computes stats', () => {
        const expected = splitGraphemes('Привет 👋', 'ru')
        const actual = splitGraphemes('Превет', 'ru')
        const states = computeCharacterStates(expected, actual)
        expect(states[0]).toBe('ok')
        expect(states[2]).toBe('err')
        expect(states.at(-1)).toBe('pending')

        const words = buildPromptWords(splitGraphemes('one two', 'en'))
        expect(words).toHaveLength(2)

        const stats = calculateTypingStats({
            actualGraphemes: splitGraphemes('hello', 'en'),
            expectedGraphemes: splitGraphemes('hello', 'en'),
            elapsedMs: 6000,
            wpmSamples: [
                { second: 1, wpm: 50, rawWpm: 50, errors: 0 },
                { second: 2, wpm: 55, rawWpm: 56, errors: 0 }
            ],
            isZen: false
        })
        expect(stats.accuracy).toBe(100)
        expect(stats.wpm).toBe(10)
        expect(stats.consistency).toBeGreaterThan(0)

        expect(
            buildWpmChartGeometry([
                { second: 1, wpm: 40, rawWpm: 45, errors: 0 },
                { second: 2, wpm: 50, rawWpm: 52, errors: 1 }
            ])
        ).not.toBeNull()
    })
})
