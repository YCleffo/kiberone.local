import { computed } from 'vue'
import { useContainerWidth } from '@/shared/lib/composables/useContainerWidth.js'
import { getMotionScrollBehavior } from '@/shared/lib/motion.js'

export function useAttendanceViewport({ hasVerticalScroll, mobileCont }) {
    const checkVerticalScroll = () => {
        const grid = document.querySelector('.table__grid .app-data-table')
        if (grid) {
            hasVerticalScroll.value = grid.scrollHeight > grid.clientHeight
        }
    }

    const { container, width } = useContainerWidth()
    const isMobile = computed(() => width.value <= 768)

    let isScrolling = false

    const handleWheel = (event) => {
        if (isScrolling) return

        isScrolling = true

        requestAnimationFrame(() => {
            isScrolling = false
            const grid = document.querySelector('.table__grid .app-data-table')
            if (grid) {
                event.preventDefault()

                if (isMobile.value) {
                    if (mobileCont.value) {
                        mobileCont.value.scrollBy({
                            top: event.deltaY * 3,
                            behavior: getMotionScrollBehavior()
                        })
                    }
                } else {
                    if (event.shiftKey) {
                        grid.scrollBy({
                            left: event.deltaY * 3,
                            behavior: getMotionScrollBehavior()
                        })
                    } else if (hasVerticalScroll.value) {
                        grid.scrollBy({
                            top: event.deltaY * 3,
                            behavior: getMotionScrollBehavior()
                        })
                    } else {
                        grid.scrollBy({
                            left: event.deltaY * 3,
                            behavior: getMotionScrollBehavior()
                        })
                    }
                }
            } else {
                event.preventDefault()

                if (isMobile.value && mobileCont.value) {
                    mobileCont.value.scrollBy({
                        top: event.deltaY * 3,
                        behavior: getMotionScrollBehavior()
                    })
                }
            }
        })
    }

    return {
        container,
        checkVerticalScroll,
        isMobile,
        handleWheel
    }
}
