const segmenterCache = new Map()

export const TYPING_SUBMODES = ['time', 'words', 'quote', 'zen', 'keys', 'python', 'js', 'custom']
export const TYPING_DIFFICULTIES = [1, 2, 3]
export const TYPING_TIME_LIMITS = [15, 30, 60, 120]
export const TYPING_WORD_COUNTS = [10, 25, 50, 100]

export const TYPING_SUBMODE_LABELS = Object.freeze({
    time: 'Время',
    words: 'Слова',
    quote: 'Текст',
    zen: 'Zen',
    keys: 'Клавиши',
    python: 'Python',
    js: 'JS',
    custom: 'Свой текст'
})

export const formatTypingSeconds = (seconds) => {
    const safe = Math.max(0, Number(seconds) || 0)
    const minutes = Math.floor(safe / 60)
    const remainder = Math.round(safe % 60)
    return minutes > 0 ? `${minutes}:${String(remainder).padStart(2, '0')}` : `${remainder}с`
}

const DEFAULT_TYPING_CONFIG = Object.freeze({
    language: 'en',
    submode: 'time',
    timeLimitSeconds: 60,
    wordCount: 25,
    difficulty: 1,
    punctuation: false,
    numbers: false,
    customText: ''
})

export function defaultTypingConfig(partial = {}) {
    const submode = TYPING_SUBMODES.includes(partial.submode) ? partial.submode : 'time'
    const difficulty = Number(partial.difficulty)
    return {
        language: partial.language === 'ru' ? 'ru' : 'en',
        submode,
        timeLimitSeconds: TYPING_TIME_LIMITS.includes(Number(partial.timeLimitSeconds))
            ? Number(partial.timeLimitSeconds)
            : DEFAULT_TYPING_CONFIG.timeLimitSeconds,
        wordCount: TYPING_WORD_COUNTS.includes(Number(partial.wordCount))
            ? Number(partial.wordCount)
            : DEFAULT_TYPING_CONFIG.wordCount,
        difficulty: difficulty === 2 || difficulty === 3 ? difficulty : 1,
        punctuation: Boolean(partial.punctuation),
        numbers: Boolean(partial.numbers),
        customText: typeof partial.customText === 'string' ? partial.customText : ''
    }
}

const WORDS = {
    en: {
        1: [
            'cat',
            'dog',
            'sun',
            'sky',
            'tree',
            'book',
            'door',
            'home',
            'blue',
            'green',
            'learn',
            'play',
            'river',
            'cloud',
            'time',
            'word',
            'line',
            'step',
            'code',
            'fast',
            'hand',
            'desk',
            'light',
            'sound',
            'path',
            'work',
            'plan',
            'day',
            'star',
            'wind'
        ],
        2: [
            'platform',
            'signal',
            'vector',
            'module',
            'stream',
            'window',
            'packet',
            'studio',
            'metric',
            'syntax',
            'layout',
            'design',
            'engine',
            'kernel',
            'branch',
            'commit',
            'server',
            'client',
            'worker',
            'thread',
            'matrix',
            'puzzle',
            'result',
            'fluent',
            'steady',
            'rhythm',
            'keyboard',
            'practice',
            'teacher',
            'student',
            'accuracy'
        ],
        3: [
            'sequence',
            'programming',
            'investigation',
            'responsibility',
            'imagination',
            'architecture',
            'synchronization',
            'compatibility',
            'configuration',
            'observability',
            'deterministic',
            'performance',
            'implementation',
            'verification',
            'segmentation',
            'infrastructure',
            'consistency',
            'accessibility',
            'optimization',
            'telemetry'
        ]
    },
    ru: {
        1: [
            'дом',
            'кот',
            'лес',
            'мир',
            'сад',
            'чай',
            'стол',
            'окно',
            'море',
            'небо',
            'утро',
            'книга',
            'лампа',
            'река',
            'школа',
            'слово',
            'день',
            'время',
            'город',
            'путь',
            'свет',
            'звук',
            'рука',
            'шаг',
            'план',
            'урок',
            'лист',
            'ветер',
            'поле',
            'берег'
        ],
        2: [
            'платформа',
            'алгоритм',
            'данные',
            'проект',
            'система',
            'модуль',
            'скорость',
            'точность',
            'прогресс',
            'результат',
            'обучение',
            'память',
            'логика',
            'поток',
            'сервер',
            'клиент',
            'версия',
            'проверка',
            'клавиатура',
            'решение',
            'программа',
            'учитель',
            'ученик',
            'команда',
            'рисунок',
            'задача',
            'практика',
            'анализ',
            'таблица',
            'правило'
        ],
        3: [
            'последовательность',
            'программирование',
            'закономерность',
            'исследование',
            'ответственность',
            'воображение',
            'синхронизация',
            'архитектура',
            'производительность',
            'конфигурация',
            'идентификация',
            'достоверность',
            'универсальный',
            'интерфейс',
            'масштабирование',
            'совместимость',
            'взаимодействие',
            'оптимизация',
            'стабильность',
            'безопасность'
        ]
    }
}

