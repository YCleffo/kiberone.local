<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import StaffStudentPicker from '@/features/staff/public/StaffStudentPicker.vue'
import { ref, onMounted, onBeforeUnmount, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useQuickActionsStore } from '@/shared/ui/navigation/stores/quickActionsStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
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

const loadDirectories = async () => {
    await Promise.allSettled([
        groupsStore.loadGroups(true),
        modulesStore.loadModules(true),
        studentDirectoryStore.loadStudents()
    ])
    if (!selectedGroupId.value) {
        const activeGroup = selectGroupByTime()
        if (!activeGroup && groupsStore.groups.length > 0) {
            await selectGroup(groupsStore.groups[0].id)
        }
    }
    if (selectedGroupId.value) {
        await groupModulesStore.loadGroupModules(selectedGroupId.value)
    }
}

onMounted(loadDirectories)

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

function registerQuickActions() {
    quickActions.registerAction({
        id: 'module-group',
        label: 'Выбрать группу',
        icon: 'group',
        order: 5,
        hidden: activeTab.value !== 'groups' || !groupsStore.groups.length,
        children: () => groupsStore.groups.map(group => ({
            label: group.name,
            icon: selectedGroupId.value === group.id ? 'check' : 'group',
            action: () => selectGroup(group.id)
        }))
    })
    quickActions.registerAction({
        id: 'module-edit',
        label: 'Редактировать модуль',
        icon: 'edit',
        order: 15,
        hidden: activeTab.value !== 'catalog' || !modulesStore.modules.length,
        children: () => modulesStore.modules.map(module => ({
            label: module.name,
            action: () => openEditCatalogModuleModal(module)
        }))
    })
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
        hidden: !selectedGroup.value || activeTab.value !== 'groups' || !modulesStore.modules.length || isAssigningModule.value,
        action: () => { isAssigningModule.value = true }
    })
}

onMounted(registerQuickActions)

// hidden зависит от вкладки, выбранной группы и состояния назначения модуля.
watch(
    [activeTab, selectedGroup, () => groupsStore.groups.length, () => modulesStore.modules.length, isAssigningModule],
    registerQuickActions
)

onBeforeUnmount(() => {
    quickActions.unregisterAction('module-group')
    quickActions.unregisterAction('module-edit')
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

            <template v-if="activeTab === 'groups' && groupsStore.groups.length && !groupsStore.loadError && !groupsStore.isLoading">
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

                <div v-if="isAssigningModule && modulesStore.modules.length" class="modules-assign-panel f faic g12 fw-w">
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
            <AppLoading
                v-if="groupsStore.isLoading || modulesStore.isLoading || (activeTab === 'groups' && groupModulesStore.isLoading)"
                text="Загрузка модулей"
            />
            <AppEmptyState
                v-else-if="groupsStore.loadError || modulesStore.loadError"
                title="Не удалось загрузить данные"
                action-text="Повторить"
                @action-click="loadDirectories"
            />
            <template v-else-if="activeTab === 'groups'">
                <AppEmptyState v-if="!groupsStore.groups.length" title="Нет групп" />
                <AppEmptyState
                    v-else-if="groupModulesStore.loadErrors[selectedGroupId]"
                    title="Не удалось загрузить модули группы"
                    action-text="Повторить"
                    @action-click="groupModulesStore.loadGroupModules(selectedGroupId, true)"
                />
                <div v-else-if="!selectedGroup" class="no-modules-card f fdc faic fjcc g12">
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

<style scoped src="./ModuleView-scoped.css"></style>

