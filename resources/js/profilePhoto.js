const MAX_SIDE = 1024

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file)
        const image = new Image()
        image.onload = () => resolve({ image, url })
        image.onerror = () => {
            URL.revokeObjectURL(url)
            reject(new Error('unreadable'))
        }
        image.src = url
    })
}

export async function squarePhoto(file) {
    try {
        const { image, url } = await loadImage(file)
        const side = Math.min(image.naturalWidth, image.naturalHeight)
        const size = Math.min(MAX_SIDE, side)
        const canvas = document.createElement('canvas')
        canvas.width = size
        canvas.height = size
        const context = canvas.getContext('2d')
        context.fillStyle = '#ffffff'
        context.fillRect(0, 0, size, size)
        context.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, size, size)
        URL.revokeObjectURL(url)

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9))

        return blob ? new File([blob], 'foto.jpg', { type: 'image/jpeg' }) : file
    } catch {
        return file
    }
}
