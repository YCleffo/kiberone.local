import { ref, onMounted, onBeforeUnmount } from 'vue'

export function useWindowSize() {
    const width = ref(typeof window !== 'undefined' ? window.innerWidth : 1024)
    const height = ref(typeof window !== 'undefined' ? window.innerHeight : 768)

    const handleResize = () => {
        if (typeof window === 'undefined') return
        width.value = window.innerWidth
        height.value = window.innerHeight
    }

    onMounted(() => {
        if (typeof window === 'undefined') return
        window.addEventListener('resize', handleResize)
    })

    onBeforeUnmount(() => {
        if (typeof window === 'undefined') return
        window.removeEventListener('resize', handleResize)
    })

    return { width, height }
}
