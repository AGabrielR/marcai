<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import StatusBadge from '@/Components/StatusBadge.vue'
import { formatMoney as money } from '@/format'

const props = defineProps({
    payouts: { type: Array, default: () => [] },
})

const copied = ref(null)
const open = ref(null)

const pending = computed(() => props.payouts.filter((payout) => !payout.paid))
const paid = computed(() => props.payouts.filter((payout) => payout.paid))
const pendingTotal = computed(() => pending.value.reduce((sum, payout) => sum + payout.amount, 0))

async function copyPix(payout) {
    try {
        await navigator.clipboard.writeText(payout.partner.pix_key)
        copied.value = payout.id
        setTimeout(() => {
            copied.value = null
        }, 2500)
    } catch {
        copied.value = null
    }
}

function markPaid(payout) {
    if (confirm(`Confirmar que você pagou ${money(payout.amount)} para ${payout.partner.name}?`)) {
        router.post(`/admin/financeiro/repasses/${payout.id}/pago`, {}, { preserveScroll: true })
    }
}
</script>

<template>
    <div class="space-y-6" data-payouts-admin>
        <div class="surface p-5 sm:p-6">
            <h2 class="text-sm font-bold text-zinc-800 mb-1">A pagar</h2>
            <p class="text-xs text-zinc-500 mb-5">
                A comissão de cada mês vence no dia 10 do mês seguinte. Entra só cliente com assinatura Ativa; no plano anual,
                a comissão dos 12 meses entra de uma vez, no mês em que o ano começa. No dia 10 o Telegram te lembra.
            </p>

            <div v-if="pending.length" class="space-y-3">
                <div v-for="payout in pending" :key="payout.id" class="surface-row px-4 sm:px-5 py-4" data-payout>
                    <div class="flex flex-wrap items-start gap-x-4 gap-y-2">
                        <div class="flex-1 min-w-0">
                            <p class="font-semibold text-zinc-800 break-words">{{ payout.partner.name }}</p>
                            <p class="text-xs text-zinc-500 break-words">
                                Comissões de {{ payout.period_label }} · vence em {{ payout.due_on }}
                            </p>
                        </div>
                        <p class="text-lg font-bold text-zinc-900">{{ money(payout.amount) }}</p>
                    </div>

                    <div class="mt-3 rounded-xl bg-zinc-50 px-3 py-2.5 text-sm">
                        <p v-if="payout.partner.pix_key" class="text-zinc-700 break-all">
                            Pix: <span class="font-semibold">{{ payout.partner.pix_key }}</span>
                            <span v-if="payout.partner.pix_name" class="text-zinc-500"> · {{ payout.partner.pix_name }}</span>
                        </p>
                        <p v-else class="text-amber-700">Sem chave Pix cadastrada. O vendedor cadastra em Minha conta, ou você preenche em Parceiros.</p>
                    </div>

                    <ul v-if="open === payout.id" class="mt-3 space-y-1 text-xs text-zinc-600">
                        <li v-for="line in payout.details" :key="line.tenant + line.cycle" class="break-words">
                            {{ line.tenant }} · {{ line.plan }} {{ line.cycle.toLowerCase() }} · {{ money(line.amount) }}
                        </li>
                    </ul>

                    <div class="flex flex-wrap items-center gap-2 mt-3 pt-3 border-t border-zinc-100">
                        <button
                            v-if="payout.partner.pix_key"
                            type="button"
                            @click="copyPix(payout)"
                            class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                        >
                            {{ copied === payout.id ? 'Chave copiada!' : 'Copiar chave Pix' }}
                        </button>
                        <button type="button" @click="open = open === payout.id ? null : payout.id" class="px-3 py-2 rounded-xl text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">
                            {{ open === payout.id ? 'Esconder clientes' : `Ver clientes (${payout.details.length})` }}
                        </button>
                        <button type="button" @click="markPaid(payout)" class="ml-auto px-4 py-2 rounded-xl text-xs font-semibold bg-teal-600 hover:bg-teal-700 text-white" data-mark-paid>
                            Marcar como pago
                        </button>
                    </div>
                </div>

                <p class="text-sm text-zinc-600 text-right">Total a pagar: <span class="font-bold">{{ money(pendingTotal) }}</span></p>
            </div>

            <p v-else class="text-sm text-zinc-500">Nenhum repasse em aberto.</p>
        </div>

        <div v-if="paid.length" class="surface p-5 sm:p-6">
            <h2 class="text-sm font-bold text-zinc-800 mb-4">Pagos nos últimos 3 meses</h2>
            <div class="space-y-2">
                <div v-for="payout in paid" :key="payout.id" class="surface-quiet rounded-2xl px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <p class="font-semibold text-zinc-800 break-words min-w-0">{{ payout.partner.name }}</p>
                    <p class="text-xs text-zinc-500">{{ payout.period_label.charAt(0).toUpperCase() + payout.period_label.slice(1) }}</p>
                    <p class="text-sm font-bold text-zinc-800 ml-auto">{{ money(payout.amount) }}</p>
                    <StatusBadge :label="`Pago em ${payout.paid_at}`" color="green" />
                </div>
            </div>
        </div>
    </div>
</template>
