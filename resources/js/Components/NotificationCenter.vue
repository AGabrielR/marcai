<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { createEcho } from '@/echo'
import { playChime, recordNotification, showNotification } from '@/notifications'
import { openAnnouncementById } from '@/announcements'
import { formatMoney } from '@/format'

const page = usePage()
const tenant = computed(() => page.props.tenant)
const user = computed(() => page.props.auth?.user)
const channelName = computed(() => user.value?.professional_id
    ? `tenant.${tenant.value.id}.professional.${user.value.professional_id}.appointments`
    : `tenant.${tenant.value.id}.appointments`)
const labels = computed(() => tenant.value?.labels || {})
const announcementChannel = computed(() => (tenant.value && user.value ? `tenant.${tenant.value.id}.user.${user.value.id}.announcements` : null))

const alerts = ref([])
let echo = null
let channel = null
let joined = []
let refreshTimer = null

const refreshable = {
    'Panel/Dashboard': ['agenda', 'metrics'],
    'Panel/Appointments/Index': ['appointments'],
    'Panel/Reports/Index': ['report', 'reviews'],
    'Panel/Payments/Index': ['pending', 'summary'],
    'Panel/Club/Index': ['members', 'charges', 'plans'],
    'Panel/Quotes/Index': ['quotes', 'counts', 'selected'],
}

function refreshCurrentPage() {
    const only = refreshable[page.component]

    if (!only) {
        return
    }

    clearTimeout(refreshTimer)
    refreshTimer = setTimeout(() => {
        router.reload({ only, preserveScroll: true, preserveState: true })
    }, 600)
}

function dismiss(key) {
    alerts.value = alerts.value.filter((item) => item.key !== key)
}

function push(alert) {
    if (alerts.value.some((item) => item.key === alert.key)) {
        return
    }

    alerts.value = [alert, ...alerts.value].slice(0, 4)

    if (alert.kind !== 'announcement') {
        recordNotification(alert)
    }

    playChime()

    setTimeout(() => dismiss(alert.key), alert.kind === 'created' ? 90000 : 60000)
}

function onReminder(payload) {
    const where = payload.location ? ` · ${payload.location}` : ''

    push({
        key: `reminder-${payload.id}`,
        kind: 'reminder',
        title: `Começa em ${payload.minutes_ahead} min`,
        name: payload.customer_name,
        detail: `${payload.service} · ${payload.start_time} às ${payload.end_time}`,
        extra: payload.location ? `${payload.location}${payload.location_address ? ` · ${payload.location_address}` : ''}` : null,
        phone: payload.customer_phone,
        whatsapp: payload.whatsapp_url,
    })

    showNotification(
        `Começa em ${payload.minutes_ahead} min: ${payload.customer_name}`,
        `${payload.service} · ${payload.start_time}${where}`,
        `reminder-${payload.id}`
    )
}

function onCreated(payload) {
    const isOrder = payload.is_order
    const summary = isOrder && payload.items?.length
        ? payload.items.map((item) => `${item.quantity}x ${item.name}`).join(', ')
        : payload.service

    const detail = isOrder
        ? `${payload.scheduled_date} · ${payload.start_time} · ${payload.fulfillment || 'Retirada'}`
        : `${payload.scheduled_date} · ${payload.start_time} às ${payload.end_time}`

    push({
        key: `created-${payload.id}`,
        kind: 'created',
        title: isOrder ? 'Novo pedido' : 'Novo agendamento',
        name: payload.customer_name,
        detail: `${summary} · ${detail}`,
        extra: payload.delivery_address || payload.professional || payload.location || null,
        phone: payload.customer_phone,
        whatsapp: null,
    })

    refreshCurrentPage()

    showNotification(
        `${isOrder ? 'Novo pedido' : 'Novo agendamento'}: ${payload.customer_name}`,
        `${summary} · ${detail}`,
        `created-${payload.id}`
    )
}

function onPaymentPending(payload) {
    const total = formatMoney(payload.total)
    const names = (payload.samples || []).map((item) => item.customer_name).join(', ')

    push({
        key: `payments-${payload.count}-${payload.total}`,
        kind: 'payment',
        title: payload.count === 1 ? '1 pedido sem pagamento' : `${payload.count} pedidos sem pagamento`,
        name: total,
        detail: names || 'Entregues e ainda em aberto.',
        extra: 'Abra "A receber" para cobrar.',
        phone: null,
        whatsapp: null,
    })

    refreshCurrentPage()

    showNotification(
        payload.count === 1 ? '1 pedido entregue sem pagamento' : `${payload.count} pedidos entregues sem pagamento`,
        `${total} a receber`,
        'payments-pending'
    )
}

function onClubAlert(payload) {
    push({
        key: `club-${payload.title}-${payload.body}`,
        kind: 'club',
        title: 'Assinaturas',
        name: payload.title,
        detail: payload.body,
        extra: null,
        phone: null,
        whatsapp: null,
        url: payload.url || '/painel/clube?aba=mensalidades',
    })

    refreshCurrentPage()

    showNotification(payload.title, payload.body, 'club-alert', () => router.get(payload.url || '/painel/clube?aba=mensalidades'))
}

