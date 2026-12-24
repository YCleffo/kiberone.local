<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useContentFullscreen } from '@/shared/lib/composables/useContentFullscreen.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import GameCard from '@/features/games/public/GameCard.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import GameParticipantPicker from '@/features/games/public/GameParticipantPicker.vue'
import '@/features/games/public/GameUi.css'
import { buildSummary, createEmptyQuestion, createQuiz, quizAges, shuffleOptions, validateQuiz } from './quizQuestions.js'

const auth = useAuthStore()
const toast = useToastStore()
const confirm = useConfirm()
const fullscreen = useContentFullscreen()
const canEdit = computed(() => auth.account?.actor_type === 'staff')

// Этапы как в играх: лобби → конструктор (staff) → игра → результаты.
const stage = ref('lobby')
const wizardStep = ref('questions')
const wizardSteps = ['questions', 'format', 'start']
const wizardTitles = { questions: 'Вопросы', format: 'Формат', start: 'Старт' }
const age = ref('6-8')
const groups = ref([])
const draft = ref(null)
const editGroup = ref(0)
const activeCell = ref(null)
const answers = ref({})
const teams = ref([
    { id: 1, name: 'Команда 1', members: [] },
    { id: 2, name: 'Команда 2', members: [] }
])
const teamMode = ref(true)
const teamModeTab = computed({
    get: () => (teamMode.value ? 'teams' : 'solo'),
    set: (value) => { teamMode.value = value === 'teams' }
})
const teamModeTabs = [
    { value: 'teams', label: 'Команды' },
    { value: 'solo', label: 'Без команд' }
]
const editingTeam = ref(null)
const questionRevealed = ref(false)
const questionTeam = ref(null)
const answeringTeam = ref(null)
let nextTeamId = 3
const wizardError = ref('')
const importInput = ref(null)
const board = ref(null)
const questionHeading = ref(null)
const draftExists = ref(false)
let didActivateFullscreen = false
let autosaveTimer = null
let lastWrittenDraft = ''

const storageKey = () => `kiberone:quiz:v1:${auth.account?.id}:${age.value}`
const draftStorageKey = () => `${storageKey()}:draft`
const copy = value => JSON.parse(JSON.stringify(value))
const ageLabel = computed(() => quizAges.find(item => item.value === age.value)?.label ?? age.value)
const cellId = (group, question) => group * 5 + question
const isSuper = (group, question) => cellId(group, question) === 24
const points = (group, question) => isSuper(group, question) ? 1000 : (question + 1) * 100
const completed = computed(() => Object.keys(answers.value).length)
const playable = computed(() => validateQuiz(groups.value))
const draftValid = computed(() => validateQuiz(draft.value))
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
const summary = computed(() => buildSummary(ageLabel.value, draft.value ?? [], teamMode.value, teams.value))

function loadQuiz() {
    let saved = null
    try {
        saved = JSON.parse(localStorage.getItem(storageKey()) || 'null')
    } catch {
        toast.addToast({ message: 'Не удалось прочитать сохранённый квиз. Загружен стандартный набор.' })
    }
    groups.value = validateQuiz(saved) ? saved : createQuiz(age.value)
    refreshDraftState()
}

function readDraftStorage() {
    try {
        const saved = JSON.parse(localStorage.getItem(draftStorageKey()) || 'null')
        return Array.isArray(saved) && saved.length === 5 &&
            saved.every(group => group && typeof group === 'object' && Array.isArray(group.questions))
            ? saved
            : null
    } catch {
        return null
    }
}

function refreshDraftState() {
    draftExists.value = readDraftStorage() !== null || localStorage.getItem(storageKey()) !== null
}

function writeDraftStorage() {
    if (!draft.value) return
    try {
        lastWrittenDraft = JSON.stringify(draft.value)
        localStorage.setItem(draftStorageKey(), lastWrittenDraft)
    } catch {
        wizardError.value = 'Не удалось сохранить черновик в браузере.'
    }
}

function scheduleDraftAutosave() {
    clearTimeout(autosaveTimer)
    autosaveTimer = setTimeout(writeDraftStorage, 500)
}

watch(draft, () => {
    if (stage.value === 'constructor') scheduleDraftAutosave()
}, { deep: true })

const draftDirty = computed(() => stage.value === 'constructor' && draft.value !== null &&
    JSON.stringify(draft.value) !== lastWrittenDraft)
