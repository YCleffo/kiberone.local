<script setup>
import { onMounted, computed, watch } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useParentStore } from '@/features/parent/public/parent.js'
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
    <div class="parent-scope parent-page parent-homework-page">
        <section class="section section-p parent-homework-page__section">
            <div class="parent-homework-page__container f fdc g24">
                <div class="f faic fjcsb g12 section__head parent-page-head parent-page-head--homework">
                    <div class="f fdc g6 min-w-0">
                        <h2
                            class="title__section title__section-two parent-homework-page__title"
                            data-aos="fade-up"
                            data-aos-duration="1000"
                        >
                            Домашние задания
                        </h2>
                        <p v-if="selectedChild" class="parent-page-subtitle">
                            Ученик:
                            <strong
                                >{{ selectedChild.first_name }}
                                {{ selectedChild.last_name }}</strong
                            >
                        </p>
                    </div>
                    <AppButton to="/parent-home" class="parent-back-btn f faic fjcc g6">
                        <AppIcon name="arrow-down" class="parent-icon-rotate-90" />
                        <span>В кабинет</span>
                    </AppButton>
                </div>

                <AppLoading
                    v-if="homeworkStore.isLoading"
                    class="parent-loading"
                    spinner-class="parent-spinner"
                />

                <AppEmptyState
                    v-else-if="homeworkStore.loadError"
                    title="Не удалось загрузить задания"
                    action-text="Повторить"
                    @action-click="homeworkStore.fetchHomeworks(true)"
                />
                <div v-else class="parent-homework-wrap">
                    <HomeworkList
                        :homeworks="homeworks"
                        :card-props="homeworkCardProps"
                        empty-text="У ребёнка пока нет домашних заданий"
                        empty-description="Здесь появятся задания и результаты их проверки."
                        empty-class="parent-empty-inline f fjcc w-100 mt-5"
                    />
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.parent-homework-page {
    width: 100%;
    min-width: 0;
    color: var(--text-primary);
}

.parent-homework-page__section {
    width: 100%;
}

.parent-homework-page__container {
    width: 100%;
    max-width: 1320px;
    margin: 0 auto;
    padding: 0 0 var(--padding-24);
}

.parent-page-head--homework {
    min-width: 0;
}

.parent-homework-page__title {
    margin: 0;
    color: var(--interactive-color);
    font-size: var(--font-size-28);
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: -0.01em;
}

.parent-page-subtitle {
    margin: 0;
    max-width: 720px;
    color: var(--text-secondary);
    font-size: var(--font-size-16);
    line-height: 1.4;
}

.parent-page-subtitle strong {
    color: var(--interactive-color);
    font-weight: 700;
}

.parent-back-btn {
    flex: 0 0 auto;
    min-height: var(--control-height-medium);
    padding: 0 var(--padding-24);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--interactive-color);
    text-decoration: none;
    font-weight: 600;
    box-shadow: inset 0 0 0 1px var(--border-control);
    transition: background-color var(--motion-duration-quick) var(--motion-ease-standard);
}

.parent-icon-rotate-90 {
    transform: rotate(90deg);
}

.parent-loading {
    padding: var(--padding-24) 0;
    color: var(--interactive-color);
}

.parent-homework-wrap {
    width: 100%;
    min-width: 0;
}

.parent-empty-inline {
    color: var(--text-secondary);
    font-size: var(--font-size-16);
    text-align: center;
}

@container page (max-width: 1040px) {
    .parent-page-head--homework {
        align-items: stretch;
        flex-direction: column;
    }

    .parent-back-btn {
        width: 100%;
    }
}

@container page (max-width: 768px) {
    .parent-homework-page__container {
        gap: var(--gap-12);
        padding-bottom: var(--padding-12);
    }

    .parent-homework-page__title {
        font-size: var(--font-size-24);
    }
}

@media (prefers-reduced-motion: reduce) {
    .parent-back-btn {
        transition: none;
    }
}
</style>
