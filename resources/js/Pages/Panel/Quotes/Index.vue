<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import RefreshButton from '@/Components/RefreshButton.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import InputError from '@/Components/InputError.vue'
import AttachmentPicker from '@/Components/AttachmentPicker.vue'
import { formatMoney } from '@/format'

const isOrder = computed(() => usePage().props.tenant?.sells_products === true)

const props = defineProps({
    status: { type: Number, required: true },
    quotes: { type: Array, default: () => [] },
    counts: { type: Object, default: () => ({}) },
    statuses: { type: Array, default: () => [] },
    selected: { type: Object, default: null },
    durations: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
    hasQuoteServices: { type: Boolean, default: false },
    settings: { type: Object, default: () => ({}) },
})

const NEW = 1
const ANSWERED = 2
const AWAITING_DEPOSIT = 5
const CHECK_RECEIPT = 6
const MAKE_DRAFT = 7
const DRAFT_SENT = 8
const draftForm = useForm({ attachments: [], draft_note: '' })

function sendDraft() {
    draftForm.post(`/painel/orcamentos/${props.selected.id}/rascunho`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => draftForm.reset(),
    })
}

function skipDraft() {
    if (!confirm('Seguir sem rascunho? O pedido vai direto para Pronto para a sessão.')) {
        return
    }

    router.post(`/painel/orcamentos/${props.selected.id}/rascunho/pular`, {}, { preserveScroll: true })
}
const copied = ref(false)
const showSettings = ref(false)

const settingsForm = useForm({
    pix_key: props.settings.pix_key || '',
    pix_name: props.settings.pix_name || '',
    quote_deposit_hours: props.settings.quote_deposit_hours || 24,
})

function saveSettings() {
    settingsForm.put('/painel/orcamentos/pix', {
        preserveScroll: true,
        onSuccess: () => {
            showSettings.value = false
        },
    })
}

function confirmDeposit() {
    if (!confirm(`Confirmar que o sinal de ${formatMoney(props.selected.deposit)} entrou na sua conta?`)) {
        return
    }

    router.post(`/painel/orcamentos/${props.selected.id}/sinal`, {}, { preserveScroll: true })
}

function refuseDeposit() {
    if (!confirm('Avisar que o Pix não chegou? A pessoa vê o aviso e pode enviar o comprovante de novo.')) {
        return
    }

    router.post(`/painel/orcamentos/${props.selected.id}/sinal/nao-recebi`, {}, { preserveScroll: true })
}

function blankForm() {
    return {
        price: props.selected?.price ?? '',
        deposit: props.selected?.deposit ?? '',
        duration_minutes: props.selected?.duration_minutes ?? 120,
        sessions: props.selected?.sessions ?? 1,
        professional_id: props.selected?.professional_id ?? (props.professionals.length === 1 ? props.professionals[0].id : null),
        reply: props.selected?.reply ?? '',
        needs_draft: props.selected ? (props.selected.status === NEW ? props.selected.draft_default : props.selected.needs_draft) : false,
    }
}

const form = useForm(blankForm())

