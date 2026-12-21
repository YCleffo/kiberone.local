<script setup>
import { computed, nextTick, ref } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import GameParticipantPicker from '@/features/games/public/GameParticipantPicker.vue'
import { createQuiz, quizAges, validateQuiz } from './quizQuestions.js'

const auth = useAuthStore()
const toast = useToastStore()
const confirm = useConfirm()
const canEdit = computed(() => auth.account?.actor_type === 'staff')
const age = ref('6-8')
const groups = ref([])
const draft = ref(null)
const editGroup = ref(0)
const editQuestion = ref(0)
const activeCell = ref(null)
const answers = ref({})
const setup = ref(canEdit.value)
const teams = ref([
    { id: 1, name: 'Команда 1', members: [] },
    { id: 2, name: 'Команда 2', members: [] }
])
const teamMode = ref(true)
const editingTeam = ref(null)
const questionRevealed = ref(false)
const questionTeam = ref(null)
const answeringTeam = ref(null)
let nextTeamId = 3
const feedback = ref('')
const questionHeading = ref(null)
const importInput = ref(null)
const board = ref(null)

const storageKey = () => `kiberone:quiz:v1:${auth.account?.id}:${age.value}`
const copy = value => JSON.parse(JSON.stringify(value))
const cellId = (group, question) => group * 5 + question
const isSuper = (group, question) => cellId(group, question) === 24
const points = (group, question) => isSuper(group, question) ? 1000 : (question + 1) * 100
const completed = computed(() => Object.keys(answers.value).length)
const teamPlay = computed(() => canEdit.value && teamMode.value)
const score = computed(() => Object.values(answers.value).reduce((sum, answer) => sum + (answer.correct ? answer.points : 0), 0))
const teamScores = computed(() => teams.value.map(team => ({
    ...team,
    score: Object.values(answers.value).reduce((sum, answer) => sum + (answer.correct && answer.teamId === team.id ? answer.points : 0), 0)
})))
const validTeams = computed(() => teams.value.length >= 2 && teams.value.every(team => team.name.trim()) &&
    new Set(teams.value.map(team => team.name.trim().toLowerCase())).size === teams.value.length)
const teamName = id => teams.value.find(team => team.id === id)?.name || 'Все команды'
const winningTeams = computed(() => teamScores.value.filter(team => team.score === Math.max(...teamScores.value.map(item => item.score))))
const superUnlocked = computed(() => completed.value >= 24)
const correctCount = computed(() => Object.values(answers.value).filter(answer => answer.correct).length)
const currentQuestion = computed(() => {
    if (!activeCell.value) return null
    return groups.value[activeCell.value.group].questions[activeCell.value.question]
})
const currentAnswer = computed(() => activeCell.value ? answers.value[activeCell.value.id] : null)
const editingQuestion = computed(() => draft.value?.[editGroup.value].questions[editQuestion.value])
const draftDirty = computed(() => draft.value !== null && JSON.stringify(draft.value) !== JSON.stringify(groups.value))
useFormSafety(draftDirty, null, { guardModalClose: false })

function loadQuiz() {
    groups.value = createQuiz(age.value)
    if (!canEdit.value) return
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey()) || 'null')
        if (validateQuiz(saved)) groups.value = saved
    } catch {
        toast.addToast({ message: 'Не удалось прочитать сохранённый квиз. Загружен стандартный набор.' })
    }
}

function resetGame() {
    activeCell.value = null
    answers.value = {}
    questionRevealed.value = false
    questionTeam.value = null
    answeringTeam.value = null
}

function addTeam() {
    teams.value.push({ id: nextTeamId, name: `Команда ${nextTeamId}`, members: [] })
    nextTeamId++
}

function removeTeam(id) {
    teams.value = teams.value.filter(team => team.id !== id)
    if (editingTeam.value === id) editingTeam.value = null
}

function startGame() {
    if (teamPlay.value && !validTeams.value) return
    setup.value = false
    editingTeam.value = null
}

