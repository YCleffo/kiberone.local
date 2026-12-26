<script setup>
import { canSubmitHomework } from '@/shared/lib/homeworkStatus.js'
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
    if (
        (content || file) &&
        (await homeworkStore.submitHomework(id, content || 'Файл прикреплен', file, assignmentId))
    ) {
        submissionContent.value[id] = ''
        submissionFile.value[id] = null
    }
}
</script>

<template>
    <div class="homework-student-page">
        <section class="section section-p homework-student-page__section">
            <div class="homework-page__container f fdc g24">
                <div class="f faic fjcsb g12 section__head homework-page__head">
                    <h2
                        class="title__section title__section-two homework-page__title"
                        data-aos="fade-up"
                        data-aos-duration="1000"
                    >
                        Домашние задания
                    </h2>
                </div>

                <AppLoading
                    v-if="homeworkStore.isLoading"
                    text="Загрузка заданий..."
                    class="f fjcc"
                />

                <AppEmptyState
                    v-else-if="homeworkStore.loadError"
                    title="Не удалось загрузить задания"
                    action-text="Повторить"
                    @action-click="homeworkStore.fetchHomeworks(true)"
                />
                <div v-else class="table-wrapper homework-page__content">
                    <HomeworkList
                        :homeworks="homeworks"
                        :card-props="homeworkCardProps"
                        empty-text="У вас пока нет домашних заданий"
                        empty-description="Когда преподаватель выдаст задание, оно появится здесь."
                    >
                        <template #submission-form="{ homework: hw }">
                            <div
                                v-if="canSubmitHomework(hw.submission?.status)"
                                class="homework-submission-form f fdc g12"
                            >
                                <div class="homework-submission-form__answer">
                                    <AppTextarea
                                        :id="`homework-answer-${hw.id}`"
                                        v-model="submissionContent[hw.id]"
                                        :name="`homework_answer_${hw.id}`"
                                        :rows="3"
                                        placeholder="Введите текст ответа или ссылку на решение"
                                        autocomplete="off"
                                        aria-label="Ответ на домашнее задание"
                                    />
                                </div>
                                <div class="homework-submission-form__file f fdc g6">
                                    <label
                                        class="homework-submission-form__label"
                                        :for="`homework-file-${hw.id}`"
                                    >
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
                                <AppButton
                                    variant="primary"
                                    size="md"
                                    block
                                    class="homework-submission-form__submit"
                                    @click="submitHomework(hw)"
                                    :disabled="!submissionContent[hw.id] && !submissionFile[hw.id]"
                                >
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
    width: 100%;
    max-width: 1320px;
    margin: 0 auto;
    padding: 0 0 var(--padding-24);
}

.homework-page__head {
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
    margin-top: auto;
    padding-top: var(--padding-12);
    color: var(--interactive-color);
    box-shadow: inset 0 1px 0 0 var(--blue__white-mutted-2);
}

.homework-submission-form__answer {
    width: 100%;
    min-width: 0;
}

.homework-submission-form__file {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-raised);
    box-shadow: var(--shadow-outline-surface);
}

.homework-submission-form__label {
    color: var(--interactive-color);
    font-size: var(--font-size-11);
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
    border-radius: var(--ui-radius);
    font-size: var(--font-size-13);
}

.homework-submission-form__file :deep(.app-file-dropzone__compact-placeholder) {
    color: var(--blue__white-mutted-6);
    opacity: 1;
    font-size: var(--font-size-11);
}

@container page (max-width: 768px) {
    .homework-page__container {
        gap: var(--gap-12);
        padding-bottom: var(--padding-12);
    }

    .homework-page__title {
        font-size: var(--font-size-24);
    }
}

@container page (max-width: 540px) {
    .homework-submission-form {
        gap: var(--gap-12);
        padding-top: var(--padding-16);
    }
}
</style>