useFormSafety(draftDirty, null, { guardModalClose: false })

function openConstructor() {
    draft.value = copy(readDraftStorage() ?? groups.value)
    editGroup.value = 0
    wizardStep.value = 'questions'
    wizardError.value = ''
    lastWrittenDraft = ''
    stage.value = 'constructor'
}

function exitConstructor() {
    clearTimeout(autosaveTimer)
    writeDraftStorage()
    if (draftValid.value) {
        groups.value = copy(draft.value)
        try {
            localStorage.setItem(storageKey(), JSON.stringify(draft.value))
            localStorage.removeItem(draftStorageKey())
            toast.addToast({ message: 'Квиз сохранён' })
        } catch {
            toast.addToast({ message: 'Не удалось сохранить квиз в браузере. Попробуйте ещё раз или скачайте файл.' })
        }
    } else {
        toast.addToast({ message: 'Черновик сохранён: игра пока использует последний полный квиз' })
    }
    draft.value = null
    refreshDraftState()
    stage.value = 'lobby'
}

function nextStep() {
    wizardError.value = ''
    if (wizardStep.value === 'questions') {
        if (!draftValid.value) {
            wizardError.value = 'Заполните названия всех тем, по 5 вопросов и по четыре разных варианта ответа.'
            return
        }
        wizardStep.value = 'format'
        return
    }
    if (wizardStep.value === 'format' && teamMode.value && !validTeams.value) {
        wizardError.value = 'Нужно минимум 2 команды с уникальными непустыми названиями.'
        return
    }
    wizardStep.value = 'start'
}

function prevStep() {
    wizardError.value = ''
    wizardStep.value = wizardSteps[Math.max(0, wizardSteps.indexOf(wizardStep.value) - 1)]
}

function addQuestion() {
    draft.value[editGroup.value].questions.push(createEmptyQuestion())
}

function removeQuestion(gi, qi) {
    draft.value[gi].questions.splice(qi, 1)
}

function duplicateQuestion(gi, qi) {
    const questions = draft.value[gi].questions
    questions.splice(qi + 1, 0, copy(questions[qi]))
}

function shuffleQuestionOptions(gi, qi) {
    Object.assign(draft.value[gi].questions[qi], shuffleOptions(draft.value[gi].questions[qi]))
}

async function resetToBank() {
    if (!await confirm({
        title: 'Сбросить к банку?',
        message: `Все изменения вопросов будут заменены стандартным набором для возраста ${ageLabel.value}.`,
        confirmText: 'Сбросить'
    })) return
    draft.value = createQuiz(age.value)
    wizardError.value = ''
    toast.addToast({ message: 'Стандартные вопросы загружены в редактор' })
}

function exportQuiz() {
    if (!draftValid.value) {
        wizardError.value = 'Перед скачиванием заполните все поля квиза.'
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
        wizardError.value = ''
        toast.addToast({ message: 'Вопросы загружены в редактор' })
    } catch {
        wizardError.value = 'Не удалось открыть файл. Выберите квиз JSON для текущего возраста.'
    }
}

function addTeam() {
    teams.value.push({ id: nextTeamId, name: `Команда ${nextTeamId}`, members: [] })
    nextTeamId++
}

function removeTeam(id) {
    teams.value = teams.value.filter(team => team.id !== id)
    if (editingTeam.value === id) editingTeam.value = null
}

function resetGame() {
    activeCell.value = null
    answers.value = {}
    questionRevealed.value = false
    questionTeam.value = null
    answeringTeam.value = null
}

async function confirmRestart() {
    return (completed.value === 0 && !activeCell.value) || await confirm({
        title: 'Начать новую игру?',
        message: 'Набранные баллы и ответы будут сброшены.',
        confirmText: 'Начать'
    })
}

function enterPlay() {
    if (!fullscreen.active.value) {
        didActivateFullscreen = true
        void fullscreen.toggle()
    }
    document.body.classList.add('quiz-play-mode')
    stage.value = 'play'
}

function releaseFullscreen() {
    document.body.classList.remove('quiz-play-mode')
    if (didActivateFullscreen && fullscreen.active.value) void fullscreen.exit()
    didActivateFullscreen = false
}

function startPlay() {
    if (!playable.value) {
        toast.addToast({ message: 'Квиз для этого возраста пока не подготовлен.' })
        return
    }
    if (completed.value === 25) resetGame()
    enterPlay()
}

