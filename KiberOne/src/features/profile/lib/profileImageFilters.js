export const PROFILE_IMAGE_PRESETS = Object.freeze([
    Object.freeze({ name: 'Original', label: 'Оригинал', brightness: 100, contrast: 100, saturation: 100, sepia: 0, sharpness: 0, blur: 0 }),
    Object.freeze({ name: 'Chrome', label: 'Хром', brightness: 105, contrast: 120, saturation: 125, sepia: 0, sharpness: 10, blur: 0 }),
    Object.freeze({ name: 'Vintage', label: 'Винтаж', brightness: 95, contrast: 90, saturation: 80, sepia: 35, sharpness: 0, blur: 0 }),
    Object.freeze({ name: 'B&W', label: 'Ч/Б', brightness: 100, contrast: 115, saturation: 0, sepia: 0, sharpness: 15, blur: 0 }),
    Object.freeze({ name: 'Dramatic', label: 'Драматичный', brightness: 90, contrast: 130, saturation: 75, sepia: 10, sharpness: 25, blur: 0 }),
    Object.freeze({ name: 'Warm', label: 'Теплый', brightness: 100, contrast: 95, saturation: 110, sepia: 20, sharpness: 5, blur: 0 }),
    Object.freeze({ name: 'Cold', label: 'Холодный', brightness: 100, contrast: 105, saturation: 90, sepia: 0, sharpness: 10, blur: 0 })
])

export function getProfileImagePresetName(values) {
    const preset = PROFILE_IMAGE_PRESETS.find((item) =>
        item.brightness === values.brightness &&
        item.contrast === values.contrast &&
        item.saturation === values.saturation &&
        item.sepia === values.sepia &&
        item.sharpness === values.sharpness &&
        item.blur === values.blur
    )
    return preset?.name || 'Custom'
}

export function createProfileImageFilterStyle(values) {
    return `brightness(${values.brightness}%) contrast(${values.contrast}%) saturate(${values.saturation}%) sepia(${values.sepia}%) blur(${values.blur}px)`
}

export function sharpenProfileImageData(imageData, amount) {
    if (amount <= 0) return imageData
    const w = imageData.width
    const h = imageData.height
    const src = imageData.data
    const output = new ImageData(w, h)
    const dst = output.data
    const a = -amount
    const b = 1 + 4 * amount
    for (let y = 1; y < h - 1; y++) {
        const yOffset = y * w
        const prevYOffset = (y - 1) * w
        const nextYOffset = (y + 1) * w
        for (let x = 1; x < w - 1; x++) {
            const center = (yOffset + x) * 4
            const top = (prevYOffset + x) * 4
            const bottom = (nextYOffset + x) * 4
            const left = (yOffset + x - 1) * 4
            const right = (yOffset + x + 1) * 4
            for (let c = 0; c < 3; c++) {
                const val =
                    src[center + c] * b +
                    (src[top + c] + src[bottom + c] + src[left + c] + src[right + c]) * a
                dst[center + c] = val < 0 ? 0 : val > 255 ? 255 : val
            }
            dst[center + 3] = src[center + 3]
        }
    }
    for (let x = 0; x < w; x++) {
        const topIdx = x * 4
        dst[topIdx] = src[topIdx]
        dst[topIdx + 1] = src[topIdx + 1]
        dst[topIdx + 2] = src[topIdx + 2]
        dst[topIdx + 3] = src[topIdx + 3]
        const botIdx = ((h - 1) * w + x) * 4
        dst[botIdx] = src[botIdx]
        dst[botIdx + 1] = src[botIdx + 1]
        dst[botIdx + 2] = src[botIdx + 2]
        dst[botIdx + 3] = src[botIdx + 3]
    }
    for (let y = 1; y < h - 1; y++) {
        const leftIdx = y * w * 4
        dst[leftIdx] = src[leftIdx]
        dst[leftIdx + 1] = src[leftIdx + 1]
        dst[leftIdx + 2] = src[leftIdx + 2]
        dst[leftIdx + 3] = src[leftIdx + 3]
        const rightIdx = (y * w + w - 1) * 4
        dst[rightIdx] = src[rightIdx]
        dst[rightIdx + 1] = src[rightIdx + 1]
        dst[rightIdx + 2] = src[rightIdx + 2]
        dst[rightIdx + 3] = src[rightIdx + 3]
    }
    return output
}
