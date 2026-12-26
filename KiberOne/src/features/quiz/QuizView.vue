<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useContentFullscreen } from '@/shared/lib/composables/useContentFullscreen.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import GameCard from '@/features/games/public/GameCard.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import GameParticipantPicker from '@/features/games/public/GameParticipantPicker.vue'
import GameScreen from '@/features/games/public/GameScreen.vue'
import GameStep from '@/features/games/public/GameStep.vue'
import QuizEditor from './QuizEditor.vue'
import { buildSummary, quizAges, validateQuiz } from './quizQuestions.js'
import { bankSets, buildQuizFromBankSet } from './quizBank.js'

const auth = useAuthStore()
const toast = useToastStore()
const confirm = useConfirm()
const fullscreen = useContentFullscreen()
const canEdit = computed(() => auth.account?.actor_type === 'staff')

// Этапы как в играх: лобби → конструктор (staff) → игра → результаты.
const stage = ref('lobby')
const wizardStep = ref('questions')
const wizardSteps = ['questions', 'format', 'start']
const wizardTitles = { questions: 'Вопросы', format: 'Формат игры', start: 'Перед стартом' }
const age = ref('6-8')
const groups = ref([])
// Индекс набора банка, из которого собран текущий квиз; null — квиз создан вручную.
const bankSetIndex = ref(null)
const draft = ref(null)
const savedQuiz = ref(null)
const sets = computed(() => bankSets(age.value))
const setTitle = set => set.map(([topic]) => topic).join(' · ')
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
const screen = ref(null)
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

function startBankRound(index = bankSetIndex.value ?? 0) {
    bankSetIndex.value = index
    groups.value = buildQuizFromBankSet(age.value, index)
}

function loadQuiz() {
    savedQuiz.value = null
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey()) || 'null')
        if (validateQuiz(saved)) savedQuiz.value = saved
    } catch {
        toast.addToast({ message: 'Не удалось прочитать сохранённый квиз. Загружен стандартный набор.' })
    }
    if (savedQuiz.value) {
        groups.value = copy(savedQuiz.value)
        bankSetIndex.value = null
    } else {
        startBankRound(0)
    }
    draftExists.value = readDraftStorage() !== null
}

async function selectSet(index) {
    if (index === bankSetIndex.value || !await confirmRestart()) return
    resetGame()
    if (index === null) {
        groups.value = copy(savedQuiz.value)
        bankSetIndex.value = null
    } else {
        startBankRound(index)
    }
}

function readDraftStorage() {
    try {
        const saved = JSON.parse(localStorage.getItem(draftStorageKey()) || 'null')
        return Array.isArray(saved) && saved.length === 5 &&
            saved.every(group => typeof group?.title === 'string' && Array.isArray(group.questions) &&
                group.questions.every(item => typeof item?.text === 'string' && Array.isArray(item.options) &&
                    item.options.length === 4 && item.options.every(value => typeof value === 'string') &&
                    Number.isInteger(item.correct) && item.correct >= 0 && item.correct < 4))
            ? saved
            : null
    } catch {
        return null
    }
}

function writeDraftStorage() {
    if (!draft.value) return
    try {
        const data = JSON.stringify(draft.value)
        localStorage.setItem(draftStorageKey(), data)
        lastWrittenDraft = data
    } catch {
        wizardError.value = 'Не удалось сохранить черновик в браузере.'
    }
}

function scheduleDraftAutosave() {
    clearTimeout(autosaveTimer)
    autosaveTimer = setTimeout(writeDraftStorage, 500)
}

watch(draft, () => {
    if (stage.value === 'constructor' && draftDirty.value) scheduleDraftAutosave()
}, { deep: true })

const draftDirty = computed(() => stage.value === 'constructor' && draft.value !== null &&
    JSON.stringify(draft.value) !== lastWrittenDraft)
useFormSafety(draftDirty, null, { guardModalClose: false })

async function openConstructor(resume = false) {
    if (!resume && draftExists.value && !await confirm({
        title: 'Заменить черновик?',
        message: 'Вместо черновика откроется выбранный набор вопросов.',
        confirmText: 'Заменить'
    })) return
    draft.value = copy((resume && readDraftStorage()) || groups.value)
    wizardStep.value = 'questions'
    wizardError.value = ''
    lastWrittenDraft = JSON.stringify(draft.value)
    stage.value = 'constructor'
}

function saveQuiz() {
    clearTimeout(autosaveTimer)
    try {
        localStorage.setItem(storageKey(), JSON.stringify(draft.value))
        localStorage.removeItem(draftStorageKey())
    } catch {
        wizardError.value = 'Не удалось сохранить квиз в браузере. Попробуйте ещё раз или скачайте файл.'
        return false
    }
    savedQuiz.value = copy(draft.value)
    groups.value = copy(savedQuiz.value)
    bankSetIndex.value = null
    draftExists.value = false
    draft.value = null
    resetGame()
    return true
}

