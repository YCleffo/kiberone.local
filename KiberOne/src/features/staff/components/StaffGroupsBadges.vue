<script setup>
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'

const props = defineProps({
    groups: {
        type: Array,
        default: () => []
    }
})

const rootRef = ref(null)
const measureRefs = ref([])
const visibleGroups = ref([])
let resizeObserver = null
let measureRaf = null

const setMeasureRef = (el, index) => {
    if (el) {
        measureRefs.value[index] = el
    }
}

const measure = async () => {
    await nextTick()
    const root = rootRef.value
    if (!root) return

    const availableWidth = root.clientWidth
    if (availableWidth <= 0) {
        visibleGroups.value = props.groups.map((group) => ({
            ...group,
            truncated: false
        }))
        return
    }

    const gap = 6
    const minTruncatedWidth = 28
    const items = props.groups || []
    const widths = items.map((_, index) => {
        const el = measureRefs.value[index]
        return el ? Math.ceil(el.getBoundingClientRect().width / getZoom()) : 0
    })

    const result = []
    let usedWidth = 0

    for (let index = 0; index < items.length; index += 1) {
        const group = items[index]
        const itemWidth = widths[index] || 0
        const gapWidth = result.length > 0 ? gap : 0
        const remaining = availableWidth - usedWidth - gapWidth

        if (itemWidth <= remaining) {
            result.push({ ...group, truncated: false, maxWidth: null })
            usedWidth += gapWidth + itemWidth
            continue
        }

        if (remaining >= minTruncatedWidth) {
            result.push({
                ...group,
                truncated: true,
                maxWidth: Math.floor(remaining)
            })
        }
        break
    }

    if (result.length === 0 && items.length > 0) {
        result.push({
            ...items[0],
            truncated: true,
            maxWidth: Math.max(minTruncatedWidth, Math.floor(availableWidth))
        })
    }

    visibleGroups.value = result
}

const getZoom = () => {
    if (typeof document === 'undefined') return 1
    const zoom = Number(document.documentElement.currentCSSZoom)
    if (Number.isFinite(zoom) && zoom > 0) return zoom
    const rootStyle = document.documentElement.style.getPropertyValue('--ui-scale')
    const parsed = Number.parseFloat(rootStyle)
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 1
}

const scheduleMeasure = () => {
    if (measureRaf !== null) cancelAnimationFrame(measureRaf)
    measureRaf = requestAnimationFrame(() => {
        measureRaf = null
        measure()
    })
}

watch(
    () => props.groups,
    () => {
        measureRefs.value = []
        scheduleMeasure()
    },
    { deep: true, immediate: true }
)

onMounted(() => {
    measure()
    if (typeof ResizeObserver !== 'undefined' && rootRef.value) {
        resizeObserver = new ResizeObserver(scheduleMeasure)
        resizeObserver.observe(rootRef.value)
    }
})

onUnmounted(() => {
    resizeObserver?.disconnect()
    if (measureRaf !== null) cancelAnimationFrame(measureRaf)
})
</script>

<template>
    <div ref="rootRef" class="staff-groups-badges">
        <div class="staff-groups-badges__measure" aria-hidden="true">
            <span
                v-for="(group, index) in groups"
                :key="`measure-${group.id}`"
                :ref="(el) => setMeasureRef(el, index)"
                class="staff-groups-badges__measure-item"
            >
                <AppBadge>{{ group.name }}</AppBadge>
            </span>
        </div>
        <div v-if="groups.length" class="staff-groups-badges__visible f faic g6">
            <AppBadge
                v-for="group in visibleGroups"
                :key="group.id"
                class="staff-groups-badges__badge"
                :style="group.maxWidth ? { maxWidth: `${group.maxWidth}px` } : undefined"
                :title="group.name"
            >
                {{ group.name }}
            </AppBadge>
        </div>
        <span v-else class="admin-muted">Групп нет</span>
    </div>
</template>

<style scoped>
.staff-groups-badges {
    position: relative;
    width: 100%;
    min-width: 0;
    overflow: hidden;
}

.staff-groups-badges__measure {
    position: absolute;
    top: 0;
    left: 0;
    display: flex;
    visibility: hidden;
    pointer-events: none;
    height: 0;
    overflow: hidden;
    white-space: nowrap;
}

.staff-groups-badges__measure-item {
    display: inline-flex;
    flex: 0 0 auto;
}

.staff-groups-badges__visible {
    flex-wrap: nowrap;
    width: 100%;
    min-width: 0;
    overflow: hidden;
}

.staff-groups-badges__badge {
    flex: 0 0 auto;
    min-width: 0;
}

.admin-muted {
    color: var(--interactive-color);
    font-size: var(--font-size-13);
}
</style>
