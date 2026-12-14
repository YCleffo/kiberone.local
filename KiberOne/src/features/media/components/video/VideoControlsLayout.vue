<script setup>
const props = defineProps({
    timelineFirst: { type: Boolean, default: false },
    controlsClass: { type: [String, Array, Object], default: '' },
    timelineClass: { type: [String, Array, Object], default: '' },
    controlsRef: { type: Function, default: null }
})

function setControlsNode(node) {
    props.controlsRef?.(node || null)
}
</script>

<template>
    <template v-if="timelineFirst">
        <div :class="timelineClass">
            <slot name="timeline" />
        </div>
        <div :ref="setControlsNode" :class="controlsClass">
            <slot name="controls" />
        </div>
    </template>
    <template v-else>
        <div :ref="setControlsNode" :class="controlsClass">
            <slot name="controls" />
        </div>
        <div :class="timelineClass">
            <slot name="timeline" />
        </div>
    </template>
</template>
