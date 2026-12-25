<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import { useGroupModulesStore } from '@/features/staff/stores/groupModulesStore.js'
import { useModulesStore } from '@/features/staff/stores/modulesStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'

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
const toastStore = useToastStore()

const showAssignModule = ref(false)
const selectedCatalogModuleId = ref('')

const selectedGroupModule = computed({
    get: () => props.modelValue,
    set: (val) => {
        emit('update:modelValue', val)
    }
})

const notifyModuleChanged = (val) => {
    emit('update:modelValue', val)
    emit('change', val)
}

const selectedProgress = computed(() => {
    const mod = selectedGroupModule.value
    if (!mod) return null
    const total = Number(mod.total_lessons ?? mod.module_lessons_count ?? mod.lessons_count ?? 0)
    const completed = Number(mod.completed_lessons ?? 0)
    const percent = total > 0 ? Math.min(100, Math.round((completed / total) * 100)) : 0
    return {
        total,
        completed,
        created: Number(mod.lessons_created ?? 0),
        homework: Number(mod.homework_count ?? 0),
        percent
    }
})

const moduleProgressLabel = (mod) => {
    const total = Number(mod.total_lessons ?? mod.module_lessons_count ?? mod.lessons_count ?? 0)
    const completed = Number(mod.completed_lessons ?? 0)
    const homework = Number(mod.homework_count ?? 0)
    return `${completed}/${total} зан. · ДЗ: ${homework}`
}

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
                const current = props.modelValue
                    ? list.find((m) => Number(m.id) === Number(props.modelValue.id))
                    : null
                if (current) {
                    selectedGroupModule.value = current
                } else if (!props.modelValue) {
                    selectedGroupModule.value = groupModulesStore.pickDefaultModule(list)
                }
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
    notifyModuleChanged(gm)
}

const moduleSelectOptions = computed(() =>
    groupModules.value.map((mod) => {
        const statusLabel =
            mod.status === 'active'
                ? 'Активен'
                : mod.status === 'completed'
                  ? 'Завершён'
                  : 'Запланирован'
        return {
            value: mod.id,
            label: `${mod.module_name || mod.name || 'Модуль'} (${statusLabel})`,
            module: mod
        }
    })
)

const selectGroupModuleById = (id) => {
    const found = groupModules.value.find((mod) => Number(mod.id) === Number(id))
    if (found) selectGroupModule(found)
}

const activateModule = async (gm) => {
    try {
        const res = await groupModulesStore.activateGroupModule(gm.id, props.selectedGroupId)
        if (res && res.success !== false) {
            toastStore.addToast({ message: 'Модуль активирован!' })
            const updated = groupModules.value.find((m) => m.id === gm.id)
            if (updated) {
                notifyModuleChanged(updated)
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
            toastStore.addToast({ message: 'Модуль назначен группе!' })
            const list = groupModulesStore.getModulesByGroup(props.selectedGroupId)
            if (list.length > 0) {
                notifyModuleChanged(list[list.length - 1])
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
    <div class="module-control-card m__g__6 f faic g12">
        <div class="module-section f faic g12">
            <span class="section-label">Модуль группы:</span>

            <div v-if="groupModules.length > 0 && !showAssignModule" class="module-dropdown-wrapper f fdc g6">
                <AppSelect
                    :model-value="selectedGroupModule?.id ?? ''"
                    :options="moduleSelectOptions"
                    placeholder="Выберите модуль"
                    :searchable="false"
                    aria-label="Модуль группы"
                    class="w-100"
                    @update:model-value="selectGroupModuleById"
                >
                    <template #option="{ option }">
                        <span class="module-option-text f fdc g4">
                            <span>{{ option.module.module_name || option.module.name }}</span>
                            <span class="f-s-12 text-muted">{{
                                moduleProgressLabel(option.module)
                            }}</span>
                        </span>
                        <span class="lesson-count-badge">
                            {{
                                option.module.status === 'active'
                                    ? 'Активен'
                                    : option.module.status === 'completed'
                                      ? 'Завершён'
                                      : 'Запланирован'
                            }}
                        </span>
                    </template>
                </AppSelect>
                <AppButton
                    type="button"
                    variant="outline"
                    size="md"
                    class="w-100"
                    @click="showAssignModule = true"
                >
                    + Назначить модуль из каталога
                </AppButton>
            </div>

            <div
                v-if="groupModules.length === 0 || showAssignModule"
                class="new-module-form form f fdc faic g12"
            >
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
                        size="md"
                        class="px-16"
                        @click="assignCatalogModule"
                        :disabled="!selectedCatalogModuleId"
                    >
                        Назначить группе
                    </AppButton>
                    <AppButton
                        v-if="groupModules.length > 0"
                        variant="danger"
                        size="md"
                        class="px-16"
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
                    :variant="
                        isCompleted(selectedGroupModule)
                            ? 'success'
                            : selectedGroupModule.status === 'active'
                              ? 'primary'
                              : 'warning'
                    "
                    class="px-12 py-6 f-s-14 font-weight-700"
                >
                    {{
                        selectedGroupModule.status === 'active'
                            ? 'Активен'
                            : selectedGroupModule.status === 'completed'
                              ? 'Завершён'
                              : 'Запланирован'
                    }}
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

        <div
            v-if="selectedGroupModule && selectedProgress && !showAssignModule"
            class="module-progress f fdc g6"
        >
            <div class="module-progress-head f faic fjcsb g12 f-s-12">
                <span
                    >Пройдено: {{ selectedProgress.completed }} из
                    {{ selectedProgress.total }} занятий ({{ selectedProgress.percent }}%)</span
                >
                <span class="text-muted"
                    >Создано: {{ selectedProgress.created }} · ДЗ:
                    {{ selectedProgress.homework }}</span
                >
            </div>
            <div class="module-progress-track">
                <div
                    class="module-progress-fill"
                    :style="{ width: `${selectedProgress.percent}%` }"
                ></div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.module-option-text {
    min-width: 0;
    text-align: left;
}

.module-progress {
    padding: var(--padding-12) 0 0;
}

.module-progress-head {
    flex-wrap: wrap;
}

.module-progress-track {
    height: 6px;
    border-radius: var(--ui-pill-radius);
    background: var(--white-mutted-1);
    overflow: hidden;
}

.module-progress-fill {
    height: 100%;
    border-radius: inherit;
    background: var(--interactive-color);
    transition: width var(--motion-duration-standard);
}
</style>
