<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import { ref, onMounted, computed, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import ModuleForm from '@/features/staff/forms/ModuleForm.vue'
import LessonForm from '@/features/staff/forms/LessonForm.vue'
import LessonHomeworksModal from '@/features/staff/forms/LessonHomeworksModal.vue'
import ModuleCard from '@/features/staff/components/ModuleCard.vue'
import ModuleLessonsPanel from '@/features/staff/components/ModuleLessonsPanel.vue'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useGroupSelection } from '@/features/staff/composables/useGroupSelection.js'

const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const modulesStore = useModulesStore()
const groupModulesStore = useGroupModulesStore()
const studentDirectoryStore = useStudentDirectoryStore()
const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const lessonsStore = useLessonsStore()

const activeTab = ref('groups') // 'groups' | 'catalog'
const selectedGroupId = ref(null)
const expandedModuleId = ref(null)
const dropdownStates = ref({})

const { selectGroupByTime } = useGroupSelection(
    computed(() => groupsStore.groups),
    selectedGroupId
)

const selectedGroup = computed(() =>
    groupsStore.groups.find((group) => group.id === selectedGroupId.value)
)

const currentGroupModules = computed(() => {
    if (!selectedGroupId.value) return []
    return groupModulesStore.getModulesByGroup(selectedGroupId.value)
})

const getStudentCountByGroup = (group_id) => {
    if (!studentDirectoryStore.group_id_student_counts) return 0
    return studentDirectoryStore.group_id_student_counts[group_id] || 0
}

const selectGroup = async (group_id) => {
    selectedGroupId.value = group_id
    expandedModuleId.value = null
    dropdownStates.value['groupDropdown'] = false
    if (group_id) {
        await groupModulesStore.loadGroupModules(group_id, true)
    }
}

const toggleModuleLessons = (gm) => {
    expandedModuleId.value = expandedModuleId.value === gm.id ? null : gm.id
}

const refreshModuleData = async (groupModuleId) => {
    if (!selectedGroupId.value) return
    await Promise.all([
        groupModulesStore.loadGroupModules(selectedGroupId.value, true),
        groupModuleId ? lessonsStore.loadLessons(groupModuleId, true) : Promise.resolve([])
    ])
}

const openCreateLesson = (gm) => {
    modalStore.openModal('Новое занятие', LessonForm, {
        mode: 'create',
        groupModuleId: gm.id,
        onSaved: async () => {
            await refreshModuleData(gm.id)
        }
    })
}

const openEditLesson = (gm, lesson) => {
    modalStore.openModal(`Занятие №${lesson.lesson_number}`, LessonForm, {
        mode: 'edit',
        lesson,
        groupModuleId: gm.id,
        onSaved: async () => {
            await refreshModuleData(gm.id)
        }
    })
}

