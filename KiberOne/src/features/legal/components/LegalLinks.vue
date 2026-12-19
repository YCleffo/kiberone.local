<script setup>
defineEmits(['click'])
</script>

<template>
    <nav class="legal-links f faic fjcc" aria-label="Юридическая информация">
        <RouterLink to="/privacy-policy" @click="$emit('click', $event)">
            Юридическая информация
        </RouterLink>
    </nav>
</template>
<style scoped>
.legal-links {
    width: 100%;
    flex-wrap: wrap;
    color: var(--interactive-color);
    font-size: var(--font-size-11);
    line-height: 1.35;
    text-align: center;
}

.legal-links a {
    color: inherit;
    text-decoration: underline;
    text-underline-offset: 3px;
    transition: color var(--app-transition-speed);
}

.legal-links a:hover,
.legal-links a:focus-visible {
    color: var(--interactive-color);
}
</style>
