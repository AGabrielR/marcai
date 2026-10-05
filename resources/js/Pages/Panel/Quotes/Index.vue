<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import RefreshButton from '@/Components/RefreshButton.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import InputError from '@/Components/InputError.vue'
import { formatMoney } from '@/format'

const props = defineProps({
    status: { type: Number, required: true },
    quotes: { type: Array, default: () => [] },
    counts: { type: Object, default: () => ({}) },
    statuses: { type: Array, default: () => [] },
    selected: { type: Object, default: null },
    durations: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
    hasQuoteServices: { type: Boolean, default: false },
})

const NEW = 1
const ANSWERED = 2
const copied = ref(false)

function blankForm() {
    return {
        price: props.selected?.price ?? '',
        duration_minutes: props.selected?.duration_minutes ?? 120,
        sessions: props.selected?.sessions ?? 1,
        professional_id: props.selected?.professional_id ?? (props.professionals.length === 1 ? props.professionals[0].id : null),
        reply: props.selected?.reply ?? '',
    }
}

const form = useForm(blankForm())

watch(() => props.selected?.id, () => {
    form.defaults(blankForm())
    form.reset()
    form.clearErrors()
    copied.value = false
})

const canAnswer = computed(() => props.selected && [NEW, ANSWERED].includes(props.selected.status))

function openTab(value) {
    router.get('/painel/orcamentos', { etapa: value }, { preserveScroll: true })
}

function openQuote(quote) {
    router.get('/painel/orcamentos', { pedido: quote.id }, { preserveScroll: true, preserveState: true })
}

function respond() {
    form.post(`/painel/orcamentos/${props.selected.id}/responder`, { preserveScroll: true })
}

