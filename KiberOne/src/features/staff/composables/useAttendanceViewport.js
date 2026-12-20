import { ref, onMounted, onUnmounted } from 'vue'

export function useAttendanceViewport({ hasVerticalScroll, mobileCont }) {
    const checkVerticalScroll = () => {
        const grid = document.querySelector('.table__grid')
        if (grid) {
            hasVerticalScroll.value = grid.scrollHeight > grid.clientHeight
        }
    }

    const isMobile = ref(false)

    const checkScreenSize = () => {
        const isNowMobile = window.innerWidth <= 768

        if (isNowMobile !== isMobile.value) {
            isMobile.value = isNowMobile
        }
    }

    onMounted(() => {
        checkScreenSize()
        window.addEventListener('resize', checkScreenSize)
    })

    onUnmounted(() => {
        window.removeEventListener('resize', checkScreenSize)
    })

    let isScrolling = false

    const handleWheel = (event) => {
        if (isScrolling) return

        isScrolling = true

        requestAnimationFrame(() => {
            const grid = document.querySelector('.table__grid')
            if (grid) {
                event.preventDefault()

                if (isMobile.value) {
                    if (mobileCont.value) {
                        mobileCont.value.scrollBy({
                            top: event.deltaY * 3,
                            behavior: 'smooth'
                        })
                    }
                } else {
                    if (event.shiftKey) {
                        grid.scrollBy({
                            left: event.deltaY * 3,
                            behavior: 'smooth'
                        })
                    } else if (hasVerticalScroll.value) {
                        grid.scrollBy({
                            top: event.deltaY * 3,
                            behavior: 'smooth'
                        })
                    } else {
                        grid.scrollBy({
                            left: event.deltaY * 3,
                            behavior: 'smooth'
                        })
                    }
                }
            } else {
                event.preventDefault()

                if (isMobile.value && mobileCont.value) {
                    mobileCont.value.scrollBy({
                        top: event.deltaY * 3,
                        behavior: 'smooth'
                    })
                }
            }
        })
    }

    return {
        checkVerticalScroll,
        isMobile,
        handleWheel
    }
}
