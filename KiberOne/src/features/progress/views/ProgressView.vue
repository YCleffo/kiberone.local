<script setup>
import { computed, onMounted, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useProgressStore } from '@/features/progress/stores/progressStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { formatProgressDate } from '@/features/progress/lib/progressHelpers.js'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppStatSummaryGrid from '@/shared/ui/display/AppStatSummaryGrid.vue'

const parentStore = useParentStore()
const progressStore = useProgressStore()
const modalStore = useModalStore()

const isParent = computed(() => parentStore.isAuthenticated)
const profile = computed(() => progressStore.progress)
const summary = computed(() => profile.value?.summary || {})
const attendance = computed(
    () =>
        profile.value?.attendance || {
            total: 0,
            present: 0,
            absent: 0,
            rate: 0
        }
)
const homework = computed(
    () =>
        profile.value?.homework || {
            total: 0,
            completed: 0,
            checked: 0,
            pending: 0,
            overdue: 0,
            rate: 0
        }
)
const modules = computed(() => profile.value?.modules || [])
const upcomingDeadlines = computed(() => profile.value?.upcomingDeadlines || [])
const recentLessons = computed(() => profile.value?.recentLessons || [])

const selectedChildTitle = computed(() => {
    const child = parentStore.selectedChild
    if (!child) return ''
    return `${child.first_name || ''} ${child.last_name || ''}`.trim()
})

const profileTitle = computed(() => {
    if (isParent.value) return selectedChildTitle.value || 'Успеваемость ребёнка'
    return summary.value.studentName || 'Моя успеваемость'
})

const profileSubtitle = computed(() => {
    const groupName = summary.value.groupName
    if (isParent.value) {
        return groupName ? `Группа: ${groupName}` : 'Выберите ребёнка для просмотра успеваемости'
    }
    return groupName
        ? `Группа: ${groupName}`
        : 'Прогресс по модулям, посещаемости и домашним заданиям'
})

const statItems = computed(() => [
    {
        label: 'Посещаемость',
        value: `${attendance.value.rate}%`,
        hint: `Занятий: ${attendance.value.total}`
    },
    {
        label: 'Прогресс модулей',
        value: `${summary.value.averageProgress ?? 0}%`,
        hint: `Модулей: ${summary.value.modulesCount ?? modules.value.length}`
    },
    {
        label: 'Домашние задания',
        value: `${homework.value.checked || homework.value.completed}/${homework.value.total}`,
        hint: homework.value.pending > 0 ? `Ожидают: ${homework.value.pending}` : 'Актуально'
    },
    {
        label: 'Ближайшие дедлайны',
        value: upcomingDeadlines.value.length,
        hint: upcomingDeadlines.value.length > 0 ? 'Требуют внимания' : 'Нет срочных'
    }
])

const moduleStatusLabel = (status) => {
    if (status === 'completed') return 'Завершён'
    if (status === 'active') return 'Активен'
    if (status === 'cancelled') return 'Отменён'
    return 'Запланирован'
}

const moduleStatusVariant = (status) => {
    if (status === 'completed') return 'success'
    if (status === 'active') return 'primary'
    if (status === 'cancelled') return 'danger'
    return 'warning'
}

const attendanceStatusLabel = (status) => {
    const labels = {
        present: 'присутствовал',
        late: 'опоздал',
        absent: 'отсутствовал',
        excused: 'уважительная причина'
    }
    return labels[String(status || '').toLowerCase()] || status
}

const lessonStatusLabel = (status) => {
    if (status === 'completed') return 'Проведено'
    if (status === 'cancelled') return 'Отменено'
    return 'Запланировано'
}

const lessonStatusVariant = (status) => {
    if (status === 'completed') return 'success'
    if (status === 'cancelled') return 'danger'
    return 'warning'
}

const ensureParentChildren = async () => {
    if (!isParent.value) return
    if (Array.isArray(parentStore.children) && parentStore.children.length > 0) return
    try {
        const response = await api.get(apiConfig.parentChildData, { suppressErrorModal: true })
        const payload = response.data?.data || response.data || {}
        const children = Array.isArray(payload.children) ? payload.children : []
        parentStore.children = children
        if (!parentStore.selectedChild && children.length > 0) {
            parentStore.setSelectedChild(children[0])
        }
    } catch {
        // Ошибка загрузки детей будет отражена состоянием пустого списка.
    }
}

const load = async () => {
    await progressStore.loadProgress({
        role: isParent.value ? 'parent' : 'student',
        studentId: isParent.value ? (parentStore.selectedChild?.id ?? null) : null
    })
}

