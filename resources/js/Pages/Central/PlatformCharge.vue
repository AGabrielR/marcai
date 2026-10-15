<script setup>
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import PixPayment from '@/Components/PixPayment.vue'
import { formatMoney } from '@/format'

const props = defineProps({
    charge: { type: Object, required: true },
    payment: { type: Object, required: true },
    online: { type: Boolean, default: false },
})

const paid = ref(props.charge.paid || props.payment.state === 'paid')
const opening = ref(false)
const cardError = ref(null)

function payWithCard(path = 'cartao') {
    opening.value = true
    cardError.value = null

    router.post(`/mensalidade/${props.charge.token}/${path}`, {}, {
        onError: (errors) => {
            cardError.value = errors.card || 'Não foi possível abrir o pagamento no cartão. Tente de novo.'
        },
        onFinish: () => {
            opening.value = false
        },
    })
}
</script>

<template>
    <Head :title="charge.label" />

    <div class="theme-static min-h-screen bg-zinc-100">
        <div class="max-w-md mx-auto px-4 py-8">
            <header class="flex items-center gap-3 mb-6">
                <img src="/brand/marcai-mark.svg" alt="Marcaí" class="w-10 h-10 rounded-xl" />
                <span class="text-lg font-bold text-zinc-900">Marcaí</span>
            </header>

            <div class="rounded-3xl bg-white px-6 py-6">
                <h1 class="text-xl font-bold text-zinc-900 break-words">{{ charge.label }}</h1>
                <p class="text-sm text-zinc-500 mt-1 break-words">{{ charge.business }}<template v-if="charge.plan"> · plano {{ charge.plan }}</template></p>

                <dl class="mt-5 space-y-3">
                    <div class="flex items-baseline justify-between gap-4">
                        <dt class="text-sm text-zinc-400 shrink-0">Vencimento</dt>
                        <dd class="text-sm font-semibold text-zinc-900">{{ charge.due_on }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4">
                        <dt class="text-sm text-zinc-400 shrink-0">Valor</dt>
                        <dd class="text-sm font-semibold text-right" :class="charge.discount_percent ? 'text-zinc-400 line-through' : 'text-zinc-900'">{{ formatMoney(charge.amount) }}</dd>
                    </div>
                    <div v-if="charge.discount_percent" class="flex items-baseline justify-between gap-4" data-early-discount>
                        <dt class="text-sm font-semibold text-teal-700 shrink-0">Pagando até o vencimento</dt>
                        <dd class="text-base font-bold text-teal-700">{{ formatMoney(charge.amount_due) }}</dd>
                    </div>
                </dl>
                <p v-if="charge.discount_percent && !paid" class="text-xs text-teal-700 mt-2">
                    {{ charge.discount_percent }}% de desconto para pagamento até {{ charge.due_on }}.
                </p>
            </div>

            <template v-if="!paid && online">
                <PixPayment
                    class="mt-4"
                    :payment="payment"
                    :start-url="`/mensalidade/${charge.token}/pix`"
                    :status-url="`/mensalidade/${charge.token}/situacao`"
                    required-title="Pague pelo Pix"
                    @paid="paid = true"
                />

                <div class="rounded-3xl bg-white px-6 py-5 mt-4" data-card-payment>
                    <p class="text-sm font-semibold text-zinc-900">Prefere o cartão de crédito?</p>
                    <p class="text-xs text-zinc-500 mt-1">
                        <template v-if="charge.annual">Pague a anuidade em até {{ charge.installments }}x no cartão, na página segura do Mercado Pago.</template>
                        <template v-else>Pague no cartão, na página segura do Mercado Pago.</template>
                    </p>
                    <button
                        type="button"
                        :disabled="opening"
                        @click="payWithCard('cartao')"
                        class="mt-3 w-full py-3 rounded-2xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-700 hover:bg-zinc-50 disabled:opacity-60"
                    >
                        {{ opening ? 'Abrindo...' : charge.annual ? `Pagar em até ${charge.installments}x no cartão` : 'Pagar só esta no cartão' }}
                    </button>

                    <p v-if="charge.auto_renew" class="mt-4 text-xs font-semibold text-teal-700" data-auto-renew-on>
                        Renovação automática ativa: as próximas cobranças saem sozinhas no cartão.
                    </p>
                    <template v-else>
                        <p class="text-sm font-semibold text-zinc-900 mt-5">Renovação automática</p>
                        <p class="text-xs text-zinc-500 mt-1">
                            Autorize o cartão uma vez e a {{ charge.annual ? 'anuidade' : 'mensalidade' }} é cobrada sozinha, sempre com o desconto de pagamento em dia.
                            Dá para cancelar quando quiser, no próprio Mercado Pago.
                        </p>
                        <button
                            type="button"
                            :disabled="opening"
                            @click="payWithCard('automatica')"
                            class="mt-3 w-full py-3 rounded-2xl bg-teal-600 hover:bg-teal-700 text-sm font-semibold text-white disabled:opacity-60"
                            data-auto-renew
                        >
                            {{ opening ? 'Abrindo...' : 'Ativar renovação automática no cartão' }}
                        </button>
                    </template>
                    <p v-if="cardError" class="text-sm text-red-600 mt-2">{{ cardError }}</p>
                </div>
            </template>

            <p v-else-if="paid" class="rounded-3xl bg-white px-6 py-5 mt-4 text-sm font-semibold text-zinc-900" data-platform-paid>
                Pagamento recebido. Obrigado!
            </p>

            <p v-else class="rounded-3xl bg-white px-6 py-5 mt-4 text-sm text-zinc-600">
                O pagamento online ainda não está disponível. Fale com {{ charge.contact_phone }} no WhatsApp.
            </p>
        </div>
    </div>
</template>
