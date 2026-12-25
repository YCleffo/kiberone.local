import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'

export function useFileValidation(options = {}) {
    const errorModalStore = useErrorModalStore()

    // Default options
    const maxFileSizeMB = options.maxFileSizeMB || 500
    const maxFilesCount = options.maxFilesCount || 10
    const allowedTypes = options.allowedTypes || [] // empty means all types allowed

    const validateFiles = (files, currentFilesCount = 0) => {
        const validFiles = []
        let hasErrors = false

        // 1. Check max files count limit
        if (currentFilesCount + files.length > maxFilesCount) {
            errorModalStore.openErrorModal(`Вы не можете прикрепить более ${maxFilesCount} файлов.`)
            hasErrors = true
            // We can still process files up to the limit
            files = Array.from(files).slice(0, maxFilesCount - currentFilesCount)
            if (files.length === 0) return { validFiles, hasErrors }
        }

        for (const file of files) {
            // 2. Check file size
            const fileSizeMB = file.size / (1024 * 1024)
            if (fileSizeMB > maxFileSizeMB) {
                errorModalStore.openErrorModal(
                    `Файл "${file.name}" слишком большой. Максимальный размер: ${maxFileSizeMB} МБ.`
                )
                hasErrors = true
                continue
            }

            // 3. Check file type if restricted
            if (allowedTypes.length > 0) {
                const isTypeAllowed = allowedTypes.some((type) => {
                    // type can be 'image/jpeg', 'image/*', '.pdf', etc.
                    if (type.startsWith('.')) {
                        return file.name.toLowerCase().endsWith(type.toLowerCase())
                    } else if (type.endsWith('/*')) {
                        const baseType = type.split('/')[0]
                        return file.type.startsWith(`${baseType}/`)
                    }
                    return file.type === type
                })

                if (!isTypeAllowed) {
                    errorModalStore.openErrorModal(`Недопустимый формат файла "${file.name}".`)
                    hasErrors = true
                    continue
                }
            }

            validFiles.push(file)
        }

        return { validFiles, hasErrors }
    }

    return {
        validateFiles,
        maxFileSizeMB,
        maxFilesCount
    }
}
