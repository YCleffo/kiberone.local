import { readonly, ref, onMounted, onBeforeUnmount } from 'vue'

const width = ref(typeof window !== 'undefined' ? window.innerWidth : 1024)
const height = ref(typeof window !== 'undefined' ? window.innerHeight : 768)
let consumers = 0
let frame = null

const measure = () => {
    frame = null
    width.value = window.innerWidth
    height.value = window.innerHeight
}

const handleResize = () => {
    if (frame === null) frame = window.requestAnimationFrame(measure)
}

const viewport = { width: readonly(width), height: readonly(height) }

export function useWindowSize() {
    let mounted = false
    onMounted(() => {
        if (typeof window === 'undefined') return
        mounted = true
        if (consumers++ === 0) {
            measure()
            window.addEventListener('resize', handleResize)
        }
    })
    onBeforeUnmount(() => {
        if (!mounted || --consumers > 0) return
        window.removeEventListener('resize', handleResize)
        if (frame !== null) window.cancelAnimationFrame(frame)
        frame = null
    })
    return viewport
}
