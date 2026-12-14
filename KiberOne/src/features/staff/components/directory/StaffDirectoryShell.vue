<script setup>
defineOptions({ inheritAttrs: false })
</script>

<template>
    <div v-bind="$attrs" class="staff-directory-shell f fdc g24">
        <slot />
    </div>
</template>
