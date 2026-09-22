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
