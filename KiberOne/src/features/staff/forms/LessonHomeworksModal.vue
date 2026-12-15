<script setup>
import { onMounted, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import HomeworkForm from '@/features/homework/forms/HomeworkForm.vue'
import CheckHomeworkSubmissions from '@/features/homework/components/CheckHomeworkSubmissions.vue'

const props = defineProps({
    lessonId: {
        type: [Number, String],
        required: true
    },
    lessonNumber: {
        type: [Number, String],
        default: ''
    },
    groupId: {
        type: [Number, String],
        default: null
    },
    groupModuleId: {
        type: [Number, String],
        default: null
    },
    onChanged: {
        type: Function,
        default: null
    }
})

const modalStore = useModalStore()
const homeworkStore = useHomeworkStore()

const homeworks = ref([])
const isLoading = ref(false)

const loadLesson = async () => {
    isLoading.value = true
    try {
        const response = await api.get(apiConfig.lessonDetails(props.lessonId))
        const data = response?.data?.data ?? response?.data ?? {}
        homeworks.value = Array.isArray(data.homeworks) ? data.homeworks : []
    } catch {
        homeworks.value = []
    } finally {
        isLoading.value = false
    }
}

const notifyChanged = async () => {
    if (typeof props.onChanged === 'function') {
        await props.onChanged()
    }
}

const openAddHomework = () => {
    modalStore.openModal('Новое домашнее задание', HomeworkForm, {
        lesson_id: props.lessonId,
        group_id: props.groupId,
        onCreated: async () => {
            await loadLesson()
            await notifyChanged()
        }
    })
}

const openCheckSubmissions = (homework) => {
    modalStore.openModal(`Ответы: ${homework.title}`, CheckHomeworkSubmissions, { homework })
}

const deleteHomework = async (homework) => {
    await confirmAction({
        title: 'Удалить домашнее задание?',
        message: `Задание «${homework.title}» и все ответы учеников будут удалены.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const ok = await homeworkStore.deleteHomework(homework.id)
            if (ok) {
                await loadLesson()
                await notifyChanged()
            }
            return ok
        }
    })
}

const formatDeadline = (value) => {
    if (!value) return 'Без дедлайна'
    const date = new Date(String(value).replace(' ', 'T'))
    if (Number.isNaN(date.getTime())) return value
    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date)
}

onMounted(() => {
    loadLesson()
})
</script>

<template>
    <div class="lesson-homeworks f fdc g12">
        <div class="f faic fjcsb g12 fw-w">
            <div class="f fdc g4">
                <strong
                    >Домашние задания занятия{{ lessonNumber ? ` №${lessonNumber}` : '' }}</strong
                >
                <span class="f-s-12 text-muted">
                    Занятие: ID {{ lessonId
                    }}<template v-if="groupModuleId"> · модуль {{ groupModuleId }}</template>
                </span>
            </div>
            <AppButton variant="primary" class="h-40 px-16" @click="openAddHomework">
                + Добавить ДЗ
            </AppButton>
        </div>

        <AppLoading v-if="isLoading" text="Загрузка..." class="p-16" />

        <div v-else-if="homeworks.length === 0" class="f fdc faic fjcc g6 p-16 text-muted">
            <span>Для этого занятия ещё нет домашних заданий.</span>
            <span class="f-s-12">Создайте ДЗ, чтобы оно появилось у учеников группы.</span>
        </div>

        <div v-else class="f fdc g8">
            <div v-for="hw in homeworks" :key="hw.id" class="hw-row f fdc g8">
                <div class="f faic fjcsb g12 fw-w">
                    <div class="f fdc g4">
                        <strong>{{ hw.title }}</strong>
                        <span class="f-s-12 text-muted"
                            >Дедлайн: {{ formatDeadline(hw.deadline_at) }}</span
                        >
                    </div>
                    <AppBadge variant="default" class="f-s-12">ID {{ hw.id }}</AppBadge>
                </div>
                <div class="f faic fw-w g12 f-s-12 text-muted">
                    <span>Назначено: {{ hw.assigned_count }}</span>
                    <span>Ответов: {{ hw.submissions_count }}</span>
                    <span>Принято: {{ hw.accepted_count }}</span>
                    <span>На проверке: {{ hw.pending_count }}</span>
                </div>
                <div class="f faic g8 fw-w">
                    <AppButton
                        variant="outline"
                        class="h-32 px-12 f-s-12"
                        @click="openCheckSubmissions(hw)"
                    >
                        Проверить ответы
                    </AppButton>
                    <AppButton
                        variant="danger"
                        class="h-32 px-12 f-s-12"
                        @click="deleteHomework(hw)"
                    >
                        Удалить
                    </AppButton>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.p-16 {
    padding: var(--padding-16, 16px);
}

.hw-row {
    padding: var(--padding-12);
    border-radius: var(--border-radius-12, 12px);
    background: var(--surface-primary);
    box-shadow: 0 0 0 1px var(--border__line) inset;
}
</style>