const QUOTES = {
    en: {
        1: [
            'We learn a little every day. Steady practice turns simple steps into lasting skill.',
            'The sun is bright above the river, and a quiet breeze moves across the open field.'
        ],
        2: [
            'Consistent practice builds accuracy before raw speed: focus on steady rhythm and minimal corrections.',
            'Check each step carefully, keep your posture relaxed, and trust muscle memory over frantic haste.'
        ],
        3: [
            'Clear architecture separates stable domain rules from replaceable transport adapters so teams can evolve fast without breaking correctness.',
            'At 09:30, the engineering team verified Unicode grapheme segmentation, fixed edge cases, and shipped the unified arena.'
        ]
    },
    ru: {
        1: [
            'У нас есть план. Мы учимся каждый день и шаг за шагом становимся быстрее.',
            'Тихий ветер качает ветки. На столе открыта книга, а за окном светит утреннее солнце.'
        ],
        2: [
            'Проверь порядок действий, затем аккуратно запиши результат без лишней спешки.',
            'Регулярная практика развивает точность раньше скорости: ровный ритм важнее рывков.'
        ],
        3: [
            'Чёткая архитектура отделяет стабильные правила домена от сменных адаптеров транспорта и интерфейса.',
            'В 09:30 команда проверила телеметрию, исправила две ошибки сегментации и запустила контрольный тест.'
        ]
    }
}

const NUMBERS = {
    1: ['12 34 56 78 90 123 456 789 102 345', '10 20 30 40 50 60 70 80 90 100'],
    2: ['42 + 18 * 3 - 9 = 87; [0.25, 0.50, 0.75, 1.00]', '12, 24; 36: 48. 50! 62? (74) [86] 98%'],
    3: [
        '2026-11-27 09:30:45 +7 (343) 123-45-67 3.1415 25% #42',
        'UUID: 01a21144-e1cb-7993 | TCP: 5173 -> 8083 (98.5%)'
    ]
}

const CODE = {
    python: {
        1: [
            'print("Hello, world!")',
            'name = "KiberOne"',
            'for i in range(5): print(i)',
            'total = 2 + 3 * 4'
        ],
        2: [
            'def square(x): return x * x',
            'numbers = [1, 2, 3, 4, 5]',
            'if age >= 18: print("Adult")',
            'result = [x * 2 for x in numbers]'
        ],
        3: [
            'def factorial(n): return 1 if n <= 1 else n * factorial(n - 1)',
            'async def load_user(user_id): return await api.get(f"/users/{user_id}")',
            'class Point: def __init__(self, x, y): self.x = x; self.y = y',
            'data = {k: v for k, v in items if v > 0}'
        ]
    },
    js: {
        1: [
            'let count = 5;',
            'const name = "KiberOne";',
            'console.log(2 + 2);',
            'let total = count + 2;'
        ],
        2: [
            'const result = items.filter((x) => x.active);',
            'for (let i = 0; i < list.length; i += 1) { total += list[i]; }',
            'const sum = (a, b) => a + b;',
            'if (age >= 18) { console.log("Adult"); }'
        ],
        3: [
            'async function loadUser(id) { return await fetch(`/users/${id}`); }',
            'const ids = items.filter((x) => x.active).map((x) => x.id);',
            'function clamp(value, min, max) { return Math.min(max, Math.max(min, value)); }',
            'const total = Object.values(scores).reduce((sum, value) => sum + value, 0);'
        ]
    }
}

