<script setup>
import AppTable from '@/shared/ui/display/AppTable.vue'

defineOptions({ inheritAttrs: false })
</script>

<template>
    <AppTable v-bind="$attrs" variant="stock" class="staff-directory-table">
        <slot />
    </AppTable>
</template>
