import axios from 'axios'

export function promotionFor(promotions, serviceId) {
    return (promotions || []).find((promotion) => !promotion.service_ids.length || promotion.service_ids.includes(serviceId)) || null
}

export function promotionPrice(promotion, price) {
    const base = Number(price)

    if (!promotion || price === null || price === undefined || !(base > 0)) {
        return null
    }

    const discount = Number(promotion.type) === 1 ? base * Number(promotion.value) / 100 : Number(promotion.value)

    return Math.round((base - Math.min(discount, base)) * 100) / 100
}

export async function quotePromotion(payload) {
    try {
        const { data } = await axios.post('/promocao/previa', payload)

        return data
    } catch {
        return null
    }
}
