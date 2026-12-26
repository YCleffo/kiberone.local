import { describe, expect, it } from 'vitest'
import { bankQuestions, toShuffledQuestion, bankSetCount, bankSets, buildQuizFromBankSet, pickBankSetIndex, QUIZ_BANK } from '@/features/quiz/quizBank.js'
import { quizAges, shuffleOptions, validateQuiz } from '@/features/quiz/quizQuestions.js'

const AGES = quizAges.map(item => item.value)

describe('quizBank.js', () => {
    describe('bank integrity', () => {
        it('covers every age from quizAges with three sets each', () => {
            expect(Object.keys(QUIZ_BANK).sort()).toEqual([...AGES].sort())
            for (const age of AGES) {
                expect(bankSetCount(age)).toBe(3)
            }
        })

        it('keeps every set as 5 topics × 5 questions × 4 distinct options', () => {
            for (const age of AGES) {
                for (const set of bankSets(age)) {
                    expect(set).toHaveLength(5)
                    for (const [title, questions] of set) {
                        expect(typeof title).toBe('string')
                        expect(title.trim().length).toBeGreaterThan(0)
                        expect(questions).toHaveLength(5)
                        for (const question of questions) {
                            expect(question).toHaveLength(5)
                            const [text, ...options] = question
                            expect(typeof text).toBe('string')
                            expect(text.trim().length).toBeGreaterThan(0)
                            expect(options.every(option => typeof option === 'string' && option.trim().length > 0)).toBe(true)
                            expect(new Set(options.map(option => option.trim().toLowerCase())).size).toBe(4)
                        }
                    }
                }
            }
        })

        it('offers every question once per age and keeps the right answer on individual selection', () => {
            for (const age of AGES) {
                const catalog = bankQuestions(age)
                expect(catalog).toHaveLength(75)
                expect(new Set(catalog.map(({ question }) => question[0])).size).toBe(75)
                for (const { question } of catalog) {
                    const picked = toShuffledQuestion(question)
                    expect(picked.options[picked.correct]).toBe(question[1])
                }
            }
        })

        it('builds a valid quiz for every set of every age', () => {
            for (const age of AGES) {
                bankSets(age).forEach((_, setIndex) => {
                    const quiz = buildQuizFromBankSet(age, setIndex)
                    expect(validateQuiz(quiz), `${age} set ${setIndex} must be valid`).toBe(true)
                })
            }
        })

        it('has no repeated question inside a set', () => {
            for (const age of AGES) {
                for (const set of bankSets(age)) {
                    const texts = set.flatMap(([, questions]) => questions.map(([text]) => text.trim().toLowerCase()))
                    expect(new Set(texts).size).toBe(texts.length)
                }
            }
        })
    })

    describe('shuffling', () => {
        it('shuffleOptions keeps the option set and tracks the correct answer', () => {
            const question = { text: 'Вопрос', options: ['Верно', 'Нет', 'Неверно', 'Ошибка'], correct: 0 }
            const correctText = question.options[question.correct]
            for (let attempt = 0; attempt < 50; attempt += 1) {
                const shuffled = shuffleOptions(question)
                expect([...shuffled.options].sort()).toEqual([...question.options].sort())
                expect(shuffled.options[shuffled.correct]).toBe(correctText)
            }
        })

        it('does not keep the original topic order across repeated builds', () => {
            const orders = new Set()
            for (let attempt = 0; attempt < 30; attempt += 1) {
                orders.add(buildQuizFromBankSet('6-8', 0).map(group => group.title).join('|'))
            }
            expect(orders.size).toBeGreaterThan(1)
        })

        it('does not keep the original option order across repeated builds of the same set', () => {
            const variants = new Set()
            for (let attempt = 0; attempt < 20; attempt += 1) {
                variants.add(JSON.stringify(buildQuizFromBankSet('12-14', 1)))
            }
            expect(variants.size).toBeGreaterThan(1)
        })
    })

    describe('set selection', () => {
        it('pickBankSetIndex stays within the age set range', () => {
            for (const age of AGES) {
                const count = bankSetCount(age)
                for (let attempt = 0; attempt < 100; attempt += 1) {
                    const index = pickBankSetIndex(age)
                    expect(Number.isInteger(index)).toBe(true)
                    expect(index).toBeGreaterThanOrEqual(0)
                    expect(index).toBeLessThan(count)
                }
            }
        })
    })
})