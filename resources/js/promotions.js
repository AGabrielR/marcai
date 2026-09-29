import axios from 'axios'

export function promotionFor(promotions, serviceId) {
    return (promotions || []).find((promotion) => !promotion.service_ids.length || promotion.service_ids.includes(serviceId)) || null
}

export async function quotePromotion(payload) {
    try {
        const { data } = await axios.post('/promocao/previa', payload)

        return data
    } catch {
        return null
    }
}
