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
const moduleName = computed(
    () => props.homework.module?.name || props.homework.modul?.name || '—'
)
const tutorName = computed(() =>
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
                    <span v-if="showStatus"
                        :class="['homework-card__status', statusClass, getStatusClass(submissionStatus)]">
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
                        <dd class="homework-card__meta-value">{{ formatDeadline(homework.deadline_at) }}</dd>
                    </div>
                </dl>

                <hr :class="['homework-card__divider', dividerClass]" />

                <p v-if="descriptionText" class="grid__item__text homework-card__description">
                    {{ descriptionText }}
                </p>

                <HomeworkAttachments :attachments="homework.attachments" :attached-file="homework.attached_file" />

                <div v-if="hasTutorFeedback"
                    :class="['homework-card__panel', feedbackModifier, feedbackClass]">
                    <p class="homework-card__panel-title">Ответ от тьютора:</p>
                    <p class="homework-card__panel-text">
                        {{ homework.submission?.tutor_comment || 'Без комментариев' }}
                    </p>
                </div>

                <HomeworkAttachments v-if="hasSubmissionAttachments" :attachments="homework.submission?.attachments"
                    :attached-file="homework.submission?.attached_file" />

                <div v-if="showSubmissionContent && homework.submission?.content"
                    :class="['homework-card__panel', 'homework-card__submission-content', submissionContentClass]">
                    <p class="homework-card__panel-title">Текст решения ребенка:</p>
                    <p :class="['homework-card__panel-text', solutionTextClass]">{{ homework.submission.content }}</p>
                </div>

                <slot name="submission-form" :homework="homework" />
            </div>
        </div>
    </div>
</template>
<style scoped>
.grid__item {
    background:
        radial-gradient(circle at 100% 0%, var(--white-mutted-14), var(--white-mutted-03) 46%),
        var(--interactive-color) !important;
    color: var(--white) !important;
    border-radius: var(--border-radius-30) !important;
    padding: var(--padding-24) !important;
    box-shadow:
        inset 0 0 0 1px var(--white-mutted-12),
        var(--shadow-elevation-small);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.grid__item:hover {
    box-shadow:
        inset 0 0 0 1px var(--white-mutted-18),
        var(--shadow-elevation-medium);
}

.homework-card__inner {
    display: flex;
    flex-direction: column;
    gap: var(--padding-24);
    width: 100%;
    height: 100%;
    min-width: 0;
}

.homework-card__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: var(--gap-12);
    min-width: 0;
}

.homework-card__title,
.grid__item__title {
    flex: 1 1 220px;
    min-width: 0;
    margin: 0;
    color: var(--white) !important;
    font-size: var(--font-size-24) !important;
    font-weight: 700 !important;
    line-height: 1.25;
    letter-spacing: -0.01em;
    overflow-wrap: anywhere;
}

.homework-card__head-side {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--gap-12);
    flex: 0 0 auto;
    max-width: 100%;
}

.homework-card__status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: var(--badge-size-md);
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--border-radius-30);
    font-size: var(--font-size-13);
    font-weight: 700;
    line-height: 1;
    letter-spacing: 0.01em;
    white-space: nowrap;
    color: var(--white);
    background: var(--white-mutted-15);
    box-shadow: inset 0 0 0 1px var(--white-mutted-18);
}

.homework-card__status.badge-secondary {
    color: var(--white);
    background: var(--white-mutted-15);
    box-shadow: inset 0 0 0 1px var(--white-mutted-22);
}

.homework-card__status.badge-warning {
    color: var(--status-warning-text);
    background: var(--white);
    box-shadow: inset 0 0 0 1px var(--status-warning-soft);
}

.homework-card__status.badge-success {
    color: var(--status-success-text);
    background: var(--white);
    box-shadow: inset 0 0 0 1px var(--status-success-soft);
}

.homework-card__status.badge-danger {
    color: var(--white);
    background: var(--status-danger-fill);
    box-shadow: inset 0 0 0 1px var(--white-mutted-18);
}

.homework-card__body {
    display: flex;
    flex-direction: column;
    gap: var(--padding-16);
    flex: 1 1 auto;
    min-width: 0;
}

.homework-card__meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 112px), 1fr));
    gap: var(--gap-12);
    margin: 0;
    padding: 0;
}