async function exitConstructor() {
    if (draftValid.value) {
        if (!await confirmRestart() || !saveQuiz()) return
        toast.addToast({ message: 'Квиз сохранён' })
    } else {
        clearTimeout(autosaveTimer)
        writeDraftStorage()
        if (lastWrittenDraft !== JSON.stringify(draft.value)) return
        toast.addToast({ message: 'Черновик сохранён' })
        draft.value = null
        draftExists.value = true
    }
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

async function resetToBank() {
    if (!await confirm({
        title: 'Сбросить к банку?',
        message: `Все изменения вопросов будут заменены стандартным набором для возраста ${ageLabel.value}.`,
        confirmText: 'Сбросить'
    })) return
    draft.value = buildQuizFromBankSet(age.value, bankSetIndex.value ?? 0)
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
    if (teamPlay.value && !validTeams.value) {
        toast.addToast({ message: 'Укажите уникальные названия команд в настройках квиза.' })
        return
    }
    if (!playable.value) {
        toast.addToast({ message: 'Квиз для этого возраста пока не подготовлен.' })
        return
    }
    if (completed.value === 25) {
        resetGame()
        if (bankSetIndex.value !== null) startBankRound()
    }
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
    if (!await confirmRestart() || !saveQuiz()) return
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
    if (bankSetIndex.value !== null) startBankRound()
    enterPlay()
}

function toLobbyFromResults() {
    releaseFullscreen()
    stage.value = 'lobby'
}

watch([stage, wizardStep], async () => {
    await nextTick()
    screen.value?.scrollToTop()
})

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
    if (draftDirty.value) writeDraftStorage()
    releaseFullscreen()
})

loadQuiz()

usePageActions(
    {
        id: 'quiz-edit',
        icon: 'edit',
        label: 'Редактировать вопросы',
        get hidden() {
            return stage.value !== 'lobby' || !canEdit.value
        },
        action: () => openConstructor()
    },
    {
        id: 'quiz-draft',
        icon: 'files',
        label: 'Открыть черновик',
        get hidden() {
            return stage.value !== 'lobby' || !canEdit.value || !draftExists.value
        },
        action: () => openConstructor(true)
    }
)
</script>