const selectChild = (child) => {
    parentStore.setSelectedChild(child)
}

watch(
    () => parentStore.selectedChild?.id,
    (newId, oldId) => {
        if (isParent.value && newId !== oldId) {
            void load()
        }
    }
)

onMounted(async () => {
    await ensureParentChildren()
    await load()
})
</script>

<template>
    <div class="progress-page f fdc g24 h-100" :class="{ full__screen: modalStore.isFullScreen }">
        <div class="scrollbar h-100 f fdc g24 progress-scroll">
            <header class="progress-header f fdc g12">
                <div class="f fdc g6">
                    <h2 class="progress-title">{{ profileTitle }}</h2>
                    <p class="progress-subtitle">{{ profileSubtitle }}</p>
                </div>

                <div
                    v-if="isParent && parentStore.children.length > 0"
                    class="progress-child-selector f faic g6 fw-w"
                    role="group"
                    aria-label="Выбор ребёнка"
                >
                    <span class="progress-child-label">Ребёнок:</span>
                    <AppButton
                        v-for="child in parentStore.children"
                        :key="child.id"
                        :variant="
                            parentStore.selectedChild?.id === child.id ? 'primary' : 'outline'
                        "
                        class="h-36 px-12 f-s-13"
                        @click="selectChild(child)"
                    >
                        {{
                            `${child.first_name || ''} ${child.last_name || ''}`.trim() ||
                            `Ученик ${child.id}`
                        }}
                    </AppButton>
                </div>
            </header>

            <AppLoading
                v-if="progressStore.isLoading && !profile"
                text="Загрузка успеваемости..."
            />

            <AppEmptyState
                v-else-if="progressStore.error"
                icon="security"
                title="Не удалось загрузить успеваемость"
                :description="progressStore.error"
                class="progress-state"
            >
                <AppButton variant="primary" class="h-44 px-24" @click="load">Повторить</AppButton>
            </AppEmptyState>

            <AppEmptyState
                v-else-if="isParent && !parentStore.selectedChild"
                icon="user-add"
                title="Ребёнок не выбран"
                description="Выберите ребёнка в кабинете родителя или в списке выше."
                class="progress-state"
            />

            <AppEmptyState
                v-else-if="!profile || !profile.hasContent"
                icon="module"
                title="Данных об успеваемости пока нет"
                description="Успеваемость появится после первых проведённых занятий и проверенных домашних заданий."
                class="progress-state"
            />

            <template v-else>
                <AppStatSummaryGrid :items="statItems" />

                <section
                    class="progress-section f fdc g12"
                    aria-labelledby="progress-attendance-title"
                >
                    <div class="f fdc g6">
                        <h3 id="progress-attendance-title" class="progress-section-title">
                            Посещаемость
                        </h3>
                        <p class="progress-section-subtitle">Общая посещаемость занятий</p>
                    </div>
                    <div class="attendance-summary f faic g24 fw-w">
                        <div class="attendance-rate-box f fdc g6">
                            <strong class="attendance-rate-value">{{ attendance.rate }}%</strong>
                            <span class="attendance-rate-label">посещено занятий</span>
                            <div
                                class="progress-track"
                                role="progressbar"
                                aria-label="Посещаемость"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-valuenow="attendance.rate"
                            >
                                <div
                                    class="progress-fill"
                                    :style="{ width: `${attendance.rate}%` }"
                                />
                            </div>
                        </div>
                        <dl class="attendance-details f faic g24 fw-w">
                            <div class="attendance-detail f fdc g6">
                                <dt>Всего занятий</dt>
                                <dd>{{ attendance.total }}</dd>
                            </div>
                            <div class="attendance-detail f fdc g6">
                                <dt>Посещено</dt>
                                <dd>{{ attendance.present }}</dd>
                            </div>
                            <div class="attendance-detail f fdc g6">
                                <dt>Пропущено</dt>
                                <dd>{{ attendance.absent }}</dd>
                            </div>
                        </dl>
                    </div>
                </section>

                <section
                    class="progress-section f fdc g12"
                    aria-labelledby="progress-modules-title"
                >
                    <div class="f fdc g6">
                        <h3 id="progress-modules-title" class="progress-section-title">Модули</h3>
                        <p class="progress-section-subtitle">
                            Прогресс прохождения учебных модулей
                        </p>
                    </div>
                    <div v-if="modules.length > 0" class="modules-grid">
                        <article
                            v-for="module in modules"
                            :key="module.id"
                            class="module-progress-card f fdc g12"
                        >
                            <div class="f faic fjcsb g12 fw-w">
                                <h4 class="module-progress-title">{{ module.title }}</h4>
                                <AppBadge :variant="moduleStatusVariant(module.status)">
                                    {{ moduleStatusLabel(module.status) }}
                                </AppBadge>
                            </div>
                            <p v-if="module.groupName" class="module-group-name">
                                {{ module.groupName }}
                            </p>
                            <div class="f fdc g6">
                                <div class="f faic fjcsb g12 f-s-13">
                                    <span
                                        >Пройдено: {{ module.completedLessons }} из
                                        {{ module.totalLessons }}</span
                                    >
                                    <strong>{{ module.progress }}%</strong>
                                </div>
                                <div
                                    class="progress-track"
                                    role="progressbar"
                                    :aria-label="`Прогресс модуля ${module.title}`"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-valuenow="module.progress"
                                >
                                    <div
                                        class="progress-fill"
                                        :style="{ width: `${module.progress}%` }"
                                    />
                                </div>
                            </div>
                        </article>
                    </div>
                    <p v-else class="progress-muted">Модули пока не назначены.</p>
                </section>

                <section
                    class="progress-section f fdc g12"
                    aria-labelledby="progress-homework-title"
                >
                    <div class="f fdc g6">
                        <h3 id="progress-homework-title" class="progress-section-title">
                            Домашние задания
                        </h3>
                        <p class="progress-section-subtitle">Статистика по домашним заданиям</p>
                    </div>
                    <div class="homework-stats f faic g24 fw-w">
                        <div class="homework-stat f fdc g6">
                            <span>Всего</span>
                            <strong>{{ homework.total }}</strong>
                        </div>
                        <div class="homework-stat f fdc g6">
                            <span>Выполнено</span>
                            <strong>{{ homework.completed }}</strong>
                        </div>
                        <div class="homework-stat f fdc g6">
                            <span>Проверено</span>
                            <strong>{{ homework.checked }}</strong>
                        </div>
                        <div class="homework-stat f fdc g6">
                            <span>Ожидают</span>
                            <strong>{{ homework.pending }}</strong>
                        </div>
                        <div class="homework-stat f fdc g6">
                            <span>Просрочено</span>
                            <strong>{{ homework.overdue }}</strong>
                        </div>
                    </div>
                    <div class="f fdc g6">
                        <div class="f faic fjcsb g12 f-s-13">
                            <span>Выполнение домашних заданий</span>
                            <strong>{{ homework.rate }}%</strong>
                        </div>
                        <div
                            class="progress-track"
                            role="progressbar"
                            aria-label="Выполнение домашних заданий"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-valuenow="homework.rate"
                        >
                            <div class="progress-fill" :style="{ width: `${homework.rate}%` }" />
                        </div>
                    </div>
                </section>

                <section
                    class="progress-section f fdc g12"
                    aria-labelledby="progress-deadlines-title"
                >
                    <div class="f fdc g6">
                        <h3 id="progress-deadlines-title" class="progress-section-title">
                            Ближайшие дедлайны
                        </h3>
                        <p class="progress-section-subtitle">
                            Задания, срок сдачи которых приближается
                        </p>
                    </div>
                    <ul v-if="upcomingDeadlines.length > 0" class="deadlines-list f fdc g6">
                        <li
                            v-for="deadline in upcomingDeadlines"
                            :key="deadline.id"
                            class="deadline-row f faic fjcsb g12 fw-w"
                        >
                            <div class="f fdc g4 min-w-0">
                                <strong class="deadline-title">{{ deadline.title }}</strong>
                                <span class="deadline-meta f-s-13">
                                    <template v-if="deadline.moduleName">{{
                                        deadline.moduleName
                                    }}</template>
                                    <template v-if="deadline.moduleName && deadline.lessonNumber">
                                        •
                                    </template>
                                    <template v-if="deadline.lessonNumber"
                                        >Занятие №{{ deadline.lessonNumber }}</template
                                    >
                                </span>
                            </div>
                            <div class="f faic g12 fw-w">
                                <span class="deadline-date">{{
                                    formatProgressDate(deadline.deadline)
                                }}</span>
                                <AppBadge v-if="deadline.status" variant="warning">
                                    {{ deadline.status }}
                                </AppBadge>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="progress-muted">Ближайших дедлайнов нет.</p>
                </section>

                <section
                    class="progress-section f fdc g12"
                    aria-labelledby="progress-lessons-title"
                >
                    <div class="f fdc g6">
                        <h3 id="progress-lessons-title" class="progress-section-title">
                            Последние занятия
                        </h3>
                        <p class="progress-section-subtitle">
                            Недавно проведённые и запланированные занятия
                        </p>
                    </div>
                    <ul v-if="recentLessons.length > 0" class="lessons-list f fdc g6">
                        <li
                            v-for="lesson in recentLessons"
                            :key="lesson.id"
                            class="lesson-progress-row f faic fjcsb g12 fw-w"
                        >
                            <div class="f fdc g4 min-w-0">
                                <strong class="lesson-progress-title">
                                    {{ lesson.moduleName || 'Занятие' }}
                                    <template v-if="lesson.lessonNumber">
                                        №{{ lesson.lessonNumber }}</template
                                    >
                                </strong>
                                <span class="lesson-progress-meta f-s-13">
                                    {{ formatProgressDate(lesson.startsAt) }}
                                    <template v-if="lesson.attendanceStatus">
                                        • Посещение:
                                        {{
                                            attendanceStatusLabel(lesson.attendanceStatus)
                                        }}</template
                                    >
                                    <template v-if="lesson.grade">
                                        • Оценка: {{ lesson.grade }}</template
                                    >
                                </span>
                            </div>
                            <AppBadge :variant="lessonStatusVariant(lesson.status)">
                                {{ lessonStatusLabel(lesson.status) }}
                            </AppBadge>
                        </li>
                    </ul>
                    <p v-else class="progress-muted">Занятий пока нет.</p>
                </section>
            </template>
        </div>
    </div>
