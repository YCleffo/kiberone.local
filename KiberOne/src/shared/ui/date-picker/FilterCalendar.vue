<script setup>
import { ref, reactive, onMounted } from 'vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const items = ref(['Дни рождения', 'Задачи', 'Заметки'])
const checkedItems = reactive({})
const itemColors = ref(['hb-c', 'task-c', 'note-c'])

const emit = defineEmits(['updateFilter'])

const toggleCheckbox = () => {
    updateFilterCriteria()
}

const taskMapping = {
    'Дни рождения': 'happy',
    Задачи: 'task',
    Заметки: 'note'
}

const updateFilterCriteria = () => {
    const selectedFilters = Object.keys(checkedItems)
        .filter((item) => checkedItems[item])
        .map((item) => taskMapping[item])
    emit('updateFilter', selectedFilters)
}

onMounted(() => {
    items.value.forEach((item) => {
        checkedItems[item] = true
    })
    updateFilterCriteria()
})
</script>

<template>
    <div class="event-filter filter-calendar">
        <AppDropdown label="Мой календарь">
            <div class="f fdc g12">
                <div v-for="(item, index) in items" :key="index" class="dropdown__item f faic fjcsb w-100 g12 u__s">
                    <AppCheckbox v-model="checkedItems[item]" :id="'checkbox-' + index" stroke-color="var(--interactive-color)"
                        @update:modelValue="toggleCheckbox" />
                    <div :class="[
                        'dropdown__item__btn f faic fjcc g12 f-g-1 h-35',
                        itemColors[index % itemColors.length]
                    ]">
                        <AppIcon v-if="itemColors[index % itemColors.length] === 'task-c'" name="task" :size="25"
                            color="var(--on-bright-accent)" />
                        <AppIcon v-if="itemColors[index % itemColors.length] === 'hb-c'" name="birthday" :size="25"
                            color="var(--on-bright-accent)" />
                        <AppIcon v-if="itemColors[index % itemColors.length] === 'note-c'" name="note" :size="25"
                            color="var(--on-bright-accent)" />
                        {{ item }}
                    </div>
                </div>
            </div>
        </AppDropdown>
    </div>
</template>
<style scoped>
.dropdown__item {
    min-height: 44px;
}

.dropdown__item__btn {
    border-radius: var(--border-radius-30);
    padding: 0 var(--padding-24);
    font-size: 14px;
    font-weight: 600;
    text-transform: uppercase;
    color: var(--on-bright-accent);
}

.dropdown__item__btn.hb-c {
    background-color: var(--hb-c);
    color: var(--on-bright-accent);
}

.dropdown__item__btn.task-c {
    background-color: var(--task-c);
    color: var(--on-bright-accent);
}

.dropdown__item__btn.note-c {
    background-color: var(--note-c);
    color: var(--on-bright-accent);
}
</style>
