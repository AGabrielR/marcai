import { DATA_COLLECTION, scrubBreadcrumb, scrubEvent } from './sentry-scrub'

export function installSentry(app, props, router) {
    const config = props?.sentry

    if (!config?.dsn) {
        return
    }

    const pending = []
    let sentry = null

    const capture = (error) => {
        if (!error) {
            return
        }

        if (sentry) {
            sentry.captureException(error)
        } else {
            pending.push(error)
        }
    }

    app.config.errorHandler = (error) => {
        capture(error)
        console.error(error)
    }

    window.addEventListener('error', (event) => capture(event.error ?? new Error(event.message)))
    window.addEventListener('unhandledrejection', (event) => capture(event.reason))

    const identify = (pageProps) => {
        const user = pageProps?.auth?.user

        sentry?.setUser(user ? { id: user.id } : null)
        sentry?.setTag('tenant', pageProps?.tenant?.slug ?? 'central')
    }

    import('@sentry/vue')
        .then((Sentry) => {
            Sentry.init({
                dsn: config.dsn,
                environment: config.environment,
                dataCollection: DATA_COLLECTION,
                integrations: (defaults) => defaults.filter((integration) => !['GlobalHandlers', 'Vue'].includes(integration.name)),
                beforeSend: scrubEvent,
                beforeBreadcrumb: scrubBreadcrumb,
            })

            sentry = Sentry
            identify(props)
            pending.splice(0).forEach((error) => Sentry.captureException(error))
            router.on('navigate', (event) => identify(event.detail.page.props))
        })
        .catch(() => {})
}
