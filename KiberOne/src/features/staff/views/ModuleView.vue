<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import StaffStudentPicker from '@/features/staff/public/StaffStudentPicker.vue'
import { ref, onMounted, onBeforeUnmount, computed, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import ModuleForm from '@/features/staff/forms/ModuleForm.vue'
import LessonForm from '@/features/staff/forms/LessonForm.vue'
import LessonHomeworksModal from '@/features/staff/forms/LessonHomeworksModal.vue'
import ModuleCard from '@/features/staff/components/ModuleCard.vue'
import ModuleLessonsPanel from '@/features/staff/components/ModuleLessonsPanel.vue'
import { useLessonsStore } from '@/features/staff/stores/lessonsStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useGroupSelection } from '@/features/staff/composables/useGroupSelection.js'
import { useSearchTarget } from '@/shared/lib/composables/useSearchTarget.js'

const modalStore = useModalStore()
const quickActions = useQuickActionsStore()
const groupsStore = useGroupsStore()
const modulesStore = useModulesStore()
const groupModulesStore = useGroupModulesStore()
const studentDirectoryStore = useStudentDirectoryStore()
const toastStore = useToastStore()
const errorModalStore = useErrorModalStore()
const lessonsStore = useLessonsStore()

const route = useRoute()
const router = useRouter()
const initialModuleGroupId = Number(route.query.group)
const initialModuleId = Number(route.query.module)
const activeTab = ref(route.query.tab === 'catalog' ? 'catalog' : 'groups')
const selectedGroupId = ref(
    Number.isFinite(initialModuleGroupId) && initialModuleGroupId > 0 ? initialModuleGroupId : null
)
const expandedModuleId = ref(
    Number.isFinite(initialModuleId) && initialModuleId > 0 ? initialModuleId : null
)
const isGroupPickerOpen = ref(false)
const pickerGroupId = ref(selectedGroupId.value ? String(selectedGroupId.value) : '')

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
    return studentDirectoryStore.groupStudentCounts[group_id] || 0
}

const moduleTabs = computed(() => [
    { value: 'groups', label: 'Модули групп' },
    { value: 'catalog', label: `Каталог модулей (${modulesStore.modules.length})` }
])

const groupFacts = computed(() => {
    const modules = currentGroupModules.value
    return [
        {
            label: 'Учеников',
            value: selectedGroup.value ? getStudentCountByGroup(selectedGroup.value.id) : 0
        },
        { label: 'Модулей', value: modules.length },
        { label: 'Активных', value: modules.filter((m) => m.status === 'active').length },
        { label: 'Завершено', value: modules.filter((m) => m.status === 'completed').length }
    ]
})

const syncModulesQuery = () => {
    const query = { ...route.query }
    if (activeTab.value === 'catalog') query.tab = 'catalog'
    else delete query.tab
    if (selectedGroupId.value) query.group = String(selectedGroupId.value)
    else delete query.group
    if (expandedModuleId.value) query.module = String(expandedModuleId.value)
    else delete query.module
    if (JSON.stringify(query) === JSON.stringify(route.query)) return
    router.push({ name: route.name || 'modules', query })
}

const setActiveTab = (tab) => {
    if (activeTab.value === tab) return
    activeTab.value = tab
    if (tab === 'catalog') expandedModuleId.value = null
    syncModulesQuery()
}

const selectGroup = async (group_id) => {
    const nextId = group_id ? Number(group_id) || group_id : null
    selectedGroupId.value = nextId
    expandedModuleId.value = null
    syncModulesQuery()
    if (nextId) {
        await groupModulesStore.loadGroupModules(nextId, true)
    }
}

watch(isGroupPickerOpen, (open) => {
    if (open) {
        pickerGroupId.value = selectedGroupId.value ? String(selectedGroupId.value) : ''
    }
})

watch(pickerGroupId, (value) => {
    if (!value) return
    const groupId = Number(value)
    if (!Number.isFinite(groupId) || groupId <= 0 || groupId === selectedGroupId.value) return
    isGroupPickerOpen.value = false
    selectGroup(groupId)
})

const toggleModuleLessons = (gm) => {
    expandedModuleId.value = expandedModuleId.value === gm.id ? null : gm.id
    syncModulesQuery()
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
        },
        successMessage: 'Занятие удалено'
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
        },
        successMessage: 'Занятие отменено'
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

useSearchTarget('catalogId', () => modulesStore.modules, openEditCatalogModuleModal)