const pick = (list, rng) => list[Math.floor(rng() * list.length) % list.length]

function createRng(seed) {
    if (seed === undefined || seed === null) return Math.random
    let state = (Number(seed) || 1337) >>> 0
    return () => {
        state = (state * 1664525 + 1013904223) >>> 0
        return state / 4294967296
    }
}

export function splitGraphemes(input, locale = 'en') {
    if (!input) return []
    if (typeof Intl !== 'undefined' && 'Segmenter' in Intl) {
        const loc = locale === 'ru' ? 'ru-RU' : 'en-US'
        let segmenter = segmenterCache.get(loc)
        if (!segmenter) {
            segmenter = new Intl.Segmenter(loc, { granularity: 'grapheme' })
            segmenterCache.set(loc, segmenter)
        }
        return [...segmenter.segment(input)].map((part) => part.segment)
    }
    return Array.from(input)
}

export function buildPromptWords(graphemes) {
    const words = []
    let current = null
    for (let index = 0; index < graphemes.length; index += 1) {
        const char = graphemes[index] ?? ''
        if (!current) current = { startIndex: index, chars: [] }
        current.chars.push({ index, char })
        if (char === ' ' || char === '\n') {
            words.push(current)
            current = null
        }
    }
    if (current) words.push(current)
    return words
}

export function computeCharacterStates(expectedGraphemes, actualGraphemes) {
    const states = new Array(expectedGraphemes.length)
    const limit = Math.min(expectedGraphemes.length, actualGraphemes.length)
    for (let index = 0; index < limit; index += 1) {
        states[index] = actualGraphemes[index] === expectedGraphemes[index] ? 'ok' : 'err'
    }
    for (let index = limit; index < expectedGraphemes.length; index += 1) {
        states[index] = 'pending'
    }
    return states
}

export function characterStateClass(state) {
    if (state === 'ok') return 'typing-char--ok'
    if (state === 'err') return 'typing-char--err'
    return ''
}

export function diffInputUpdate(prevGraphemes, nextGraphemes, targetGraphemes, isZen) {
    let prefix = 0
    let suffix = 0
    while (
        prefix < prevGraphemes.length &&
        prefix < nextGraphemes.length &&
        prevGraphemes[prefix] === nextGraphemes[prefix]
    ) {
        prefix += 1
    }
    while (
        suffix < prevGraphemes.length - prefix &&
        suffix < nextGraphemes.length - prefix &&
        prevGraphemes[prevGraphemes.length - 1 - suffix] ===
            nextGraphemes[nextGraphemes.length - 1 - suffix]
    ) {
        suffix += 1
    }
    const correctionsDelta = Math.max(0, prevGraphemes.length - prefix - suffix)
    let inputErrorsDelta = 0
    if (!isZen) {
        const end = nextGraphemes.length - suffix
        for (let index = prefix; index < end; index += 1) {
            if (nextGraphemes[index] !== targetGraphemes[index]) inputErrorsDelta += 1
        }
    }
    return { correctionsDelta, inputErrorsDelta }
}

export function calculateTypingStats({
    actualGraphemes,
    expectedGraphemes,
    elapsedMs,
    wpmSamples,
    isZen
}) {
    const total = actualGraphemes.length
    let correct = 0
    let errors = 0
    if (isZen) {
        correct = total
    } else {
        const limit = Math.min(total, expectedGraphemes.length)
        for (let index = 0; index < limit; index += 1) {
            if (actualGraphemes[index] === expectedGraphemes[index]) correct += 1
            else errors += 1
        }
        if (total > expectedGraphemes.length) errors += total - expectedGraphemes.length
    }
    const minutes = Math.max(elapsedMs / 1000, 1) / 60
    const wpm = total > 0 ? Math.round((correct / 5 / minutes) * 10) / 10 : 0
    const rawWpm = total > 0 ? Math.round((total / 5 / minutes) * 10) / 10 : 0
    const cpm = total > 0 ? Math.round(correct / minutes) : 0
    const accuracy = total > 0 ? Math.round((correct / total) * 1000) / 10 : 100
    let consistency = 100
    if (wpmSamples.length >= 2) {
        const values = wpmSamples.map((sample) => sample.wpm)
        const mean = values.reduce((sum, value) => sum + value, 0) / values.length
        if (mean > 0) {
            const variance =
                values.reduce((sum, value) => sum + (value - mean) ** 2, 0) / values.length
            consistency = Math.max(
                0,
                Math.min(100, Math.round((1 - Math.sqrt(variance) / mean) * 100))
            )
        }
    }
    return {
        wpm,
        rawWpm,
        cpm,
        accuracy,
        consistency,
        correctChars: correct,
        totalTypedChars: total,
        errors
    }
}

