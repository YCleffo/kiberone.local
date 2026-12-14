<script setup>
import { onMounted, computed } from 'vue'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import HomeworkForm from '@/features/homework/forms/HomeworkForm.vue'
import CheckHomeworkSubmissions from '@/features/homework/components/CheckHomeworkSubmissions.vue'
import HomeworkList from '@/features/homework/components/HomeworkList.vue'
import { useEntityDelete } from '@/shared/lib/composables/useEntityDelete.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'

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

const openSubmissions = (hw) => {
    modalStore.openModal(`Ответы: ${hw.title}`, CheckHomeworkSubmissions, { homework: hw })
}

const { confirmAndDelete: confirmDeleteHomework } = useEntityDelete({
    deleteAction: (id) => homeworkStore.deleteHomework(id),
    title: 'Удалить задание?',
    message: (hw) => `Удалить задание «${hw?.title || ''}»? Ответы учеников тоже будут удалены.`,
    closeModalOnSuccess: false
})
</script>

<template>
    <div class="f fdc g24">
        <AppLoading v-if="homeworkStore.isLoading" text="Загрузка заданий..." class="f fjcc" />

        <div v-else class="table-wrapper f fdc fjcsb f1">
            <HomeworkList :homeworks="homeworks" :card-props="homeworkCardProps">
                <template #actions="{ homework: hw }">
                    <div class="f faic g6 hom__btn__anim">
                        <AppButton variant="secondary" class="p-0 w-44 h-44" hint-u="Проверить ответы"
                            aria-label="Проверить ответы" @click="openSubmissions(hw)">
                            <AppIcon name="eye" color="var(--main-color)" size="18" />
                        </AppButton>
                        <AppButton variant="danger" class="f faic fjcc p-0 w-44 h-44" hint-u="Удалить задание"
                            aria-label="Удалить задание" @click="confirmDeleteHomework(hw)">
                            <AppIcon name="close-small" color="var(--white)" size="18" />
                        </AppButton>
                    </div>
                </template>
                <template #empty>
                    <div class="f faic fjcc w-100 fdc g24 h-100">
                        <h3>Вы пока не выдавали домашних заданий.</h3>
                        <AppButton variant="primary" @click="modalStore.openModal('Новое задание', HomeworkForm)">
                            Добавить задание
                        </AppButton>
                    </div>
                </template>
            </HomeworkList>
            <AppButton v-if="homeworks.length > 0" variant="primary" class="w-100 h-80"
                @click="modalStore.openModal('Новое задание', HomeworkForm)">
                Добавить задание
            </AppButton>
        </div>
    </div>
</template>