async function startFromConstructor() {
    if (!draftValid.value) {
        wizardError.value = 'Заполните названия всех тем, по 5 вопросов и по четыре разных варианта ответа.'
        return
    }
    if (teamMode.value && !validTeams.value) {
        wizardError.value = 'Нужно минимум 2 команды с уникальными непустыми названиями.'
        return
    }
    if (!await confirmRestart()) return
    groups.value = copy(draft.value)
    try {
        localStorage.setItem(storageKey(), JSON.stringify(draft.value))
        localStorage.removeItem(draftStorageKey())
    } catch {
        toast.addToast({ message: 'Не удалось сохранить квиз в браузере. Попробуйте ещё раз или скачайте файл.' })
    }
    refreshDraftState()
    resetGame()
    draft.value = null
    enterPlay()
}

async function exitGame() {
    if (!await confirm({
        title: 'Выйти из игры?',
        message: 'Ответы и баллы сохранятся: игру можно продолжить из лобби.',
        confirmText: 'Выйти'
    })) return
    releaseFullscreen()
    stage.value = 'lobby'
}

function playAgain() {
    resetGame()
    enterPlay()
}

function toLobbyFromResults() {
    releaseFullscreen()
    stage.value = 'lobby'
}

watch(completed, (value) => {
    if (value === 25 && stage.value === 'play') {
        releaseFullscreen()
        stage.value = 'results'
    }
})

async function changeAge(value) {
    if (value === age.value || !await confirmRestart()) return
    age.value = value
    resetGame()
    loadQuiz()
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
    const nextTile = board.value?.querySelector('.quiz-tile:not(:disabled)')
    const focusTarget = previousTile || nextTile
    focusTarget?.focus()
}

onBeforeUnmount(() => {
    clearTimeout(autosaveTimer)
    releaseFullscreen()
})

loadQuiz()
</script>

