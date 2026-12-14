<script setup>
import { onMounted } from 'vue'
import { printSchoolConsoleBanner } from '@/shared/lib/schoolConsole.js'

onMounted(() => {
    printSchoolConsoleBanner()
})
</script>

<template>
    <span aria-hidden="true" style="display: none" />
</template>