async function confirmRestart() {
    return (completed.value === 0 && !activeCell.value) || await confirm({
        title: 'Начать новую игру?',
        message: 'Набранные баллы и ответы будут сброшены.',
        confirmText: 'Начать'
    })
}

async function changeAge(value) {
    if (value === age.value || !await confirmRestart()) return
    age.value = value
    resetGame()
    loadQuiz()
}

async function restart() {
    if (await confirmRestart()) {
        resetGame()
        setup.value = canEdit.value
    }
}

async function openQuestion(group, question) {
    const id = cellId(group, question)
    if (answers.value[id] || (id === 24 && !superUnlocked.value)) return
    activeCell.value = { group, question, id }
    questionRevealed.value = !canEdit.value
    questionTeam.value = null
    answeringTeam.value = null
    await nextTick()
    questionHeading.value?.focus()
}

async function revealQuestion() {
    questionRevealed.value = true
    answeringTeam.value = questionTeam.value
    await nextTick()
    questionHeading.value?.focus()
}

function answerQuestion(option) {
    if (!activeCell.value || currentAnswer.value || !questionRevealed.value) return
    if (teamPlay.value && option !== null && answeringTeam.value === null) return
    const { id, group, question } = activeCell.value
    const correct = option === currentQuestion.value.correct
    answers.value[id] = { option, correct, teamId: option === null ? null : answeringTeam.value, points: points(group, question) }
}

async function returnToBoard() {
    const id = activeCell.value?.id
    activeCell.value = null
    await nextTick()
    const previousTile = board.value?.querySelector(`[data-quiz-cell="${id}"]:not(:disabled)`)
    const nextTile = board.value?.querySelector('.quiz-tile:not(:disabled), .quiz-finish button')
    const focusTarget = previousTile || nextTile
    focusTarget?.focus()
}

function editQuiz() {
    draft.value = copy(groups.value)
    editGroup.value = 0
    editQuestion.value = 0
    feedback.value = ''
}

async function closeEditor() {
    if (draftDirty.value && !await confirm({
        title: 'Отменить изменения?',
        message: 'Несохранённые изменения вопросов будут потеряны.',
        confirmText: 'Отменить изменения'
    })) return
    draft.value = null
}

async function saveQuiz() {
    if (!validateQuiz(draft.value)) {
        feedback.value = 'Заполните названия всех тем, 25 вопросов и по четыре разных варианта ответа.'
        return
    }
    if (!await confirmRestart()) return
    try {
        localStorage.setItem(storageKey(), JSON.stringify(draft.value))
    } catch {
        feedback.value = 'Не удалось сохранить квиз в браузере. Попробуйте ещё раз или скачайте файл.'
        return
    }
    groups.value = copy(draft.value)
    draft.value = null
    resetGame()
    toast.addToast({ message: 'Квиз сохранён' })
}

function restoreDefaults() {
    draft.value = createQuiz(age.value)
    feedback.value = ''
    toast.addToast({ message: 'Стандартные вопросы загружены в редактор' })
}

