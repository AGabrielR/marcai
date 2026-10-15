export const WEEKDAYS = [
    { value: 1, short: 'Seg' },
    { value: 2, short: 'Ter' },
    { value: 3, short: 'Qua' },
    { value: 4, short: 'Qui' },
    { value: 5, short: 'Sex' },
    { value: 6, short: 'Sáb' },
    { value: 0, short: 'Dom' },
]

const NAMES = { 0: 'domingo', 1: 'segunda', 2: 'terça', 3: 'quarta', 4: 'quinta', 5: 'sexta', 6: 'sábado' }
const ORDER = [1, 2, 3, 4, 5, 6, 0]

export function daysLabel(weekdays) {
    const chosen = ORDER.filter((day) => weekdays.includes(day))
    const runs = []

    chosen.forEach((day) => {
        const last = runs[runs.length - 1]

        if (last && ORDER.indexOf(last[last.length - 1]) === ORDER.indexOf(day) - 1) {
            last.push(day)
        } else {
            runs.push([day])
        }
    })

    const names = runs.flatMap((run) => (run.length >= 3 ? [`${NAMES[run[0]]} a ${NAMES[run[run.length - 1]]}`] : run.map((day) => NAMES[day])))

    if (names.length <= 1) {
        return names[0] || ''
    }

    return `${names.slice(0, -1).join(', ')} e ${names[names.length - 1]}`
}

export function scheduleLabel(weekdays, startsAt, endsAt) {
    const parts = []

    if (weekdays && weekdays.length && weekdays.length < 7) {
        parts.push(daysLabel(weekdays))
    }

    if (startsAt && endsAt) {
        parts.push(`das ${startsAt} às ${endsAt}`)
    }

    const text = parts.join(', ')

    return text ? text.charAt(0).toUpperCase() + text.slice(1) : null
}

export function usageLabel(membership, products = false) {
    const [one, many] = products ? ['item', 'itens'] : ['uso', 'usos']
    const used = membership?.used ?? 0

    if (membership?.plan?.uses_per_cycle === null || membership?.plan?.uses_per_cycle === undefined) {
        return `À vontade · ${used} ${used === 1 ? one : many} neste mês, contando os já marcados`
    }

    if (membership.plan.per_package) {
        return `${used} de ${membership.plan.uses_per_cycle} atendimentos do pacote, contando os já marcados`
    }

    if (membership.plan.per_week) {
        return `${used} de ${membership.plan.uses_per_cycle} ${many} nesta semana, contando os já marcados`
    }

    return `${used} de ${membership.plan.uses_per_cycle} ${many} do mês, contando os já marcados`
}

export function everyWeekday(day) {
    const name = NAMES[day] || ''

    return `${[0, 6].includes(Number(day)) ? 'Todo' : 'Toda'} ${name}`
}
