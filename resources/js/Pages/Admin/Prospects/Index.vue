<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import axios from 'axios'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import MetricCard from '@/Components/MetricCard.vue'
import KpiStrip from '@/Components/KpiStrip.vue'
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import SendQueue from './Partials/SendQueue.vue'
import ImportDialog from './Partials/ImportDialog.vue'
import ProspectDialog from './Partials/ProspectDialog.vue'
import MessagesDialog from './Partials/MessagesDialog.vue'
import ConvertDialog from './Partials/ConvertDialog.vue'

const props = defineProps({
    prospects: { type: Array, default: () => [] },
    queue: { type: Array, default: () => [] },
    metrics: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    niches: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    messages: { type: Object, required: true },
    demoDays: { type: Number, default: 14 },
    siteLink: { type: String, default: '' },
    importResult: { type: Object, default: null },
    billing: { type: Object, required: true },
})

const search = ref(props.filters.search || '')
const status = ref(props.filters.status || 'abertos')
const dialog = ref(null)
const selected = ref(null)
const copied = ref(null)
const busy = ref(null)
const showResult = ref(true)
const openTests = ref(null)
const openViews = ref(null)

let timer = null

watch([search, status], () => {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get('/admin/prospeccao', { search: search.value || undefined, status: status.value }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['prospects', 'filters'],
        })
    }, 300)
})

watch(() => props.importResult, () => {
    showResult.value = true
})

const tabs = computed(() => [
    { value: 'abertos', label: 'Em andamento' },
    ...props.statuses.map((item) => ({ value: String(item.value), label: item.label })),
    { value: 'todos', label: 'Todos' },
])

const REFRESH_EVERY = 60000
let refreshTimer = null

function refresh() {
    if (dialog.value || document.visibilityState !== 'visible') {
        return
    }

    router.reload({ only: ['prospects', 'queue', 'metrics'], preserveScroll: true })
}

function onVisible() {
    if (document.visibilityState === 'visible') {
        refresh()
    }
}

onMounted(() => {
    refreshTimer = setInterval(refresh, REFRESH_EVERY)
    document.addEventListener('visibilitychange', onVisible)
})

onBeforeUnmount(() => {
    clearInterval(refreshTimer)
    document.removeEventListener('visibilitychange', onVisible)
})

function open(name, prospect = null) {
    selected.value = prospect
    dialog.value = name
}

function close() {
    dialog.value = null
    selected.value = null
}

const siteLinkCopied = ref(false)

async function copySiteLink() {
    try {
        await navigator.clipboard.writeText(props.siteLink)
        siteLinkCopied.value = true
        setTimeout(() => {
            siteLinkCopied.value = false
        }, 2500)
    } catch {
        siteLinkCopied.value = false
    }
}

async function copyLink(prospect) {
    try {
        await navigator.clipboard.writeText(prospect.demo.url)
        copied.value = prospect.id
        setTimeout(() => {
            copied.value = null
        }, 2500)
    } catch {
        copied.value = null
    }
}

function changeStatus(prospect, value) {
    router.put(`/admin/prospeccao/${prospect.id}`, { status: Number(value) }, { preserveScroll: true })
}

function createDemo(prospect) {
    busy.value = prospect.id
    router.post(`/admin/prospeccao/${prospect.id}/pagina`, {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = null
        },
    })
}

async function openAgenda(prospect) {
    busy.value = prospect.id

    try {
        const { data } = await axios.post(`/admin/prospeccao/${prospect.id}/agenda`)
        window.location.assign(data.url)
    } catch (error) {
        alert(error?.response?.data?.errors?.demo?.[0] || 'Não deu para abrir a agenda desta página.')
        busy.value = null
    }
}

const OPT_OUT = 9

function optOut(prospect) {
    if (confirm(`"${prospect.name}" pediu para não receber mais mensagens? Ele sai da fila, a página de demonstração sai do ar e o telefone e o Instagram ficam bloqueados para toda a equipe, inclusive em importações futuras.`)) {
        changeStatus(prospect, OPT_OUT)
    }
}

function renew(prospect) {
    router.post(`/admin/prospeccao/${prospect.id}/renovar`, {}, { preserveScroll: true })
}

function remove(prospect) {
    const extra = prospect.demo?.is_demo ? ' A página de demonstração sai do ar junto.' : ''

    if (confirm(`Remover "${prospect.name}" da lista?${extra}`)) {
        router.delete(`/admin/prospeccao/${prospect.id}`, { preserveScroll: true })
    }
}

