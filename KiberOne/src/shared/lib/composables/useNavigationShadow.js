import { ref, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import { useRoute } from 'vue-router'

const MARKER_SIZE_RATIO = 0.64
const HOVER_PREVIEW_DELAY_MS = 80

export function useNavigationShadow() {
    const route = useRoute()
    const moveX = ref(null)
    const moveY = ref(null)
    const isVisible = ref(false)
    const isPreview = ref(false)
    const isPressed = ref(false)
    const shadowWidth = ref('80px')
    const shadowWidthMobile = ref('60px')
    let hoverTimer = null

    const clearHoverTimer = () => {
        if (!hoverTimer) return
        clearTimeout(hoverTimer)
        hoverTimer = null
    }

    const getMarkerBox = (length) => {
        const size = length * MARKER_SIZE_RATIO
        return {
            size,
            offset: (length - size) / 2
        }
    }

    const setDesktopShadow = (target) => {
        if (!target) return
        const { size, offset } = getMarkerBox(target.offsetWidth)

        moveX.value = `${target.offsetLeft + offset}px`
        shadowWidth.value = `${size}px`
        isVisible.value = true
    }

    const setMobileShadow = (target) => {
        if (!target) return
        const { size, offset } = getMarkerBox(target.offsetHeight)

        moveY.value = `${target.offsetTop + offset}px`
        shadowWidthMobile.value = `${size}px`
        isVisible.value = true
    }

    const resetShadow = async () => {
        clearHoverTimer()
        isPreview.value = false
        isPressed.value = false
        await nextTick()
        const isMobile = window.innerWidth <= 1240
        const selector = isMobile ? '.nav__link__a__mob' : '.nav__link__a__pc'
        const links = document.querySelectorAll(selector)

        let found = false
        links.forEach((tooltip) => {
            const link = tooltip.querySelector('a')
            if (!link) return
            if (link.classList.contains('router-link-active')) {
                if (isMobile) {
                    setMobileShadow(tooltip)
                } else {
                    setDesktopShadow(tooltip)
                }
                found = true
            }
        })
        isVisible.value = found
    }

    const schedulePreview = (event, update) => {
        const target = event?.currentTarget
        if (!target) return
        clearHoverTimer()
        hoverTimer = setTimeout(() => {
            hoverTimer = null
            isPreview.value = true
            update(target)
        }, HOVER_PREVIEW_DELAY_MS)
    }

    const updateShadow = (event) => {
        schedulePreview(event, setDesktopShadow)
    }

    const updateShadowMobile = (event) => {
        schedulePreview(event, setMobileShadow)
    }

    const clickShadow = (event) => {
        clearHoverTimer()
        isPreview.value = true
        isPressed.value = true
        setDesktopShadow(event.currentTarget)
    }

    const clickShadowUp = (event) => {
        isPressed.value = false
        setDesktopShadow(event.currentTarget)
    }

    const clickShadowMobile = (event) => {
        clearHoverTimer()
        isPreview.value = true
        isPressed.value = true
        setMobileShadow(event.currentTarget)
    }

    const clickShadowUpMobile = (event) => {
        isPressed.value = false
        setMobileShadow(event.currentTarget)
    }

    const handleResize = () => resetShadow()

    onMounted(() => {
        resetShadow()
        window.addEventListener('resize', handleResize)
    })

    onBeforeUnmount(() => {
        clearHoverTimer()
        window.removeEventListener('resize', handleResize)
    })

    watch(
        () => route.path,
        () => resetShadow()
    )

    return {
        moveX,
        moveY,
        isVisible,
        isPreview,
        isPressed,
        shadowWidth,
        shadowWidthMobile,
        resetShadow,
        updateShadow,
        updateShadowMobile,
        clickShadow,
        clickShadowUp,
        clickShadowMobile,
        clickShadowUpMobile
    }
}
