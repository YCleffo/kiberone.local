<script setup>
import { onMounted, computed, watch } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import HomeworkList from '@/features/homework/components/HomeworkList.vue'

const homeworkStore = useHomeworkStore()
const parentStore = useParentStore()

const homeworks = computed(() => homeworkStore.homeworks)
const selectedChild = computed(() => parentStore.selectedChild)

const homeworkCardProps = {
    showStatus: true,
    showTutor: true,
    showSubmissionContent: true,
    cardClass: 'parent-hw-card',
    statusClass: 'parent-status-badge',
    dividerClass: 'parent-hw-divider',
    feedbackClass: 'parent-submission-feedback mt-3 p-3',
    submissionContentClass: 'parent-submission-content p-3',
    solutionTextClass: 'parent-solution-text'
}

onMounted(() => {
    homeworkStore.fetchHomeworks()
})

watch(
    () => parentStore.selectedChild?.id,
    () => {
        homeworkStore.fetchHomeworks(true)
    }
)
</script>

<template>
    <div class="parent-scope parent-page parent-homework-page site-wrapper pb">
        <section class="section section-p">
            <div class="container__big">
                <div class="f faic fjcsb section__head parent-page-head parent-page-head--homework">
                    <div class="f fdc g6 min-w-0">
                        <h2
                            class="title__section title__section-two"
                            data-aos="fade-up"
                            data-aos-duration="1000"
                        >
                            Домашние задания
                        </h2>
                        <p v-if="selectedChild" class="parent-page-subtitle">
                            Ученик:
                            <strong>{{ selectedChild.first_name }}
                                {{ selectedChild.last_name }}</strong>
                        </p>
                    </div>
                    <AppButton to="/parent-home" class="parent-back-btn f faic fjcc g6">
                        <AppIcon name="arrow-down" class="parent-icon-rotate-90" />
                        <span>В кабинет</span>
                    </AppButton>
                </div>

                <AppLoading v-if="homeworkStore.isLoading" class="parent-loading" spinner-class="parent-spinner" />

                <div v-else class="parent-homework-wrap">
                    <HomeworkList
                        :homeworks="homeworks"
                        :card-props="homeworkCardProps"
                        empty-text="У ребенка пока нет домашних заданий"
                        empty-class="parent-empty-inline f fjcc w-100 mt-5"
                    />
                </div>
            </div>
        </section>
    </div>
</template>
