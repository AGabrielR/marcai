export function formatDate(value) {
    if (!value) {
        return ''
    }

    const [date] = String(value).split('T')
    const [year, month, day] = date.split('-')

    if (!year || !month || !day) {
        return String(value)
    }

    return `${day}/${month}/${year}`
}

export function formatDateTime(value) {
    if (!value) {
        return ''
    }

    const [date, time] = String(value).split(/[T ]/)
    const formatted = formatDate(date)

    if (!time) {
        return formatted
    }

    return `${formatted} ${time.slice(0, 8)}`
}

export function formatMoney(value) {
    return Number(value || 0).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    })
}

export function formatPrice(value) {
    if (value === null || value === undefined || value === '') {
        return 'Sob consulta'
    }

    if (Number(value) === 0) {
        return 'Gratuito'
    }

    return formatMoney(value)
}
