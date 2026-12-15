<script setup>
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { onMounted, onBeforeUnmount } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const menuStore = useContextMenuStore()

const handleClickOutside = () => {
    menuStore.hideMenu()
}

const handleKeydown = (event) => {
    if (event.key === 'Escape' && menuStore.isVisible) {
        menuStore.hideMenu()
    }
}

const handleItemClick = (item) => {
    if (!item || item.disabled) return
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
    <transition name="context-menu">
        <div
            v-if="menuStore.isVisible"
            :style="{
                top: menuStore.position.y + 'px',
                left: menuStore.position.x + 'px',
                width: menuStore.activeWidth + 'px'
            }"
            class="content__menu__body f fdc"
            role="menu"
        >
            <span
                v-for="(item, index) in menuStore.menuItems"
                :key="index"
                role="menuitem"
                tabindex="0"
                @click.stop="handleItemClick(item)"
                @keydown.enter.prevent="handleItemClick(item)"
                @keydown.space.prevent="handleItemClick(item)"
                class="content__menu__item f faic pointer w-100"
                :class="{
                    all__border: menuStore.menuItems.length === 1,
                    'content__menu__item--danger': item.danger,
                    'is-disabled': item.disabled
                }"
            >
                <AppIcon v-if="item.icon" :name="item.icon" size="15" />
                <span class="content__menu__label">{{ item.label }}</span>
            </span>
        </div>
    </transition>
</template>