export function appendWpmSample(samples, sample, options = {}) {
    const limit = options.limit ?? 300
    const dedupeSecond = options.dedupeSecond ?? true
    const last = samples[samples.length - 1]
    if (dedupeSecond && last && sample.second <= last.second) return samples
    const next = [...samples, sample]
    return next.length > limit ? next.slice(next.length - limit) : next
}

export function buildWpmChartGeometry(samples) {
    if (samples.length < 2) return null
    const maxWpm = Math.max(20, ...samples.map((sample) => Math.max(sample.wpm, sample.rawWpm)))
    const width = 560
    const height = 130
    const padX = 20
    const padY = 15
    const pts = samples.map((sample, index) => {
        const x = padX + (index / Math.max(1, samples.length - 1)) * width
        const yWpm = padY + height - (sample.wpm / maxWpm) * height
        const yRaw = padY + height - (sample.rawWpm / maxWpm) * height
        return { ...sample, x, yWpm, yRaw }
    })
    return {
        pts,
        maxWpm,
        wpmPolyline: pts.map((point) => `${point.x.toFixed(1)},${point.yWpm.toFixed(1)}`).join(' '),
        rawPolyline: pts.map((point) => `${point.x.toFixed(1)},${point.yRaw.toFixed(1)}`).join(' ')
    }
}

export function generateTypingPrompt(configInput = DEFAULT_TYPING_CONFIG, seed) {
    const config = defaultTypingConfig(configInput)
    const rng = createRng(seed)
    const difficulty = config.difficulty
    const language = config.language
    const { submode } = config

    if (submode === 'python' || submode === 'js') {
        return pick(CODE[submode][difficulty], rng)
    }
    if (submode === 'zen') return ''
    if (submode === 'custom') {
        return config.customText.replace(/\s+/gu, ' ').trim()
    }
    if (submode === 'keys') {
        const letters =
            language === 'ru'
                ? [...'фывапролджэйцукенгшщзхъячсмитьбюё']
                : [...'asdfghjklqwertyuiopzxcvbnm']
        const digits = [...'1234567890']
        const tokens = []
        const total = 24
        for (let index = 0; index < total; index += 1) {
            if (difficulty >= 2 && index > 0 && index % 5 === 4) {
                tokens.push(pick(digits, rng))
                continue
            }
            const letter = pick(letters, rng)
            tokens.push(index % 2 === 0 ? letter : letter.toUpperCase())
        }
        return tokens.join(' ')
    }
    if (submode === 'quote') {
        return pick(QUOTES[language][difficulty], rng)
    }

    const pool = WORDS[language][difficulty]
    const targetWords =
        submode === 'time'
            ? Math.max(60, Math.ceil(config.timeLimitSeconds * 2.2))
            : config.wordCount
    const words = []
    const punctuation = [',', '.', ';', ':', '!', '?']
    const numbers = NUMBERS[difficulty].join(' ').split(/\s+/u)
    let capitalizeNext = config.punctuation

    for (let index = 0; index < targetWords; index += 1) {
        let word
        if (config.numbers && index > 0 && rng() <= 0.18) {
            word = pick(numbers, rng)
        } else {
            word = pick(pool, rng)
        }

        if (capitalizeNext) {
            word = word.charAt(0).toUpperCase() + word.slice(1)
            capitalizeNext = false
        }

        if (config.punctuation && index < targetWords - 1 && rng() <= 0.22) {
            const mark = pick(punctuation, rng)
            word += mark
            if (['.', '!', '?'].includes(mark)) capitalizeNext = true
        } else if (config.punctuation && index === targetWords - 1 && !/[.!?]$/u.test(word)) {
            word += '.'
        }
        words.push(word)
    }
    return words.join(' ')
}

export { WORDS, QUOTES, NUMBERS, CODE }