function contactUrl(prospect) {
    if (prospect.whatsapp) {
        return `https://wa.me/${prospect.whatsapp}`
    }

    return prospect.instagram_url
}
</script>

<template>
    <Head title="Prospecção" />

    <AdminLayout title="Prospecção" subtitle="Lista de quem abordar, página de demonstração e mensagem pronta">
        <template #actions>
            <button type="button" @click="copySiteLink" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50" data-copy-site-link>
                {{ siteLinkCopied ? 'Link copiado!' : 'Meu link de página grátis' }}
            </button>
            <button type="button" @click="open('messages')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                Mensagens
            </button>
            <button type="button" @click="open('prospect')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                Adicionar
            </button>
            <button type="button" @click="open('import')" class="px-4 py-2.5 rounded-xl text-sm font-semibold teal-solid " data-open-import>
                Importar lista
            </button>
        </template>

        <KpiStrip
            :items="[
                { label: 'Para enviar', value: queue.length },
                { label: 'Aguardando', value: metrics.waiting },
                { label: 'Em conversa', value: metrics.talking },
                { label: 'Viraram cliente', value: metrics.closed, tone: 'green' },
            ]"
        />

        <div class="hidden sm:grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <MetricCard label="Para enviar agora" :value="queue.length" />
            <MetricCard label="Aguardando resposta" :value="metrics.waiting" />
            <MetricCard label="Em conversa" :value="metrics.talking" />
            <MetricCard label="Viraram cliente" :value="metrics.closed" tone="green" />
        </div>

        <div v-if="importResult && showResult" class="surface p-4 sm:p-5 mb-6" data-import-result>
            <div class="flex items-start gap-3">
                <div class="flex-1 min-w-0 text-sm text-zinc-700 space-y-1">
                    <p class="font-semibold text-zinc-800">
                        {{ importResult.created }} {{ importResult.created === 1 ? 'contato importado' : 'contatos importados' }}<span v-if="importResult.demos">, {{ importResult.demos }} com página de demonstração</span>.
                    </p>
                    <p v-if="importResult.detected" class="text-zinc-500">
                        {{ importResult.detected }} com o segmento identificado pela categoria do Google Maps ou pelo nome.
                    </p>
                    <p v-if="importResult.without_demo" class="text-amber-700">
                        {{ importResult.without_demo }} ficaram sem página: o limite da semana acabou. Crie depois pelo botão de cada um.
                    </p>
                    <div v-if="importResult.duplicates.length">
                        <p class="text-zinc-500">Ficaram de fora porque já existiam:</p>
                        <ul class="list-disc pl-5 text-zinc-500">
                            <li v-for="line in importResult.duplicates" :key="line" class="break-words">{{ line }}</li>
                        </ul>
                    </div>
                    <div v-if="importResult.invalid.length">
                        <p class="text-zinc-500">Sem telefone nem Instagram (procure o contato e use Adicionar):</p>
                        <ul class="list-disc pl-5 text-zinc-500">
                            <li v-for="line in importResult.invalid" :key="line" class="break-words">{{ line }}</li>
                        </ul>
                    </div>
                </div>
                <button type="button" @click="showResult = false" class="p-1.5 rounded-full text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100" aria-label="Fechar">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <SendQueue :queue="queue" :sent-today="metrics.sent_today" :daily-tip="metrics.daily_tip" />

        <p class="text-xs text-zinc-500 mb-6 max-w-3xl">
            Envie no máximo {{ metrics.daily_tip }} primeiras mensagens por dia e, quando der, mexa um pouco no texto: muitas mensagens iguais
            para quem não tem o seu número salvo fazem o WhatsApp bloquear o número. Páginas de demonstração disponíveis nesta semana:
            {{ metrics.pages_left }} de {{ metrics.pages_per_week }}.
        </p>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center mb-4">
            <input
                v-model="search"
                type="search"
                aria-label="Buscar por nome, cidade, telefone ou @"
                placeholder="Buscar por nome, cidade, telefone ou @"
                class="w-full sm:max-w-xs rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
            />
            <HorizontalScroll class="w-fit max-w-full" inner-class="flex gap-1 bg-zinc-100 p-1 rounded-xl">
                <button
                    v-for="tab in tabs"
                    :key="tab.value"
                    type="button"
                    @click="status = tab.value"
                    :data-active="status === tab.value"
                    :aria-pressed="status === tab.value"
                    class="px-3 py-2 text-sm font-semibold rounded-lg transition-all whitespace-nowrap shrink-0"
                    :class="status === tab.value ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                >
                    {{ tab.label }}
                </button>
            </HorizontalScroll>
        </div>

        <div v-if="prospects.length" class="grid gap-3 xl:grid-cols-2">
            <div v-for="prospect in prospects" :key="prospect.id" class="surface-row px-4 sm:px-5 py-4 flex flex-col gap-3" data-prospect>
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0 overflow-hidden" :style="{ backgroundColor: prospect.color, color: '#fff' }">
                        <img v-if="prospect.demo?.logo_url" :src="prospect.demo.logo_url" alt="" class="w-full h-full object-cover" />
                        <span v-else>{{ prospect.name.charAt(0).toUpperCase() }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-semibold text-zinc-800 break-words min-w-0">{{ prospect.name }}</p>
                            <StatusBadge :label="prospect.status_label" :color="prospect.status_color" />
                            <StatusBadge v-if="prospect.from_site" label="Pediu pelo site" color="green" />
                            <StatusBadge v-if="prospect.whatsapp_invalid" label="Sem WhatsApp" color="red" />
                            <StatusBadge v-if="prospect.uses_other_system" :label="prospect.current_system ? `Usa ${prospect.current_system}` : 'Usa outro sistema'" color="blue" />
                        </div>
                        <p class="text-xs text-zinc-500 mt-0.5 break-words">{{ prospect.niche_label }}<span v-if="prospect.city"> · {{ prospect.city }}</span></p>
                        <p v-if="prospect.phone" class="text-sm text-zinc-600 break-words"><a v-if="prospect.whatsapp" :href="`https://wa.me/${prospect.whatsapp}`" target="_blank" rel="noopener" class="hover:underline" data-whatsapp-link>{{ prospect.phone }}</a><template v-else>{{ prospect.phone }}</template><span v-if="prospect.contact_name"> · {{ prospect.contact_name }}</span></p>
                        <p v-if="prospect.instagram" class="text-sm text-zinc-600 break-words"><a :href="prospect.instagram_profile_url" target="_blank" rel="noopener" class="hover:underline" data-instagram-profile>@{{ prospect.instagram }}</a></p>
                        <p v-if="prospect.owner" class="text-xs text-zinc-600 break-words">Na lista de {{ prospect.owner }}</p>
                        <p v-if="prospect.last_contact_at" class="text-xs text-zinc-600">Último contato: {{ prospect.last_contact_at }}</p>
                        <p v-if="prospect.next_follow_up_label" class="text-xs font-semibold" :class="prospect.due ? 'text-teal-700' : 'text-zinc-500'">
                            Retomar em {{ prospect.next_follow_up_label }}
                        </p>
                        <p v-if="prospect.notes" class="text-xs text-zinc-500 mt-1 whitespace-pre-line break-words">{{ prospect.notes }}</p>
                    </div>
                </div>

                <div v-if="prospect.demo" class="rounded-xl bg-zinc-50 px-3 py-2.5 text-xs text-zinc-600 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <a :href="prospect.demo.url" target="_blank" rel="noopener" class="font-semibold text-teal-700 break-all">{{ prospect.demo.display }}</a>
                    <span v-if="prospect.demo.is_demo && prospect.demo.active">no ar até {{ prospect.demo.expires_on }}</span>
                    <span v-else-if="prospect.demo.is_demo" class="text-red-600">fora do ar desde {{ prospect.demo.expires_on }}</span>
                    <button
                        v-if="prospect.views"
                        type="button"
                        @click="openViews = openViews === prospect.id ? null : prospect.id"
                        class="px-2.5 py-1 rounded-lg bg-white border border-teal-200 font-semibold text-teal-700 hover:bg-teal-50 text-left"
                        data-demo-views
                    >
                        abriu {{ prospect.views }} {{ prospect.views === 1 ? 'vez' : 'vezes' }}<template v-if="prospect.last_viewed_at">, a última em {{ prospect.last_viewed_at }}</template>
                    </button>
                    <ul v-if="openViews === prospect.id && prospect.opens.length" class="basis-full mt-1 space-y-1" data-demo-opens>
                        <li v-for="open in prospect.opens" :key="open.id" class="rounded-lg bg-white px-3 py-1.5 text-zinc-700 break-words">
                            {{ open.when }} · {{ open.device }}
                        </li>
                    </ul>
                    <span v-if="!prospect.views && prospect.status >= 2 && prospect.demo.is_demo" class="text-zinc-500">ainda não abriu</span>
                    <button
                        v-if="prospect.demo.bookings"
                        type="button"
                        @click="openTests = openTests === prospect.id ? null : prospect.id"
                        class="px-2.5 py-1 rounded-lg bg-white border border-green-200 font-semibold text-green-700 hover:bg-green-50"
                        data-demo-tests
                    >
                        {{ prospect.demo.bookings }} {{ prospect.demo.bookings === 1 ? 'teste' : 'testes' }} na página · {{ openTests === prospect.id ? 'fechar' : 'ver o que testou' }}
                    </button>
                    <ul v-if="openTests === prospect.id" class="basis-full mt-1 space-y-2">
                        <li v-for="test in prospect.demo.tests" :key="test.id" class="rounded-lg bg-white px-3 py-2 text-zinc-700">
                            <p class="font-semibold break-words">{{ test.what }}</p>
                            <p class="break-words">Para {{ test.when }}<span v-if="test.fulfillment"> · {{ test.fulfillment }}</span> · {{ test.status }}</p>
                            <p class="break-words">{{ test.customer }} · {{ test.phone }}</p>
                            <p class="text-zinc-500">Feito em {{ test.created_at }}</p>
                        </li>
                    </ul>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-zinc-100">
                    <select
                        :value="prospect.status"
                        @change="changeStatus(prospect, $event.target.value)"
                        class="rounded-xl border border-zinc-300 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-teal-500"
                        aria-label="Situação"
                    >
                        <option v-for="item in statuses" :key="item.value" :value="item.value">{{ item.label }}</option>
                    </select>
                    <a
                        v-if="contactUrl(prospect)"
                        :href="contactUrl(prospect)"
                        target="_blank"
                        rel="noopener"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                    >
                        Conversar
                    </a>
                    <button v-if="prospect.demo" type="button" @click="copyLink(prospect)" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                        {{ copied === prospect.id ? 'Copiado!' : 'Copiar link' }}
                    </button>
                    <button
                        v-else
                        type="button"
                        @click="createDemo(prospect)"
                        :disabled="busy === prospect.id"
                        class="px-3 py-2 rounded-xl text-xs font-semibold teal-solid disabled:opacity-60"
                    >
                        Criar página
                    </button>
                    <button
                        v-if="prospect.demo?.is_demo && prospect.demo.active"
                        type="button"
                        @click="openAgenda(prospect)"
                        :disabled="busy === prospect.id"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 disabled:opacity-60"
                        data-open-agenda
                    >
                        Abrir agenda
                    </button>
                    <button v-if="prospect.demo?.is_demo" type="button" @click="renew(prospect)" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                        Mais {{ demoDays }} dias
                    </button>
                    <button
                        v-if="prospect.status !== 5"
                        type="button"
                        @click="open('convert', prospect)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold teal-solid "
                        data-convert
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                        </svg>
                        Tornar cliente
                    </button>
                    <button
                        v-if="prospect.status !== OPT_OUT && prospect.status !== 5"
                        type="button"
                        @click="optOut(prospect)"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50"
                        data-opt-out
                    >
                        Pediu para não receber
                    </button>
                    <div class="flex items-center gap-1 ml-auto">
                        <button type="button" @click="open('prospect', prospect)" class="p-2 rounded-lg text-zinc-500 hover:text-teal-600 hover:bg-teal-50" aria-label="Editar">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Z" />
                            </svg>
                        </button>
                        <button type="button" @click="remove(prospect)" class="p-2 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50" aria-label="Remover">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Ninguém na lista ainda"
            description="Importe uma lista de barbearias, salões ou confeitarias da sua cidade. Cada um ganha uma página de demonstração com o próprio nome e uma mensagem pronta para enviar."
        >
            <template #action>
                <button type="button" @click="open('import')" class="px-5 py-2.5 rounded-xl text-sm font-semibold teal-solid ">Importar lista</button>
            </template>
        </EmptyState>

        <ImportDialog v-if="dialog === 'import'" :niches="niches" :pages-left="metrics.pages_left" :demo-days="demoDays" @close="close" />
        <ProspectDialog v-if="dialog === 'prospect'" :prospect="selected" :niches="niches" :statuses="statuses" @close="close" />
        <MessagesDialog v-if="dialog === 'messages'" :messages="messages" :niches="niches" @close="close" />
        <ConvertDialog v-if="dialog === 'convert'" :prospect="selected" :billing="billing" @close="close" />
    </AdminLayout>
</template>
