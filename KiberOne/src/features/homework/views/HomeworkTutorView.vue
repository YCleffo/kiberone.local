<script setup>
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { onMounted, computed } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import HomeworkForm from '@/features/homework/forms/HomeworkForm.vue'
import CheckHomeworkSubmissions from '@/features/homework/components/CheckHomeworkSubmissions.vue'
import HomeworkList from '@/features/homework/components/HomeworkList.vue'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'
import { useSearchTarget } from '@/shared/lib/composables/useSearchTarget.js'

const homeworkStore = useHomeworkStore()
const groupsStore = useGroupsStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()

const homeworks = computed(() => homeworkStore.homeworks)

const homeworkCardProps = {
    showGroup: true,
    innerClass: 'over__h',
    bodyClass: 'grid__item__body f fdc g6'
}

onMounted(async () => {
    try {
        await Promise.all([homeworkStore.fetchHomeworks(), groupsStore.loadGroups()])
    } catch (error) {
        errorModalStore.openErrorModal(
            getApiErrorMessage(error, 'Не удалось загрузить домашние задания и группы.')
        )
    }
})

const openAddHomework = () => modalStore.openModal('Новое задание', HomeworkForm)

usePageActions({
    id: 'homework-add',
    label: 'Добавить задание',
    icon: 'plus',
    action: openAddHomework
})

const openSubmissions = (hw) => {
    modalStore.openModal(`Ответы: ${hw.title}`, CheckHomeworkSubmissions, { homework: hw })
}

useSearchTarget('id', () => homeworks.value, openSubmissions)

const openEditHomework = (hw) => {
    modalStore.openModal('Редактирование задания', HomeworkForm, {
        mode: 'edit',
        homework: hw,
        onSaved: async () => {
            await homeworkStore.fetchHomeworks(true)
        }
    })
}

const { confirmAndDelete: confirmDeleteHomework } = useEntityDelete({
    deleteAction: (id) => homeworkStore.deleteHomework(id),
    title: 'Удалить задание?',
    message: (hw) => `Удалить задание «${hw?.title || ''}»? Ответы учеников тоже будут удалены.`,
    closeModalOnSuccess: false
})

const hwEditOptions = computed(() => homeworks.value)
usePageActions({
    id: 'homework-edit',
    icon: 'edit',
    label: 'Редактировать задание',
    order: 35,
    get hidden() {
        return homeworkStore.isLoading || Boolean(homeworkStore.loadError) || !hwEditOptions.value.length
    },
    children: () => hwEditOptions.value.map(hw => ({
        label: hw.title,
        action: () => openEditHomework(hw)
    }))
})
</script>

<template>
    <div class="homework-tutor-page f fdc g12 h-100">
        <div class="homework-tutor-scroll scrollbar f fdc g12 f-g-1">
            <AppLoading v-if="homeworkStore.isLoading" text="Загрузка заданий..." class="f fjcc" />

            <AppEmptyState
                v-else-if="homeworkStore.loadError"
                title="Не удалось загрузить задания"
                action-text="Повторить"
                @action-click="homeworkStore.fetchHomeworks(true)"
            />
            <template v-else>
                <HomeworkList :homeworks="homeworks" :card-props="homeworkCardProps">
                    <template #actions="{ homework: hw }">
                        <div class="f faic g6">
                            <AppButton
                                type="button"
                                variant="secondary"
                                icon-only
                                title="Проверить ответы"
                                hint-u="Проверить ответы"
                                aria-label="Проверить ответы"
                                @click="openSubmissions(hw)"
                            >
                                <AppIcon name="eye" color="var(--main-color)" size="18" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="secondary"
                                icon-only
                                title="Редактировать задание"
                                hint-u="Редактировать задание"
                                aria-label="Редактировать задание"
                                @click="openEditHomework(hw)"
                            >
                                <AppIcon name="edit" color="var(--main-color)" size="18" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="danger"
                                icon-only
                                title="Удалить задание"
                                hint-u="Удалить задание"
                                aria-label="Удалить задание"
                                @click="confirmDeleteHomework(hw)"
                            >
                                <AppIcon name="trash" color="var(--white)" size="18" />
                            </AppButton>
                        </div>
                    </template>
                    <template #empty>
                        <AppEmptyState
                            icon="files"
                            :icon-size="40"
                            title="Вы пока не выдавали домашних заданий"
                            description="Добавьте первое задание, выбрав группу и занятие."
                            action-text="Добавить задание"
                            class="homework-empty w-100"
                            @action-click="openAddHomework"
                        />
                    </template>
                </HomeworkList>
            </template>
        </div>
    </div>
</template>

<style scoped>
.homework-tutor-page {
    min-height: 0;
    color: var(--interactive-color);
}

.homework-tutor-scroll {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    padding: 0 var(--padding-4) var(--padding-84) 0;
}

.homework-empty {
    min-height: 220px;
    padding: var(--padding-24) var(--padding-16);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

@container page (max-width: 768px) {
    .homework-tutor-page {
        gap: var(--gap-8);
    }

    .homework-tutor-scroll {
        padding: 0 0 var(--padding-84) 0;
    }

    .homework-empty {
        min-height: 180px;
        padding: var(--padding-16) var(--padding-12);
        border-radius: var(--ui-radius);
    }


    }
</style>
