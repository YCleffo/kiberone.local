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
    <div class="site-wrapper pb">
        <section class="section section-p">
            <div class="container__big">
                <div class="f faic fjcsb section__head">
                    <h2 class="title__section title__section-two" data-aos="fade-up" data-aos-duration="1000">
                        Домашние задания
                    </h2>
                </div>

                <AppLoading v-if="homeworkStore.isLoading" text="Загрузка заданий..." class="f fjcc" />

                <div v-else class="table-wrapper">
                    <HomeworkList :homeworks="homeworks" :card-props="homeworkCardProps"
                        empty-text="У вас пока нет домашних заданий">
                        <template #submission-form="{ homework: hw }">
                            <div v-if="!hw.submission?.status || hw.submission.status === 'rejected'" class="mt-auto pt-4">
                                <AppTextarea
                                    :id="`homework-answer-${hw.id}`"
                                    v-model="submissionContent[hw.id]"
                                    :name="`homework_answer_${hw.id}`"
                                    :rows="3"
                                    placeholder="Вставьте ссылку на решение (например, Repl.it) или текст ответа..."
                                    autocomplete="off"
                                    aria-label="Ответ на домашнее задание"
                                />
                                <div class="f fdc g6 mb-3">
                                    <label class="f-s-14 text-white-mutted">Или прикрепите файл:</label>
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
                                <AppButton variant="secondary" class="w-100" @click="submitHomework(hw)"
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