const handleDeleteLesson = async (gm, lesson) => {
    await confirmAction({
        title: 'Удалить занятие?',
        message: `Занятие №${lesson.lesson_number} будет удалено вместе с посещаемостью и домашними заданиями.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const result = await lessonsStore.deleteLesson(lesson.id, gm.id)
            if (result && result.success !== false) {
                await refreshModuleData(gm.id)
                return true
            }
            errorModalStore.openErrorModal(result?.message || 'Не удалось удалить занятие.')
            return false
        }
    })
}

const handleCancelLesson = async (gm, lesson) => {
    await confirmAction({
        title: 'Отменить занятие?',
        message: `Занятие №${lesson.lesson_number} будет отмечено как отменённое. Посещаемость и домашние задания сохранятся.`,
        variant: 'danger',
        confirmText: 'Отменить занятие',
        action: async () => {
            const result = await lessonsStore.cancelLessons([lesson.id], '', gm.id)
            if (result && result.success !== false) {
                await refreshModuleData(gm.id)
                return true
            }
            errorModalStore.openErrorModal(result?.message || 'Не удалось отменить занятие.')
            return false
        }
    })
}

const openLessonHomeworks = (gm, lesson) => {
    modalStore.openModal(`ДЗ занятия №${lesson.lesson_number}`, LessonHomeworksModal, {
        lessonId: lesson.id,
        lessonNumber: lesson.lesson_number,
        groupId: selectedGroupId.value,
        groupModuleId: gm.id,
        onChanged: async () => {
            await refreshModuleData(gm.id)
        }
    })
}

const openAddCatalogModuleModal = () => {
    modalStore.openModal('Новый модуль каталога', ModuleForm, { mode: 'create' })
}

const openEditCatalogModuleModal = (module) => {
    modulesStore.setCurrentModule(module)
    modalStore.openModal(`${module.name} | Редактирование`, ModuleForm, { mode: 'edit', module })
}

const handleActivateGroupModule = async (gm) => {
    try {
        const res = await groupModulesStore.activateGroupModule(gm.id, selectedGroupId.value)
        if (res && res.success !== false) {
            successModalStore.opensuccessModal('Успех', 'Модуль группы активирован!')
            await refreshModuleData(gm.id)
        } else {
            errorModalStore.openErrorModal(res?.message || 'Не удалось активировать модуль.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка активации модуля.')
    }
}

const handleCompleteGroupModule = async (gm) => {
    try {
        const res = await groupModulesStore.completeGroupModule(gm.id, selectedGroupId.value)
        if (res && res.success !== false) {
            successModalStore.opensuccessModal('Успех', 'Модуль группы завершен!')
            await refreshModuleData(gm.id)
        } else {
            errorModalStore.openErrorModal(res?.message || 'Не удалось завершить модуль.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка завершения модуля.')
    }
}

// Assign catalog module to group modal / dropdown state
const isAssigningModule = ref(false)
const selectedAssignModuleId = ref('')

const handleAssignModuleToGroup = async () => {
    if (!selectedAssignModuleId.value || !selectedGroupId.value) return

    try {
        const nextPos = currentGroupModules.value.length + 1
        const res = await groupModulesStore.assignModule(selectedGroupId.value, {
            module_id: selectedAssignModuleId.value,
            position: nextPos
        })
        if (res && res.success !== false) {
            isAssigningModule.value = false
            selectedAssignModuleId.value = ''
            successModalStore.opensuccessModal('Успех', 'Модуль назначен группе!')
        } else {
            errorModalStore.openErrorModal(res?.message || 'Не удалось назначить модуль группе.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка при назначении модуля.')
    }
}

onMounted(async () => {
    await groupsStore.loadGroups()
    await modulesStore.loadModules()
    await studentDirectoryStore.loadStudents()
    selectGroupByTime()
    if (selectedGroupId.value) {
        await groupModulesStore.loadGroupModules(selectedGroupId.value)
    }
})

watch(
    () => selectedGroupId.value,
    async (newGid) => {
        if (newGid) {
            await groupModulesStore.loadGroupModules(newGid)
        }
    }
)
</script>

<template>
    <div class="group f fdc g24 modules__page" :class="[{ full__screen: modalStore.isFullScreen === true }]">
        <div class="f fdc g24 h-100 modules__container">
            <!-- Tabs -->
            <div class="f faic fjcsb flex-wrap g12 m_t_6">
                <div class="f faic g12">
                    <AppButton
                        :variant="activeTab === 'groups' ? 'primary' : 'outline'"
                        class="h-44 px-20 f-s-15 font-weight-700"
                        @click="activeTab = 'groups'"
                    >
                        Модули групп
                    </AppButton>
                    <AppButton
                        :variant="activeTab === 'catalog' ? 'primary' : 'outline'"
                        class="h-44 px-20 f-s-15 font-weight-700"
                        @click="activeTab = 'catalog'"
                    >
                        Каталог модулей ({{ modulesStore.modules.length }})
                    </AppButton>
                </div>

                <AppButton
                    v-if="activeTab === 'catalog'"
                    variant="primary"
                    class="h-44 px-20"
                    @click="openAddCatalogModuleModal"
                >
                    + Добавить модуль в каталог
                </AppButton>
            </div>

            <!-- Group Selector (when on groups tab) -->
            <div v-if="activeTab === 'groups'" class="f faic g12 m__g__6 flex-wrap">
                <span class="group-select-label">Группа:</span>
                <AppDropdown v-model="dropdownStates['groupDropdown']" class="module-group-dropdown">
                    <template #header="{ isOpen }">
                        <AppButton
                            class="dropdown__button f-s-16 h-45 f faic fjcsb w-100"
                            :class="{ active: isOpen }"
                        >
                            <span>
                                {{
                                    selectedGroup
                                        ? `Группа: ${selectedGroup.name} (Учеников: ${getStudentCountByGroup(selectedGroup.id)}, Модулей: ${currentGroupModules.length})`
                                        : 'Выберите группу'
                                }}
                            </span>
                            <AppIcon
                                name="arrow-down"
                                color="var(--white)"
                                class="chevron-icon"
                                :class="{ 'rotate-180': isOpen }"
                            />
                        </AppButton>
                    </template>
                    <div class="dropdown__menu__scroll f fdc g12 scroll">
                        <div
                            v-for="group in groupsStore.groups"
                            :key="group.id"
                            class="f h-44 fjcsb faic dropdown__menu__iteam__white pointer w-100"
                            @click="selectGroup(group.id)"
                        >
                            <span>Группа: {{ group.name }}</span>
                            <div class="f g12">
                                <span>Учеников: {{ getStudentCountByGroup(group.id) }}</span>
                                <span>Модулей: {{ groupModulesStore.getModulesByGroup(group.id).length }}</span>
                            </div>
                        </div>
                    </div>
                </AppDropdown>

                <AppButton
                    v-if="selectedGroupId && !isAssigningModule"
                    variant="outline"
                    class="h-44 px-16"
                    @click="isAssigningModule = true"
                >
                    + Назначить модуль из каталога
                </AppButton>
            </div>

            <!-- Assign Module to Group inline selector -->
            <div v-if="activeTab === 'groups' && isAssigningModule" class="f faic g12 p-16 card-bg br-12 border-primary">
                <span class="font-weight-700">Назначить модуль группе:</span>
                            <AppSelect
                    id="assign-catalog-module"
                    v-model="selectedAssignModuleId"
                    name="module_id"
                    :options="modulesStore.modules.map((m) => ({ value: m.id, label: `${m.name} (${m.lessons_count})` }))"
                    placeholder="Выберите модуль из каталога"
                    aria-label="Модуль для назначения"
                    class="f-g-1"
                    :searchable="true"
                    close-on-select
                />
                <AppButton variant="primary" class="h-40 px-16" :disabled="!selectedAssignModuleId" @click="handleAssignModuleToGroup">
                    Назначить
                </AppButton>
                <AppButton variant="outline" class="h-40 px-16" @click="isAssigningModule = false">
                    Отмена
                </AppButton>
            </div>

            <!-- Content -->
            <div class="max__height__scroll__container scroll h-100">
                <!-- Group Modules View -->
                <div v-if="activeTab === 'groups'" class="modules-grid-wrapper">
                    <div v-if="!selectedGroupId" class="no-modules-card f fdc faic fjcc g24">
                        <AppIcon name="menu-dots" size="64" color="var(--main-color-mutted-6)" />
                        <span class="empty-title">Выберите группу для просмотра модулей</span>
                    </div>

                    <div v-else-if="currentGroupModules.length === 0" class="no-modules-card f fdc faic fjcc g24">
                        <AppIcon name="menu-dots" size="64" color="var(--main-color-mutted-6)" />
                        <div class="f fdc faic g6">
                            <span class="empty-title">Нет назначенных модулей</span>
                            <span class="empty-desc">Для этой группы пока не назначено ни одного учебного модуля.</span>
                        </div>
                        <AppButton variant="primary" class="h-44 px-24" @click="isAssigningModule = true">
                            + Назначить модуль из каталога
                        </AppButton>
                    </div>

                    <div v-else class="modules-grid">
                        <ModuleCard
                            v-for="gm in currentGroupModules"
                            :key="gm.id"
                            :group-module="gm"
                            :expanded="expandedModuleId === gm.id"
                            @activate="handleActivateGroupModule(gm)"
                            @complete="handleCompleteGroupModule(gm)"
                            @toggle-lessons="toggleModuleLessons(gm)"
                        >
                            <ModuleLessonsPanel
                                v-if="expandedModuleId === gm.id"
                                :group-module="gm"
                                @add-lesson="openCreateLesson(gm)"
                                @edit-lesson="(lesson) => openEditLesson(gm, lesson)"
                                @cancel-lesson="(lesson) => handleCancelLesson(gm, lesson)"
                                @delete-lesson="(lesson) => handleDeleteLesson(gm, lesson)"
                                @open-homeworks="(lesson) => openLessonHomeworks(gm, lesson)"
                            />
                        </ModuleCard>
                    </div>
                </div>

                <!-- Catalog Modules View -->
                <div v-else class="modules-grid-wrapper">
                    <div v-if="modulesStore.modules.length === 0" class="no-modules-card f fdc faic fjcc g24">
                        <AppIcon name="menu-dots" size="64" color="var(--main-color-mutted-6)" />
                        <div class="f fdc faic g6">
                            <span class="empty-title">Каталог модулей пуст</span>
                            <span class="empty-desc">Добавьте модули в глобальный справочник.</span>
                        </div>
                        <AppButton variant="primary" class="h-44 px-24" @click="openAddCatalogModuleModal">
                            + Добавить модуль в каталог
                        </AppButton>
                    </div>

                    <div v-else class="modules-grid">
                        <div
                            v-for="mod in modulesStore.modules"
                            :key="mod.id"
                            class="module-card pointer f fdc fjcsb"
                            @click="openEditCatalogModuleModal(mod)"
                        >
                            <div class="module-card-header f fjcsb faic">
                                <AppBadge variant="primary">
                                    {{ mod.lessons_count }} занятий
                                </AppBadge>
                                <span class="f-s-12 text-muted">ID: {{ mod.id }}</span>
                            </div>

                            <div class="module-card-body f fdc g12">
                                <h4 class="module-title">{{ mod.name }}</h4>
                                <p v-if="mod.description" class="module-desc">
                                    {{ mod.description }}
                                </p>
                            </div>

                            <div class="module-card-footer f faic fjcsb g8">
                                <span class="f-s-12 text-muted">Нажмите для редактирования</span>
                                <AppIcon name="arrow-right" size="16" color="var(--blue__white)" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.border-primary {
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}
.border-subtle {
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}
.card-bg {
    background: var(--surface-raised);
}
</style>