watch(() => props.selected?.id, () => {
    form.defaults(blankForm())
    form.reset()
    form.clearErrors()
    draftForm.reset()
    draftForm.clearErrors()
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
            <button type="button" @click="showSettings = !showSettings" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50" data-quote-settings-toggle>
                Pix e sinal
            </button>
            <RefreshButton :only="['quotes', 'counts', 'selected']" />
        </template>

        <form v-if="showSettings" @submit.prevent="saveSettings" class="surface p-4 sm:p-6 mb-6 space-y-4" data-quote-settings>
            <div>
                <p class="text-base font-bold text-zinc-800">Pix e sinal</p>
                <p class="text-sm text-zinc-500 mt-0.5">Para segurar o horário, você pode pedir um sinal ao responder o orçamento. A pessoa vê a chave Pix na página do pedido e envia o comprovante por lá.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Chave Pix</label>
                    <input v-model="settingsForm.pix_key" type="text" maxlength="140" placeholder="E-mail, celular, CPF/CNPJ ou chave aleatória" :class="inputClass" />
                    <InputError :message="settingsForm.errors.pix_key" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Em nome de</label>
                    <input v-model="settingsForm.pix_name" type="text" maxlength="120" placeholder="Como aparece no app do banco" :class="inputClass" />
                    <InputError :message="settingsForm.errors.pix_name" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Prazo para o sinal</label>
                    <select v-model="settingsForm.quote_deposit_hours" :class="inputClass">
                        <option v-for="item in settings.hours_options" :key="item.value" :value="item.value">{{ item.label }} depois de escolher o horário</option>
                    </select>
                    <InputError :message="settingsForm.errors.quote_deposit_hours" />
                </div>
            </div>
            <p class="text-xs text-zinc-500">Sem o sinal no prazo, o horário volta a ficar livre sozinho e você recebe o aviso. Com o comprovante enviado, o horário espera a sua conferência.</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" :disabled="settingsForm.processing" class="px-5 py-2.5 rounded-xl brand-solid text-sm font-semibold disabled:opacity-60">Salvar</button>
                <button type="button" @click="showSettings = false" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">Fechar</button>
            </div>
        </form>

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
            <HorizontalScroll class="w-full sm:w-fit max-w-full mb-6" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                <button
                    v-for="item in statuses"
                    :key="item.value"
                    type="button"
                    :data-active="status === item.value"
                    :aria-pressed="status === item.value"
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
                            <span class="text-xs text-zinc-600">{{ quote.created_at }}</span>
                        </span>
                        <span class="block text-sm text-zinc-600 mt-1 break-words">{{ quote.excerpt }}</span>
                        <span v-if="quote.summary" class="block text-xs text-zinc-500 mt-1 break-words">{{ quote.summary }}</span>
                        <span v-if="quote.session" class="block text-xs font-semibold text-zinc-700 mt-1">{{ quote.session }}</span>
                    </button>
                    <p v-if="!quotes.length" class="surface px-5 py-6 text-sm text-zinc-500">Nada nesta etapa.</p>
                </div>

                <section v-if="selected" class="surface p-4 sm:p-6 space-y-5" data-quote-detail>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-lg font-bold text-zinc-800 break-words">{{ selected.customer_name }}</p>
                            <p class="text-sm text-zinc-500 break-words">{{ selected.customer_phone }} · {{ selected.service }}<span v-if="selected.professional"> · {{ selected.professional }}</span></p>
                            <p class="text-xs text-zinc-600 mt-0.5">Pedido em {{ selected.created_at }}</p>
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
                            <div v-if="!isOrder">
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Cada sessão leva</label>
                                <select v-model="form.duration_minutes" :class="inputClass">
                                    <option v-for="item in durations" :key="item.value" :value="item.value">{{ item.label }}</option>
                                </select>
                                <InputError :message="form.errors.duration_minutes" />
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Sinal <span class="font-normal text-zinc-500">(opcional)</span></label>
                                <MoneyInput v-model="form.deposit" placeholder="Sem sinal" />
                                <InputError :message="form.errors.deposit" />
                                <p v-if="!settings.pix_key && !settings.online_connected" class="text-xs text-zinc-500 mt-1">
                                    Para pedir sinal, <button type="button" @click="showSettings = true" class="font-semibold brand-text underline">cadastre a chave Pix</button>.
                                </p>
                            </div>
                            <div v-if="!isOrder">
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
                            <label class="block text-sm font-semibold text-zinc-700 mb-1">Recado para a pessoa <span class="font-normal text-zinc-500">(opcional)</span></label>
                            <textarea v-model="form.reply" rows="3" maxlength="1000" :placeholder="isOrder ? 'Ex.: o valor já inclui o topo de bolo com o nome; a entrega é à parte' : 'Ex.: dá para fazer em uma sessão; te mostro o desenho antes'" :class="inputClass" />
                            <InputError :message="form.errors.reply" />
                        </div>
                        <label class="flex items-start gap-2.5 text-sm text-zinc-700 cursor-pointer">
                            <input v-model="form.needs_draft" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-zinc-300 accent-[var(--brand)]" data-needs-draft />
                            <span>{{ isOrder ? 'Mandar um esboço ou foto de referência para a pessoa aprovar antes de fazer' : 'Mandar um rascunho do desenho para a pessoa aprovar antes da sessão' }}</span>
                        </label>
                        <p v-if="!isOrder && form.sessions > 1 && form.price" class="text-xs text-zinc-500">Cada sessão entra na agenda com {{ formatMoney(form.price / form.sessions) }}.</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl brand-solid text-sm font-semibold disabled:opacity-60">
                                {{ selected.status === NEW ? 'Enviar orçamento' : 'Salvar mudança' }}
                            </button>
                            <button type="button" @click="refuse" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50">
                                Recusar
                            </button>
                        </div>
                        <p class="text-xs text-zinc-500">{{ isOrder ? 'Ao enviar, a página do pedido mostra o valor e a pessoa escolhe o dia e o horário de retirar ou receber, dentro dos seus horários de pedido.' : 'Ao enviar, a página do pedido mostra o valor e libera só os horários em que a sessão cabe inteira na agenda.' }}</p>
                    </form>

                    <div v-if="selected.status === CHECK_RECEIPT" class="rounded-2xl bg-red-50 p-4 space-y-3" data-quote-receipt>
                        <p class="text-sm font-bold text-zinc-800">O sinal entrou?</p>
                        <div v-if="selected.receipt" class="flex items-center gap-3">
                            <a :href="selected.receipt.url" target="_blank" rel="noopener" class="w-20 h-20 rounded-xl overflow-hidden bg-white shrink-0 flex items-center justify-center text-sm font-bold text-zinc-500">
                                <span v-if="selected.receipt.is_pdf">PDF</span>
                                <img v-else :src="selected.receipt.url" alt="Comprovante" class="w-full h-full object-cover" />
                            </a>
                            <div class="min-w-0">
                                <p class="text-sm text-zinc-700 break-words">Comprovante enviado em {{ selected.receipt.sent_at }}</p>
                                <a :href="selected.receipt.url" target="_blank" rel="noopener" class="text-xs font-semibold brand-text underline">Abrir o arquivo</a>
                            </div>
                        </div>
                        <p class="text-sm text-zinc-700">Confira no app do seu banco se chegaram <strong>{{ formatMoney(selected.deposit) }}</strong> de {{ selected.customer_name }}. O Marcaí não acessa o seu banco: a palavra final é sua.</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="confirmDeposit" class="px-5 py-2.5 rounded-xl brand-solid text-sm font-semibold" data-deposit-confirm>Confirmar sinal</button>
                            <button type="button" @click="refuseDeposit" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50" data-deposit-refuse>Não recebi</button>
                        </div>
                        <p class="text-xs text-zinc-500">Ao confirmar, o horário fica garantido e a página da pessoa muda para “Sinal confirmado”. Em “Não recebi”, ela vê o aviso para conferir o Pix.</p>
                    </div>

                    <div v-if="selected.status === AWAITING_DEPOSIT" class="rounded-2xl bg-amber-50 p-4 space-y-3" data-quote-awaiting>
                        <p class="text-sm text-zinc-700">
                            Esperando o sinal de <strong>{{ formatMoney(selected.deposit) }}</strong> até <strong>{{ selected.deposit_due }}</strong>. Sem ele, {{ isOrder ? 'a encomenda é desmarcada sozinha' : 'o horário volta a ficar livre sozinho' }}.
                        </p>
                        <p v-if="selected.deposit_route?.mode === 'automatic'" class="text-xs text-zinc-600" data-deposit-route>
                            Pelo Pix automático: quando cair na conta do Mercado Pago, o sinal é confirmado sozinho e você é avisado.
                            <template v-if="selected.deposit_online"> Situação do Pix: {{ selected.deposit_online.status_label.toLowerCase() }}.</template>
                        </p>
                        <p v-else-if="selected.deposit_route?.mode === 'professional'" class="text-xs text-zinc-600" data-deposit-route>
                            O sinal vai para a chave Pix de {{ selected.deposit_route.to }}. Confira com ele e confirme aqui.
                        </p>
                        <p v-if="selected.deposit_refused_at" class="text-xs text-amber-700">Você avisou que o Pix não chegou em {{ selected.deposit_refused_at }}.</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="confirmDeposit" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">Já recebi o sinal</button>
                        </div>
                    </div>

                    <div v-if="selected.status === MAKE_DRAFT || selected.status === DRAFT_SENT" class="surface-quiet rounded-2xl p-4 space-y-3" data-quote-draft>
                        <p class="text-sm font-bold text-zinc-800">Rascunho</p>
                        <p v-if="selected.status === MAKE_DRAFT && selected.draft_feedback" class="rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-800 whitespace-pre-line break-words">
                            <strong>Ajuste pedido em {{ selected.draft_feedback_at }}:</strong> {{ selected.draft_feedback }}
                        </p>
                        <template v-if="selected.status === DRAFT_SENT">
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <a v-for="image in selected.drafts" :key="image.id" :href="image.url" target="_blank" rel="noopener" class="aspect-square rounded-2xl overflow-hidden bg-zinc-100">
                                    <img :src="image.url" :alt="image.name" class="w-full h-full object-cover" loading="lazy" />
                                </a>
                            </div>
                            <p class="text-sm text-zinc-600">Enviado em {{ selected.draft_sent_at }}. Esperando a pessoa aprovar ou pedir ajuste na página do pedido.</p>
                        </template>
                        <form @submit.prevent="sendDraft" class="space-y-3">
                            <AttachmentPicker v-model="draftForm.attachments" :errors="draftForm.errors" :max="4" :max-mb="6" />
                            <div>
                                <label class="block text-sm font-semibold text-zinc-700 mb-1">Recado para a pessoa <span class="font-normal text-zinc-500">(opcional)</span></label>
                                <textarea v-model="draftForm.draft_note" rows="3" maxlength="1000" placeholder="Ex.: puxei as folhas para o lado do pulso; se quiser mudar algo, me diz" :class="inputClass" />
                                <InputError :message="draftForm.errors.draft_note" />
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="submit" :disabled="draftForm.processing || !draftForm.attachments.length" class="px-5 py-2.5 rounded-xl brand-solid text-sm font-semibold disabled:opacity-60" data-draft-send>
                                    {{ selected.status === DRAFT_SENT ? 'Trocar o rascunho' : 'Enviar rascunho' }}
                                </button>
                                <button type="button" @click="skipDraft" class="px-4 py-2.5 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">Seguir sem rascunho</button>
                            </div>
                            <p class="text-xs text-zinc-500">O rascunho aparece na página do pedido, onde a pessoa aprova ou pede ajuste. Depois de enviar, avise pelo WhatsApp com um toque.</p>
                        </form>
                    </div>

                    <div v-if="selected.draft_approved_at && selected.drafts.length && selected.status !== DRAFT_SENT" class="surface-quiet rounded-2xl p-4 space-y-3">
                        <p class="text-sm font-bold text-zinc-800">Rascunho aprovado em {{ selected.draft_approved_at }}</p>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <a v-for="image in selected.drafts" :key="image.id" :href="image.url" target="_blank" rel="noopener" class="aspect-square rounded-2xl overflow-hidden bg-zinc-100">
                                <img :src="image.url" :alt="image.name" class="w-full h-full object-cover" loading="lazy" />
                            </a>
                        </div>
                    </div>

                    <div v-if="selected.status !== NEW" class="surface-quiet rounded-2xl p-4 space-y-3">
                        <p v-if="selected.price !== null" class="text-sm text-zinc-700">
                            <strong>{{ formatMoney(selected.price) }}</strong>
                            <template v-if="!isOrder"> · {{ durations.find((item) => item.value === selected.duration_minutes)?.label }} por sessão · {{ selected.sessions }} {{ selected.sessions === 1 ? 'sessão' : 'sessões' }}</template>
                            <span v-if="selected.deposit"> · sinal {{ formatMoney(selected.deposit) }}</span>
                            <span v-if="selected.valid_until" class="text-zinc-500"> · válido até {{ selected.valid_until }}</span>
                        </p>
                        <p v-if="selected.deposit_paid_at" class="text-sm font-semibold text-green-700">
                            Sinal confirmado em {{ selected.deposit_paid_at }}<template v-if="selected.deposit_online?.paid">, pelo Pix automático<template v-if="selected.deposit_online.fee !== null"> (taxa {{ formatMoney(selected.deposit_online.fee) }}, você recebe {{ formatMoney(selected.deposit_online.net) }})</template></template>.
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
                            <p class="text-xs font-bold uppercase tracking-wider text-zinc-600">{{ isOrder ? 'Encomenda marcada' : `Sessões marcadas (${selected.booked} de ${selected.sessions})` }}</p>
                            <p v-for="item in selected.appointments" :key="item.id" class="text-sm text-zinc-700 break-words">
                                {{ item.when }} · {{ item.status }}<template v-if="item.fulfillment"> · {{ item.fulfillment }}<template v-if="item.delivery_address"> em {{ item.delivery_address }}</template></template>
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </template>
    </PanelLayout>
</template>
