<script setup>
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import PixPayment from '@/Components/PixPayment.vue'
import { formatMoney } from '@/format'

const props = defineProps({
    charge: { type: Object, required: true },
    payment: { type: Object, required: true },
})

const paid = ref(props.payment.state === 'paid')
</script>

<template>
    <Head title="Mensalidade da assinatura" />

    <PublicLayout>
        <div class="pt-10 pb-2 text-center">
            <h1 class="text-2xl font-bold text-zinc-900">
                {{ charge.first_name ? `Oi, ${charge.first_name}!` : 'Mensalidade da assinatura' }}
            </h1>
            <p class="text-sm text-zinc-500 mt-1.5 px-6">
                {{ paid ? 'Esta mensalidade já está paga. Obrigado!' : 'Esta é a mensalidade da sua assinatura.' }}
            </p>
        </div>

        <dl class="rounded-3xl bg-zinc-50 px-6 py-5 space-y-4 mt-6">
            <div class="flex items-baseline justify-between gap-4">
                <dt class="text-sm text-zinc-500 shrink-0">Plano</dt>
                <dd class="text-sm font-semibold text-zinc-900 text-right break-words min-w-0">{{ charge.plan }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-4">
                <dt class="text-sm text-zinc-500 shrink-0">Período</dt>
                <dd class="text-sm font-semibold text-zinc-900 text-right">{{ charge.period }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-4">
                <dt class="text-sm text-zinc-500 shrink-0">Valor</dt>
                <dd class="text-sm font-semibold text-zinc-900 text-right">{{ formatMoney(charge.amount) }}</dd>
            </div>
        </dl>

        <PixPayment
            v-if="!paid"
            class="mt-4"
            :payment="payment"
            :start-url="`/clube/mensalidade/${charge.token}/pix`"
            :status-url="`/clube/mensalidade/${charge.token}/situacao`"
            required-title="Pague a mensalidade pelo Pix"
            @paid="paid = true"
        />
        <p v-else class="rounded-3xl bg-zinc-50 px-5 py-5 mt-4 text-sm font-semibold text-zinc-900" data-club-paid>Pagamento recebido.</p>
    </PublicLayout>
</template>
