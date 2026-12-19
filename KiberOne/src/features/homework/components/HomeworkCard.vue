<script setup>
import { computed } from 'vue'
import HomeworkAttachments from '@/features/homework/components/HomeworkAttachments.vue'

const props = defineProps({
    homework: {
        type: Object,
        required: true
    },
    showStatus: {
        type: Boolean,
        default: false
    },
    showGroup: {
        type: Boolean,
        default: false
    },
    showTutor: {
        type: Boolean,
        default: false
    },
    showSubmissionContent: {
        type: Boolean,
        default: false
    },
    cardClass: {
        type: [String, Array, Object],
        default: ''
    },
    innerClass: {
        type: [String, Array, Object],
        default: ''
    },
    headClass: {
        type: [String, Array, Object],
        default: 'grid__item__head f faic fjcsb g12'
    },
    bodyClass: {
        type: [String, Array, Object],
        default: 'grid__item__body f fdc'
    },
    statusClass: {
        type: [String, Array, Object],
        default: 'grid__item__status'
    },
    dividerClass: {
        type: [String, Array, Object],
        default: ''
    },
    feedbackClass: {
        type: [String, Array, Object],
        default: 'submission-feedback mt-3 p-3'
    },
    submissionContentClass: {
        type: [String, Array, Object],
        default: 'submission-content-box p-3'
    },
    solutionTextClass: {
        type: [String, Array, Object],
        default: 'solution-text'
    }
})

const formatDeadline = (dateStr) => {
    if (!dateStr) return '—'
    return new Date(dateStr).toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
}

const getStatusVariant = (status) => {
    if (!status) return 'secondary'
    if (status === 'pending') return 'warning'
    if (status === 'accepted') return 'success'
    if (status === 'rejected') return 'danger'
    return 'secondary'
}

const getStatusText = (status) => {
    if (!status) return 'Не сдано'
    if (status === 'pending') return 'На проверке'
    if (status === 'accepted') return 'Принято'
    if (status === 'rejected') return 'На доработку'
    return 'Неизвестно'
}

const submissionStatus = computed(() => props.homework.submission?.status || '')
const hasTutorFeedback = computed(() => ['accepted', 'rejected'].includes(submissionStatus.value))
const hasSubmissionAttachments = computed(
    () =>
        (Array.isArray(props.homework.submission?.attachments) &&
            props.homework.submission.attachments.length > 0) ||
        Boolean(props.homework.submission?.attached_file)
)
const moduleName = computed(() => props.homework.module?.name || props.homework.modul?.name || '—')
const tutorName = computed(
    () =>
        [props.homework.tutor?.first_name, props.homework.tutor?.last_name]
            .filter(Boolean)
            .join(' ') || '—'
)
const descriptionText = computed(() => String(props.homework.description || '').trim())
const feedbackModifier = computed(() =>
    submissionStatus.value === 'rejected'
        ? 'homework-card__feedback--rejected'
        : 'homework-card__feedback--accepted'
)
</script>

<template>
    <div :class="['grid__item', 'homework-card', 'w-100', 'f', 'fdc', cardClass]">
        <div :class="['homework-card__inner', innerClass]">
            <div :class="['homework-card__head', headClass]">
                <h3 class="grid__item__title homework-card__title">{{ homework.title }}</h3>
                <div v-if="showStatus || $slots.actions" class="homework-card__head-side">
                    <slot name="actions" :homework="homework" />
                    <AppBadge
                        v-if="showStatus"
                        :variant="getStatusVariant(submissionStatus)"
                        size="sm"
                        pill
                        :class="['homework-card__status', statusClass]"
                    >
                        {{ getStatusText(submissionStatus) }}
                    </AppBadge>
                </div>
            </div>

            <div :class="['homework-card__body', bodyClass]">
                <dl class="homework-card__meta">
                    <div v-if="showGroup" class="homework-card__meta-item">
                        <dt class="homework-card__meta-label">Группа</dt>
                        <dd class="homework-card__meta-value">{{ homework.group?.name || '—' }}</dd>
                    </div>
                    <div class="homework-card__meta-item">
                        <dt class="homework-card__meta-label">Модуль</dt>
                        <dd class="homework-card__meta-value">{{ moduleName }}</dd>
                    </div>
                    <div v-if="homework.lesson" class="homework-card__meta-item">
                        <dt class="homework-card__meta-label">Занятие</dt>
                        <dd class="homework-card__meta-value">
                            №{{ homework.lesson.lesson_number }}
                            <span v-if="homework.lesson.starts_at" class="homework-card__meta-sub">
                                от {{ formatDeadline(homework.lesson.starts_at) }}
                            </span>
                        </dd>
                    </div>
                    <div v-if="showTutor" class="homework-card__meta-item">
                        <dt class="homework-card__meta-label">Тьютор</dt>
                        <dd class="homework-card__meta-value">{{ tutorName }}</dd>
                    </div>
                    <div class="homework-card__meta-item">
                        <dt class="homework-card__meta-label">Дедлайн</dt>
                        <dd class="homework-card__meta-value">
                            {{ formatDeadline(homework.deadline_at) }}
                        </dd>
                    </div>
                </dl>

                <hr :class="['homework-card__divider', dividerClass]" />

                <p v-if="descriptionText" class="grid__item__text homework-card__description">
                    {{ descriptionText }}
                </p>

                <HomeworkAttachments
                    :attachments="homework.attachments"
                    :attached-file="homework.attached_file"
                />

                <div
                    v-if="hasTutorFeedback"
                    :class="['homework-card__panel', feedbackModifier, feedbackClass]"
                >
                    <p class="homework-card__panel-title">Ответ от тьютора:</p>
                    <p class="homework-card__panel-text">
                        {{ homework.submission?.tutor_comment || 'Без комментариев' }}
                    </p>
                </div>

                <HomeworkAttachments
                    v-if="hasSubmissionAttachments"
                    :attachments="homework.submission?.attachments"
                    :attached-file="homework.submission?.attached_file"
                />

                <div
                    v-if="showSubmissionContent && homework.submission?.content"
                    :class="[
                        'homework-card__panel',
                        'homework-card__submission-content',
                        submissionContentClass
                    ]"
                >
                    <p class="homework-card__panel-title">Текст решения ребенка:</p>
                    <p :class="['homework-card__panel-text', solutionTextClass]">
                        {{ homework.submission.content }}
                    </p>
                </div>

                <slot name="submission-form" :homework="homework" />
            </div>
        </div>
    </div>
