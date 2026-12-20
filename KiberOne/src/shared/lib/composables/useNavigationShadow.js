import { ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute } from 'vue-router'

const MARKER_SIZE_RATIO = 0.64

export function useNavigationShadow(container, vertical = false) {
    const route = useRoute()
    const offset = ref('0px')
    const size = ref('0px')
    const isVisible = ref(false)
    const isPreview = ref(false)
    const isPressed = ref(false)
    const snapPosition = ref(true)

    const showShadow = (target) => {
        const length = vertical ? target?.offsetHeight : target?.offsetWidth
        if (!length) {
            isVisible.value = false
            return
        }

        const markerSize = length * MARKER_SIZE_RATIO
        const start = vertical ? target.offsetTop : target.offsetLeft
        snapPosition.value = !isVisible.value
        offset.value = `${start + (length - markerSize) / 2}px`
        size.value = `${markerSize}px`
        isVisible.value = true
    }

    const resetShadow = () => {
        isPressed.value = false
        const activeLink = container.value?.querySelector('.router-link-active')
        if (activeLink) isPreview.value = false
        showShadow(activeLink?.closest('.nav__link'))
    }

    const updateShadow = (event) => {
        isPreview.value = true
        showShadow(event.currentTarget)
    }

    const clickShadow = (event) => {
        isPressed.value = true
        updateShadow(event)
    }

    const clickShadowUp = (event) => {
        isPressed.value = false
        updateShadow(event)
    }

    onMounted(() => {
        resetShadow()
        window.addEventListener('resize', resetShadow)
    })

    onBeforeUnmount(() => window.removeEventListener('resize', resetShadow))

    watch([() => route.path, container], resetShadow, { flush: 'post' })

    return {
        offset,
        size,
        isVisible,
        isPreview,
        isPressed,
        snapPosition,
        resetShadow,
        updateShadow,
        clickShadow,
        clickShadowUp
    }
}