<template>
    <section class="game-view quiz-view app-table-scroll-region f fdc">
        <div v-if="stage === 'lobby'" class="game-lobby-grid">
            <header class="game-stage-head f fdc g6">
                <h2>Квиз</h2>
                <p class="game-muted">5 тем по 5 вопросов и суперигра на 1000 баллов. Выбирайте возраст и открывайте игровое поле.</p>
            </header>
            <div class="quiz-lobby-main f fdc g12">
                <AppTabs
                    :model-value="age"
                    :items="quizAges"
                    variant="pills"
                    aria-label="Возраст"
                    @change="event => changeAge(event.value)"
                />
                <GamePanel>
                    <template v-if="canEdit">
                        <GameCard
                            icon="edit"
                            :title="draftExists ? 'Продолжить конструктор' : 'Создать квиз'"
                            description="5 тем по 5 вопросов: текст вопроса, варианты ответа и правильный ответ."
                            @click="openConstructor"
                        />
                        <AppButton variant="primary" block :disabled="!playable" @click="startPlay">Играть</AppButton>
                    </template>
                    <template v-else>
                        <AppButton v-if="playable" variant="primary" block @click="startPlay">Играть</AppButton>
                        <p v-else class="game-muted">Квиз для этого возраста пока не подготовлен. Попросите учителя создать его в конструкторе.</p>
                    </template>
                </GamePanel>
            </div>
            <GamePanel as="aside">
                <strong>Как играть</strong>
                <p class="game-muted">Открывайте темы на игровом поле и отвечайте на вопросы: обычные вопросы стоят от 100 до 500 баллов, суперигра — 1000.</p>
                <p v-if="canEdit" class="game-muted">{{ draftExists ? 'На этом устройстве есть сохранённый квиз или черновик.' : 'Свой квиз можно подготовить в конструкторе.' }}</p>
            </GamePanel>
        </div>

        <template v-else-if="stage === 'constructor'">
            <header class="game-stage-head f fdc g6">
                <h2>{{ wizardTitles[wizardStep] }}</h2>
                <p class="game-muted">Конструктор квиза · шаг {{ wizardSteps.indexOf(wizardStep) + 1 }} из 3 · возраст {{ ageLabel }}</p>
            </header>

            <template v-if="wizardStep === 'questions'">
                <div class="f faic g12 fw">
                    <AppButton variant="secondary" icon="attach-doc" @click="importInput?.click()">Загрузить JSON</AppButton>
                    <AppButton variant="secondary" icon="download" @click="exportQuiz">Скачать JSON</AppButton>
                    <AppButton variant="secondary" @click="resetToBank">Сбросить к банку</AppButton>
                    <input ref="importInput" id="quiz-import" name="quiz-import" type="file" accept=".json,application/json" hidden @change="importQuiz" />
                </div>
                <div class="quiz-editor g24">
                    <nav class="quiz-editor-nav f fdc g12" aria-label="Темы квиза">
                        <AppButton
                            v-for="(group, gi) in draft" :key="gi"
                            class="quiz-topic-button f fdc falis g2"
                            :variant="editGroup === gi ? 'primary' : 'secondary'"
                            @click="editGroup = gi"
                        >
                            <strong>{{ group.title || `Тема ${gi + 1}` }}</strong>
                            <small>{{ group.questions.length }} из 5 вопросов</small>
                        </AppButton>
                    </nav>
                    <GamePanel class="quiz-editor-main">
                        <AppInput v-model="draft[editGroup].title" label="Название темы" />
                        <GamePanel v-for="(question, qi) in draft[editGroup].questions" :key="qi" as="article" class="quiz-question-card">
                            <header class="f faic fjcsb g12 fw">
                                <strong>{{ isSuper(editGroup, qi) ? 'Суперигра · 1000 баллов' : `Вопрос ${qi + 1} · ${points(editGroup, qi)} баллов` }}</strong>
                                <div class="f faic g6">
                                    <AppButton variant="ghost" size="sm" icon="refresh" icon-only :aria-label="`Перемешать варианты вопроса ${qi + 1}`" @click="shuffleQuestionOptions(editGroup, qi)" />
                                    <AppButton variant="ghost" size="sm" icon="files" icon-only :aria-label="`Дублировать вопрос ${qi + 1}`" @click="duplicateQuestion(editGroup, qi)" />
                                    <AppButton variant="ghost" size="sm" icon="trash" icon-only :aria-label="`Удалить вопрос ${qi + 1}`" @click="removeQuestion(editGroup, qi)" />
                                </div>
                            </header>
                            <AppTextarea v-model="question.text" :label="`Текст вопроса ${qi + 1}`" :rows="2" />
                            <div class="f fdc g6">
                                <div v-for="(_, oi) in question.options" :key="oi" class="f faic g6">
                                    <AppButton
                                        size="sm" icon="check-circle" icon-only
                                        :variant="question.correct === oi ? 'primary' : 'secondary'"
                                        :aria-pressed="question.correct === oi"
                                        :aria-label="`Вариант ${oi + 1} — правильный ответ`"
                                        @click="question.correct = oi"
                                    />
                                    <AppInput v-model="question.options[oi]" class="min-w-0" :aria-label="`Вариант ${oi + 1}`" />
                                </div>
                            </div>
                        </GamePanel>
                        <AppButton variant="outline" icon="plus" block @click="addQuestion">Добавить вопрос</AppButton>
                    </GamePanel>
                </div>
            </template>

            <template v-else-if="wizardStep === 'format'">
                <GamePanel>
                    <AppTabs v-model="teamModeTab" :items="teamModeTabs" variant="pills" size="sm" aria-label="Формат игры" />
                    <p class="game-muted">{{ teamMode ? 'Игра делится на команды: перед вопросом выбирайте, какая команда отвечает.' : 'Общий счёт без деления на команды.' }}</p>
                </GamePanel>
                <template v-if="teamMode">
                    <div class="quiz-team-grid g12">
                        <GamePanel v-for="team in teams" :key="team.id" class="quiz-team">
                            <div class="f faic g6">
                                <AppInput v-model="team.name" class="min-w-0" aria-label="Название команды" placeholder="Название команды" />
                                <AppButton v-if="teams.length > 2" variant="ghost" size="sm" icon="trash" icon-only aria-label="Удалить команду" @click="removeTeam(team.id)" />
                            </div>
                            <span v-if="team.members.length" class="game-muted">{{ team.members.map(person => person.name).join(', ') }}</span>
                            <AppButton variant="secondary" size="sm" @click="editingTeam = editingTeam === team.id ? null : team.id">
                                {{ editingTeam === team.id ? 'Готово' : 'Выбрать учеников' }} · {{ team.members.length }}
                            </AppButton>
                        </GamePanel>
                        <GamePanel class="quiz-team-add fjcc">
                            <AppButton variant="outline" size="sm" icon="plus" @click="addTeam">Добавить команду</AppButton>
                        </GamePanel>
                    </div>
                    <GamePanel v-if="editingTeam">
                        <strong>Состав команды</strong>
                        <GameParticipantPicker
                            :key="editingTeam"
                            v-model="teams.find(team => team.id === editingTeam).members"
                            :excluded-ids="teams.filter(team => team.id !== editingTeam).flatMap(team => team.members.map(person => person.id))"
                        />
                    </GamePanel>
                </template>
            </template>

            <template v-else>
                <GamePanel>
                    <div class="quiz-summary f fdc g12">
                        <div class="f faic fjcsb g12">
                            <span class="game-muted">Возраст</span>
                            <strong>{{ summary.age }}</strong>
                        </div>
                        <div class="f faic fjcsb g12">
                            <span class="game-muted">Вопросы</span>
                            <strong>{{ summary.structure }}</strong>
                        </div>
                        <div class="f faic fjcsb g12">
                            <span class="game-muted">Режим</span>
                            <strong>{{ summary.mode }}</strong>
                        </div>
                        <template v-if="teamMode">
                            <h3>Команды и состав</h3>
                            <div v-for="(team, ti) in summary.teams" :key="ti" class="f faic fjcsb g12">
                                <span class="game-muted">{{ team.name }}</span>
                                <span>{{ team.members.length ? team.members.join(', ') : 'Без состава' }}</span>
                            </div>
                        </template>
                    </div>
                    <div class="f faic g12 fw">
                        <AppButton variant="primary" @click="startFromConstructor">Начать игру</AppButton>
                        <AppButton variant="secondary" @click="prevStep">Назад</AppButton>
                    </div>
                </GamePanel>
            </template>

            <p v-if="wizardError" class="game-field-error" role="status">{{ wizardError }}</p>
            <footer class="quiz-wizard-footer f faic fjcsb g12 fw">
                <AppButton variant="outline" @click="exitConstructor">Сохранить и выйти</AppButton>
                <div v-if="wizardStep !== 'start'" class="f faic g12">
                    <AppButton v-if="wizardStep === 'format'" variant="secondary" @click="prevStep">Назад</AppButton>
                    <AppButton variant="primary" @click="nextStep">Далее</AppButton>
                </div>
            </footer>
        </template>

        <template v-else-if="stage === 'play'">
            <header class="game-stage-head f fdc g6">
                <h2>{{ ageLabel }}</h2>
                <p class="game-muted">Вопрос {{ Math.min(completed + 1, 25) }} из 25 · счёт: {{ score }} баллов</p>
            </header>
            <div class="quiz-play-bar f faic g12 fw">
                <div class="quiz-scorebar f faic fjcsb g12">
                    <template v-if="teamPlay">
                        <div v-for="team in teamScores" :key="team.id" class="f fdc g6" :class="{ 'quiz-current-team': activeCell && questionTeam === team.id }">
                            <span>{{ team.name }}</span><strong>{{ team.score }}</strong>
                        </div>
                    </template>
                    <div v-else class="f fdc g6"><span>Баллы</span><strong>{{ score }}</strong></div>
                    <div class="f fdc g6"><span>Сыграно</span><strong>{{ completed }} / 25</strong></div>
                    <div class="f fdc g6"><span>Верные ответы</span><strong>{{ correctCount }}</strong></div>
                </div>
                <AppButton variant="secondary" @click="exitGame">Выйти из игры</AppButton>
            </div>

            <div v-if="activeCell && currentQuestion" class="quiz-question g24">
                <template v-if="!questionRevealed">
                    <p ref="questionHeading" tabindex="-1" v-if="teamPlay">Кому показать вопрос?</p>
                    <div v-if="teamPlay" class="f faic g6 fw">
                        <AppButton :variant="questionTeam === null ? 'primary' : 'secondary'" @click="questionTeam = null">Всем командам</AppButton>
                        <AppButton v-for="team in teams" :key="team.id" :variant="questionTeam === team.id ? 'primary' : 'secondary'" @click="questionTeam = team.id">{{ team.name }}</AppButton>
                    </div>
                    <AppButton variant="primary" @click="revealQuestion">Показать вопрос</AppButton>
                </template>
                <template v-else>
                    <p v-if="teamPlay" class="quiz-question-team">{{ teamName(questionTeam) }}</p>
                    <h2 ref="questionHeading" tabindex="-1">{{ currentQuestion.text }}</h2>
                    <div v-if="teamPlay && !currentAnswer" class="f faic g6 fw" aria-label="Какая команда ответила">
                        <span>Кто ответил первым?</span>
                        <AppButton v-for="team in teams" :key="team.id" :variant="answeringTeam === team.id ? 'primary' : 'secondary'" @click="answeringTeam = team.id">{{ team.name }}</AppButton>
                    </div>
                    <div class="quiz-options g12">
                        <AppButton
                            v-for="(option, index) in currentQuestion.options" :key="index"
                            class="quiz-option f faic g12"
                            :class="{
                                'quiz-option-correct': currentAnswer && index === currentQuestion.correct,
                                'quiz-option-wrong': currentAnswer && index === currentAnswer.option && !currentAnswer.correct
                            }"
                            :disabled="Boolean(currentAnswer) || (teamPlay && answeringTeam === null)"
                            @click="answerQuestion(index)"
                        >
                            <span class="quiz-option-letter if faic fjcc">{{ ['А', 'Б', 'В', 'Г'][index] }}</span>
                            {{ option }}
                        </AppButton>
                    </div>
                    <div v-if="currentAnswer" class="quiz-result g12" role="status">
                        <strong>{{ currentAnswer.correct ? 'Правильно!' : currentAnswer.option === null ? 'Вопрос пропущен' : 'Хорошая попытка!' }}</strong>
                        <p v-if="teamPlay && currentAnswer.teamId">{{ teamName(currentAnswer.teamId) }} · {{ currentAnswer.correct ? '+' + currentAnswer.points : '0' }} баллов</p>
                        <p v-if="!currentAnswer.correct">Правильный ответ — {{ currentQuestion.options[currentQuestion.correct] }}</p>
                        <AppButton variant="primary" @click="returnToBoard">К игровому полю</AppButton>
                    </div>
                    <AppButton v-else-if="canEdit" variant="outline" @click="answerQuestion(null)">Никто не ответил</AppButton>
                </template>
            </div>

            <div v-else ref="board" class="quiz-board g12">
                <div v-for="(group, gi) in groups" :key="gi" class="quiz-column g6" :class="`quiz-column-${gi}`">
                    <h2 class="f faic fjcc">{{ group.title }}</h2>
                    <AppButton
                        v-for="(_, qi) in group.questions" :key="qi"
                        class="quiz-tile f fdc faic fjcc g6"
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

        <template v-else>
            <header class="game-stage-head f fdc g6">
                <h2>Итоги квиза</h2>
                <p class="game-muted">Возраст {{ ageLabel }} · сыграно {{ completed }} из 25 вопросов.</p>
            </header>
            <GamePanel class="quiz-results">
                <div class="quiz-result-stats g12">
                    <div class="f fdc g6"><span class="game-muted">Общий счёт</span><strong>{{ score }}</strong></div>
                    <div class="f fdc g6"><span class="game-muted">Верных ответов</span><strong>{{ correctCount }} из 25</strong></div>
                </div>
                <template v-if="teamPlay">
                    <h3>Команды</h3>
                    <div v-for="team in teamScores" :key="team.id" class="quiz-team-row f faic fjcsb g12" :class="{ 'quiz-team-winner': winningTeams.some(winner => winner.id === team.id) }">
                        <span>{{ team.name }}</span>
                        <strong>{{ team.score }}</strong>
                    </div>
                    <p class="game-muted">Победители: {{ winningTeams.map(team => team.name).join(', ') }}</p>
                </template>
                <div class="f faic g12 fw">
                    <AppButton variant="primary" @click="playAgain">Сыграть ещё раз</AppButton>
                    <AppButton variant="secondary" @click="toLobbyFromResults">В лобби</AppButton>
                </div>
            </GamePanel>
        </template>
    </section>
</template>

<style scoped src="./QuizView.css"></style>

<style>
/* Во время игры прячем плавающую кнопку быстрых действий: весь хром shell
   уже скрыт классом app-content-fullscreen, FAB в его список не входит. */
body.quiz-play-mode #app-quick-actions {
    display: none;
}
</style>