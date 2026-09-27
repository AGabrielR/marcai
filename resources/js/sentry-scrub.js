const EMAIL = /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi
const PHONE = /\(?\d{2}\)?[\s.]?9?\d{4}[\s.-]?\d{4}(?!\d)/g
const LONG_NUMBER = /\d{8,}/g

export const DATA_COLLECTION = {
    userInfo: false,
    cookies: false,
    httpHeaders: false,
    httpBodies: [],
    urlQueryParams: false,
    graphQL: { document: false, variables: false },
    genAI: { inputs: false, outputs: false },
    databaseQueryData: false,
    queues: false,
    stackFrameVariables: false,
}

export function withoutQuery(url) {
    if (typeof url !== 'string') {
        return url
    }

    return url.split('#')[0].split('?')[0]
}

export function mask(text) {
    if (typeof text !== 'string') {
        return text
    }

    return text.replace(EMAIL, '[e-mail]').replace(PHONE, '[telefone]').replace(LONG_NUMBER, '[número]')
}

function looksLikeUrl(value) {
    return typeof value === 'string' && /^(https?:\/\/|\/)/.test(value)
}

function clean(value) {
    if (Array.isArray(value)) {
        return value.map(clean)
    }

    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, clean(item)]))
    }

    return looksLikeUrl(value) ? mask(withoutQuery(value)) : mask(value)
}

export function scrubBreadcrumb(breadcrumb) {
    if (!breadcrumb || breadcrumb.category === 'console') {
        return null
    }

    return {
        ...breadcrumb,
        message: mask(breadcrumb.message),
        data: breadcrumb.data ? clean(breadcrumb.data) : breadcrumb.data,
    }
}

export function scrubEvent(event) {
    if (event.request) {
        event.request = { url: withoutQuery(event.request.url) }
    }

    for (const exception of event.exception?.values ?? []) {
        exception.value = mask(exception.value)
    }

    if (event.message) {
        event.message = mask(event.message)
    }

    if (event.breadcrumbs) {
        event.breadcrumbs = event.breadcrumbs.map(scrubBreadcrumb).filter(Boolean)
    }

    event.user = event.user?.id ? { id: event.user.id } : undefined

    return event
}