const handleActivateGroupModule = async (gm) => {
    try {
        const res = await groupModulesStore.activateGroupModule(gm.id, selectedGroupId.value)
        if (res && res.success !== false) {
            toastStore.addToast({ message: 'Модуль группы активирован!' })
            await refreshModuleData(gm.id)
        } else {
            errorModalStore.openErrorModal(res?.message || 'Не удалось активировать модуль.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка активации модуля.')
    }
}

const handleDeleteGroupModule = async (gm) => {
    await confirmAction({
        title: 'Удалить модуль из группы?',
        message: `Модуль «${gm.module_name || gm.name || ''}» будет удалён из группы.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const res = await groupModulesStore.deleteGroupModule(gm.id, selectedGroupId.value)
            if (res && res.success !== false) {
                if (Number(expandedModuleId.value) === Number(gm.id)) {
                    expandedModuleId.value = null
                    syncModulesQuery()
                }
                await refreshModuleData()
                toastStore.addToast({ message: 'Модуль удалён из группы.' })
                return true
            }
            errorModalStore.openErrorModal(
                res?.error?.message || res?.message || 'Не удалось удалить модуль из группы.'
            )
            return false
        }
    })
}

const handleCompleteGroupModule = async (gm) => {
    try {
        const res = await groupModulesStore.completeGroupModule(gm.id, selectedGroupId.value)
        if (res && res.success !== false) {
            toastStore.addToast({ message: 'Модуль группы завершен!' })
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
            toastStore.addToast({ message: 'Модуль назначен группе!' })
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
    if (!selectedGroupId.value) {
        const activeGroup = selectGroupByTime()
        if (!activeGroup && groupsStore.groups.length > 0) {
            await selectGroup(groupsStore.groups[0].id)
        }
    }
    if (selectedGroupId.value) {
        await groupModulesStore.loadGroupModules(selectedGroupId.value)
    }
})

watch(
    () => [route.query.tab, route.query.group, route.query.module],
    async ([tab, group, moduleId]) => {
        const nextTab = tab === 'catalog' ? 'catalog' : 'groups'
        if (activeTab.value !== nextTab) activeTab.value = nextTab

        const nextGroup = Number(group)
        const validGroupId = Number.isFinite(nextGroup) && nextGroup > 0 ? nextGroup : null
        if (Number(selectedGroupId.value) !== Number(validGroupId)) {
            selectedGroupId.value = validGroupId
            expandedModuleId.value = null
            if (validGroupId) {
                await groupModulesStore.loadGroupModules(validGroupId)
            }
        }

        const nextModule = Number(moduleId)
        const validModuleId = Number.isFinite(nextModule) && nextModule > 0 ? nextModule : null
        if (Number(expandedModuleId.value) !== Number(validModuleId)) {
            expandedModuleId.value = validModuleId
        }
    }
)

watch(
    () => selectedGroupId.value,
    async (newGid) => {
        if (newGid) {
            await groupModulesStore.loadGroupModules(newGid)
        }
    }
)

watchEffect(() => {
    quickActions.registerAction({
        id: 'module-add',
        label: 'Добавить модуль',
        icon: 'plus',
        order: 10,
        hidden: activeTab.value !== 'catalog',
        action: openAddCatalogModuleModal
    })
    quickActions.registerAction({
        id: 'module-assign',
        label: 'Назначить модуль',
        icon: 'check',
        order: 20,
        hidden: !(activeTab.value === 'groups' && selectedGroupId.value && !isAssigningModule.value),
        action: () => { isAssigningModule.value = true }
    })
})

onBeforeUnmount(() => {
    quickActions.unregisterAction('module-add')
    quickActions.unregisterAction('module-assign')
})
</script>

<template>
    <div
        class="modules-page f fdc g12 h-100"
        :class="{ full__screen: modalStore.isFullScreen === true }"
    >
        <div class="modules-toolbar f fdc g12">
            <div class="modules-tabs-row f faic fjcsb g12 fw-w">
                <AppTabs
                    :model-value="activeTab"
                    :items="moduleTabs"
                    aria-label="Разделы модулей"
                    @update:model-value="setActiveTab"
                />

            </div>

            <template v-if="activeTab === 'groups'">
                <div class="modules-group-picker f fdc g6">
                    <AppButton
                        id="module-group-select"
                        variant="outline"
                        class="module-group-select-btn f faic fjcsb g8 w-100"
                        :aria-expanded="isGroupPickerOpen"
                        :aria-label="
                            selectedGroup ? `Группа: ${selectedGroup.name}` : 'Выбрать группу'
                        "
                        @click="isGroupPickerOpen = !isGroupPickerOpen"
                    >
                        <span class="module-group-picker__label">
                            {{ selectedGroup ? selectedGroup.name : 'Выбрать группу' }}
                        </span>
                        <AppIcon
                            name="arrow-down"
                            size="18"
                            :class="{ 'rotate-180': isGroupPickerOpen }"
                        />
                    </AppButton>

                    <div v-if="isGroupPickerOpen" class="modules-group-picker-panel scrollbar">
                        <StaffStudentPicker
                            v-model:group="pickerGroupId"
                            mode="group"
                            search-placeholder="Поиск группы"
                        />
                    </div>
                </div>

                <div v-if="selectedGroupId" class="modules-facts f faic g6 fw-w">
                    <span v-for="fact in groupFacts" :key="fact.label" class="module-fact">
                        {{ fact.label }}: <strong>{{ fact.value }}</strong>
                    </span>
                </div>

                <div v-if="isAssigningModule" class="modules-assign-panel f faic g12 fw-w">
                    <AppSelect
                        id="assign-catalog-module"
                        v-model="selectedAssignModuleId"
                        name="module_id"
                        label="Модуль из каталога"
                        :options="
                            modulesStore.modules.map((m) => ({
                                value: m.id,
                                label: `${m.name} (${m.lessons_count})`
                            }))
                        "
                        placeholder="Выберите модуль из каталога"
                        aria-label="Модуль для назначения"
                        class="modules-assign-select"
                        :searchable="true"
                        close-on-select
                    />
                    <div class="modules-assign-actions f faic g8 fw-w">
                        <AppButton
                            variant="primary"
                            class="h-40 px-16 f-s-12"
                            :disabled="!selectedAssignModuleId"
                            @click="handleAssignModuleToGroup"
                        >
                            Назначить
                        </AppButton>
                        <AppButton
                            variant="outline"
                            class="h-40 px-16 f-s-12"
                            @click="isAssigningModule = false"
                        >
                            Отмена
                        </AppButton>
                    </div>
                </div>
            </template>
        </div>

        <div class="modules-content scrollbar f fdc g12">
            <template v-if="activeTab === 'groups'">
                <div v-if="!selectedGroupId" class="no-modules-card f fdc faic fjcc g12">
                    <AppIcon name="menu-dots" size="44" color="var(--main-color-mutted-4)" />
                    <div class="f fdc faic g4">
                        <span class="empty-title">Выберите группу</span>
                        <span class="empty-desc"
                            >Модули, занятия и домашние задания появятся после выбора группы.</span
                        >
                    </div>
                </div>

                <div
                    v-else-if="currentGroupModules.length === 0"
                    class="no-modules-card f fdc faic fjcc g12"
                >
                    <AppIcon name="menu-dots" size="44" color="var(--main-color-mutted-4)" />
                    <div class="f fdc faic g4">
                        <span class="empty-title">Нет назначенных модулей</span>
                        <span class="empty-desc"
                            >Для этой группы пока не назначено ни одного учебного модуля.</span
                        >
                    </div>

                </div>

                <div v-else class="modules-list f fdc g12">
                    <ModuleCard
                        v-for="gm in currentGroupModules"
                        :key="gm.id"
                        :group-module="gm"
                        :expanded="expandedModuleId === gm.id"
                        @activate="handleActivateGroupModule(gm)"
                        @complete="handleCompleteGroupModule(gm)"
                        @delete="handleDeleteGroupModule(gm)"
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
            </template>

            <template v-else>
                <div
                    v-if="modulesStore.modules.length === 0"
                    class="no-modules-card f fdc faic fjcc g12"
                >
                    <AppIcon name="menu-dots" size="44" color="var(--main-color-mutted-4)" />
                    <div class="f fdc faic g4">
                        <span class="empty-title">Каталог модулей пуст</span>
                        <span class="empty-desc">Добавьте модули в глобальный справочник.</span>
                    </div>

                </div>

                <div v-else class="modules-catalog">
                    <div
                        v-for="mod in modulesStore.modules"
                        :key="mod.id"
                        class="catalog-card f fdc g8 pointer u__s"
                        @click="openEditCatalogModuleModal(mod)"
                    >
                        <div class="catalog-card__head f faic fjcsb g8">
                            <AppBadge variant="primary" class="catalog-card__badge">
                                {{ mod.lessons_count }} занятий
                            </AppBadge>
                            <span class="catalog-card__id">ID: {{ mod.id }}</span>
                        </div>

                        <div class="catalog-card__body f fdc g4">
                            <h4 class="catalog-card__title">{{ mod.name }}</h4>
                            <p v-if="mod.description" class="catalog-card__desc">
                                {{ mod.description }}
                            </p>
                        </div>

                        <div class="catalog-card__footer f faic fjcsb g8">
                            <span>Нажмите для редактирования</span>
                            <AppIcon name="arrow-down" size="16" class="catalog-card__arrow" />
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>

<style scoped>
.modules-page {
    color: var(--interactive-color);
}

.modules-toolbar {
    padding: var(--padding-16);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
}

.modules-tabs-row {
    width: 100%;
}

.modules-add-btn {
    flex: 0 0 auto;
}

.modules-group-picker {
    position: relative;
    align-items: flex-end;
    min-width: 0;
    max-width: 100%;
}

.module-group-select-btn {
    min-width: 0;
}

.module-group-picker__label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.modules-group-picker-panel {
    width: 100%;
    max-height: 360px;
    padding: var(--padding-6);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    overflow-y: auto;
}

.modules-assign-btn {
    flex: 0 0 auto;
}

.module-fact {
    display: inline-flex;
    align-items: center;
    gap: var(--gap-4);
    padding: var(--padding-4) var(--padding-12);
    border-radius: var(--ui-pill-radius);
    background-color: var(--surface-control);
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-11);
    line-height: 1.2;
    white-space: nowrap;
}

.module-fact strong {
    color: var(--interactive-color);
    font-weight: 700;
}

.modules-assign-panel {
    align-items: flex-end;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background-color: var(--surface-raised);
    box-shadow: var(--shadow-outline-surface);
}

.modules-assign-select {
    flex: 1 1 240px;
    min-width: 0;
}

.modules-assign-actions {
    flex: 0 0 auto;
}

.modules-content {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    padding: 0 var(--padding-4) var(--padding-76) 0;
}

.modules-list {
    width: 100%;
}

.modules-catalog {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--gap-12);
}

.catalog-card {
    min-width: 0;
    padding: var(--padding-16) var(--padding-16);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    color: var(--interactive-color);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.catalog-card:hover {
    background-color: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4);
}

.catalog-card__badge {
    font-size: var(--font-size-10);
}

.catalog-card__id {
    font-size: var(--font-size-10);
    font-weight: 600;
    color: var(--blue__white-mutted-6);
    white-space: nowrap;
}

.catalog-card__title {
    margin: 0;
    font-size: var(--font-size-14);
    font-weight: 700;
    line-height: 1.25;
    color: var(--interactive-color);
}

.catalog-card__desc {
    margin: 0;
    font-size: var(--font-size-12);
    line-height: 1.35;
    color: var(--blue__white-mutted-7);
    display: -webkit-box;
    line-clamp: 2;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.catalog-card__footer {
    font-size: var(--font-size-10);
    font-weight: 600;
    color: var(--blue__white-mutted-6);
}

.catalog-card__arrow {
    transform: rotate(-90deg);
    flex: 0 0 auto;
}

.no-modules-card {
    width: 100%;
    min-height: 220px;
    padding: var(--padding-24) var(--padding-16);
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
    box-shadow: var(--shadow-outline-surface);
    text-align: center;
}

.empty-title {
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--interactive-color);
}

.empty-desc {
    max-width: 320px;
    font-size: var(--font-size-12);
    line-height: 1.35;
    color: var(--blue__white-mutted-7);
}

@media (max-width: 768px) {
    .modules-toolbar {
        padding: var(--padding-12);
        gap: var(--gap-12);
        border-radius: var(--ui-radius);
    }

    .modules-group-picker {
        flex-direction: column;
        align-items: stretch;
    }

    .modules-assign-select {
        flex: 0 0 auto;
        width: 100%;
    }

    .modules-assign-btn,
    .modules-add-btn,
    .modules-assign-actions {
        width: 100%;
    }

    .modules-assign-actions .btn {
        flex: 1 1 auto;
    }

    .modules-assign-panel {
        align-items: stretch;
        border-radius: var(--ui-radius);
    }

    .modules-catalog {
        grid-template-columns: 1fr;
        gap: var(--gap-8);
    }

    .catalog-card {
        padding: var(--padding-12);
        border-radius: var(--ui-radius);
    }

    .catalog-card__title {
        font-size: var(--font-size-13);
    }

    .catalog-card__desc {
        font-size: var(--font-size-11);
    }

    .no-modules-card {
        min-height: 180px;
        padding: var(--padding-16) var(--padding-12);
        border-radius: var(--ui-radius);
    }

    .empty-title {
        font-size: var(--font-size-13);
    }

    .empty-desc {
        font-size: var(--font-size-11);
    }

    .module-fact {
        padding: var(--padding-3) var(--padding-8);
        font-size: var(--font-size-10);
    }

    .modules-content {
        padding: 0 0 var(--padding-84) 0;
    }
}
</style>
