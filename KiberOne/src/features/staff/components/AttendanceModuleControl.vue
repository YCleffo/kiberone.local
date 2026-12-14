<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'

const props = defineProps({
    selectedGroupId: {
        type: [Number, String],
        default: null
    },
    modelValue: {
        type: Object,
        default: null
    }
})

const emit = defineEmits(['update:modelValue', 'change'])

const groupModulesStore = useGroupModulesStore()
const modulesStore = useModulesStore()
const errorModalStore = useErrorModalStore()
const successModalStore = useSuccessModalStore()

const dropdownStates = ref({})
const showAssignModule = ref(false)
const selectedCatalogModuleId = ref('')

const selectedGroupModule = computed({
    get: () => props.modelValue,
    set: (val) => {
        emit('update:modelValue', val)
        emit('change', val)
    }
})

const groupModules = computed(() => {
    if (!props.selectedGroupId) return []
    return groupModulesStore.getModulesByGroup(props.selectedGroupId)
})

const catalogOptions = computed(() => {
    return modulesStore.modules.map((m) => ({
        value: m.id,
        label: `${m.name} (${m.lessons_count} зан.)`
    }))
})

const isCompleted = (gm) => gm?.status === 'completed'

watch(
    () => props.selectedGroupId,
    async (newId) => {
        showAssignModule.value = false
        selectedCatalogModuleId.value = ''

        if (newId) {
            const list = await groupModulesStore.loadGroupModules(newId)
            if (list && list.length > 0) {
                const active = list.find((m) => m.status === 'active') || list[list.length - 1]
                selectedGroupModule.value = active
            } else {
                selectedGroupModule.value = null
            }
        } else {
            selectedGroupModule.value = null
        }
    },
    { immediate: true }
)

const selectGroupModule = (gm) => {
    selectedGroupModule.value = gm
    dropdownStates.value['moduleDropdown'] = false
}

const activateModule = async (gm) => {
    try {
        const res = await groupModulesStore.activateGroupModule(gm.id, props.selectedGroupId)
        if (res && res.success !== false) {
            successModalStore.opensuccessModal('Успех', 'Модуль активирован!')
            const updated = groupModules.value.find((m) => m.id === gm.id)
            if (updated) {
                selectedGroupModule.value = updated
            }
        } else {
            errorModalStore.openErrorModal(res?.message || 'Не удалось активировать модуль.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка активации модуля.')
    }
}

const assignCatalogModule = async () => {
    if (!selectedCatalogModuleId.value || !props.selectedGroupId) return

    try {
        const nextPosition = groupModules.value.length + 1
        const res = await groupModulesStore.assignModule(props.selectedGroupId, {
            module_id: selectedCatalogModuleId.value,
            position: nextPosition
        })
        if (res && res.success !== false) {
            showAssignModule.value = false
            selectedCatalogModuleId.value = ''
            successModalStore.opensuccessModal('Успех', 'Модуль назначен группе!')
            const list = groupModulesStore.getModulesByGroup(props.selectedGroupId)
            if (list.length > 0) {
                selectedGroupModule.value = list[list.length - 1]
            }
        } else {
            errorModalStore.openErrorModal(res?.message || 'Не удалось назначить модуль.')
        }
    } catch {
        errorModalStore.openErrorModal('Ошибка при назначении модуля группе.')
    }
}

onMounted(() => {
    modulesStore.loadModules()
})
</script>

<template>
    <div class="module-control-card m__g__6">
        <div class="module-section">
            <span class="section-label">Модуль группы:</span>

            <div v-if="groupModules.length > 0 && !showAssignModule" class="module-dropdown-wrapper">
                <AppDropdown v-model="dropdownStates['moduleDropdown']" class="w-100">
                    <template #header="{ isOpen }">
                        <AppButton class="module-dropdown-btn w-100">
                            <span>{{
                                selectedGroupModule
                                    ? `${selectedGroupModule.module_name || selectedGroupModule.name || 'Модуль'} (${selectedGroupModule.status === 'active' ? 'Активен' : selectedGroupModule.status === 'completed' ? 'Завершён' : 'Запланирован'})`
                                    : 'Выберите модуль'
                            }}</span>
                            <AppIcon
                                name="arrow-down"
                                color="var(--blue__white)"
                                :style="{
                                    transform: isOpen ? 'scaleY(-1)' : 'none',
                                    transition: 'transform var(--app-transition-speed, 0.3s)'
                                }"
                            />
                        </AppButton>
                    </template>
                    <div class="dropdown__menu__scroll f fdc g6 scroll">
                        <div
                            v-for="mod in groupModules"
                            :key="mod.id"
                            class="module-dropdown-item pointer w-100"
                            :class="{ active: selectedGroupModule && selectedGroupModule.id === mod.id }"
                            @click="selectGroupModule(mod)"
                        >
                            <span>{{ mod.module_name || mod.name }}</span>
                            <span class="lesson-count-badge">
                                {{ mod.status === 'active' ? 'Активен' : mod.status === 'completed' ? 'Завершён' : 'Запланирован' }}
                            </span>
                        </div>
                        <div
                            class="module-dropdown-item create-new pointer w-100 font-weight-700"
                            @click="
                                showAssignModule = true;
                                dropdownStates['moduleDropdown'] = false;
                            "
                        >
                            + Назначить модуль из каталога
                        </div>
                    </div>
                </AppDropdown>
            </div>

            <div v-if="groupModules.length === 0 || showAssignModule" class="new-module-form form f fdc g12">
                <span class="f-s-14 font-weight-700">Назначить модуль из каталога</span>
                <AppSelect
                    id="catalog-module-select"
                    v-model="selectedCatalogModuleId"
                    label="Учебный модуль"
                    placeholder="Выберите модуль из каталога"
                    :options="catalogOptions"
                    :searchable="true"
                    class="w-100"
                />

                <div class="f faic g6 form-actions">
                    <AppButton
                        variant="primary"
                        class="h-44 px-16"
                        @click="assignCatalogModule"
                        :disabled="!selectedCatalogModuleId"
                    >
                        Назначить группе
                    </AppButton>
                    <AppButton
                        v-if="groupModules.length > 0"
                        variant="danger"
                        class="h-44 px-16"
                        @click="showAssignModule = false"
                    >
                        Отмена
                    </AppButton>
                </div>
            </div>
        </div>

        <div v-if="selectedGroupModule && !showAssignModule" class="lesson-section f faic g12">
            <span class="section-label">Статус:</span>
            <div class="lesson-counter f faic g8">
                <AppBadge
                    :variant="isCompleted(selectedGroupModule) ? 'success' : selectedGroupModule.status === 'active' ? 'primary' : 'warning'"
                    class="px-12 py-6 f-s-14 font-weight-700"
                >
                    {{ selectedGroupModule.status === 'active' ? 'Активен' : selectedGroupModule.status === 'completed' ? 'Завершён' : 'Запланирован' }}
                </AppBadge>
                <AppButton
                    v-if="selectedGroupModule.status === 'planned'"
                    variant="outline"
                    class="h-32 px-12 f-s-12"
                    @click="activateModule(selectedGroupModule)"
                >
                    Сделать активным
                </AppButton>
            </div>
        </div>
    </div>
</template>
