<script setup>
import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import StatusBadge from '@/Components/StatusBadge.vue'

const props = defineProps({
    queue: { type: Array, default: () => [] },
    sentToday: { type: Number, default: 0 },
    dailyTip: { type: Number, default: 25 },
})

const items = ref([...props.queue])
const index = ref(0)
const texts = ref({})
const channel = ref('whatsapp')
const sent = ref(0)
const copied = ref(false)
const error = ref('')

const kindLabels = {
    requested: 'Pediu a página pelo site',
    first: 'Primeira mensagem',
    tested: 'Testou a página',
    follow_up: 'Retomar contato',
}

const current = computed(() => items.value[index.value] || null)
const total = computed(() => items.value.length)
const todayCount = computed(() => props.sentToday + sent.value)

watch(() => props.queue, (queue) => {
    const currentId = current.value?.id
    items.value = [...queue]
    const position = items.value.findIndex((item) => item.id === currentId)
    index.value = position >= 0 ? position : 0
})

watch(current, (item, previous) => {
    if (item && previous && item.id === previous.id) {
        return
    }

    texts.value = { ...(item?.messages || {}) }
    channel.value = item?.whatsapp && texts.value.whatsapp ? 'whatsapp' : 'instagram'
    copied.value = false
    error.value = ''
}, { immediate: true })

const channels = computed(() => [
    { value: 'whatsapp', label: 'WhatsApp', available: Boolean(current.value?.whatsapp && texts.value.whatsapp !== undefined) },
    { value: 'instagram', label: 'Instagram', available: Boolean(current.value?.instagram_url && texts.value.instagram !== undefined) },
].filter((item) => item.available))

const text = computed({
    get: () => texts.value[channel.value] || '',
    set: (value) => {
        texts.value = { ...texts.value, [channel.value]: value }
    },
})

function whatsappUrl(item) {
    return `https://wa.me/${item.whatsapp}?text=${encodeURIComponent(texts.value.whatsapp || '')}`
}

async function markSent(item) {
    try {
        await axios.post(`/admin/prospeccao/${item.id}/enviada`)
        sent.value++
        items.value.splice(index.value, 1)

        if (index.value >= items.value.length) {
            index.value = 0
        }

        if (!items.value.length) {
            router.reload({ only: ['prospects', 'queue', 'metrics'] })
        }
    } catch {
        error.value = 'A mensagem abriu, mas não deu para marcar como enviada. Marque na lista abaixo.'
    }
}

function sendWhatsApp() {
    const item = current.value

    if (!item?.whatsapp) {
        return
    }

    window.open(whatsappUrl(item), '_blank', 'noopener')
    markSent(item)
}

async function sendInstagram() {
    const item = current.value

    if (!item?.instagram_url) {
        return
    }

    let copying = Promise.reject(new Error('sem área de transferência'))

    try {
        copying = navigator.clipboard.writeText(texts.value.instagram || texts.value.whatsapp || '')
    } catch {
        copied.value = false
    }

    window.open(item.instagram_url, '_blank', 'noopener')

    try {
        await copying
        copied.value = true
    } catch {
        copied.value = false
    }

    markSent(item)
}

function noWhatsApp() {
    const item = current.value

    const outcome = item?.instagram ? 'Ele segue na fila pelo Instagram.' : 'Sem Instagram, ele vira Contato inválido.'

    if (!item || !confirm(`Marcar que o número de "${item.name}" não tem WhatsApp? ${outcome}`)) {
        return
    }

    router.put(`/admin/prospeccao/${item.id}`, { whatsapp_invalid: true }, {
        preserveScroll: true,
        only: ['prospects', 'queue', 'metrics', 'flash'],
    })
}

function optOut() {
    const item = current.value

    if (!item || !confirm(`"${item.name}" pediu para não receber mais mensagens? Ele sai da fila e o contato fica bloqueado para toda a equipe.`)) {
        return
    }

    router.put(`/admin/prospeccao/${item.id}`, { status: 9 }, {
        preserveScroll: true,
        only: ['prospects', 'queue', 'metrics', 'flash'],
    })
}

function skip() {
    if (total.value > 1) {
        index.value = (index.value + 1) % total.value
    }
}
</script>

