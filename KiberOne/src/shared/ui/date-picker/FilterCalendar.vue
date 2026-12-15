<script setup>
import { ref, reactive, onMounted } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const items = ref(['Дни рождения', 'Задачи', 'Заметки'])
const checkedItems = reactive({})
const itemIcons = ['birthday', 'task', 'note']
const isOpen = ref(false)

const emit = defineEmits(['updateFilter'])

const taskMapping = {
    'Дни рождения': 'happy',
    Задачи: 'task',
    Заметки: 'note'
}

const filterMenuStyle = {
    top: 'auto',
    bottom: 'calc(100% + 10px)',
    left: 'auto',
    right: '0',
    width: 'min(280px, 90vw)',
    padding: 'var(--padding-12)',
    borderRadius: 'var(--ui-radius)',
    boxShadow: '0 18px 40px var(--shadow-black-46), inset 0 0 0 1px var(--border-control)',
    zIndex: 120
}

const updateFilterCriteria = () => {
    const selectedFilters = Object.keys(checkedItems)
        .filter((item) => checkedItems[item])
        .map((item) => taskMapping[item])
    emit('updateFilter', selectedFilters)
}

const toggleItem = (item) => {
    checkedItems[item] = !checkedItems[item]
    updateFilterCriteria()
}

onMounted(() => {
    items.value.forEach((item) => {
        checkedItems[item] = true
    })
    updateFilterCriteria()
})
</script>

<template>
    <AppDropdown
        v-model="isOpen"
        class="event-filter filter-calendar f fdc"
        :class="{ 'is-open': isOpen }"
        menu-class="calendar-filter-menu"
        :menu-style="filterMenuStyle"
    >
        <template #header="{ isOpen: menuOpen }">
            <AppButton
                class="floating-action-btn calendar-filter-btn f faic fjcc pointer"
                aria-label="Фильтр календаря"
                title="Фильтр календаря"
                hint-u="Фильтр календаря"
                :aria-expanded="menuOpen"
            >
                <AppIcon
                    :name="menuOpen ? 'filter-open' : 'filter'"
                    size="24"
                    color="var(--white)"
                />
            </AppButton>
        </template>
        <AppButton
            v-for="(item, index) in items"
            :key="item"
            type="button"
            class="calendar-filter-item f faic fjcsb g12"
            :class="{ 'is-active': checkedItems[item] }"
            :aria-pressed="Boolean(checkedItems[item])"
            @click="toggleItem(item)"
        >
            <span class="calendar-filter-item__label f faic g8">
                <AppIcon
                    :name="itemIcons[index % itemIcons.length]"
                    :size="20"
                    color="var(--interactive-color)"
                />
                <span>{{ item }}</span>
            </span>
            <AppIcon
                v-if="checkedItems[item]"
                name="check"
                :size="18"
                color="var(--interactive-color)"
            />
        </AppButton>
    </AppDropdown>
</template>
<style scoped>
.filter-calendar {
    position: relative;
    pointer-events: auto;
    flex: 0 0 44px;
    width: auto;
}

.calendar-filter-item {
    width: 100%;
    min-height: 42px;
    padding: var(--padding-8) var(--padding-12);
    border: 0;
    border-radius: var(--ui-radius);
    background-color: var(--transparent);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
    font-size: var(--font-size-13);
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        opacity var(--motion-duration-quick) var(--motion-ease-standard);
}

.calendar-filter-item:hover {
    background-color: var(--surface-hover);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.calendar-filter-item:not(.is-active) {
    opacity: 0.55;
}

.calendar-filter-item__label {
    min-width: 0;
}
</style>
