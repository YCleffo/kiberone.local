<script setup>
import { computed, nextTick, ref } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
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
const score = ref(0)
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
    score.value = 0
}

async function confirmRestart() {
    return completed.value === 0 || await confirm({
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
        toast.addToast({ message: 'Новая игра начата' })
    }
}

async function openQuestion(group, question) {
    const id = cellId(group, question)
    if (answers.value[id] || (id === 24 && !superUnlocked.value)) return
    activeCell.value = { group, question, id }
    await nextTick()
    questionHeading.value?.focus()
}

function answerQuestion(option) {
    if (!activeCell.value || currentAnswer.value) return
    const { id, group, question } = activeCell.value
    const correct = option === currentQuestion.value.correct
    answers.value[id] = { option, correct }
    if (correct) score.value += points(group, question)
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
        <header class="quiz-header">
            <div>
                <h1>Квиз</h1>
                <p>24 вопроса и суперигра</p>
            </div>
            <div v-if="!draft" class="quiz-age" aria-label="Возраст">
                <AppButton
                    v-for="item in quizAges" :key="item.value"
                    :variant="age === item.value ? 'primary' : 'outline'"
                    :aria-pressed="age === item.value"
                    @click="changeAge(item.value)"
                >{{ item.label }}</AppButton>
            </div>
            <div v-else class="quiz-editor-age">{{ quizAges.find(item => item.value === age).label }}</div>
        </header>

        <template v-if="draft">
            <div class="quiz-editor-toolbar">
                <h2>Конструктор вопросов</h2>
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

        <template v-else>
            <div class="quiz-scorebar">
                <div><span>Баллы</span><strong>{{ score }}</strong></div>
                <div><span>Сыграно</span><strong>{{ completed }} / 25</strong></div>
                <div><span>Верные ответы</span><strong>{{ correctCount }}</strong></div>
                <div class="quiz-actions">
                    <AppButton v-if="canEdit" variant="outline" @click="editQuiz">Конструктор</AppButton>
                    <AppButton variant="outline" @click="restart">Новая игра</AppButton>
                </div>
            </div>

            <div v-if="activeCell && currentQuestion" class="quiz-question">
                <AppButton variant="outline" @click="returnToBoard">← К полю</AppButton>
                <p class="quiz-question-category">{{ isSuper(activeCell.group, activeCell.question) ? 'Суперигра' : groups[activeCell.group].title }} · {{ points(activeCell.group, activeCell.question) }} баллов</p>
                <h2 ref="questionHeading" tabindex="-1">{{ currentQuestion.text }}</h2>
                <div class="quiz-options">
                    <AppButton
                        v-for="(option, index) in currentQuestion.options" :key="index"
                        class="quiz-option"
                        :class="{
                            'quiz-option-correct': currentAnswer && index === currentQuestion.correct,
                            'quiz-option-wrong': currentAnswer && index === currentAnswer.option && !currentAnswer.correct
                        }"
                        :disabled="Boolean(currentAnswer)"
                        @click="answerQuestion(index)"
                    >
                        <span class="quiz-option-letter">{{ ['А', 'Б', 'В', 'Г'][index] }}</span>
                        {{ option }}
                    </AppButton>
                </div>
                <div v-if="currentAnswer" class="quiz-result" role="status">
                    <h3>{{ currentAnswer.correct ? 'Правильно!' : 'Хорошая попытка!' }}</h3>
                    <p v-if="!currentAnswer.correct">Правильный ответ — {{ currentQuestion.options[currentQuestion.correct] }}</p>
                    <AppButton variant="primary" @click="returnToBoard">{{ completed === 25 ? 'Итоги игры' : 'К игровому полю' }}</AppButton>
                </div>
            </div>

            <div v-else ref="board" class="quiz-board">
                <div v-if="completed === 25" class="quiz-finish" role="status">
                    <h2>Игра завершена!</h2>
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
                            <small>{{ answers[cellId(gi, qi)].correct ? 'Верно' : 'Ответ дан' }}</small>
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
