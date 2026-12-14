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
</script>

<template>
    <div :class="['grid__item w-100 f fdc', cardClass]">
        <div :class="innerClass || null">
            <div :class="headClass">
                <h3 class="grid__item__title">{{ homework.title }}</h3>
                <slot name="actions" :homework="homework" />
                <span v-if="showStatus" :class="[statusClass, getStatusClass(submissionStatus)]">
                    {{ getStatusText(submissionStatus) }}
                </span>
            </div>

            <div :class="bodyClass">
                <p v-if="showGroup" class="grid__item__text">
                    <strong>Группа:</strong> {{ homework.group?.name || '—' }}
                </p>
                <p class="grid__item__text">
                    <strong>Модуль:</strong> {{ homework.modul?.name || '—' }}
                </p>
                <p v-if="showTutor" class="grid__item__text">
                    <strong>Тьютор:</strong> {{ homework.tutor?.first_name }}
                    {{ homework.tutor?.last_name }}
                </p>
                <p class="grid__item__text">
                    <strong>Дедлайн:</strong> {{ formatDeadline(homework.deadline_at) }}
                </p>
                <hr :class="dividerClass" />
                <div class="grid__item__text mb-4">{{ homework.description }}</div>

                <HomeworkAttachments :attachments="homework.attachments" :attached-file="homework.attached_file" />

                <div v-if="hasTutorFeedback" :class="feedbackClass">
                    <p class="mb-1"><strong>Ответ от тьютора:</strong></p>
                    <p>{{ homework.submission?.tutor_comment || 'Без комментариев' }}</p>
                </div>

                <HomeworkAttachments v-if="hasSubmissionAttachments" :attachments="homework.submission?.attachments"
                    :attached-file="homework.submission?.attached_file" />

                <div v-if="showSubmissionContent && homework.submission?.content" :class="submissionContentClass">
                    <p class="mb-1"><strong>Текст решения ребенка:</strong></p>
                    <p :class="solutionTextClass">{{ homework.submission.content }}</p>
                </div>

                <slot name="submission-form" :homework="homework" />
            </div>
        </div>
    </div>
</template>
<style scoped>
.grid__item {
    background-color: var(--interactive-color) !important;
    color: var(--white) !important;
    border-radius: var(--border-radius-30) !important;
    padding: var(--padding-24) !important;
    transition: background-color var(--app-transition-speed) var(--motion-ease-standard);
}

.grid__item__title {
    color: var(--white) !important;
    font-size: 20px !important;
    font-weight: 700 !important;
}

.grid__item:hover .hom__btn__anim>* {
    transform: translateX(0);
}

.hom__btn__anim>* {
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
    transform: translateX(44px);
}

.grid__item:hover .hom__btn__anim>*:nth-child(2) {
    transition-delay: var(--motion-duration-instant);
}

.grid__item__text {
    color: var(--white) !important;
    opacity: 0.9;
}

.grid__item__text strong {
    color: var(--white) !important;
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

.grid__item .submission-feedback {
    background: var(--white-mutted-1) !important;
    border-radius: var(--border-radius-20, 12px) !important;
    color: var(--white) !important;
    padding: var(--padding-12) !important;
    box-shadow: inset 4px 0 0 var(--white) !important;
}

.grid__item .submission-content-box {
    background: var(--white-mutted-1) !important;
    border-radius: var(--border-radius-20, 12px) !important;
    color: var(--white) !important;
    padding: var(--padding-12) !important;
}

.grid__item .solution-text {
    color: var(--white) !important;
}

.grid__item .input,
.grid__item textarea {
    background: var(--white-mutted-1) !important;
    box-shadow: 0 0 2px 0 var(--white-mutted-2) !important;
    color: var(--white) !important;
}

.grid__item .input::placeholder,
.grid__item textarea::placeholder {
    color: var(--text-secondary) !important;
}

.grid__item .input:focus,
.grid__item textarea:focus {
    background: var(--white-mutted-15) !important;
    box-shadow: 0 0 0 2px var(--white) inset !important;
    outline: none !important;
}

.grid__item label {
    color: var(--white) !important;
}
</style>
