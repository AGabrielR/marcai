const EMAIL = /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi
const PHONE = /\(?\d{2}\)?[\s.]?9?\d{4}[\s.-]?\d{4}(?!\d)/g
const LONG_NUMBER = /\d{8,}/g
const URL_WITH_QUERY = /(https?:\/\/[^\s)?#]+)[?#][^\s):]*/g
const FRAME = /(https?:\/\/[^\s)]+?):(\d+):(\d+)/

export const LIMITS = { name: 100, message: 2000, file: 500, stack: 10000, url: 2000 }

export function withoutQuery(url) {
    if (typeof url !== 'string' || url === '') {
        return null
    }

    return url.split('#')[0].split('?')[0]
}

export function mask(text) {
    if (typeof text !== 'string') {
        return text
    }

    return text.replace(EMAIL, '[e-mail]').replace(PHONE, '[telefone]').replace(LONG_NUMBER, '[número]')
}

function truncate(value, max) {
    return typeof value === 'string' && value.length > max ? value.slice(0, max) : value
}

function describe(value) {
    if (typeof value === 'string') {
        return value
    }

    if (value === null || value === undefined) {
        return ''
    }

    return Object.prototype.toString.call(value)
}

function firstFrame(stack) {
    const match = typeof stack === 'string' ? stack.match(FRAME) : null

    return match ? { file: match[1], line: Number(match[2]) } : null
}

export function buildReport(error, context = {}) {
    const isError = error !== null && typeof error === 'object' && typeof error.message === 'string'
    const stack = isError && typeof error.stack === 'string' ? error.stack.replace(URL_WITH_QUERY, '$1') : null
    const origin = firstFrame(stack) ?? { file: context.file, line: context.line }
    const message = mask(isError ? error.message : describe(error)) || '(sem mensagem)'

    return {
        name: truncate((isError && error.name) || context.name || 'Error', LIMITS.name),
        message: truncate(message, LIMITS.message),
        file: truncate(withoutQuery(origin.file), LIMITS.file),
        line: Number.isInteger(origin.line) ? origin.line : null,
        stack: stack ? truncate(mask(stack), LIMITS.stack) : null,
        url: truncate(withoutQuery(context.url), LIMITS.url),
    }
}

export function reportKey(report) {
    return [report.name, report.message, report.file, report.line].join('|')
}
