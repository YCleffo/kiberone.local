import { ref, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import { useRoute } from 'vue-router'

export function useNavigationShadow() {
    const route = useRoute()
    const moveX = ref(null)
    const moveY = ref(null)
    const isVisible = ref(false)
    const shadowWidth = ref('80px')
    const shadowWidthMobile = ref('60px')
    let shadowTimer = null

    const clearShadowTimer = () => {
        if (!shadowTimer) return
        clearTimeout(shadowTimer)
        shadowTimer = null
    }

    const getCollapsedSize = (size) => `${Math.min(20, Math.max(1, size))}px`

    const setDesktopShadow = (target, compact = false) => {
        if (!target) return
        const width = target.offsetWidth
        const collapsedWidth = parseFloat(getCollapsedSize(width))
        const left = compact ? target.offsetLeft + (width - collapsedWidth) / 2 : target.offsetLeft

        moveX.value = `${left}px`
        shadowWidth.value = compact ? `${collapsedWidth}px` : `${width}px`
        isVisible.value = true
    }

    const setMobileShadow = (target, compact = false) => {
        if (!target) return
        const height = target.offsetHeight
        const collapsedHeight = parseFloat(getCollapsedSize(height))
        const top = compact ? target.offsetTop + (height - collapsedHeight) / 2 : target.offsetTop

        moveY.value = `${top}px`
        shadowWidthMobile.value = compact ? `${collapsedHeight}px` : `${height}px`
        isVisible.value = true
    }

    const expandShadow = (target, isMobile) => {
        clearShadowTimer()
        shadowTimer = setTimeout(() => {
            if (isMobile) {
                setMobileShadow(target)
            } else {
                setDesktopShadow(target)
            }
            shadowTimer = null
        }, 300)
    }

    const resetShadow = async () => {
        await nextTick()
        clearShadowTimer()
        const isMobile = window.innerWidth <= 1440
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

    const updateShadow = (event) => {
        const target = event.currentTarget
        setDesktopShadow(target, true)
        expandShadow(target, false)
    }

    const updateShadowMobile = (event) => {
        const target = event.currentTarget
        setMobileShadow(target, true)
        expandShadow(target, true)
    }

    const clickShadow = (event) => {
        clearShadowTimer()
        setDesktopShadow(event.currentTarget, true)
    }

    const clickShadowUp = (event) => {
        setDesktopShadow(event.currentTarget)
    }

    const clickShadowMobile = (event) => {
        clearShadowTimer()
        setMobileShadow(event.currentTarget, true)
    }

    const clickShadowUpMobile = (event) => {
        setMobileShadow(event.currentTarget)
    }

    const handleResize = () => resetShadow()

    onMounted(() => {
        resetShadow()
        window.addEventListener('resize', handleResize)
    })

    onBeforeUnmount(() => {
        clearShadowTimer()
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