function onPixReceived(payload) {
    push({
        key: `pix-${payload.id}`,
        kind: 'club',
        title: 'Pix',
        name: payload.title,
        detail: payload.body,
        extra: null,
        phone: null,
        whatsapp: null,
        url: payload.url || '/painel/agendamentos',
    })

    refreshCurrentPage()

    showNotification(payload.title, payload.body, `pix-${payload.id}`, () => router.get(payload.url || '/painel/agendamentos'))
}

function onQuoteAlert(payload) {
    push({
        key: `quote-${payload.url}-${payload.title}`,
        kind: 'club',
        title: 'Orçamentos',
        name: payload.title,
        detail: payload.body,
        extra: null,
        phone: null,
        whatsapp: null,
        url: payload.url || '/painel/orcamentos',
    })

    refreshCurrentPage()

    showNotification(payload.title, payload.body, 'quote-alert', () => router.get(payload.url || '/painel/orcamentos'))
}

function openAnnouncementFrom(id) {
    dismiss(`announcement-${id}`)
    openAnnouncementById(id, page.props.inbox?.items || [])
}

function onAnnouncement(payload) {
    push({
        key: `announcement-${payload.id}`,
        kind: 'announcement',
        announcementId: payload.id,
        title: `Comunicado de ${payload.sender}`,
        name: payload.title,
        detail: payload.excerpt,
        extra: null,
        phone: null,
        whatsapp: null,
    })

    router.reload({ only: ['inbox'], preserveScroll: true, preserveState: true })

    showNotification(
        `${payload.sender}: ${payload.title}`,
        payload.excerpt,
        `announcement-${payload.id}`,
        () => openAnnouncementFrom(payload.id)
    )
}

function openList() {
    router.get(page.props.tenant?.sells_products ? '/painel/agendamentos' : '/painel/dashboard')
}

onMounted(() => {
    if (!tenant.value || !user.value) {
        return
    }

    echo = createEcho(page.props.reverb)

    if (!echo) {
        return
    }

    joined = [channelName.value, announcementChannel.value]
    channel = echo.private(channelName.value)
    channel.listen('.appointment.reminder', onReminder)
    channel.listen('.appointment.created', onCreated)

    if (!user.value.is_staff) {
        channel.listen('.payment.pending', onPaymentPending)
        channel.listen('.club.alert', onClubAlert)
        channel.listen('.quote.alert', onQuoteAlert)
        channel.listen('.pix.received', onPixReceived)
    }

    echo.private(announcementChannel.value).listen('.announcement.published', onAnnouncement)
})

onBeforeUnmount(() => {
    clearTimeout(refreshTimer)

    if (echo) {
        joined.forEach((name) => echo.leave(name))
    }
})
</script>

<template>
    <div class="fixed bottom-5 right-5 z-50 flex flex-col gap-3 w-[22rem] max-w-[calc(100vw-2.5rem)]">
        <TransitionGroup
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-3 opacity-0"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="translate-x-4 opacity-0"
        >
            <div
                v-for="alert in alerts"
                :key="alert.key"
                class="rounded-3xl bg-white shadow-xl shadow-zinc-900/10 ring-1 ring-zinc-900/5 overflow-hidden"
            >
                <div class="px-5 py-2.5 flex items-center gap-2" :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }">
                    <svg v-if="alert.kind === 'reminder'" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <svg v-else-if="alert.kind === 'payment'" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h4m-6 5h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z" />
                    </svg>
                    <svg v-else class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>

                    <p class="text-xs font-bold uppercase tracking-wider">{{ alert.title }}</p>

                    <button
                        type="button"
                        @click="dismiss(alert.key)"
                        class="ml-auto -mr-1 p-1 rounded-lg opacity-70 hover:opacity-100 transition-colors"
                        aria-label="Dispensar"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <div class="px-5 py-4">
                    <p class="text-base font-bold text-zinc-900 leading-tight">{{ alert.name }}</p>
                    <p class="text-sm text-zinc-500 mt-0.5">{{ alert.detail }}</p>
                    <p v-if="alert.extra" class="text-sm text-zinc-500 mt-1.5">{{ alert.extra }}</p>

                    <div class="flex items-center gap-3 mt-3">
                        <a
                            v-if="alert.whatsapp"
                            :href="alert.whatsapp"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold bg-green-50 text-green-700 hover:bg-green-100 transition-colors"
                        >
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                            </svg>
                            Avisar no WhatsApp
                        </a>

                        <button
                            v-else-if="alert.kind === 'announcement'"
                            type="button"
                            @click="openAnnouncementFrom(alert.announcementId)"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold brand-soft transition-colors"
                        >
                            Ler comunicado
                        </button>

                        <button
                            v-else-if="alert.kind === 'club'"
                            type="button"
                            @click="router.get(alert.url || '/painel/clube?aba=mensalidades')"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold brand-soft transition-colors"
                        >
                            Abrir assinaturas
                        </button>

                        <button
                            v-else
                            type="button"
                            @click="openList"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold brand-soft transition-colors"
                        >
                            Ver {{ (labels.booking_singular || 'agendamento').toLowerCase() }}
                        </button>

                        <span class="text-xs text-zinc-600">{{ alert.phone }}</span>
                    </div>
                </div>
            </div>
        </TransitionGroup>
    </div>
</template>