function exportQuiz() {
    if (!validateQuiz(draft.value)) {
        feedback.value = 'Перед скачиванием заполните все поля квиза.'
        return
    }
    const file = new Blob([JSON.stringify({ age: age.value, groups: draft.value }, null, 2)], { type: 'application/json' })
    const url = URL.createObjectURL(file)
    const link = document.createElement('a')
    link.href = url
    link.download = `kiberone-quiz-${age.value}.json`
    link.click()
    toast.addToast({ message: 'Загрузка квиза началась' })
    setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function importQuiz(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    try {
        if (file.size > 1024 * 1024) throw new Error('size')
        const data = JSON.parse(await file.text())
        if (data.age !== age.value || !validateQuiz(data.groups)) throw new Error('format')
        draft.value = data.groups
        feedback.value = 'Файл загружен. Сохраните изменения, чтобы применить вопросы.'
        toast.addToast({ message: 'Вопросы загружены в редактор' })
    } catch {
        feedback.value = 'Не удалось открыть файл. Выберите квиз JSON для текущего возраста.'
    }
}

loadQuiz()
</script>

<template>
    <section class="quiz-view">
        <div class="quiz-header">
            <div v-if="!draft && !activeCell" class="quiz-age" aria-label="Возраст">
                <AppButton
                    v-for="item in quizAges" :key="item.value"
                    :variant="age === item.value ? 'primary' : 'outline'"
                    :aria-pressed="age === item.value"
                    @click="changeAge(item.value)"
                >{{ item.label }}</AppButton>
            </div>
            <div v-else-if="draft" class="quiz-editor-age">{{ quizAges.find(item => item.value === age).label }}</div>
            <div v-else class="quiz-actions">
                <AppButton variant="secondary" @click="returnToBoard">← К полю</AppButton>
                <span>{{ isSuper(activeCell.group, activeCell.question) ? 'Суперигра' : groups[activeCell.group].title }} · {{ points(activeCell.group, activeCell.question) }} баллов</span>
            </div>
            <div class="quiz-actions">
                <AppButton v-if="canEdit && !draft && !activeCell" variant="outline" @click="editQuiz">Конструктор</AppButton>
                <AppButton v-if="!draft && !setup && !activeCell" variant="outline" @click="restart">Новая игра</AppButton>
            </div>
        </div>

        <template v-if="draft">
            <div class="quiz-editor-toolbar">
                <div class="quiz-actions">
                    <AppButton variant="outline" @click="restoreDefaults">Стандартные вопросы</AppButton>
                    <AppButton variant="outline" @click="importInput?.click()">Загрузить JSON</AppButton>
                    <AppButton variant="outline" @click="exportQuiz">Скачать JSON</AppButton>
                    <input ref="importInput" id="quiz-import" name="quiz-import" type="file" accept=".json,application/json" hidden @change="importQuiz" />
                </div>
            </div>
            <div class="quiz-editor">
                <nav class="quiz-editor-nav" aria-label="Темы и вопросы">
                    <div v-for="(group, gi) in draft" :key="gi" class="quiz-editor-group">
                        <AppButton :variant="editGroup === gi ? 'primary' : 'outline'" @click="editGroup = gi; editQuestion = 0">
                            {{ group.title || `Тема ${gi + 1}` }}
                        </AppButton>
                        <div class="quiz-editor-cells">
                            <AppButton
                                v-for="(_, qi) in group.questions" :key="qi"
                                :variant="editGroup === gi && editQuestion === qi ? 'primary' : 'outline'"
                                :aria-label="isSuper(gi, qi) ? 'Суперигра' : `Вопрос за ${points(gi, qi)} баллов`"
                                @click="editGroup = gi; editQuestion = qi"
                            >{{ isSuper(gi, qi) ? '★' : (qi + 1) }}</AppButton>
                        </div>
                    </div>
                </nav>
                <div class="quiz-edit-fields">
                    <AppInput v-model="draft[editGroup].title" label="Название темы" />
                    <label class="quiz-field">
                        {{ isSuper(editGroup, editQuestion) ? 'Суперигра' : `Вопрос за ${points(editGroup, editQuestion)} баллов` }}
                        <textarea id="quiz-question-text" name="quiz-question-text" autocomplete="off" v-model="editingQuestion.text" rows="3" />
                    </label>
                    <fieldset class="quiz-answer-editor">
                        <legend>Варианты ответа (отметьте правильный)</legend>
                        <label v-for="(_, index) in editingQuestion.options" :key="index" class="quiz-edit-option">
                            <input :id="`quiz-correct-${index}`" v-model="editingQuestion.correct" type="radio" name="quiz-correct" :value="index" :aria-label="`Правильный вариант ${index + 1}`" />
                            <input :id="`quiz-option-${index}`" :name="`quiz-option-${index}`" autocomplete="off" v-model="editingQuestion.options[index]" type="text" :aria-label="`Вариант ${index + 1}`" />
                        </label>
                    </fieldset>
                    <p v-if="feedback" role="status">{{ feedback }}</p>
                    <div class="quiz-actions">
                        <AppButton variant="outline" @click="closeEditor">Отмена</AppButton>
                        <AppButton variant="primary" @click="saveQuiz">Сохранить квиз</AppButton>
                    </div>
                </div>
            </div>
        </template>

        <div v-else-if="setup" class="quiz-setup f fdc g24">
            <div class="quiz-actions" aria-label="Формат игры">
                <AppButton :variant="teamMode ? 'primary' : 'secondary'" @click="teamMode = true">Команды</AppButton>
                <AppButton :variant="!teamMode ? 'primary' : 'secondary'" @click="teamMode = false">Без команд</AppButton>
            </div>
            <template v-if="teamMode">
                <div class="quiz-team-grid">
                    <div v-for="team in teams" :key="team.id" class="quiz-team f fdc g12">
                        <div class="f faic g12">
                            <AppInput v-model="team.name" aria-label="Название команды" placeholder="Название команды" />
                            <AppButton v-if="teams.length > 2" variant="ghost" icon="trash" icon-only aria-label="Удалить команду" @click="removeTeam(team.id)" />
                        </div>
                        <span v-if="team.members.length">{{ team.members.map(person => person.name).join(', ') }}</span>
                        <AppButton variant="secondary" @click="editingTeam = editingTeam === team.id ? null : team.id">
                            {{ editingTeam === team.id ? 'Готово' : 'Выбрать учеников' }} · {{ team.members.length }}
                        </AppButton>
                    </div>
                    <AppButton variant="outline" icon="plus" @click="addTeam">Добавить команду</AppButton>
                </div>
                <GameParticipantPicker v-if="editingTeam" :key="editingTeam"
                    v-model="teams.find(team => team.id === editingTeam).members"
                    :excluded-ids="teams.filter(team => team.id !== editingTeam).flatMap(team => team.members.map(person => person.id))" />
            </template>
            <div><AppButton variant="primary" :disabled="teamPlay && !validTeams" @click="startGame">Начать игру</AppButton></div>
        </div>

        <template v-else>
            <div class="quiz-scorebar">
                <template v-if="teamPlay">
                    <div v-for="team in teamScores" :key="team.id" :class="{ 'quiz-current-team': activeCell && questionTeam === team.id }">
                        <span>{{ team.name }}</span><strong>{{ team.score }}</strong>
                    </div>
                </template>
                <div v-else><span>Баллы</span><strong>{{ score }}</strong></div>
                <div><span>Сыграно</span><strong>{{ completed }} / 25</strong></div>
                <div><span>Верные ответы</span><strong>{{ correctCount }}</strong></div>
            </div>

            <div v-if="activeCell && currentQuestion" class="quiz-question">
                <template v-if="!questionRevealed">
                    <p ref="questionHeading" tabindex="-1" v-if="teamPlay">Кому показать вопрос?</p>
                    <div v-if="teamPlay" class="quiz-actions">
                        <AppButton :variant="questionTeam === null ? 'primary' : 'secondary'" @click="questionTeam = null">Всем командам</AppButton>
                        <AppButton v-for="team in teams" :key="team.id" :variant="questionTeam === team.id ? 'primary' : 'secondary'" @click="questionTeam = team.id">{{ team.name }}</AppButton>
                    </div>
                    <AppButton variant="primary" @click="revealQuestion">Показать вопрос</AppButton>
                </template>
                <template v-else>
                <p v-if="teamPlay" class="quiz-question-team">{{ teamName(questionTeam) }}</p>
                <h2 ref="questionHeading" tabindex="-1">{{ currentQuestion.text }}</h2>
                <div v-if="teamPlay && !currentAnswer" class="quiz-actions" aria-label="Какая команда ответила">
                    <span>Кто ответил первым?</span>
                    <AppButton v-for="team in teams" :key="team.id" :variant="answeringTeam === team.id ? 'primary' : 'secondary'" @click="answeringTeam = team.id">{{ team.name }}</AppButton>
                </div>
                <div class="quiz-options">
                    <AppButton
                        v-for="(option, index) in currentQuestion.options" :key="index"
                        class="quiz-option"
                        :class="{
                            'quiz-option-correct': currentAnswer && index === currentQuestion.correct,
                            'quiz-option-wrong': currentAnswer && index === currentAnswer.option && !currentAnswer.correct
                        }"
                        :disabled="Boolean(currentAnswer) || (teamPlay && answeringTeam === null)"
                        @click="answerQuestion(index)"
                    >
                        <span class="quiz-option-letter">{{ ['А', 'Б', 'В', 'Г'][index] }}</span>
                        {{ option }}
                    </AppButton>
                </div>
                <div v-if="currentAnswer" class="quiz-result" role="status">
                    <strong>{{ currentAnswer.correct ? 'Правильно!' : currentAnswer.option === null ? 'Вопрос пропущен' : 'Хорошая попытка!' }}</strong>
                    <p v-if="teamPlay && currentAnswer.teamId">{{ teamName(currentAnswer.teamId) }} · {{ currentAnswer.correct ? '+' + currentAnswer.points : '0' }} баллов</p>
                    <p v-if="!currentAnswer.correct">Правильный ответ — {{ currentQuestion.options[currentQuestion.correct] }}</p>
                    <AppButton variant="primary" @click="returnToBoard">{{ completed === 25 ? 'Итоги игры' : 'К игровому полю' }}</AppButton>
                </div>
                <AppButton v-else-if="canEdit" variant="outline" @click="answerQuestion(null)">Никто не ответил</AppButton>
                </template>
            </div>

            <div v-else ref="board" class="quiz-board">
                <div v-if="completed === 25" class="quiz-finish" role="status">
                    <strong>Игра завершена!</strong>
                    <p v-if="teamPlay">Победители: {{ winningTeams.map(team => team.name).join(', ') }}</p>
                    <p>{{ score }} баллов · {{ correctCount }} правильных ответов из 25</p>
                    <AppButton variant="primary" @click="restart">Сыграть ещё раз</AppButton>
                </div>
                <div v-for="(group, gi) in groups" :key="gi" class="quiz-column" :class="`quiz-column-${gi}`">
                    <h2>{{ group.title }}</h2>
                    <AppButton
                        v-for="(_, qi) in group.questions" :key="qi"
                        class="quiz-tile"
                        :class="{
                            'quiz-tile-super': isSuper(gi, qi),
                            'quiz-tile-used': answers[cellId(gi, qi)],
                            'quiz-tile-locked': isSuper(gi, qi) && !superUnlocked
                        }"
                        :data-quiz-cell="cellId(gi, qi)"
                        :disabled="Boolean(answers[cellId(gi, qi)]) || (isSuper(gi, qi) && !superUnlocked)"
                        :aria-label="`${group.title}: ${isSuper(gi, qi) ? 'Суперигра' : points(gi, qi) + ' баллов'}`"
                        @click="openQuestion(gi, qi)"
                    >
                        <template v-if="answers[cellId(gi, qi)]">
                            <span>{{ answers[cellId(gi, qi)].correct ? '✓' : '×' }}</span>
                            <small>{{ answers[cellId(gi, qi)].teamId ? teamName(answers[cellId(gi, qi)].teamId) : answers[cellId(gi, qi)].correct ? 'Верно' : 'Ответ дан' }}</small>
                        </template>
                        <template v-else-if="isSuper(gi, qi)">
                            <span>★</span>
                            <small>{{ superUnlocked ? 'Суперигра · 1000' : 'После 24 вопросов' }}</small>
                        </template>
                        <template v-else>{{ points(gi, qi) }}</template>
                    </AppButton>
                </div>
            </div>
        </template>
    </section>
</template>

<style scoped src="./QuizView.css"></style>
