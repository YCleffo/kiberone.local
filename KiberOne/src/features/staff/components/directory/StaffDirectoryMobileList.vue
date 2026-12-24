<script setup>
defineOptions({ inheritAttrs: false })
</script>

<template>
    <div
        v-bind="$attrs"
        class="staff-directory-mobile-list scroll__dropdown w-100 f fdc d__none__up__1040 scrollbar--hidden"
    >
        <slot />
    </div>
</template>
