<script setup>
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { getUiScale } from '@/shared/lib/uiScale.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const menuStore = useContextMenuStore()
const submenuStack = ref([])
const submenuQuery = ref('')
const currentSubmenu = computed(() => submenuStack.value[submenuStack.value.length - 1] ?? null)
const submenuItems = computed(() => (currentSubmenu.value ? currentSubmenu.value() : []))
const canSearch = computed(() => submenuStack.value.length > 0 && submenuItems.value.length > 8)
const visibleSubmenuItems = computed(() => {
    const query = submenuQuery.value.trim().toLowerCase()
    if (!canSearch.value || !query) return submenuItems.value
    return submenuItems.value.filter((item) =>
        String(item.label ?? '').toLowerCase().includes(query)
    )
})
const items = computed(() => submenuStack.value.length
    ? [{ label: 'Назад', back: true, icon: 'back-arrow' }, ...visibleSubmenuItems.value]
    : menuStore.menuItems)
const menuTop = computed(() => {
    if (!submenuStack.value.length) return menuStore.position.y
    return Math.max(8, Math.min(menuStore.position.y, window.innerHeight / getUiScale() - items.value.length * 40 - 8))
})
const resetSubmenu = () => {
    submenuStack.value = []
    submenuQuery.value = ''
}
watch(() => menuStore.menuItems, resetSubmenu)
watch(() => menuStore.isVisible, (visible) => { if (!visible) resetSubmenu() })

const handleClickOutside = () => {
    menuStore.hideMenu()
}

const handleKeydown = (event) => {
    if (event.key === 'Escape' && menuStore.isVisible) {
        if (submenuStack.value.length) resetSubmenu()
        else menuStore.hideMenu()
    }
}

const handleItemClick = (item) => {
    if (!item || item.disabled) return
    if (item.back) {
        submenuStack.value = submenuStack.value.slice(0, -1)
        submenuQuery.value = ''
        return
    }
    if (item.children) {
        submenuStack.value = [...submenuStack.value, item.children]
        submenuQuery.value = ''
        return
    }
    const selectedItem = menuStore.selectedItem
    menuStore.hideMenu()
    item.action?.(selectedItem)
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
    document.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside)
    document.removeEventListener('keydown', handleKeydown)
})
</script>
<template>
    <!-- Попап рендерим в body — в тот же слой и координатное пространство, что и у кнопки
         действий. Иначе position:fixed привязывается к transform/contain-предку дерева
         приложения, и попап «уезжает» от кнопки (например, к левому краю). -->
    <Teleport to="body">
        <transition name="k-scale">
            <div
                v-if="menuStore.isVisible"
                :style="{
                    top: menuTop + 'px',
                    left: menuStore.position.x + 'px',
                    width: menuStore.activeWidth + 'px'
                }"
                class="content__menu__body f fdc"
                :class="{ 'context-submenu scrollbar': submenuStack.length }"
                role="menu"
                :aria-label="menuStore.menuTitle || undefined"
            >
                <div v-if="menuStore.menuTitle && !submenuStack.length" class="content__menu__title" :title="menuStore.menuTitle">
                    {{ menuStore.menuTitle }}
                </div>
                <input
                    v-if="canSearch"
                    v-model="submenuQuery"
                    id="context-menu-search"
                    name="context-menu-search"
                    type="search"
                    autocomplete="off"
                    class="content__menu__search"
                    placeholder="Поиск…"
                    aria-label="Поиск по пунктам меню"
                    @click.stop
                >
                <span
                    v-for="(item, index) in items"
                    :key="index"
                    role="menuitem"
                    tabindex="0"
                    @click.stop="handleItemClick(item)"
                    @keydown.enter.prevent="handleItemClick(item)"
                    @keydown.space.prevent="handleItemClick(item)"
                    class="content__menu__item f faic pointer w-100"
                    :class="{
                        all__border: items.length === 1 && !menuStore.menuTitle,
                        'content__menu__item--danger': item.danger,
                        'is-disabled': item.disabled
                    }"
                >
                    <AppIcon v-if="item.icon" :name="item.icon" size="15" />
                    <span class="content__menu__label">{{ item.label }}</span>
                    <AppIcon v-if="item.children" name="arrow-down" size="14" class="context-submenu-arrow" />
                </span>
            </div>
        </transition>
    </Teleport>
</template>

<style scoped>
.context-submenu { max-height: calc(100dvh - 16px); overflow-y: auto; }
.context-submenu-arrow { transform: rotate(-90deg); margin-left: auto; }
.content__menu__search {
    width: calc(100% - var(--padding-12) * 2);
    margin: var(--padding-6) var(--padding-12);
    padding: var(--padding-6) var(--padding-12);
    border: 0;
    box-shadow: inset 0 0 0 1px var(--divider-color);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--text-primary);
    font-size: var(--font-size-13);
    outline: none;
}
.content__menu__search:focus {
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}
</style>
