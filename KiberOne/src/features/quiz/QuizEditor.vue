<script setup>
import { computed, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppRadioGroup from '@/shared/ui/forms/choices/AppRadioGroup.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import GamePanel from '@/features/games/public/GamePanel.vue'
import { bankQuestions, toShuffledQuestion } from './quizBank.js'
import { createEmptyQuestion, shuffleOptions } from './quizQuestions.js'

const props = defineProps({ age: { type: String, required: true } })
const groups = defineModel({ type: Array, required: true })
const activeTopic = ref(0)
const activeQuestion = ref(0)
const topic = computed(() => groups.value[activeTopic.value])
const question = computed(() => topic.value.questions[activeQuestion.value])
const topics = computed(() => groups.value.map((group, index) => ({
    value: index,
    label: group.title.trim() || 'Тема ' + (index + 1)
})))
const questionTabs = computed(() => topic.value.questions.map((_, index) => ({
    value: index,
    label: String(index + 1)
})))
const answers = ['А', 'Б', 'В', 'Г'].map((label, value) => ({ label, value }))
const catalog = computed(() => bankQuestions(props.age))
const choices = computed(() => {
    const used = new Set(groups.value.flatMap(group => group.questions.map(item => item.text.trim())))
    return catalog.value.map(({ topic, question: [text] }, value) => ({
        value,
        label: topic + ' · ' + text,
        disabled: used.has(text)
    }))
})

watch([activeTopic, groups], () => { activeQuestion.value = 0 })

function duplicateQuestion() {
    insertQuestion({ ...question.value, options: [...question.value.options] })
}

function replaceQuestion(index) {
    topic.value.questions[activeQuestion.value] = toShuffledQuestion(catalog.value[index].question)
}

function insertQuestion(item) {
    const index = question.value ? activeQuestion.value + 1 : 0
    topic.value.questions.splice(index, 0, item)
    activeQuestion.value = index
}

function removeQuestion() {
    topic.value.questions.splice(activeQuestion.value, 1)
    activeQuestion.value = Math.max(0, Math.min(activeQuestion.value, topic.value.questions.length - 1))
}
</script>

<template>
    <AppTabs v-model="activeTopic" :items="topics" aria-label="Темы квиза" class="quiz-topics" />
    <AppInput v-model="topic.title" label="Название темы" />
    <div class="quiz-editor-tools f faic fw g12">
        <AppTabs
            v-if="questionTabs.length"
            v-model="activeQuestion"
            :items="questionTabs"
            variant="pills"
            aria-label="Вопросы темы"
        />
        <span class="game-muted">{{ topic.questions.length }} из 5</span>
        <AppButton
            v-if="topic.questions.length < 5"
            variant="secondary"
            size="sm"
            icon="plus"
            :icon-size="16"
            @click="insertQuestion(createEmptyQuestion())"
        >
            Добавить
        </AppButton>
    </div>

    <GamePanel v-if="question" as="article" class="quiz-question-card">
        <header class="f faic fjcsb g12 fw">
            <strong>
                {{ activeTopic === 4 && activeQuestion === 4 ? 'Суперигра · 1000 баллов' : 'Вопрос ' + (activeQuestion + 1) }}
            </strong>
            <div class="f faic g6">
                <AppButton
                    variant="ghost" size="sm" icon="refresh" icon-only aria-label="Перемешать варианты"
                    @click="topic.questions[activeQuestion] = shuffleOptions(question)"
                />
                <AppButton
                    v-if="topic.questions.length < 5"
                    variant="ghost" size="sm" icon="files" icon-only aria-label="Дублировать вопрос"
                    @click="duplicateQuestion"
                />
                <AppButton variant="ghost" size="sm" icon="trash" icon-only aria-label="Удалить вопрос" @click="removeQuestion" />
            </div>
        </header>
        <AppSelect
            :options="choices"
            placeholder="Выбрать из банка"
            aria-label="Выбрать вопрос из банка"
            search-placeholder="Поиск по теме или вопросу"
            dropdown-class="quiz-bank-options"
            @update:model-value="replaceQuestion"
        />
        <AppTextarea v-model="question.text" label="Текст вопроса" :rows="2" />
        <div class="quiz-answer-fields g12">
            <AppInput
                v-for="answer in answers"
                :key="answer.value"
                v-model="question.options[answer.value]"
                :label="'Ответ ' + answer.label"
            />
        </div>
        <div class="quiz-correct-answer f faic g12 fw">
            <strong>Правильный ответ</strong>
            <AppRadioGroup v-model="question.correct" :options="answers" aria-label="Правильный ответ">
                <template #option="{ option }">{{ option.label }}</template>
            </AppRadioGroup>
        </div>
    </GamePanel>
</template>