<template>
    <section class="surface p-4 sm:p-6 mb-6" data-send-queue>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mb-4">
            <h2 class="text-base font-bold text-zinc-800">Enviar agora</h2>
            <span class="px-2 py-0.5 rounded-md text-xs font-bold bg-teal-100 text-teal-700">{{ total }}</span>
            <p class="text-xs text-zinc-500 sm:ml-auto">Enviadas hoje: {{ todayCount }}</p>
        </div>

        <div v-if="current">
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <p class="font-semibold text-zinc-800 break-words min-w-0">{{ current.name }}</p>
                <StatusBadge :label="kindLabels[current.kind]" :color="current.kind === 'follow_up' ? 'amber' : current.kind === 'tested' || current.kind === 'requested' ? 'green' : 'teal'" />
                <StatusBadge v-if="current.kind === 'first' && current.uses_other_system" label="Já usa outro sistema" color="blue" />
                <StatusBadge v-if="current.views" :label="`Abriu a página ${current.views}x`" color="green" />
            </div>
            <p class="text-xs text-zinc-500 mb-3 break-words">
                {{ current.niche_label }}<span v-if="current.city"> · {{ current.city }}</span>
                <span v-if="current.phone"> · <a v-if="current.whatsapp" :href="`https://wa.me/${current.whatsapp}`" target="_blank" rel="noopener" class="hover:underline" data-whatsapp-link>{{ current.phone }}</a><template v-else>{{ current.phone }}</template></span>
                <span v-if="current.instagram"> · <a :href="current.instagram_profile_url" target="_blank" rel="noopener" class="hover:underline" data-instagram-profile>@{{ current.instagram }}</a></span>
            </p>

            <div v-if="channels.length > 1" class="flex gap-1 mb-2 bg-zinc-100 p-1 rounded-xl w-fit" data-queue-channels>
                <button
                    v-for="item in channels"
                    :key="item.value"
                    type="button"
                    @click="channel = item.value"
                    class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-all"
                    :class="channel === item.value ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                >
                    Texto para o {{ item.label }}
                </button>
            </div>

            <textarea
                v-model="text"
                rows="8"
                class="w-full rounded-xl border border-zinc-300 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                aria-label="Mensagem"
            />
            <p class="text-xs text-zinc-400 mt-1">Dá para mexer no texto antes de enviar. Uma frase pessoal ("vi o trabalho de vocês no Instagram") ajuda muito.</p>

            <p v-if="error" class="text-sm text-red-600 mt-2">{{ error }}</p>
            <p v-if="copied" class="text-sm text-green-700 mt-2">Mensagem copiada. Cole na conversa do Instagram que abriu.</p>

            <div class="flex flex-wrap gap-2 mt-4">
                <button
                    v-if="current.whatsapp"
                    type="button"
                    @click="channel = 'whatsapp'; sendWhatsApp()"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white"
                    data-send-whatsapp
                >
                    Abrir no WhatsApp
                </button>
                <button
                    v-if="current.instagram_url"
                    type="button"
                    @click="channel = 'instagram'; sendInstagram()"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold"
                    :class="current.whatsapp ? 'bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50' : 'bg-teal-600 hover:bg-teal-700 text-white'"
                >
                    Copiar e abrir o Instagram
                </button>
                <button
                    v-if="current.whatsapp"
                    type="button"
                    @click="noWhatsApp"
                    class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50"
                    data-no-whatsapp
                >
                    Este número não tem WhatsApp
                </button>
                <button
                    type="button"
                    @click="optOut"
                    class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50"
                    data-queue-opt-out
                >
                    Pediu para não receber
                </button>
                <button
                    v-if="total > 1"
                    type="button"
                    @click="skip"
                    class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                >
                    Pular
                </button>
            </div>

            <p v-if="todayCount >= dailyTip" class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Já foram {{ todayCount }} mensagens hoje. Para o WhatsApp não bloquear o seu número, deixe o resto para amanhã.
            </p>
        </div>

        <p v-else class="text-sm text-zinc-500">
            Nada para enviar agora. Importe uma lista ou espere o dia de retomar quem não respondeu.
        </p>
    </section>
</template>
