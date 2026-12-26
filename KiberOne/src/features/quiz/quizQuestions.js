// Стандартные наборы вопросов хранятся в банке: ./quizBank.js.
// Здесь — общие помощники квиза (возрасты, валидация, перемешивание, итоги).

export const quizAges = [
    { value: '6-8', label: '6–8 лет' },
    { value: '9-10', label: '9–10 лет' },
    { value: '10-12', label: '10–12 лет' },
    { value: '12-14', label: '12–14 лет' }
]

export function createEmptyQuestion() {
    return { text: '', options: ['', '', '', ''], correct: 0 }
}

// Возвращает копию вопроса с перемешанными вариантами; correct пересчитывается.
export function shuffleOptions(question) {
    const order = question.options.map((_, index) => index)
    for (let i = order.length - 1; i > 0; i -= 1) {
        const j = Math.floor(Math.random() * (i + 1))
        const swap = order[i]
        order[i] = order[j]
        order[j] = swap
    }
    return {
        ...question,
        options: order.map(index => question.options[index]),
        correct: order.indexOf(question.correct)
    }
}

export function buildSummary(ageLabel, groups, teamMode, teams) {
    const questionCount = groups.reduce((sum, group) => sum + group.questions.length, 0)
    return {
        age: ageLabel,
        structure: `${groups.length} тем · ${questionCount} вопросов`,
        mode: teamMode ? 'С командами' : 'Без команд',
        teams: teams.map(team => ({
            name: team.name,
            members: team.members.map(person => person.name)
        }))
    }
}

export function validateQuiz(groups) {
    return Array.isArray(groups) && groups.length === 5 && groups.every(group =>
        typeof group?.title === 'string' && group.title.trim() &&
        Array.isArray(group.questions) && group.questions.length === 5 &&
        group.questions.every(question =>
            typeof question?.text === 'string' && question.text.trim() &&
            Array.isArray(question.options) && question.options.length === 4 &&
            question.options.every(option => typeof option === 'string' && option.trim()) &&
            new Set(question.options.map(option => option.trim().toLowerCase())).size === 4 &&
            Number.isInteger(question.correct) && question.correct >= 0 && question.correct < 4
        )
    )
}