.homework-card__meta-item {
    display: flex;
    flex-direction: column;
    gap: var(--gap-4);
    min-width: 0;
    padding: var(--padding-10) var(--padding-12);
    border-radius: var(--border-radius-16);
    background: var(--white-mutted-08);
    box-shadow: inset 0 0 0 1px var(--white-mutted-08);
}

.homework-card__meta-label {
    color: var(--white-mutted-7);
    font-size: var(--font-size-11);
    font-weight: 600;
    line-height: 1.25;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

.homework-card__meta-value {
    margin: 0;
    color: var(--white);
    font-size: var(--font-size-14);
    font-weight: 600;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.homework-card__meta-sub {
    display: block;
    margin-top: var(--gap-2);
    color: var(--white-mutted-7);
    font-size: var(--font-size-12);
    font-weight: 400;
    line-height: 1.3;
}

.homework-card__divider {
    width: 100%;
    height: 1px;
    margin: 0;
    border: 0;
    background: var(--white-mutted-15);
}

.grid__item__text {
    color: var(--white) !important;
    opacity: 0.92;
}

.grid__item__text strong {
    color: var(--white) !important;
}

.homework-card__description {
    max-width: 72ch;
    margin: 0;
    color: var(--white) !important;
    font-size: var(--font-size-15);
    line-height: 1.6;
    white-space: pre-line;
    overflow-wrap: anywhere;
    opacity: 0.94;
}

.homework-card__panel {
    padding: var(--padding-16);
    border-radius: var(--border-radius-20);
    color: var(--white);
    background: var(--white-mutted-1);
    box-shadow: inset 0 0 0 1px var(--white-mutted-12);
}

.homework-card__feedback {
    box-shadow:
        inset 4px 0 0 var(--white),
        inset 0 0 0 1px var(--white-mutted-12) !important;
    padding: var(--padding-16) !important;
}

.homework-card__feedback--accepted {
    box-shadow:
        inset 4px 0 0 var(--status-success),
        inset 0 0 0 1px var(--white-mutted-12) !important;
}

.homework-card__feedback--rejected {
    box-shadow:
        inset 4px 0 0 var(--status-danger),
        inset 0 0 0 1px var(--white-mutted-12) !important;
}

.homework-card__submission-content {
    padding: var(--padding-16) !important;
}

.homework-card__panel-title {
    margin: 0;
    color: var(--white);
    font-size: var(--font-size-13);
    font-weight: 700;
    line-height: 1.3;
    letter-spacing: 0.01em;
}

.homework-card__panel-text {
    margin: var(--padding-6) 0 0;
    color: var(--white-mutted-9);
    font-size: var(--font-size-14);
    line-height: 1.5;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.solution-text {
    color: var(--white) !important;
}

.homework-card :deep(.homework-attachments) {
    display: flex;
    width: 100%;
}

.homework-card :deep(.homework-attachments__button) {
    align-self: flex-start;
    min-height: var(--control-height-medium);
    padding: 0 var(--padding-16);
    border-radius: var(--border-radius-16);
    font-size: var(--font-size-14);
    font-weight: 600;
    letter-spacing: 0;
    text-transform: none;
    gap: var(--gap-6);
    background: var(--surface-primary);
    box-shadow: var(--shadow-elevation-small);
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard);
}

.homework-card :deep(.homework-attachments__button:hover) {
    background: var(--surface-control);
    box-shadow: var(--shadow-elevation-medium);
}

.grid__item:hover .hom__btn__anim > * {
    transform: translateX(0);
}

.hom__btn__anim > * {
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
    transform: translateX(44px);
}

.grid__item:hover .hom__btn__anim > *:nth-child(2) {
    transition-delay: var(--motion-duration-instant);
}

.grid__item a,
.grid__item .file-link {
    color: var(--white) !important;
    text-decoration: underline !important;
    font-weight: 600 !important;
}

.grid__item a:hover,
.grid__item .file-link:hover {
    opacity: 0.8 !important;
}

@media (max-width: 640px) {
    .grid__item {
        padding: var(--padding-16) !important;
        border-radius: var(--border-radius-24) !important;
    }

    .homework-card__inner {
        gap: var(--padding-16);
    }

    .homework-card__title,
    .grid__item__title {
        font-size: var(--font-size-20) !important;
    }
}

@media (prefers-reduced-motion: reduce) {
    .grid__item,
    .grid__item:hover .hom__btn__anim > *,
    .hom__btn__anim > *,
    .homework-card :deep(.homework-attachments__button) {
        transition: none;
    }

    .hom__btn__anim > * {
        transform: none;
    }
}
</style>