</template>

<style scoped>
.progress-page {
    color: var(--text-primary);
    min-height: 0;
}

.progress-scroll {
    padding-bottom: var(--padding-24);
}

.progress-header {
    padding: var(--padding-24);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.progress-title {
    margin: 0;
    font-size: var(--font-size-24, 24px);
    font-weight: 700;
    color: var(--text-primary);
}

.progress-subtitle {
    margin: 0;
    font-size: var(--font-size-14);
    color: var(--text-secondary);
}

.progress-child-label {
    font-size: var(--font-size-13);
    font-weight: 700;
    color: var(--text-secondary);
}

.progress-state {
    min-height: 320px;
    padding: var(--padding-24);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.progress-section {
    padding: var(--padding-24);
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.progress-section-title {
    margin: 0;
    font-size: var(--font-size-18, 18px);
    font-weight: 700;
    color: var(--text-primary);
}

.progress-section-subtitle {
    margin: 0;
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.progress-muted {
    margin: 0;
    font-size: var(--font-size-14);
    color: var(--text-secondary);
}

.attendance-rate-box {
    flex: 1 1 220px;
    min-width: 200px;
}

.attendance-rate-value {
    font-size: 40px;
    line-height: 1;
    color: var(--interactive-color);
}

.attendance-rate-label {
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.attendance-details {
    margin: 0;
}

.attendance-detail {
    min-width: 120px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
}

.attendance-detail dt {
    font-size: var(--font-size-12);
    color: var(--text-secondary);
}

.attendance-detail dd {
    margin: 0;
    font-size: var(--font-size-20, 20px);
    font-weight: 700;
    color: var(--text-primary);
}

.progress-track {
    width: 100%;
    height: 8px;
    border-radius: var(--border-radius-30);
    background: var(--surface-selected);
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    border-radius: inherit;
    background: var(--interactive-color);
    transition: width var(--motion-duration-standard) var(--motion-ease-standard);
}

.modules-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: var(--gap-12);
}

.module-progress-card {
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.module-progress-title {
    margin: 0;
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.module-group-name {
    margin: 0;
    font-size: var(--font-size-12);
    color: var(--text-secondary);
}

.homework-stats {
    align-items: stretch;
}

.homework-stat {
    flex: 1 1 120px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
}

.homework-stat span {
    font-size: var(--font-size-12);
    color: var(--text-secondary);
}

.homework-stat strong {
    font-size: var(--font-size-20, 20px);
    color: var(--text-primary);
}

.deadlines-list,
.lessons-list {
    margin: 0;
    padding: 0;
    list-style: none;
}

.deadline-row,
.lesson-progress-row {
    padding: var(--padding-12);
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.deadline-title,
.lesson-progress-title {
    font-size: var(--font-size-15);
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.deadline-meta,
.lesson-progress-meta,
.deadline-date {
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.progress-page .f-s-13 {
    font-size: var(--font-size-13);
}

@media (prefers-reduced-motion: reduce) {
    .progress-page *,
    .progress-page *::before,
    .progress-page *::after {
        transition: none !important;
        animation: none !important;
    }
}
</style>