function refuse() {
    const reply = prompt('Recusar este pedido? Se quiser, escreva um recado para a pessoa (ela vê na página do pedido).', '')

    if (reply === null) {
        return
    }

    router.post(`/painel/orcamentos/${props.selected.id}/recusar`, { reply }, { preserveScroll: true })
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(props.selected.status_url)
        copied.value = true
    } catch {
        copied.value = false
    }
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Head title="Orçamentos" />

    <PanelLayout title="Orçamentos" subtitle="Pedidos que chegaram pela sua página, do pedido até o horário marcado">
        <template #actions>
            <RefreshButton :only="['quotes', 'counts', 'selected']" />
        </template>

        <EmptyState
            v-if="!hasQuoteServices && !quotes.length && !selected"
            title="Nenhum serviço pede orçamento ainda"
            description="Em Serviços, abra o serviço (uma tatuagem, por exemplo) e marque “Pede orçamento antes”. Na sua página, ele passa a abrir o pedido de orçamento em vez da agenda."
        >
            <template #action>
                <Link href="/painel/servicos" class="px-5 py-2.5 rounded-full brand-solid text-sm font-semibold">Ir para Serviços</Link>
            </template>
        </EmptyState>

        <template v-else>
            <HorizontalScroll class="w-full sm:w-fit mb-6" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                <button
                    v-for="item in statuses"
                    :key="item.value"
                    type="button"
                    :data-active="status === item.value"
                    @click="openTab(item.value)"
                    class="flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                    :class="status === item.value ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                >
                    {{ item.label }}
                    <span class="px-1.5 py-0.5 rounded-md text-xs font-bold" :class="status === item.value ? 'brand-soft' : 'bg-zinc-200 text-zinc-500'">{{ counts[item.value] ?? 0 }}</span>
                </button>
            </HorizontalScroll>

            <div class="grid gap-5 lg:grid-cols-[minmax(0,340px)_minmax(0,1fr)] items-start">
                <div class="space-y-2.5" data-quote-list>
                    <button
                        v-for="quote in quotes"
                        :key="quote.id"
                        type="button"
                        @click="openQuote(quote)"
                        class="w-full text-left surface-row px-4 py-4 border-2 transition-colors"
                        :class="selected?.id === quote.id ? 'brand-border' : 'border-transparent'"
                    >
                        <span class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-zinc-800 break-words min-w-0">{{ quote.customer_name }}</span>
                            <span class="text-xs text-zinc-400">{{ quote.created_at }}</span>
                        </span>
                        <span class="block text-sm text-zinc-600 mt-1 break-words">{{ quote.excerpt }}</span>
                        <span v-if="quote.summary" class="block text-xs text-zinc-500 mt-1 break-words">{{ quote.summary }}</span>
                    </button>
                    <p v-if="!quotes.length" class="surface px-5 py-6 text-sm text-zinc-500">Nada nesta etapa.</p>
                </div>

                <section v-if="selected" class="surface p-4 sm:p-6 space-y-5" data-quote-detail>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-lg font-bold text-zinc-800 break-words">{{ selected.customer_name }}</p>
                            <p class="text-sm text-zinc-500 break-words">{{ selected.customer_phone }} · {{ selected.service }}<span v-if="selected.professional"> · {{ selected.professional }}</span></p>
                            <p class="text-xs text-zinc-400 mt-0.5">Pedido em {{ selected.created_at }}</p>
                        </div>
                        <StatusBadge :label="selected.status_label" :color="selected.status_color" />
                    </div>

                    <p class="text-[15px] text-zinc-800 whitespace-pre-line break-words">{{ selected.description }}</p>

                    <div v-if="selected.details.length || selected.preferred_days.length" class="flex flex-wrap gap-1.5">
                        <span v-for="item in selected.details" :key="item.label" class="px-3 py-1 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-700">{{ item.value }}</span>
                        <span v-if="selected.preferred_days.length" class="px-3 py-1 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-700">Prefere {{ selected.preferred_days.join(', ').toLowerCase() }}</span>
                    </div>

                    <div v-if="selected.images.length" class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <a v-for="image in selected.images" :key="image.id" :href="image.url" target="_blank" rel="noopener" class="aspect-square rounded-2xl overflow-hidden bg-zinc-100">
                            <img :src="image.url" :alt="image.name" class="w-full h-full object-cover" loading="lazy" />
                        </a>
                    </div>

                    <form v-if="canAnswer" @submit.prevent="respond" class="surface-quiet rounded-2xl p-4 space-y-3" data-quote-respond>
                        <p class="text-sm font-bold text-zinc-800">{{ selected.status === NEW ? 'Responder' : 'Mudar o orçamento' }}</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Valor total</label>
                                <MoneyInput v-model="form.price" />
                                <InputError :message="form.errors.price" />
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Cada sessão leva</label>
                                <select v-model="form.duration_minutes" :class="inputClass">
                                    <option v-for="item in durations" :key="item.value" :value="item.value">{{ item.label }}</option>
                                </select>
                                <InputError :message="form.errors.duration_minutes" />
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Sessões</label>
                                <NumberInput v-model="form.sessions" placeholder="1" :max-digits="2" />
                                <InputError :message="form.errors.sessions" />
                            </div>
                            <div v-if="professionals.length">
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Com quem</label>
                                <select v-model="form.professional_id" :class="inputClass">
                                    <option :value="null">Quem estiver livre</option>
                                    <option v-for="person in professionals" :key="person.id" :value="person.id">{{ person.name }}</option>
                                </select>
                                <InputError :message="form.errors.professional_id" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-zinc-700 mb-1">Recado para a pessoa <span class="font-normal text-zinc-400">(opcional)</span></label>
                            <textarea v-model="form.reply" rows="3" maxlength="1000" placeholder="Ex.: dá para fazer em uma sessão; te mostro o desenho antes" :class="inputClass" />
                            <InputError :message="form.errors.reply" />
                        </div>
                        <p v-if="form.sessions > 1 && form.price" class="text-xs text-zinc-500">Cada sessão entra na agenda com {{ formatMoney(form.price / form.sessions) }}.</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl brand-solid text-sm font-semibold disabled:opacity-60">
                                {{ selected.status === NEW ? 'Enviar orçamento' : 'Salvar mudança' }}
                            </button>
                            <button type="button" @click="refuse" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50">
                                Recusar
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500">Ao enviar, a página do pedido mostra o valor e libera só os horários em que a sessão cabe inteira na agenda.</p>
                    </form>

                    <div v-if="selected.status !== NEW" class="surface-quiet rounded-2xl p-4 space-y-3">
                        <p v-if="selected.price !== null" class="text-sm text-zinc-700">
                            <strong>{{ formatMoney(selected.price) }}</strong> · {{ durations.find((item) => item.value === selected.duration_minutes)?.label }} por sessão · {{ selected.sessions }} {{ selected.sessions === 1 ? 'sessão' : 'sessões' }}
                            <span v-if="selected.valid_until" class="text-zinc-500"> · válido até {{ selected.valid_until }}</span>
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <a v-if="selected.whatsapp_url" :href="selected.whatsapp_url" target="_blank" rel="noopener" class="px-4 py-2.5 rounded-xl brand-solid text-sm font-semibold" data-quote-whatsapp>
                                Avisar no WhatsApp
                            </a>
                            <button type="button" @click="copyLink" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">
                                {{ copied ? 'Link copiado!' : 'Copiar o link do pedido' }}
                            </button>
                        </div>
                        <div v-if="selected.appointments.length" class="space-y-1.5">
                            <p class="text-xs font-bold uppercase tracking-wider text-zinc-400">Sessões marcadas ({{ selected.booked }} de {{ selected.sessions }})</p>
                            <p v-for="item in selected.appointments" :key="item.id" class="text-sm text-zinc-700 break-words">{{ item.when }} · {{ item.status }}</p>
                        </div>
                    </div>
                </section>
            </div>
        </template>
    </PanelLayout>
</template>
