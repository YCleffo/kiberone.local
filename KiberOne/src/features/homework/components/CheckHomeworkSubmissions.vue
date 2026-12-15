<script setup>
import { ref, onMounted, computed } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

import HomeworkAttachments from '@/features/homework/components/HomeworkAttachments.vue'

const homeworkStore = useHomeworkStore()
const modalStore = useModalStore()

const homework = computed(() => modalStore.params.homework)
const submissions = ref([])
const gradeComments = ref({})
const isLoading = ref(true)

onMounted(async () => {
    if (homework.value?.id) {
        submissions.value = await homeworkStore.fetchSubmissions(homework.value.id)
    }
    isLoading.value = false
})

const gradeSub = async (subId, status) => {
    const comment = gradeComments.value[subId] || ''
    const success = await homeworkStore.gradeSubmission(subId, status, comment)
    if (success) {
        // Refresh submissions
        if (homework.value?.id) {
            submissions.value = await homeworkStore.fetchSubmissions(homework.value.id)
        }
    }
}

const getStatusClass = (status) => {
    if (status === 'pending') return 'badge-warning'
    if (status === 'accepted') return 'badge-success'
    if (status === 'rejected') return 'badge-danger'
    return 'badge-secondary'
}

const getStatusVariant = (status) => {
    if (status === 'pending') return 'warning'
    if (status === 'accepted') return 'success'
    if (status === 'rejected') return 'danger'
    return 'secondary'
}

const getStatusText = (status) => {
    if (status === 'pending') return 'На проверке'
    if (status === 'accepted') return 'Принято'
    if (status === 'rejected') return 'Отклонено'
    return status
}
</script>

<template>
    <div class="submissions__container f fdc g24 scrollbar">
        <div v-if="isLoading" class="f fjcc w-100 p-3">
            <p>Загрузка ответов...</p>
        </div>

        <template v-else>
            <AppEmptyState
                v-if="submissions.length === 0"
                icon="files"
                title="Пока нет ни одного ответа."
                class="w-100 p-3 empty__message u__s"
            />

            <div class="f fdc g12 w-100" v-else>
                <div v-for="sub in submissions" :key="sub.id" class="submission__item f fdc g12">
                    <div class="f fjcsb faic w-100">
                        <strong>{{ sub.student?.first_name }} {{ sub.student?.last_name }}</strong>
                        <AppBadge
                            :variant="getStatusVariant(sub.status)"
                            class="badge"
                            :class="getStatusClass(sub.status)"
                        >
                            {{ getStatusText(sub.status) }}
                        </AppBadge>
                    </div>
                    <p class="submission__content"><strong>Ответ:</strong> {{ sub.content }}</p>

                    <div class="w-100">
                        <HomeworkAttachments
                            :attachments="sub.attachments"
                            :attached-file="sub.attached_file"
                        />
                    </div>

                    <div v-if="sub.status === 'pending'" class="f fdc g12 w-100">
                        <AppTextarea
                            :id="`submission-comment-${sub.id}`"
                            v-model="gradeComments[sub.id]"
                            :name="`submission_comment_${sub.id}`"
                            autocomplete="off"
                            class="submission__comment-input"
                            :rows="2"
                            placeholder="Комментарий..."
                            aria-label="Комментарий к домашнему заданию"
                        />
                        <div class="f g12 w-100">
                            <AppButton
                                variant="primary"
                                class="w-100 h-44"
                                @click="gradeSub(sub.id, 'accepted')"
                            >
                                Принять
                            </AppButton>
                            <AppButton
                                variant="danger"
                                class="w-100 h-44"
                                @click="gradeSub(sub.id, 'rejected')"
                            >
                                На доработку
                            </AppButton>
                        </div>
                    </div>
                    <div v-else class="w-100 submission__tutor-comment">
                        <p><strong>Ваш комментарий:</strong> {{ sub.tutor_comment || '—' }}</p>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>

<style scoped>
.submissions__container {
    width: 800px;
    max-width: 100%;
    margin: 0 auto;
    text-align: left;
}

.submission__item {
    background: var(--black-mutted-1);
    border-radius: var(--border-radius-10);
    padding: var(--padding-12);
    text-align: left;
}

.submission__download-link {
    color: var(--blue__white);
    font-weight: 500;
}

.submission__comment-input {
    width: 100%;
    background-color: var(--surface-raised);
    box-shadow: 0 0 0 2px var(--blue__white-mutted-2) inset;
    outline: none;
    color: var(--blue__white);
    border-radius: var(--border-radius-10);
    padding: var(--padding-12);
    resize: vertical;
    font-size: 15px;
    transition: box-shadow var(--app-transition-speed);
}

.submission__comment-input:focus {
    box-shadow: 0 0 0 2px var(--blue__white) inset;
}

.badge {
    padding: var(--padding-6) var(--padding-12);
    border-radius: 6px;
    font-size: 14px;
    font-weight: 600;
    display: inline-block;
}

.badge-secondary {
    background: var(--surface-neutral-disabled);
    color: var(--text-secondary);
}

.badge-warning {
    background: var(--accent-orange);
    color: var(--text-on-accent);
}

.badge-success {
    background: var(--status-success-bright);
    color: var(--text-on-accent);
}

.badge-danger {
    background: var(--status-danger-bright);
    color: var(--text-on-accent);
}
</style>
