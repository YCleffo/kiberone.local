<script setup>
// Единое пустое состояние на экранах игр (загрузка, ожидание, нет данных).
</script>

<template>
    <div class="game-empty f fdc g12 faic" v-bind="$attrs">
        <slot />
    </div>
</template>