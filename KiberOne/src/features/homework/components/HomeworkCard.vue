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
        default: 'grid__item__status badge'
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

const getStatusClass = (status) => {
    if (!status) return 'badge-secondary'
    if (status === 'pending') return 'badge-warning'
    if (status === 'accepted') return 'badge-success'
    if (status === 'rejected') return 'badge-danger'
    return 'badge-secondary'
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
                    <span
                        v-if="showStatus"
                        :class="[
                            'homework-card__status',
                            statusClass,
                            getStatusClass(submissionStatus)
                        ]"
                    >
                        {{ getStatusText(submissionStatus) }}
                    </span>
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
    padding: 14px 16px;
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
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
    gap: 12px;
    width: 100%;
    height: 100%;
    min-width: 0;
}

.homework-card__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    min-width: 0;
}

.homework-card__title,
.grid__item__title {
    flex: 1 1 180px;
    min-width: 0;
    margin: 0;
    color: var(--blue__white);
    font-size: 16px;
    font-weight: 700;
    line-height: 1.25;
    letter-spacing: 0;
    overflow-wrap: anywhere;
}

.homework-card__head-side {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    flex: 0 0 auto;
    max-width: 100%;
}

.homework-card__head-side :deep(.btn) {
    height: 36px !important;
    min-height: 36px !important;
    width: 36px !important;
    padding: 0 !important;
    flex: 0 0 36px;
}

.homework-card__status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 24px;
    padding: 3px 9px;
    border-radius: 999px;
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: 10px;
    font-weight: 700;
    line-height: 1.1;
    letter-spacing: 0.2px;
    text-transform: uppercase;
    white-space: nowrap;
}

.homework-card__status.badge-secondary {
    background-color: var(--main-color-mutted-1);
    color: var(--blue__white);
}

.homework-card__status.badge-warning {
    background-color: var(--status-warning-soft);
    color: var(--status-warning-text);
}

.homework-card__status.badge-success {
    background-color: var(--status-success-soft);
    color: var(--status-success-text);
}

.homework-card__status.badge-danger {
    background-color: var(--status-danger-soft-12);
    color: var(--status-danger-text);
}

.homework-card__body {
    display: flex;
    flex-direction: column;
    gap: 10px;
    flex: 1 1 auto;
    min-width: 0;
}

.homework-card__meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 104px), 1fr));
    gap: 6px;
    margin: 0;
    padding: 0;
}

.homework-card__meta-item {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
    padding: 6px 10px;
    border-radius: var(--border-radius-16);
    background-color: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.homework-card__meta-label {
    color: var(--blue__white-mutted-6);
    font-size: 9px;
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.homework-card__meta-value {
    margin: 0;
    color: var(--blue__white);
    font-size: 12px;
    font-weight: 600;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.homework-card__meta-sub {
    display: block;
    margin-top: 1px;
    color: var(--blue__white-mutted-6);
    font-size: 10.5px;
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
    font-size: 12.5px;
    line-height: 1.5;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.homework-card__description strong,
.grid__item__text strong {
    color: var(--blue__white);
}

.homework-card__panel {
    padding: 10px 12px;
    border-radius: var(--border-radius-16);
    background-color: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    color: var(--blue__white);
}

.homework-card__feedback {
    padding: 10px 12px !important;
    box-shadow:
        inset 3px 0 0 var(--blue__white-mutted-4),
        inset 0 0 0 1px var(--blue__white-mutted-2);
}

.homework-card__feedback--accepted {
    box-shadow:
        inset 3px 0 0 var(--status-success-text),
        inset 0 0 0 1px var(--blue__white-mutted-2);
}

.homework-card__feedback--rejected {
    box-shadow:
        inset 3px 0 0 var(--status-danger-text),
        inset 0 0 0 1px var(--blue__white-mutted-2);
}

.homework-card__submission-content {
    padding: 10px 12px !important;
}

.homework-card__panel-title {
    margin: 0;
    color: var(--blue__white);
    font-size: 11px;
    font-weight: 700;
    line-height: 1.3;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.homework-card__panel-text {
    margin: 4px 0 0;
    color: var(--blue__white-mutted-7);
    font-size: 12px;
    line-height: 1.45;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.solution-text {
    color: var(--blue__white);
}

.homework-card :deep(.homework-attachments) {
    display: flex;
    width: 100%;
}

.homework-card :deep(.homework-attachments__button) {
    align-self: flex-start;
    min-height: 36px !important;
    height: 36px;
    padding: 0 12px !important;
    border-radius: 999px !important;
    font-size: 11px !important;
    font-weight: 600;
    letter-spacing: 0;
    text-transform: none;
    gap: 6px;
    background-color: var(--surface-primary);
    color: var(--blue__white);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-3);
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard);
}

.homework-card :deep(.homework-attachments__button:hover) {
    background-color: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--blue__white);
}

.homework-card a,
.homework-card .file-link {
    color: var(--blue__white);
    text-decoration: underline;
    font-weight: 600;
}

.homework-card a:hover,
.homework-card .file-link:hover {
    opacity: 0.8;
}

@media (max-width: 640px) {
    .homework-card,
    .grid__item {
        padding: 12px;
        border-radius: 20px;
    }

    .homework-card__inner {
        gap: 10px;
    }

    .homework-card__title,
    .grid__item__title {
        font-size: 14px;
    }

    .homework-card__meta-item {
        padding: 5px 8px;
    }

    .homework-card__meta-label {
        font-size: 8.5px;
    }

    .homework-card__meta-value {
        font-size: 11px;
    }

    .homework-card__description,
    .grid__item__text {
        font-size: 11.5px;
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
