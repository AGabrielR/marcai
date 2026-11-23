<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { clearContact } from '@/remembered'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import { formatMoney, formatPrice } from '@/format'
import PixPayment from '@/Components/PixPayment.vue'

const props = defineProps({
    appointment: { type: Object, required: true },
    canReview: { type: Boolean, default: false },
    remembered: { type: Boolean, default: false },
    payment: { type: Object, default: null },
    deposit: { type: Object, default: null },
})

const awaitingPix = computed(() => props.payment?.state === 'open' && props.payment?.mode === 'required')
const awaitingDeposit = computed(() => ['waiting', 'refused'].includes(props.deposit?.state))
const receiptForm = useForm({ receipt: null })
const receiptInput = ref(null)
const copied = ref(false)

function pickReceipt(event) {
    receiptForm.receipt = event.target.files?.[0] || null

    if (receiptForm.receipt) {
        receiptForm.post(`/agendamento/${props.appointment.code}/comprovante`, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                receiptForm.receipt = null

                if (receiptInput.value) {
                    receiptInput.value.value = ''
                }
            },
        })
    }
}

async function copyKey() {
    try {
        await navigator.clipboard.writeText(props.deposit.pix_key)
        copied.value = true
        setTimeout(() => (copied.value = false), 2000)
    } catch {
        copied.value = false
    }
}

function refreshPayment() {
    router.reload({ only: ['appointment', 'payment'] })
}

const forgotten = ref(false)

function forgetDevice() {
    clearContact()

    router.post('/este-aparelho/esquecer', {}, {
        preserveScroll: true,
        onSuccess: () => {
            forgotten.value = true
        },
    })
}

const page = usePage()
const isOrder = computed(() => page.props.tenant?.sells_products === true)
const items = computed(() => props.appointment.items || [])

const weekdayNames = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado']
const monthNames = [
    'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
    'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
]

const longDate = computed(() => {
    const [year, month, day] = props.appointment.scheduled_date.split('-')
    const weekday = new Date(Number(year), Number(month) - 1, Number(day)).getDay()

    const label = `${weekdayNames[weekday]}, ${day} de ${monthNames[Number(month) - 1]}`

    return label.charAt(0).toUpperCase() + label.slice(1)
})

</script>

