<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import MetricCard from '@/Components/MetricCard.vue'
import FunnelReport from './Partials/FunnelReport.vue'
import AuditTrail from '@/Components/AuditTrail.vue'
import RefreshButton from '@/Components/RefreshButton.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { createEcho } from '@/echo'

const props = defineProps({
    tab: { type: String, default: 'agora' },
    online: { type: Object, required: true },
    logs: { type: Object, default: null },
    funnel: { type: Object, default: null },
    funnelPeriods: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
    events: { type: Array, default: () => [] },
    tenants: { type: Array, default: () => [] },
    periods: { type: Array, default: () => [] },
    retentionMonths: { type: Number, required: true },
    audit: { type: Object, default: null },
    auditFilters: { type: Object, default: () => ({}) },
    auditOptions: { type: Object, default: null },
})

const page = usePage()
const now = ref(Math.floor(Date.now() / 1000))
const live = ref(false)
const form = reactive({ ...props.filters })

let clock = null
let echo = null
let channel = null
let pending = null

const tabs = computed(() => [
    { key: 'agora', label: 'Online agora', count: props.online.totals.users + props.online.totals.visitors },
    { key: 'registro', label: 'Registro de acessos', count: null },
    { key: 'funil', label: 'Funil', count: null },
    { key: 'alteracoes', label: 'Alterações', count: null },
])

function openTab(key) {
    router.get('/admin/acessos', key === 'agora' ? {} : { aba: key }, { preserveScroll: true })
}

function since(timestamp) {
    const minutes = Math.max(0, Math.floor((now.value - timestamp) / 60))

    if (minutes < 1) {
        return 'há menos de 1 min'
    }

    if (minutes < 60) {
        return `há ${minutes} min`
    }

    const hours = Math.floor(minutes / 60)

    return `há ${hours} h ${minutes % 60} min`
}

function refreshOnline() {
    clearTimeout(pending)
    pending = setTimeout(() => {
        router.reload({ only: ['online'], preserveScroll: true, preserveState: true })
    }, 1000)
}

function search() {
    router.get('/admin/acessos', { aba: 'registro', ...Object.fromEntries(Object.entries(form).filter(([, value]) => value !== '' && value !== null)) }, { preserveScroll: true, preserveState: true })
}

onMounted(() => {
    clock = setInterval(() => {
        now.value = Math.floor(Date.now() / 1000)
    }, 30000)

    echo = createEcho(page.props.reverb)

    if (echo) {
        channel = echo.private('platform.presence')
        channel.listen('.presence.changed', refreshOnline)

        try {
            channel.subscribed(() => {
                live.value = true
            })
            channel.error(() => {
                live.value = false
            })
        } catch {
            live.value = false
        }
    }
})

onBeforeUnmount(() => {
    clearInterval(clock)
    clearTimeout(pending)

    try {
        channel?.stopListening('.presence.changed', refreshOnline)
    } catch {
    }
})
</script>

