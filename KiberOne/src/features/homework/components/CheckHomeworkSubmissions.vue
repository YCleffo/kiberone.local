<script setup>
import { ref, onMounted, computed } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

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

const deleteSub = async (sub) => {
    const studentName = [sub.student?.first_name, sub.student?.last_name].filter(Boolean).join(' ')
    await confirmAction({
        title: 'Удалить ответ?',
        message: studentName
            ? `Ответ ученика ${studentName} будет удалён.`
            : 'Ответ ученика будет удалён.',
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const success = await homeworkStore.deleteSubmission(sub.id)
            if (success && homework.value?.id) {
                submissions.value = await homeworkStore.fetchSubmissions(homework.value.id)
            }
            return success
        }
    })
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
                        <div class="f faic g8">
                            <AppBadge :variant="getStatusVariant(sub.status)">
                                {{ getStatusText(sub.status) }}
                            </AppBadge>
                            <AppButton
                                type="button"
                                variant="danger"
                                icon-only
                                title="Удалить ответ"
                                aria-label="Удалить ответ"
                                hint-u="Удалить ответ"
                                @click="deleteSub(sub)"
                            >
                                <AppIcon name="trash" size="18" color="var(--white)" />
                            </AppButton>
                        </div>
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

</style>
