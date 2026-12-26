<script setup>
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { computed, ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const menuStore = useContextMenuStore()
const panel = ref(null)
const submenuStack = ref([])
const submenuQuery = ref('')
const currentSubmenu = computed(() => submenuStack.value[submenuStack.value.length - 1] ?? null)
const submenuItems = computed(() => (currentSubmenu.value?.() || []).filter(item => item && !item.hidden))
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
const placement = computed(() => {
    const bottom = menuStore.anchorBottom
    const inset = bottom ?? menuStore.position.y
    return {
        [bottom === null ? 'top' : 'bottom']: inset + 'px',
        left: menuStore.position.x + 'px',
        width: menuStore.activeWidth + 'px',
        maxHeight: 'calc(100% - ' + (inset + 8) + 'px)'
    }
})

const resetSubmenu = () => {
    submenuStack.value = []
    submenuQuery.value = ''
}
watch(() => menuStore.menuItems, resetSubmenu)
watch(() => menuStore.isVisible, (visible) => { if (!visible) resetSubmenu() })

const handleClickOutside = event => {
    if (menuStore.isVisible && !menuStore.trigger?.contains(event.target)) menuStore.hideMenu()
}

const focusFirst = async () => {
    await nextTick()
    if (!panel.value) return
    panel.value.scrollTop = 0
    panel.value.querySelector('input, [role="menuitem"]:not(.is-disabled)')?.focus({ preventScroll: true })
}

const goBack = () => {
    submenuStack.value = submenuStack.value.slice(0, -1)
    submenuQuery.value = ''
    focusFirst()
}

const handleKeydown = (event) => {
    if (!menuStore.isVisible || event.isComposing) return
    if (event.key === 'Escape') {
        event.preventDefault()
        if (submenuStack.value.length) goBack()
        else {
            menuStore.trigger?.focus({ preventScroll: true })
            menuStore.hideMenu()
        }
        return
    }
    if (!['ArrowDown', 'ArrowUp'].includes(event.key) || !panel.value) return
    event.preventDefault()
    const rows = [...panel.value.querySelectorAll('[role="menuitem"]:not(.is-disabled)')]
    const index = rows.indexOf(document.activeElement)
    const next = event.key === 'ArrowDown' ? index + 1 : index < 0 ? rows.length - 1 : index - 1
    rows[(next + rows.length) % rows.length]?.focus()
}

const handleItemClick = (item) => {
    if (!item || item.disabled) return
    if (item.back) {
        goBack()
        return
    }
    if (item.children) {
        submenuStack.value = [...submenuStack.value, item.children]
        submenuQuery.value = ''
        focusFirst()
        return
    }
    const selectedItem = menuStore.selectedItem
    menuStore.trigger?.focus({ preventScroll: true })
    menuStore.hideMenu()
    item.action?.(selectedItem)
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
    document.addEventListener('keydown', handleKeydown)
    window.addEventListener('resize', menuStore.hideMenu)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside)
    document.removeEventListener('keydown', handleKeydown)
    window.removeEventListener('resize', menuStore.hideMenu)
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
                ref="panel"
                :style="placement"
                class="content__menu__body f fdc scrollbar"
                :class="{ 'context-menu-above': menuStore.anchorBottom !== null }"
                role="menu"
                :aria-label="menuStore.menuTitle || 'Меню'"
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
                <span v-if="canSearch && !visibleSubmenuItems.length" class="content__menu__title">
                    Ничего не найдено
                </span>
                <span
                    v-for="(item, index) in items"
                    :key="index"
                    role="menuitem"
                    :tabindex="item.disabled ? -1 : 0"
                    :aria-disabled="item.disabled || undefined"
                    :aria-haspopup="item.children ? 'menu' : undefined"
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
                    <span class="content__menu__label" :title="item.label">{{ item.label }}</span>
                    <AppIcon v-if="item.children" name="arrow-down" size="14" class="context-submenu-arrow" />
                </span>
            </div>
        </transition>
    </Teleport>
</template>

<style scoped>
.content__menu__body {
    overflow: hidden auto;
    overscroll-behavior: contain;
    transform-origin: top right;
}

.context-menu-above { transform-origin: bottom right; }
.context-submenu-arrow { transform: rotate(-90deg); margin-left: auto; }
.content__menu__search {
    flex-shrink: 0;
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