<template>
    <GameScreen ref="screen" title="Квиз" icon="quiz" class="quiz-view app-table-scroll-region">
        <template #actions>
            <div v-if="stage === 'lobby' && canEdit" class="f faic g6">
                <AppButton v-if="draftExists" variant="secondary" size="sm" @click="openConstructor(true)">
                    Черновик
                </AppButton>
                <AppButton variant="secondary" size="sm" icon="edit" :icon-size="16" @click="openConstructor()">
                    Вопросы
                </AppButton>
            </div>
            <AppButton v-else-if="stage === 'play'" variant="secondary" size="sm" @click="exitGame">Выйти из игры</AppButton>
        </template>

        <div v-if="stage === 'lobby'" class="game-lobby-grid">
            <GamePanel>
                <AppTabs
                    :model-value="age"
                    :items="quizAges"
                    variant="pills"
                    aria-label="Возраст"
                    @change="event => changeAge(event.value)"
                />
                <h3>Набор вопросов</h3>
                <div class="quiz-sets f fdc g6">
                    <GameCard
                        v-for="(set, index) in sets"
                        :key="index"
                        :title="'Набор ' + (index + 1)"
                        :description="setTitle(set)"
                        :active="index === bankSetIndex"
                        :aria-pressed="index === bankSetIndex"
                        @click="selectSet(index)"
                    />
                    <GameCard
                        v-if="savedQuiz"
                        title="Мой квиз"
                        :description="savedQuiz.map(group => group.title).join(' · ')"
                        :active="bankSetIndex === null"
                        :aria-pressed="bankSetIndex === null"
                        @click="selectSet(null)"
                    />
                </div>
            </GamePanel>
            <GamePanel as="aside" class="quiz-start-panel">
                <h3>{{ ageLabel }}</h3>
                <p class="game-muted">5 тем · 25 вопросов</p>
                <AppTabs v-if="canEdit" v-model="teamModeTab" :items="teamModeTabs" variant="pills" aria-label="Формат игры" />
                <p v-if="teamPlay" class="game-muted">{{ teams.map(team => team.name).join(' · ') }}</p>
                <p v-if="completed || activeCell" class="game-muted">Сыграно {{ completed }} из 25 · {{ score }} баллов</p>
                <AppButton variant="primary" block :disabled="!playable" @click="startPlay">
                    {{ completed < 25 && (completed || activeCell) ? 'Продолжить игру' : 'Играть' }}
                </AppButton>
            </GamePanel>
        </div>

        <GameStep
            v-else-if="stage === 'constructor'"
            :title="wizardTitles[wizardStep]"
            :description="ageLabel + ' · Шаг ' + (wizardSteps.indexOf(wizardStep) + 1) + ' из 3'"
        >
            <template v-if="wizardStep === 'questions'">
                <div class="quiz-file-actions f faic g6 fw">
                    <AppButton size="sm" variant="secondary" icon="attach-doc" :icon-size="16" aria-label="Загрузить квиз из JSON" @click="importInput?.click()">Загрузить</AppButton>
                    <AppButton size="sm" variant="secondary" icon="download" :icon-size="16" aria-label="Скачать квиз в JSON" @click="exportQuiz">Скачать</AppButton>
                    <AppButton size="sm" variant="secondary" icon="refresh" :icon-size="16" aria-label="Сбросить вопросы к банку" @click="resetToBank">Сбросить</AppButton>
                    <input ref="importInput" id="quiz-import" name="quiz-import" type="file" accept=".json,application/json" hidden @change="importQuiz" />
                </div>
                <QuizEditor v-model="draft" :age="age" />
            </template>

            <template v-else-if="wizardStep === 'format'">
                <GamePanel>
                    <AppTabs v-model="teamModeTab" :items="teamModeTabs" variant="pills" size="sm" aria-label="Формат игры" />
                    <p class="game-muted">{{ teamMode ? 'Игра делится на команды: перед вопросом выбирайте, какая команда отвечает.' : 'Общий счёт без деления на команды.' }}</p>
                </GamePanel>
                <template v-if="teamMode">
                    <div class="quiz-team-grid game-card-grid g12">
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
                </GamePanel>
            </template>

            <p v-if="wizardError" class="game-field-error" role="status">{{ wizardError }}</p>
            <template #actions>
                <AppButton variant="outline" @click="exitConstructor">
                    {{ draftValid ? 'Сохранить и выйти' : 'Сохранить черновик' }}
                </AppButton>
                <AppButton v-if="wizardStep !== 'questions'" variant="secondary" @click="prevStep">Назад</AppButton>
                <AppButton v-if="wizardStep !== 'start'" variant="primary" @click="nextStep">Далее</AppButton>
                <AppButton v-else variant="primary" @click="startFromConstructor">Начать игру</AppButton>
            </template>
        </GameStep>

        <template v-else-if="stage === 'play'">
            <div class="quiz-play-bar f faic g12 fw">
                <div class="quiz-scorebar game-surface-subtle f faic fjcsb g12 fw">
                    <template v-if="teamPlay">
                        <div v-for="team in teamScores" :key="team.id" class="f fdc g6" :class="{ 'quiz-current-team': activeCell && questionTeam === team.id }">
                            <span>{{ team.name }}</span><strong>{{ team.score }}</strong>
                        </div>
                    </template>
                    <div v-else class="f fdc g6"><span>Баллы</span><strong>{{ score }}</strong></div>
                    <div class="f fdc g6"><span>Сыграно</span><strong>{{ completed }} / 25</strong></div>
                    <div class="f fdc g6"><span>Верные ответы</span><strong>{{ correctCount }}</strong></div>
                </div>
            </div>

            <GamePanel v-if="activeCell && currentQuestion" class="quiz-question g24">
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
                            class="quiz-option game-surface-subtle f faic g12"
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
            </GamePanel>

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
                            <AppIcon :name="answers[cellId(gi, qi)].correct ? 'check' : 'close'" size="32" />
                            <small>{{ answers[cellId(gi, qi)].teamId ? teamName(answers[cellId(gi, qi)].teamId) : answers[cellId(gi, qi)].correct ? 'Верно' : 'Ответ дан' }}</small>
                        </template>
                        <template v-else-if="isSuper(gi, qi)">
                            <AppIcon name="star" size="32" />
                            <small>{{ superUnlocked ? 'Суперигра · 1000' : 'После 24 вопросов' }}</small>
                        </template>
                        <template v-else>{{ points(gi, qi) }}</template>
                    </AppButton>
                </div>
            </div>
        </template>

        <template v-else>
            <header class="game-stage-head f fdc g6">
                <h3>Итоги квиза</h3>
                <p class="game-muted">Возраст {{ ageLabel }} · сыграно {{ completed }} из 25 вопросов.</p>
            </header>
            <GamePanel class="quiz-results">
                <div class="quiz-result-stats game-card-grid g12">
                    <div class="f fdc g6"><span class="game-muted">Общий счёт</span><strong>{{ score }}</strong></div>
                    <div class="f fdc g6"><span class="game-muted">Верных ответов</span><strong>{{ correctCount }} из 25</strong></div>
                </div>
                <template v-if="teamPlay">
                    <h3>Команды</h3>
                    <div v-for="team in teamScores" :key="team.id" class="quiz-team-row game-surface-subtle f faic fjcsb g12" :class="{ 'quiz-team-winner': winningTeams.some(winner => winner.id === team.id) }">
                        <span>{{ team.name }}</span>
                        <strong>{{ team.score }}</strong>
                    </div>
                    <p class="game-muted">Победители: {{ winningTeams.map(team => team.name).join(', ') }}</p>
                </template>
                <div class="game-actions f faic g12 fw">
                    <AppButton variant="primary" @click="playAgain">Сыграть ещё раз</AppButton>
                    <AppButton variant="secondary" @click="toLobbyFromResults">В лобби</AppButton>
                </div>
            </GamePanel>
        </template>
    </GameScreen>
</template>

<style scoped src="./QuizView.css"></style>

<style>
/* Во время игры прячем плавающую кнопку быстрых действий: весь хром shell
   уже скрыт классом app-content-fullscreen, FAB в его список не входит. */
body.quiz-play-mode #app-quick-actions {
    display: none;
}
</style>