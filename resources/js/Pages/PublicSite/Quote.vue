<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import { formatMoney } from '@/format'
import PixPayment from '@/Components/PixPayment.vue'

const props = defineProps({
    quote: { type: Object, required: true },
    calendar: { type: Array, default: () => [] },
})

const weekdayInitials = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S']
const weekdayNames = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']
const monthNames = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro']

const picking = ref(false)
const date = ref('')
const slots = ref([])
const loading = ref(false)
const copied = ref(false)

const form = useForm({ scheduled_date: '', start_time: '', fulfillment: 1, delivery_address: '' })
const isOrder = computed(() => props.quote.is_order === true)
const who = computed(() => (isOrder.value ? props.quote.business : 'o estúdio'))
const Who = computed(() => (isOrder.value ? props.quote.business : 'O estúdio'))
const thing = computed(() => (isOrder.value ? 'a encomenda' : 'o horário'))
const canBook = computed(() => !!form.start_time && (!isOrder.value || form.fulfillment !== 2 || form.delivery_address.trim().length > 0))
const receiptForm = useForm({ receipt: null })
const draftForm = useForm({ feedback: '' })
const approving = ref(false)
const keyCopied = ref(false)
const page = usePage()
const receiptError = computed(() => receiptForm.errors.receipt || page.props.errors?.receipt)
const remainder = computed(() => Math.max(0, Number(props.quote.price || 0) - Number(props.quote.deposit || 0)))

const answered = computed(() => props.quote.price !== null)
const statusTone = computed(() => ({
    1: 'bg-amber-100 text-amber-800',
    2: 'bg-blue-100 text-blue-800',
    3: 'bg-green-100 text-green-800',
    4: 'bg-zinc-100 text-zinc-700',
    5: 'bg-amber-100 text-amber-800',
    6: 'bg-blue-100 text-blue-800',
    7: 'bg-teal-100 text-teal-800',
    8: 'bg-blue-100 text-blue-800',
}[props.quote.status] || 'bg-zinc-100 text-zinc-700'))

const months = computed(() => {
    const groups = []

    for (const day of props.calendar) {
        const key = day.date.slice(0, 7)
        let group = groups.find((item) => item.key === key)

        if (!group) {
            const [year, month] = key.split('-')
            group = { key, label: `${monthNames[Number(month) - 1]} ${year}`, lead: day.weekday, days: [] }
            groups.push(group)
        }

        group.days.push(day)
    }

    return groups
})

const availableSlots = computed(() => slots.value.filter((slot) => slot.available))

function longDate(value) {
    const day = props.calendar.find((item) => item.date === value)
    const [, month, number] = value.split('-')

    return `${weekdayNames[day ? day.weekday : 0]}, ${number} de ${monthNames[Number(month) - 1].toLowerCase()}`
}

async function chooseDate(day) {
    date.value = day.date
    form.scheduled_date = day.date
    form.start_time = ''
    loading.value = true

    try {
        const response = await fetch(`/orcamento/${props.quote.code}/disponibilidade?date=${day.date}`, { headers: { Accept: 'application/json' } })
        const data = await response.json()
        slots.value = data.slots || []
    } catch {
        slots.value = []
    } finally {
        loading.value = false
    }
}

function submit() {
    form.post(`/orcamento/${props.quote.code}/agendar`, {
        preserveScroll: true,
        onSuccess: () => {
            picking.value = false
            date.value = ''
            slots.value = []
        },
    })
}

function sendReceipt(event) {
    const file = event.target.files?.[0]
    event.target.value = ''

    if (!file) {
        return
    }

    receiptForm.receipt = file
    receiptForm.post(`/orcamento/${props.quote.code}/comprovante`, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => receiptForm.reset(),
    })
}

function requestChange() {
    draftForm.post(`/orcamento/${props.quote.code}/rascunho/ajuste`, { preserveScroll: true, onSuccess: () => draftForm.reset() })
}

function approveDraft() {
    approving.value = true
    router.post(`/orcamento/${props.quote.code}/rascunho/aprovar`, {}, { preserveScroll: true, onFinish: () => { approving.value = false } })
}

async function copyKey() {
    try {
        await navigator.clipboard.writeText(props.quote.pix_key)
        keyCopied.value = true
    } catch {
        keyCopied.value = false
    }
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(window.location.href)
        copied.value = true
    } catch {
        copied.value = false
    }
}
</script>