<template>
    <Head title="Acessos" />

    <AdminLayout title="Acessos" subtitle="Quem está usando o Marcaí agora, o histórico de entradas, as alterações e o funil da landing">
        <template #actions>
            <RefreshButton :only="{ agora: ['online'], registro: ['logs'], funil: ['funnel'], alteracoes: ['audit'] }[tab]" />
        </template>

        <HorizontalScroll class="w-full sm:w-fit mb-6" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                :data-active="tab === item.key"
                :aria-pressed="tab === item.key"
                @click="openTab(item.key)"
                class="flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="tab === item.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ item.label }}
                <span
                    v-if="item.count !== null"
                    class="px-1.5 py-0.5 rounded-md text-xs font-bold"
                    :class="tab === item.key ? 'bg-teal-100 text-teal-700' : 'bg-zinc-200 text-zinc-500'"
                >
                    {{ item.count }}
                </span>
            </button>
        </HorizontalScroll>

        <template v-if="tab === 'agora'">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
                <MetricCard label="Com login" :value="online.totals.users" />
                <MetricCard label="Visitantes nas páginas" :value="online.totals.visitors" />
            </div>

            <p class="text-xs mb-6 flex items-center gap-2" :class="live ? 'text-green-600' : 'text-zinc-600'" data-live>
                <span class="w-2 h-2 rounded-full shrink-0" :class="live ? 'bg-green-500 animate-pulse' : 'bg-zinc-300'" />
                {{ live ? 'Ao vivo: a lista muda sozinha quando alguém entra ou sai.' : 'Sem conexão ao vivo. Use Atualizar para ver a lista mais recente.' }}
            </p>

            <section class="mb-10">
                <h2 class="text-sm font-bold text-zinc-700 mb-3">Com login</h2>

                <div v-if="online.users.length" class="space-y-2.5" data-online-users>
                    <div v-for="person in online.users" :key="person.user_id" class="surface-row px-4 sm:px-5 py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="w-2 h-2 rounded-full shrink-0" :class="person.visible ? 'bg-green-500' : 'bg-zinc-300'" :title="person.visible ? 'Com a tela aberta' : 'Em segundo plano'" />
                            <p class="font-semibold text-zinc-800 break-words min-w-0">{{ person.name }}</p>
                            <StatusBadge :label="person.role" color="zinc" />
                            <StatusBadge v-if="person.impersonator" :label="`Suporte: ${person.impersonator}`" color="blue" />
                        </div>
                        <p v-if="person.tenant" class="text-sm font-medium text-zinc-700 mt-1 break-words">{{ person.tenant }}</p>
                        <p class="text-sm text-zinc-600 break-words" :class="person.tenant ? '' : 'mt-1'">{{ person.area }} · {{ person.screen }}</p>
                        <p class="text-xs text-zinc-600 mt-0.5 break-words">
                            {{ person.device }} · online {{ since(person.since) }}
                            <template v-if="person.tabs > 1"> · {{ person.tabs }} abas</template>
                            <template v-if="!person.visible"> · em segundo plano</template>
                        </p>
                    </div>
                </div>

                <p v-else class="surface px-5 py-6 text-sm text-zinc-500">Ninguém com login está com o Marcaí aberto agora.</p>
            </section>

            <section>
                <h2 class="text-sm font-bold text-zinc-700 mb-1">Visitantes nas páginas</h2>
                <p class="text-xs text-zinc-500 mb-3">
                    Quem está na página de agendamento ou pedido, ou no site do Marcaí, sem login. Só a contagem: ninguém é identificado.
                </p>

                <div v-if="online.visitors.length" class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3" data-online-visitors>
                    <div v-for="place in online.visitors" :key="place.place" class="surface-row px-4 sm:px-5 py-4 flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-zinc-800 break-words min-w-0">{{ place.place }}</p>
                        <p class="text-sm font-bold text-zinc-600 shrink-0">{{ place.count }} {{ place.count === 1 ? 'pessoa' : 'pessoas' }}</p>
                    </div>
                </div>

                <p v-else class="surface px-5 py-6 text-sm text-zinc-500">Nenhum visitante agora.</p>
            </section>
        </template>

        <FunnelReport v-else-if="tab === 'funil' && funnel" :funnel="funnel" :periods="funnelPeriods" />

        <AuditTrail
            v-else-if="tab === 'alteracoes' && auditOptions"
            :entries="audit"
            :filters="auditFilters"
            :options="auditOptions"
            :tenants="tenants"
            url="/admin/acessos"
            :query="{ aba: 'alteracoes' }"
        />

        <template v-else-if="tab === 'registro'">
            <form class="surface p-4 sm:p-5 mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="search">
                <input
                    v-model="form.busca"
                    type="text"
                    placeholder="Nome, e-mail ou IP"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                />
                <select v-model="form.tipo" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition" @change="search">
                    <option value="">Todos os tipos</option>
                    <option v-for="event in events" :key="event.value" :value="String(event.value)">{{ event.label }}</option>
                </select>
                <select v-model="form.negocio" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition" @change="search">
                    <option value="">Todos os negócios</option>
                    <option value="plataforma">Administração e vendedores</option>
                    <option v-for="tenant in tenants" :key="tenant.id" :value="String(tenant.id)">{{ tenant.name }}</option>
                </select>
                <select v-model="form.periodo" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition" @change="search">
                    <option v-for="period in periods" :key="period.value" :value="period.value">{{ period.label }}</option>
                </select>
            </form>

            <div v-if="logs?.data?.length" class="space-y-2.5" data-access-logs>
                <div v-for="log in logs.data" :key="log.id" class="surface-row px-4 sm:px-5 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge :label="log.event.label" :color="log.event.color" />
                        <p class="font-semibold text-zinc-800 break-words min-w-0">
                            {{ log.user?.name || log.login || 'Login desconhecido' }}
                        </p>
                        <span v-if="log.user" class="text-xs text-zinc-500">{{ log.user.role }}</span>
                        <span class="sm:ml-auto text-xs text-zinc-600 w-full sm:w-auto">{{ log.at }}</span>
                    </div>
                    <p v-if="log.tenant || log.actor" class="text-sm text-zinc-600 mt-1 break-words">
                        <template v-if="log.tenant">{{ log.tenant }}</template>
                        <template v-if="log.actor"> · por {{ log.actor }}</template>
                    </p>
                    <p class="text-xs text-zinc-600 mt-0.5 break-words">
                        {{ log.device }} · IP {{ log.ip || 'desconhecido' }}
                        <template v-if="log.user && log.login"> · digitou {{ log.login }}</template>
                    </p>
                </div>

                <div v-if="logs.last_page > 1" class="flex items-center justify-between gap-3 pt-2">
                    <Link
                        v-if="logs.prev_page_url"
                        :href="logs.prev_page_url"
                        preserve-scroll
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                    >
                        Anteriores
                    </Link>
                    <span v-else />
                    <p class="text-xs text-zinc-500">Página {{ logs.current_page }} de {{ logs.last_page }}</p>
                    <Link
                        v-if="logs.next_page_url"
                        :href="logs.next_page_url"
                        preserve-scroll
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                    >
                        Mais antigos
                    </Link>
                    <span v-else />
                </div>
            </div>

            <EmptyState
                v-else
                title="Nenhum acesso encontrado"
                :description="`Entradas, saídas, senhas erradas e bloqueios ficam guardados por ${retentionMonths} meses, como pede o Marco Civil da Internet. Depois disso são apagados sozinhos.`"
            />
        </template>
    </AdminLayout>
</template>
