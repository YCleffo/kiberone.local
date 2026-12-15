<script setup>
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { onMounted, onBeforeUnmount } from 'vue'

const menuStore = useContextMenuStore()

const handleClickOutside = () => {
    menuStore.hideMenu()
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside)
})
</script>
<template>
    <transition name="move__right__pos">
        <div
            v-if="menuStore.isVisible"
            :style="{ top: menuStore.position.y + 'px', left: menuStore.position.x + 'px' }"
            class="content__menu__body f fdc faic fjcc"
        >
            <span
                v-for="(item, index) in menuStore.menuItems"
                :key="index"
                @click="item.action(menuStore.selectedItem)"
                class="content__menu__item f faic fjcc pointer h-55 w-100"
                :class="{ all__border: menuStore.menuItems.length === 1 }"
            >
                {{ item.label }}
            </span>
        </div>
    </transition>
</template>