<template>
    <Head title="Seu pedido de orçamento" />

    <PublicLayout>
        <div class="pt-6 pb-6 space-y-6" data-quote-page>
            <div>
                <span class="inline-block px-3 py-1 rounded-full text-xs font-bold" :class="statusTone">{{ quote.status_label }}</span>
                <h1 class="mt-3 text-2xl font-bold text-zinc-900 break-words">
                    <template v-if="quote.status === 1">{{ quote.first_name }}, recebemos o seu pedido</template>
                    <template v-else-if="quote.status === 4">{{ quote.first_name }}, sobre o seu pedido</template>
                    <template v-else-if="quote.status === 3">{{ quote.first_name }}, {{ isOrder ? 'sua encomenda está marcada' : 'seu horário está marcado' }}</template>
                    <template v-else-if="quote.status === 5">{{ quote.first_name }}, {{ isOrder ? 'sua encomenda está reservada' : 'seu horário está reservado' }}</template>
                    <template v-else-if="quote.status === 6">{{ quote.first_name }}, recebemos o seu comprovante</template>
                    <template v-else-if="quote.status === 7">{{ quote.first_name }}, {{ isOrder ? 'o esboço está em preparo' : 'o rascunho está em preparo' }}</template>
                    <template v-else-if="quote.status === 8">{{ quote.first_name }}, {{ isOrder ? 'o esboço chegou' : 'o rascunho chegou' }}</template>
                    <template v-else>{{ quote.first_name }}, o seu orçamento chegou</template>
                </h1>
                <p class="text-sm text-zinc-500 mt-1 break-words">{{ quote.service }}<span v-if="quote.professional"> · com {{ quote.professional }}</span></p>
            </div>

            <div v-if="quote.status === 1" class="rounded-3xl bg-zinc-50 px-5 py-4 space-y-3">
                <p class="text-sm text-zinc-700 leading-relaxed">Assim que o valor estiver pronto, você recebe o aviso no WhatsApp e ele aparece nesta página.</p>
                <button type="button" @click="copyLink" class="px-4 py-2.5 rounded-full bg-zinc-200 text-sm font-semibold text-zinc-800">
                    {{ copied ? 'Link copiado!' : 'Copiar o link desta página' }}
                </button>
            </div>

            <div v-if="answered" class="rounded-3xl bg-zinc-50 p-4 space-y-3" data-quote-answer>
                <div class="grid gap-2" :class="isOrder ? 'grid-cols-1' : 'grid-cols-3'">
                    <div class="rounded-2xl bg-white px-3 py-2.5">
                        <p class="text-xs text-zinc-500">Valor</p>
                        <p class="text-base min-[360px]:text-lg font-bold text-zinc-900">{{ formatMoney(quote.price) }}</p>
                    </div>
                    <div v-if="!isOrder" class="rounded-2xl bg-white px-3 py-2.5">
                        <p class="text-xs text-zinc-500">Cada sessão</p>
                        <p class="text-base min-[360px]:text-lg font-bold text-zinc-900">{{ quote.duration_label }}</p>
                    </div>
                    <div v-if="!isOrder" class="rounded-2xl bg-white px-3 py-2.5">
                        <p class="text-xs text-zinc-500">Sessões</p>
                        <p class="text-base min-[360px]:text-lg font-bold text-zinc-900">{{ quote.sessions }}</p>
                    </div>
                </div>
                <p v-if="quote.deposit && quote.status === 2" class="text-sm text-zinc-700 leading-relaxed" data-deposit-terms>
                    Para garantir {{ thing }}, {{ who }} pede um sinal de <strong>{{ formatMoney(quote.deposit) }}</strong> pelo Pix, em até {{ quote.deposit_hours }} horas depois de você escolher o dia.
                    <template v-if="quote.sessions === 1">O restante ({{ formatMoney(remainder) }}) é pago {{ isOrder ? 'na retirada ou na entrega' : 'no dia' }}.</template>
                </p>
                <p v-else-if="quote.deposit && quote.deposit_paid" class="text-sm font-semibold text-green-700">Sinal de {{ formatMoney(quote.deposit) }} confirmado por {{ who }}.</p>
                <p v-if="quote.valid_until && quote.status === 2" class="text-xs text-zinc-500">Orçamento válido até {{ quote.valid_until }}.</p>
            </div>

            <div v-if="quote.status === 5 && quote.deposit_mode === 'automatic'" class="space-y-3" data-deposit-automatic>
                <p class="text-sm text-zinc-700 leading-relaxed px-1">
                    Pague o sinal até <strong>{{ quote.deposit_due }}</strong>. A confirmação é na hora; sem o sinal nesse prazo, {{ isOrder ? 'a encomenda é desmarcada' : 'o horário volta a ficar livre' }}.
                </p>
                <PixPayment
                    :payment="quote.deposit_payment"
                    :start-url="`/orcamento/${quote.code}/sinal/pix`"
                    :status-url="`/orcamento/${quote.code}/sinal/situacao`"
                    :deadline="quote.deposit_due_at"
                    :auto-start="true"
                    required-title="Pague o sinal pelo Pix"
                    @paid="router.reload()"
                />
            </div>

            <div v-else-if="quote.status === 5" class="rounded-3xl bg-zinc-50 p-5 space-y-4" data-deposit-card>
                <p v-if="quote.deposit_refused" class="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700" data-deposit-refused>
                    {{ Who }} não encontrou o seu Pix. Confira no app do banco e envie o comprovante de novo.
                </p>
                <div>
                    <p class="text-xs font-bold text-zinc-500">Sinal</p>
                    <p class="text-3xl font-bold text-zinc-900">{{ formatMoney(quote.deposit) }}</p>
                </div>
                <p class="text-sm text-zinc-700 leading-relaxed">
                    Envie pelo Pix até <strong>{{ quote.deposit_due }}</strong>. Sem o sinal nesse prazo, {{ isOrder ? 'a encomenda é desmarcada' : 'o horário volta a ficar livre' }}.
                </p>
                <div class="rounded-2xl bg-white px-4 py-3">
                    <p class="text-xs text-zinc-500">{{ quote.pix_owner && quote.pix_owner !== 'o estúdio' ? `Chave Pix de ${quote.pix_owner}` : (isOrder ? `Chave Pix de ${quote.business}` : 'Chave Pix do estúdio') }}</p>
                    <p class="text-[15px] font-semibold text-zinc-900 break-all" data-pix-key>{{ quote.pix_key }}</p>
                    <p v-if="quote.pix_name" class="text-xs text-zinc-500 mt-0.5 break-words">Em nome de {{ quote.pix_name }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="copyKey" class="px-4 py-2.5 rounded-full bg-zinc-200 text-sm font-semibold text-zinc-800">
                        {{ keyCopied ? 'Chave copiada!' : 'Copiar chave Pix' }}
                    </button>
                    <label
                        class="px-4 py-2.5 rounded-full text-sm font-semibold cursor-pointer active:opacity-80"
                        :class="receiptForm.processing ? 'opacity-60 pointer-events-none' : ''"
                        :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    >
                        {{ receiptForm.processing ? 'Enviando…' : 'Enviar o comprovante' }}
                        <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" @change="sendReceipt" data-receipt-input />
                    </label>
                </div>
                <p v-if="receiptError" class="text-sm text-red-600">{{ receiptError }}</p>
                <p class="text-xs text-zinc-500 leading-relaxed">Mandou o Pix? Envie o print ou o PDF do comprovante: {{ who }} é avisado na hora e, quando confirmar, esta página muda sozinha.</p>
            </div>

            <div v-if="quote.status === 6" class="rounded-3xl bg-zinc-50 p-5 space-y-4" data-receipt-card>
                <p class="text-sm text-zinc-700 leading-relaxed">{{ Who }} foi avisado e vai conferir no banco. {{ isOrder ? 'Sua encomenda continua reservada' : 'Seu horário continua reservado' }} enquanto isso.</p>
                <div v-if="quote.receipt" class="flex items-center gap-3 rounded-2xl bg-white p-3">
                    <a :href="quote.receipt.url" target="_blank" rel="noopener" class="w-14 h-14 rounded-xl overflow-hidden bg-zinc-100 shrink-0 flex items-center justify-center text-xs font-bold text-zinc-500">
                        <span v-if="quote.receipt.is_pdf">PDF</span>
                        <img v-else :src="quote.receipt.url" alt="Comprovante enviado" class="w-full h-full object-cover" />
                    </a>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-zinc-900">Sinal de {{ formatMoney(quote.deposit) }}</p>
                        <p class="text-xs text-zinc-500 break-words">{{ quote.receipt.name }} · enviado em {{ quote.receipt.sent_at }}</p>
                    </div>
                </div>
                <label class="inline-block px-4 py-2.5 rounded-full bg-zinc-200 text-sm font-semibold text-zinc-800 cursor-pointer" :class="receiptForm.processing ? 'opacity-60 pointer-events-none' : ''">
                    {{ receiptForm.processing ? 'Enviando…' : 'Trocar o arquivo' }}
                    <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" @change="sendReceipt" />
                </label>
                <p v-if="receiptError" class="text-sm text-red-600">{{ receiptError }}</p>
            </div>

            <div v-if="quote.status === 7" class="rounded-3xl bg-zinc-50 p-5 space-y-3" data-draft-waiting>
                <p class="text-sm text-zinc-700 leading-relaxed">{{ isOrder ? `${quote.business} está preparando o esboço da encomenda.` : 'O estúdio está preparando o rascunho do desenho.' }} Quando ele chegar, você vê aqui e aprova ou pede um ajuste.</p>
                <p v-if="quote.draft_feedback" class="rounded-2xl bg-white px-4 py-3 text-sm text-zinc-700 break-words whitespace-pre-line"><span class="font-semibold">Você pediu:</span> {{ quote.draft_feedback }}</p>
            </div>

            <div v-if="quote.drafts.length" class="rounded-3xl bg-zinc-50 p-4 space-y-4" data-draft-card>
                <p class="text-xs font-bold text-zinc-500 px-1">{{ quote.draft_approved ? (isOrder ? 'Esboço aprovado' : 'Rascunho aprovado') : (isOrder ? 'Esboço da encomenda' : 'Rascunho do desenho') }}</p>
                <div class="grid gap-2" :class="quote.drafts.length > 1 ? 'grid-cols-2' : 'grid-cols-1'">
                    <a v-for="image in quote.drafts" :key="image.id" :href="image.url" target="_blank" rel="noopener" class="block rounded-2xl overflow-hidden bg-white" :class="quote.drafts.length > 1 ? 'aspect-square' : ''">
                        <img :src="image.url" :alt="image.name" class="w-full h-full object-cover" loading="lazy" />
                    </a>
                </div>
                <p class="text-xs text-zinc-500 px-1">Toque na imagem para ampliar.</p>
                <div v-if="quote.draft_note" class="rounded-2xl bg-white px-4 py-3">
                    <p class="text-xs font-bold text-zinc-500">Recado {{ isOrder ? `de ${quote.business}` : 'do estúdio' }}</p>
                    <p class="text-sm text-zinc-700 mt-1 whitespace-pre-line break-words">{{ quote.draft_note }}</p>
                </div>
                <template v-if="quote.status === 8">
                    <div class="space-y-2">
                        <label for="draft-feedback" class="block text-sm font-bold text-zinc-900">Quer algum ajuste? <span class="font-medium text-zinc-500">(opcional)</span></label>
                        <textarea
                            id="draft-feedback"
                            v-model="draftForm.feedback"
                            rows="3"
                            maxlength="1000"
                            placeholder="Ex.: as folhas um pouco menores"
                            class="w-full rounded-2xl bg-white px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-400 focus:outline-none brand-ring"
                        />
                        <p v-if="draftForm.errors.feedback || $page.props.errors?.feedback" class="text-sm text-red-600">{{ draftForm.errors.feedback || $page.props.errors?.feedback }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="requestChange"
                            :disabled="!draftForm.feedback.trim() || draftForm.processing"
                            class="py-3.5 rounded-2xl bg-zinc-200 text-sm font-bold text-zinc-800 disabled:opacity-40"
                            data-draft-change
                        >
                            Pedir ajuste
                        </button>
                        <button
                            type="button"
                            @click="approveDraft"
                            :disabled="approving"
                            class="py-3.5 rounded-2xl text-sm font-bold active:opacity-80 disabled:opacity-40"
                            :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                            data-draft-approve
                        >
                            {{ isOrder ? 'Aprovar o esboço' : 'Aprovar o rascunho' }}
                        </button>
                    </div>
                </template>
            </div>

            <div v-if="quote.steps.length" class="space-y-3" data-quote-steps>
                <p class="text-xs font-bold uppercase tracking-wider text-zinc-600">Andamento</p>
                <div v-for="step in quote.steps" :key="step.label" class="flex items-center gap-3">
                    <span
                        class="w-5 h-5 rounded-full shrink-0 flex items-center justify-center"
                        :class="step.state === 'done' ? 'bg-green-600' : step.state === 'now' ? 'border-[3px] brand-border' : 'border-2 border-zinc-300'"
                    >
                        <svg v-if="step.state === 'done'" class="w-3 h-3 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
                    </span>
                    <span class="text-sm break-words min-w-0" :class="step.state === 'now' ? 'font-bold text-zinc-900' : step.state === 'done' ? 'text-zinc-700' : 'text-zinc-500'">{{ step.label }}</span>
                </div>
            </div>

            <div v-if="quote.reply" class="rounded-3xl bg-zinc-50 px-5 py-4">
                <p class="text-xs font-bold text-zinc-500">Recado {{ isOrder ? `de ${quote.business}` : 'do estúdio' }}</p>
                <p class="text-sm text-zinc-700 mt-1 whitespace-pre-line break-words">{{ quote.reply }}</p>
            </div>

            <div v-if="quote.appointments.length" class="space-y-2">
                <p class="text-xs font-bold uppercase tracking-wider text-zinc-600">{{ isOrder ? (quote.status === 5 || quote.status === 6 ? 'Encomenda reservada' : 'Encomenda marcada') : (quote.status === 5 || quote.status === 6 ? 'Horário reservado' : 'Horários marcados') }}</p>
                <Link
                    v-for="item in quote.appointments"
                    :key="item.code"
                    :href="`/agendamento/${item.code}`"
                    class="flex items-center justify-between gap-3 rounded-3xl bg-zinc-50 px-5 py-4"
                >
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-zinc-900 break-words">{{ item.when }}</span>
                        <span v-if="item.fulfillment" class="block text-xs text-zinc-500 break-words">
                            {{ item.fulfillment }}<template v-if="item.delivery_address"> em {{ item.delivery_address }}</template> · {{ formatMoney(item.price) }}
                        </span>
                    </span>
                    <svg class="w-5 h-5 text-zinc-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                </Link>
            </div>

            <p v-if="quote.expired" class="rounded-3xl bg-amber-50 px-5 py-4 text-sm text-amber-800">
                Este orçamento venceu em {{ quote.valid_until }}. Chame {{ who }} para combinar de novo.
            </p>

            <section v-if="picking && quote.bookable" class="space-y-6" data-quote-calendar>
                <div v-for="month in months" :key="month.key">
                    <p class="text-xs font-bold uppercase tracking-wider text-zinc-600 mb-3">{{ month.label }}</p>
                    <div class="grid grid-cols-7 gap-y-2 text-center">
                        <span v-for="(initial, index) in weekdayInitials" :key="index" class="text-xs font-semibold text-zinc-300 pb-1">{{ initial }}</span>
                        <span v-for="blank in month.lead" :key="`blank-${blank}`" />
                        <button
                            v-for="day in month.days"
                            :key="day.date"
                            type="button"
                            @click="chooseDate(day)"
                            :disabled="day.available_count === 0"
                            class="mx-auto w-10 h-10 rounded-full text-sm font-semibold transition-colors disabled:text-zinc-300"
                            :class="day.date === date ? '' : 'text-zinc-700 enabled:active:bg-zinc-100'"
                            :style="day.date === date ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            {{ day.day }}
                        </button>
                    </div>
                </div>
                <p class="text-xs text-zinc-500">{{ isOrder ? 'Escolha o dia e o horário para retirar ou receber.' : `Só aparecem os dias em que cabem ${quote.duration_label} seguidas.` }}</p>


                <div v-if="date" class="space-y-2.5">
                    <p class="text-sm font-bold text-zinc-900">{{ longDate(date) }}</p>
                    <p v-if="loading" class="text-sm text-zinc-500 py-4">Carregando horários...</p>
                    <template v-else-if="availableSlots.length">
                        <button
                            v-for="slot in availableSlots"
                            :key="slot.time"
                            type="button"
                            @click="form.start_time = slot.time"
                            class="w-full min-h-[52px] rounded-2xl px-5 text-left text-[15px] font-semibold"
                            :class="form.start_time === slot.time ? '' : 'bg-zinc-50 text-zinc-800'"
                            :style="form.start_time === slot.time ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            {{ slot.time }} às {{ slot.end_time }}
                        </button>
                    </template>
                    <p v-else class="text-sm text-zinc-500">Sem horário livre neste dia. Escolha outro.</p>
                </div>

                <div v-if="isOrder && date" class="space-y-2.5" data-quote-fulfillment>
                    <p class="text-sm font-bold text-zinc-900">Como você quer receber?</p>
                    <div class="grid gap-2" :class="quote.delivery ? 'grid-cols-2' : 'grid-cols-1'">
                        <button
                            type="button"
                            @click="form.fulfillment = 1"
                            class="min-h-[52px] rounded-2xl px-4 text-left text-[15px] font-semibold"
                            :class="form.fulfillment === 1 ? '' : 'bg-zinc-50 text-zinc-800'"
                            :style="form.fulfillment === 1 ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            Vou retirar
                        </button>
                        <button
                            v-if="quote.delivery"
                            type="button"
                            @click="form.fulfillment = 2"
                            class="min-h-[52px] rounded-2xl px-4 text-left text-[15px] font-semibold"
                            :class="form.fulfillment === 2 ? '' : 'bg-zinc-50 text-zinc-800'"
                            :style="form.fulfillment === 2 ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                        >
                            Entrega<span v-if="quote.delivery.fee" class="block text-xs font-medium opacity-80">+ {{ formatMoney(quote.delivery.fee) }}</span>
                        </button>
                    </div>
                    <textarea
                        v-if="form.fulfillment === 2"
                        v-model="form.delivery_address"
                        rows="2"
                        maxlength="255"
                        placeholder="Rua, número, bairro e um ponto de referência"
                        class="w-full rounded-2xl bg-zinc-50 px-4 py-3.5 text-[15px] text-zinc-900 placeholder-zinc-400 focus:outline-none brand-ring"
                    />
                    <p v-if="form.errors.fulfillment" role="alert" class="text-sm text-red-600">{{ form.errors.fulfillment }}</p>
                    <p v-if="form.errors.delivery_address" role="alert" class="text-sm text-red-600">{{ form.errors.delivery_address }}</p>
                </div>

                <p v-if="form.errors.start_time" role="alert" class="text-sm text-red-600">{{ form.errors.start_time }}</p>
                <p v-if="form.errors.scheduled_date" role="alert" class="text-sm text-red-600">{{ form.errors.scheduled_date }}</p>
            </section>

            <div class="space-y-2">
                <p class="text-xs font-bold uppercase tracking-wider text-zinc-600">O que você pediu</p>
                <p class="text-sm text-zinc-700 whitespace-pre-line break-words">{{ quote.description }}</p>
                <p v-if="quote.details.length" class="text-sm text-zinc-500 break-words">{{ quote.details.map((item) => item.value).join(' · ') }}</p>
                <div v-if="quote.images.length" class="grid grid-cols-4 gap-2 pt-1">
                    <a v-for="image in quote.images" :key="image.id" :href="image.url" target="_blank" rel="noopener" class="aspect-square rounded-2xl overflow-hidden bg-zinc-100">
                        <img :src="image.url" :alt="image.name" class="w-full h-full object-cover" loading="lazy" />
                    </a>
                </div>
            </div>
        </div>

        <template #footer>
            <div v-if="quote.bookable || quote.contact_url" class="sticky bottom-0 glass px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] space-y-2">
                <button
                    v-if="quote.bookable && !picking"
                    type="button"
                    @click="picking = true"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold active:opacity-80"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    data-quote-pick
                >
                    {{ isOrder ? 'Escolher o dia da encomenda' : (quote.appointments.length ? 'Marcar a próxima sessão' : 'Escolher o horário') }}
                </button>
                <button
                    v-else-if="quote.bookable"
                    type="button"
                    @click="submit"
                    :disabled="!canBook || form.processing"
                    class="w-full py-4 rounded-2xl text-[15px] font-bold active:opacity-80 disabled:opacity-40"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                    data-quote-book
                >
                    {{ form.start_time ? `Marcar ${longDate(date).toLowerCase()}, às ${form.start_time}` : 'Escolha o dia e o horário' }}
                </button>
                <a
                    v-if="quote.contact_url"
                    :href="quote.contact_url"
                    target="_blank"
                    rel="noopener"
                    class="block w-full py-3 rounded-2xl bg-zinc-100 text-center text-sm font-semibold text-zinc-700"
                >
                    Tirar uma dúvida no WhatsApp
                </a>
            </div>
        </template>
    </PublicLayout>
</template>