</template>
<style scoped>
.homework-card,
.grid__item {
    width: 100%;
    min-width: 0;
    padding: var(--padding-14) var(--padding-16);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: var(--shadow-outline-surface);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.homework-card:hover,
.grid__item:hover {
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4);
}

.homework-card__inner {
    display: flex;
    flex-direction: column;
    gap: var(--gap-12);
    width: 100%;
    height: 100%;
    min-width: 0;
}

.homework-card__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--gap-8);
    min-width: 0;
}

.homework-card__title,
.grid__item__title {
    flex: 1 1 180px;
    min-width: 0;
    margin: 0;
    color: var(--interactive-color);
    font-size: var(--font-size-16);
    font-weight: 700;
    line-height: 1.25;
    letter-spacing: 0;
    overflow-wrap: anywhere;
}

.homework-card__head-side {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--gap-6);
    flex: 0 0 auto;
    max-width: 100%;
}

.homework-card__body {
    display: flex;
    flex-direction: column;
    gap: var(--gap-10);
    flex: 1 1 auto;
    min-width: 0;
}

.homework-card__meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 104px), 1fr));
    gap: var(--gap-6);
    margin: 0;
    padding: 0;
}

.homework-card__meta-item {
    display: flex;
    flex-direction: column;
    gap: var(--gap-2);
    min-width: 0;
    padding: var(--padding-6) var(--padding-10);
    border-radius: var(--ui-radius);
    background-color: var(--surface-raised);
    box-shadow: var(--shadow-outline-surface);
}

.homework-card__meta-label {
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-9);
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.homework-card__meta-value {
    margin: 0;
    color: var(--interactive-color);
    font-size: var(--font-size-12);
    font-weight: 600;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.homework-card__meta-sub {
    display: block;
    margin-top: var(--padding-1);
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-11);
    font-weight: 400;
    line-height: 1.25;
}

.homework-card__divider {
    width: 100%;
    height: 1px;
    margin: 0;
    border: 0;
    background-color: var(--blue__white-mutted-2);
}

.homework-card__description,
.grid__item__text {
    margin: 0;
    max-width: 100%;
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-13);
    line-height: 1.5;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.homework-card__description strong,
.grid__item__text strong {
    color: var(--interactive-color);
}

.homework-card__panel {
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-raised);
    box-shadow: var(--shadow-outline-surface);
    color: var(--interactive-color);
}

.homework-card__feedback {
    padding: var(--padding-10) var(--padding-12) !important;
    box-shadow:
        inset 3px 0 0 var(--blue__white-mutted-4),
        var(--shadow-outline-surface);
}

.homework-card__feedback--accepted {
    box-shadow:
        inset 3px 0 0 var(--status-success-text),
        var(--shadow-outline-surface);
}

.homework-card__feedback--rejected {
    box-shadow:
        inset 3px 0 0 var(--status-danger-text),
        var(--shadow-outline-surface);
}

.homework-card__submission-content {
    padding: var(--padding-10) var(--padding-12) !important;
}

.homework-card__panel-title {
    margin: 0;
    color: var(--interactive-color);
    font-size: var(--font-size-11);
    font-weight: 700;
    line-height: 1.3;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.homework-card__panel-text {
    margin: var(--padding-4) 0 0;
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
    line-height: 1.45;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.solution-text {
    color: var(--interactive-color);
}

.homework-card :deep(.homework-attachments) {
    display: flex;
    width: 100%;
}

.homework-card :deep(.homework-attachments__button) {
    align-self: flex-start;
    min-height: 36px !important;
    height: 36px;
    padding: 0 var(--padding-12) !important;
    border-radius: var(--ui-pill-radius) !important;
    font-size: var(--font-size-11) !important;
    font-weight: 600;
    letter-spacing: 0;
    text-transform: none;
    gap: var(--gap-6);
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-3);
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard);
}

.homework-card a,
.homework-card .file-link {
    color: var(--interactive-color);
    text-decoration: underline;
    font-weight: 600;
}

.homework-card a:hover,
.homework-card .file-link:hover {
    opacity: 0.8;
}

@media (max-width: 768px) {
    .homework-card,
    .grid__item {
        padding: var(--padding-12);
        border-radius: var(--ui-radius);
    }

    .homework-card__inner {
        gap: var(--gap-10);
    }

    .homework-card__title,
    .grid__item__title {
        font-size: var(--font-size-14);
    }

    .homework-card__meta-item {
        padding: var(--padding-5) var(--padding-8);
    }

    .homework-card__meta-label {
        font-size: var(--font-size-9);
    }

    .homework-card__meta-value {
        font-size: var(--font-size-11);
    }

    .homework-card__description,
    .grid__item__text {
        font-size: var(--font-size-12);
    }
}

@media (prefers-reduced-motion: reduce) {
    .homework-card,
    .grid__item,
    .homework-card :deep(.homework-attachments__button) {
        transition: none;
    }
}
</style>
