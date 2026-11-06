import { imagePath } from './render'
import sizes from './image-sizes.json'

const files = import.meta.glob('../../images/{guia,vitrine}/*.webp', { eager: true, import: 'default' })

export function guideImage(name) {
    return files[`../../images/${imagePath(name)}.webp`] || null
}

export function guideImageSize(name) {
    const [width, height] = sizes[imagePath(name)] || []

    return width ? { width, height } : {}
}
