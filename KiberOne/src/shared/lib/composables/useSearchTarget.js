import { watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

// Open a search result when its destination directory has loaded the entity.
export function useSearchTarget(queryKey, getItems, openItem) {
    const route = useRoute()
    const router = useRouter()
    let openingId = null

    watch(
        () => [route.query[queryKey], getItems()],
        async ([value, items]) => {
            const id = Number(value)
            if (!Number.isSafeInteger(id) || id <= 0 || openingId === id) return
            const item = items.find((entry) => Number(entry.id) === id)
            if (!item) return

            openingId = id
            const query = { ...route.query }
            delete query[queryKey]
            try {
                const failure = await router.replace({ query })
                if (!failure) openItem(item)
            } finally {
                openingId = null
            }
        },
        { immediate: true }
    )
}
