<script setup>
import { computed, ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import InputError from '@/Components/InputError.vue'
import Dialog from '@/Pages/Admin/Prospects/Partials/Dialog.vue'
import { formatMoney as money } from '@/format'

const props = defineProps({
    tenant: { type: Object, required: true },
    plans: { type: Array, default: () => [] },
})

const emit = defineEmits(['close'])

const sendForm = useForm({})

function sendAsAnnouncement() {
    sendForm.post(`/admin/financeiro/clientes/${props.tenant.id}/cobranca`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}

const page = usePage()
const copied = ref(false)

const subscription = computed(() => props.tenant.subscription)
const annual = computed(() => subscription.value?.cycle_value === 2)
const plan = computed(() => props.plans.find((item) => item.id === subscription.value?.plan_id) || null)
const pix = computed(() => plan.value?.pix?.[annual.value ? 'annual' : 'monthly'] || null)
const pending = computed(() => {
    const charge = subscription.value?.billing?.charge

    return charge && !charge.paid ? charge : null
})
const amount = computed(() => pending.value?.amount ?? subscription.value?.charge ?? 0)
const payUrl = computed(() => pending.value?.pay_url || null)
const tableAmount = computed(() => {
    if (pix.value?.amount !== null && pix.value?.amount !== undefined) {
        return pix.value.amount
    }

    return plan.value ? (annual.value ? plan.value.annual_total : plan.value.price) : null
})
const differs = computed(() => tableAmount.value !== null && Math.abs(tableAmount.value - amount.value) >= 0.01)
const myName = computed(() => (page.props.auth?.user?.name || '').split(' ')[0])

const message = computed(() => {
    const greeting = props.tenant.owner?.name ? `Olá, ${props.tenant.owner.name.split(' ')[0]}!` : 'Olá!'
    const lines = [
        `${greeting} Aqui é ${myName.value}, do Marcaí.`,
        '',
        `Segue o Pix da sua assinatura (${subscription.value?.plan || 'plano'}, ${annual.value ? 'anual' : 'mensal'}): ${money(amount.value)}${pending.value ? `, vencimento ${pending.value.due_on}` : ''}.`,
    ]

    if (payUrl.value) {
        lines[2] = `Segue o link da sua assinatura (${subscription.value?.plan || 'plano'}, ${annual.value ? 'anual' : 'mensal'}): ${money(amount.value)}${pending.value ? `, vencimento ${pending.value.due_on}` : ''}. Pagando até o vencimento tem desconto, e dá para pagar no Pix ou no cartão${annual.value ? ' em até 10x' : ''}.`
        lines.push('', payUrl.value)
    } else if (pix.value?.code) {
        lines.push('', 'Pix copia e cola:', pix.value.code)
    }

    lines.push('', 'Qualquer dúvida, é só me chamar.')

    return lines.join('\n')
})

const whatsappUrl = computed(() => (props.tenant.owner?.whatsapp
    ? `https://wa.me/${props.tenant.owner.whatsapp}?text=${encodeURIComponent(message.value)}`
    : null))

async function copyCode() {
    try {
        await navigator.clipboard.writeText(payUrl.value || pix.value.code)
        copied.value = true
        setTimeout(() => {
            copied.value = false
        }, 2500)
    } catch {
        copied.value = false
    }
}
</script>

<template>
    <Dialog :title="`Cobrar ${tenant.name}`" :subtitle="`${subscription?.plan || 'Sem plano'} · ${annual ? 'anual' : 'mensal'} · ${money(amount)}`" @close="$emit('close')">
        <div class="space-y-4" data-charge>
            <p v-if="pending" class="text-sm text-zinc-600">
                {{ pending.label }}, vencimento {{ pending.due_on }}.
                <template v-if="pending.charged_at"> Cobrança já enviada em {{ pending.charged_at.slice(0, 10) }}.</template>
            </p>
            <p v-else-if="subscription?.billing?.free_until" class="rounded-xl bg-blue-50 px-4 py-3 text-sm text-blue-800">
                Este cliente está no mês grátis até {{ subscription.billing.free_until }}. A primeira mensalidade aparece no mês em que ela vence.
            </p>

            <p v-if="subscription?.billing?.auto_renew" class="rounded-xl bg-teal-50 px-4 py-3 text-sm text-teal-800" data-auto-renew>
                Este cliente tem renovação automática no cartão: a cobrança sai sozinha pelo Mercado Pago.
            </p>

            <div v-if="payUrl" class="rounded-xl bg-teal-50 px-4 py-3" data-charge-link>
                <p class="text-xs font-semibold text-teal-800 mb-1">Link de pagamento (Pix com desconto até o vencimento, ou cartão)</p>
                <p class="font-mono text-xs text-teal-800 break-all">{{ payUrl }}</p>
            </div>

            <p v-if="!payUrl && !pix?.code && !pix?.qr_url" class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Este plano ainda não tem Pix de cobrança {{ annual ? 'anual' : 'mensal' }}. Cadastre em Planos → Pix de cobrança.
            </p>

            <p v-if="!payUrl && differs && (pix?.code || pix?.qr_url)" class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
                O Pix do plano é de {{ money(tableAmount) }}, mas este cliente paga {{ money(amount) }}. Confira o valor antes de enviar.
            </p>

            <img v-if="!payUrl && pix?.qr_url" :src="pix.qr_url" alt="QR code do Pix" class="w-48 h-48 mx-auto rounded-2xl bg-white object-contain" />

            <div v-if="!payUrl && pix?.code" class="rounded-xl bg-zinc-50 px-4 py-3">
                <p class="text-xs font-semibold text-zinc-500 mb-1">Pix copia e cola</p>
                <p class="font-mono text-xs text-zinc-700 break-all">{{ pix.code }}</p>
            </div>

            <InputError :message="sendForm.errors.charge" />

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="payUrl || pix?.code || pix?.qr_url"
                    type="button"
                    @click="sendAsAnnouncement"
                    :disabled="sendForm.processing"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60"
                    data-charge-send
                >
                    {{ sendForm.processing ? 'Enviando…' : 'Enviar no painel do cliente' }}
                </button>
                <a
                    v-if="whatsappUrl"
                    :href="whatsappUrl"
                    target="_blank"
                    rel="noopener"
                    class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                >
                    Enviar no WhatsApp
                </a>
                <button v-if="payUrl || pix?.code" type="button" @click="copyCode" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                    {{ copied ? 'Copiado!' : payUrl ? 'Copiar link' : 'Copiar copia e cola' }}
                </button>
                <a v-if="!payUrl && pix?.qr_url" :href="pix.qr_url" download class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                    Baixar QR code
                </a>
            </div>
            <p class="text-xs text-zinc-500">
                No painel, a cobrança chega como comunicado: abre sozinha no próximo acesso, avisa no celular de quem ligou os
                avisos e traz o QR code e o botão para copiar o código Pix. Em Comunicados você vê se o dono já leu.
                <template v-if="!whatsappUrl"> O dono não tem telefone cadastrado, então não dá para mandar pelo WhatsApp.</template>
            </p>
        </div>
    </Dialog>
</template>