<template>
    <Head title="Agendamento confirmado" />

    <PublicLayout>
        <div class="pt-12 pb-4 text-center">
            <div
                class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-6"
                :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
            >
                <svg class="w-10 h-10" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                </svg>
            </div>

            <h1 class="text-2xl font-bold text-zinc-900">{{ awaitingPix || awaitingDeposit ? 'Quase lá!' : 'Tudo certo!' }}</h1>
            <p v-if="awaitingPix" class="text-sm text-zinc-400 mt-1.5 px-6" data-awaiting-pix>
                Pague o Pix até as {{ payment.due_label }} para garantir {{ isOrder ? 'o pedido' : 'o horário' }}. Sem o pagamento, ele é liberado.
            </p>
            <p v-else-if="awaitingDeposit" class="text-sm text-zinc-400 mt-1.5 px-6" data-awaiting-deposit>
                Faça o Pix do sinal e mande o comprovante até {{ deposit.due_label }} para garantir {{ isOrder ? 'o pedido' : 'o horário' }}. Sem o comprovante, ele não será confirmado.
            </p>
            <p v-else class="text-sm text-zinc-400 mt-1.5 px-6">
                {{ isOrder ? 'Seu pedido foi registrado.' : 'Seu horário está reservado.' }}
                Guarde o código abaixo para acompanhar.
            </p>
        </div>

        <div class="rounded-3xl bg-zinc-50 overflow-hidden mt-6">
            <div
                class="px-6 py-5 text-center"
                :style="{ backgroundColor: 'var(--brand-dark)', color: 'var(--brand-dark-contrast)' }"
            >
                <p class="text-[11px] font-semibold uppercase tracking-[0.2em] opacity-50">Código</p>
                <p class="text-2xl font-bold font-mono tracking-[0.2em] mt-1">{{ appointment.code }}</p>
            </div>

            <dl class="px-6 py-5 space-y-4">
                <div v-if="isOrder && items.length" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Itens</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">
                        <span v-for="item in items" :key="item.id" class="block">
                            {{ item.quantity }}x {{ item.name }}
                        </span>
                    </dd>
                </div>
                <div v-else class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Serviço</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ appointment.service?.name }}</dd>
                </div>

                <div v-if="appointment.fulfillment" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Como receber</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">
                        {{ appointment.fulfillment.label }}
                        <span v-if="appointment.delivery_address" class="block text-xs font-normal text-zinc-400">
                            {{ appointment.delivery_address }}
                        </span>
                    </dd>
                </div>
                <div v-if="appointment.at_home" class="flex items-baseline justify-between gap-4" data-home-visit>
                    <dt class="text-sm text-zinc-400 shrink-0">Onde</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right break-words min-w-0">
                        Na sua casa
                        <span class="block text-xs font-normal text-zinc-400">{{ appointment.delivery_address }}</span>
                        <span v-if="appointment.delivery_fee > 0" class="block text-xs font-normal text-zinc-400">Deslocamento incluído no valor</span>
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Quando</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ longDate }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">{{ isOrder ? 'Janela' : 'Horário' }}</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ appointment.start_time }} às {{ appointment.end_time }}</dd>
                </div>
                <div v-if="appointment.professional" class="flex items-center justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Com</dt>
                    <dd class="flex items-center justify-end gap-2 min-w-0 text-sm font-semibold text-zinc-900 text-right">
                        <img
                            v-if="appointment.professional.photo_url"
                            :src="appointment.professional.photo_url"
                            :alt="`Foto de ${appointment.professional.name}`"
                            class="w-8 h-8 rounded-xl object-cover shrink-0"
                        />
                        <span class="min-w-0 break-words">{{ appointment.professional.name }}</span>
                    </dd>
                </div>
                <div v-if="appointment.location && !appointment.delivery_address" class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Onde</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">
                        {{ appointment.location.name }}
                        <span v-if="appointment.location.address" class="block text-xs font-normal text-zinc-400">
                            {{ appointment.location.address }}
                        </span>
                        <span v-if="appointment.location.reference" class="block text-xs font-normal text-zinc-400">
                            {{ appointment.location.reference }}
                        </span>
                    </dd>
                </div>
                <div v-if="appointment.promotion" class="flex items-baseline justify-between gap-4" data-promotion-line>
                    <dt class="text-sm text-zinc-400 shrink-0">Promoção</dt>
                    <dd class="text-sm font-semibold brand-text text-right break-words min-w-0">{{ appointment.promotion }} · -{{ formatMoney(appointment.discount) }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Valor</dt>
                    <dd class="text-sm font-semibold text-zinc-900 text-right">{{ formatPrice(appointment.price) }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                    <dt class="text-sm text-zinc-400 shrink-0">Situação</dt>
                    <dd class="text-sm font-semibold brand-text text-right">{{ appointment.status.label }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="deposit" class="rounded-3xl bg-zinc-50 px-6 py-5 mt-4 space-y-3" data-deposit>
            <div class="flex items-baseline justify-between gap-4">
                <p class="text-sm font-semibold text-zinc-900">Sinal</p>
                <p class="text-sm font-bold text-zinc-900">{{ formatMoney(deposit.amount) }}</p>
            </div>

            <template v-if="awaitingDeposit || deposit.state === 'sent'">
                <div class="rounded-2xl bg-white px-4 py-3">
                    <p class="text-xs text-zinc-400">Chave Pix</p>
                    <p class="text-sm font-semibold text-zinc-900 break-all" data-deposit-key>{{ deposit.pix_key }}</p>
                    <p class="text-xs text-zinc-400 mt-1 break-words">{{ deposit.pix_name }}</p>
                    <button type="button" class="mt-2 px-3 py-1.5 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-700 active:opacity-70" @click="copyKey">
                        {{ copied ? 'Chave copiada' : 'Copiar chave' }}
                    </button>
                </div>
            </template>

            <p v-if="deposit.state === 'refused'" class="text-sm text-red-600" data-deposit-refused>
                O pagamento ainda não apareceu na conta. Confira o Pix e mande o comprovante de novo até {{ deposit.due_label }}.
            </p>
            <p v-else-if="deposit.state === 'sent'" class="text-sm text-zinc-600" data-deposit-sent>
                Comprovante enviado. Assim que o pagamento for conferido, {{ isOrder ? 'o pedido' : 'o horário' }} fica confirmado. Mandou o arquivo errado? Envie outro.
            </p>
            <p v-else-if="deposit.state === 'confirmed'" class="text-sm font-semibold brand-text" data-deposit-confirmed>
                Sinal recebido. {{ isOrder ? 'Seu pedido está garantido.' : 'Seu horário está garantido.' }}
            </p>
            <p v-else-if="deposit.state === 'expired'" class="text-sm text-zinc-600">
                O prazo do sinal passou e {{ isOrder ? 'o pedido foi cancelado' : 'o horário foi liberado' }}.
            </p>

            <template v-if="awaitingDeposit || deposit.state === 'sent'">
                <input ref="receiptInput" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="hidden" @change="pickReceipt" />
                <button
                    type="button"
                    :disabled="receiptForm.processing"
                    class="w-full px-5 py-3.5 rounded-2xl text-sm font-semibold active:opacity-80 disabled:opacity-60"
                    :class="deposit.state === 'sent' ? 'bg-zinc-100 text-zinc-700' : 'brand-solid'"
                    data-deposit-upload
                    @click="receiptInput?.click()"
                >
                    {{ receiptForm.processing ? 'Enviando...' : deposit.state === 'sent' ? 'Enviar outro comprovante' : 'Enviar o comprovante' }}
                </button>
                <p v-if="receiptForm.errors.receipt" class="text-sm text-red-600">{{ receiptForm.errors.receipt }}</p>
            </template>
        </div>

        <PixPayment
            v-if="payment"
            class="mt-4"
            :payment="payment"
            :start-url="`/agendamento/${appointment.code}/pagamento`"
            :status-url="`/agendamento/${appointment.code}/pagamento`"
            :auto-start="payment.mode === 'required'"
            :deadline="payment.due_at"
            :later-key="`marcai:pagar-no-local:${appointment.code}`"
            @paid="refreshPayment"
            @expired="refreshPayment"
        />

        <div v-if="remembered" class="flex items-center gap-3 rounded-3xl surface-sunken px-5 py-4 mt-4" data-device-notice>
            <p class="text-xs text-zinc-600 flex-1">
                Da próxima vez, este aparelho lembra de você e oferece repetir este {{ isOrder ? 'pedido' : 'agendamento' }}.
                <a href="/privacidade" target="_blank" rel="noopener" class="underline">Saiba mais</a>
            </p>
            <button
                type="button"
                @click="forgetDevice"
                class="px-3 py-1.5 rounded-full bg-white text-xs font-semibold text-zinc-600 shrink-0 active:opacity-70"
                data-forget-device
            >
                Não lembrar
            </button>
        </div>
        <p v-else-if="forgotten" class="text-xs text-zinc-500 text-center mt-4">
            Pronto: este aparelho não vai lembrar de você.
        </p>

        <Link
            v-if="canReview && !awaitingDeposit && deposit?.state !== 'sent'"
            :href="`/avaliacao/${appointment.code}`"
            class="block w-full text-center mt-6 py-4 rounded-2xl text-[15px] font-bold active:opacity-80 transition-opacity"
            :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
        >
            Avaliar em 1 minuto
        </Link>

        <Link
            href="/"
            class="block w-full text-center mt-3 py-4 rounded-2xl bg-zinc-100 text-zinc-600 text-[15px] font-bold active:bg-zinc-200 transition-colors"
        >
            {{ isOrder ? 'Fazer outro pedido' : 'Agendar outro horário' }}
        </Link>
    </PublicLayout>
</template>
