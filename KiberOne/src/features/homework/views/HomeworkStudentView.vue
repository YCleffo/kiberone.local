<script setup>
import { onMounted, computed, ref } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import HomeworkList from '@/features/homework/components/HomeworkList.vue'

const homeworkStore = useHomeworkStore()

const homeworks = computed(() => homeworkStore.homeworks)
const submissionContent = ref({})
const submissionFile = ref({})

const homeworkCardProps = {
    showStatus: true,
    showTutor: true
}

onMounted(() => {
    homeworkStore.fetchHomeworks()
})

const submitHomework = async (homework) => {
    const { id, homework_assignment_id: assignmentId } = homework
    const content = submissionContent.value[id]
    const file = submissionFile.value[id]
    if ((content || file) && await homeworkStore.submitHomework(id, content || 'Файл прикреплен', file, assignmentId)) {
        submissionContent.value[id] = ''
        submissionFile.value[id] = null
    }
}
</script>

<template>
    <div class="site-wrapper pb homework-student-page">
        <section class="section section-p homework-student-page__section">
            <div class="container__big homework-page__container">
                <div class="f faic fjcsb section__head homework-page__head">
                    <h2 class="title__section title__section-two homework-page__title" data-aos="fade-up" data-aos-duration="1000">
                        Домашние задания
                    </h2>
                </div>

                <AppLoading v-if="homeworkStore.isLoading" text="Загрузка заданий..." class="f fjcc" />

                <div v-else class="table-wrapper homework-page__content">
                    <HomeworkList :homeworks="homeworks" :card-props="homeworkCardProps"
                        empty-text="У вас пока нет домашних заданий">
                        <template #submission-form="{ homework: hw }">
                            <div v-if="!hw.submission?.status || hw.submission.status === 'rejected'"
                                class="homework-submission-form">
                                <div class="homework-submission-form__answer">
                                    <AppTextarea
                                        :id="`homework-answer-${hw.id}`"
                                        v-model="submissionContent[hw.id]"
                                        :name="`homework_answer_${hw.id}`"
                                        :rows="3"
                                        placeholder="Вставьте ссылку на решение (например, Repl.it) или текст ответа..."
                                        autocomplete="off"
                                        aria-label="Ответ на домашнее задание"
                                    />
                                </div>
                                <div class="homework-submission-form__file">
                                    <label class="homework-submission-form__label"
                                        :for="`homework-file-${hw.id}`">
                                        Или прикрепите файл:
                                    </label>
                                    <AppFileDropzone
                                        :id="`homework-file-${hw.id}`"
                                        :name="`homework_file_${hw.id}`"
                                        v-model="submissionFile[hw.id]"
                                        variant="compact"
                                        placeholder="Выбрать файл"
                                        hint="Файл не выбран"
                                        :max-size-mb="40"
                                        aria-label="Файл решения домашнего задания"
                                    />
                                </div>
                                <AppButton variant="secondary" class="w-100 homework-submission-form__submit"
                                    @click="submitHomework(hw)"
                                    :disabled="!submissionContent[hw.id] && !submissionFile[hw.id]">
                                    Отправить решение
                                </AppButton>
                            </div>
                        </template>
                    </HomeworkList>
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.homework-student-page {
    width: 100%;
    min-width: 0;
    color: var(--text-primary);
}

.homework-student-page__section {
    width: 100%;
}

.homework-page__container {
    display: flex;
    flex-direction: column;
    gap: var(--gap-24);
    width: 100%;
    max-width: 1320px;
    margin: 0 auto;
    padding: 0 0 var(--padding-24);
}

.homework-page__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
    min-width: 0;
}

.homework-page__title {
    margin: 0;
    color: var(--text-primary);
    font-size: var(--font-size-28);
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: -0.01em;
}

.homework-page__content {
    width: 100%;
    min-width: 0;
}

.homework-submission-form {
    --surface-control: var(--white-mutted-1);
    --border-control: var(--white-mutted-3);
    --text-primary: var(--white);
    --text-secondary: var(--white-mutted-7);
    --surface-selected: var(--white-mutted-4);
    --blue__white: var(--white-mutted-8);
    display: flex;
    flex-direction: column;
    gap: var(--padding-16);
    margin-top: auto;
    padding-top: var(--padding-24);
    color: var(--white);
    box-shadow: inset 0 1px 0 0 var(--white-mutted-15);
}

.homework-submission-form__answer {
    width: 100%;
    min-width: 0;
}

.homework-submission-form__file {
    display: flex;
    flex-direction: column;
    gap: var(--gap-6);
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--white-mutted-05);
    box-shadow: inset 0 0 0 1px var(--white-mutted-1);
}

.homework-submission-form__label {
    color: var(--white-mutted-8);
    font-size: var(--font-size-13);
    font-weight: 600;
    line-height: 1.3;
    cursor: pointer;
}

.homework-submission-form__file :deep(.app-file-dropzone__compact > div) {
    flex-wrap: wrap;
    row-gap: var(--gap-6);
}

.homework-submission-form__file :deep(.app-file-dropzone__compact-btn) {
    padding: 0 var(--padding-16);
    border-radius: var(--border-radius-16);
    font-size: var(--font-size-13);
}

.homework-submission-form__file :deep(.app-file-dropzone__compact-placeholder) {
    color: var(--white-mutted-7);
    opacity: 1;
    font-size: var(--font-size-13);
}

.homework-submission-form :deep(.homework-submission-form__submit) {
    min-height: var(--control-height-large);
    padding: 0 var(--padding-24);
    border-radius: var(--border-radius-30);
    font-size: var(--font-size-15);
    font-weight: 700;
    letter-spacing: 0.01em;
    text-transform: none;
    box-shadow: var(--shadow-elevation-small);
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        transform var(--motion-duration-quick) var(--motion-ease-standard);
}

.homework-submission-form :deep(.homework-submission-form__submit:hover:not(:disabled)) {
    box-shadow: var(--shadow-elevation-medium);
    transform: translateY(-1px);
}

@media (max-width: 768px) {
    .homework-page__container {
        gap: var(--gap-12);
        padding-bottom: var(--padding-12);
    }

    .homework-page__title {
        font-size: var(--font-size-24);
    }
}

@media (max-width: 480px) {
    .homework-submission-form {
        gap: var(--gap-12);
        padding-top: var(--padding-16);
    }

    .homework-submission-form :deep(.homework-submission-form__submit) {
        min-height: var(--control-height-medium);
    }
}

@media (prefers-reduced-motion: reduce) {
    .homework-submission-form :deep(.homework-submission-form__submit),
    .homework-submission-form :deep(.homework-submission-form__submit:hover:not(:disabled)) {
        transition: none;
        transform: none;
    }
}
</style>
