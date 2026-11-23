<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import MetricCard from '@/Components/MetricCard.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import EmptyState from '@/Components/EmptyState.vue'
import { formatMoney as money } from '@/format'

defineProps({
    partner: { type: Object, required: true },
    progress: { type: Object, required: true },
    tiers: { type: Array, default: () => [] },
    totals: { type: Object, required: true },
    clients: { type: Array, default: () => [] },
    payouts: { type: Array, default: () => [] },
})
</script>

<template>
    <Head title="Minhas vendas" />

    <AdminLayout title="Minhas vendas" :subtitle="`Carteira de ${partner.name}`">
        <div v-if="!partner.has_pix" class="mb-6 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800" data-missing-pix>
            Cadastre a sua chave Pix em
            <Link href="/admin/minha-conta" class="font-semibold underline underline-offset-2">Minha conta</Link>
            para receber as comissões.
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
            <MetricCard label="Clientes ativos" :value="totals.clients" />
            <MetricCard label="Mensalidade da carteira" :value="money(totals.mrr)" />
            <MetricCard label="Sua comissão por mês" :value="money(totals.commission)" tone="green" />
        </div>

        <section class="surface p-5 sm:p-6 mb-6">
            <h2 class="text-sm font-bold text-zinc-800 mb-1">Sua faixa</h2>
            <p class="text-xs text-zinc-500 mb-5">
                A comissão vale para a carteira inteira — subir de faixa aumenta o que você recebe
                também dos clientes que já eram seus.
            </p>

            <div class="flex flex-wrap gap-2">
                <div
                    v-for="tier in tiers"
                    :key="tier.min_clients"
                    class="px-4 py-3 rounded-2xl border transition-all"
                    :class="progress.tier && progress.tier.min_clients === tier.min_clients
                        ? 'bg-teal-600 text-white border-teal-600'
                        : 'bg-white border-zinc-200 text-zinc-500'"
                >
                    <p class="text-sm font-bold">{{ tier.percent }}%</p>
                    <p class="text-[11px] opacity-80">{{ tier.name }} · {{ tier.min_clients }}+ clientes</p>
                </div>
            </div>

            <p v-if="progress.next_tier" class="text-sm text-zinc-600 mt-5">
                Faltam <span class="font-bold text-zinc-900">{{ progress.next_tier.missing }}</span>
                cliente(s) para a faixa {{ progress.next_tier.name }}, de
                <span class="font-bold text-zinc-900">{{ progress.next_tier.percent }}%</span>.
            </p>
            <p v-else-if="progress.tier" class="text-sm text-zinc-600 mt-5">
                Você está na faixa mais alta.
            </p>
            <p v-else class="text-sm text-zinc-600 mt-5">
                Cadastre o seu primeiro cliente para começar a comissionar.
            </p>
        </section>

        <div v-if="clients.length" class="space-y-2.5">
            <div v-for="client in clients" :key="client.id" class="flex items-center gap-4 surface-row px-4 sm:px-5 py-4">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words">{{ client.name }}</p>
                        <StatusBadge :label="client.status.label" :color="client.status.color" />
                    </div>
                    <p class="text-xs text-zinc-600 mt-0.5">
                        {{ client.plan }} · desde {{ client.started_on }}
                    </p>
                </div>
                <div class="text-right shrink-0">
                    <p class="text-sm font-bold text-green-600">{{ money(client.commission) }}</p>
                    <p class="text-[11px] text-zinc-600">de {{ money(client.price) }}</p>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhum cliente ainda"
            description="Cadastre o primeiro cliente para começar a construir a sua carteira."
        >
            <template #action>
                <Link
                    href="/admin/tenants/create"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors"
                >
                    Cadastrar cliente
                </Link>
            </template>
        </EmptyState>
        <section class="surface p-5 sm:p-6 mt-6" data-payouts>
            <h2 class="text-sm font-bold text-zinc-800 mb-1">Seus repasses</h2>
            <p class="text-xs text-zinc-500 mb-4">
                A comissão de cada mês é paga no dia 10 do mês seguinte, por Pix. No plano anual, a comissão do ano inteiro
                entra de uma vez, no mês em que o cliente paga.
            </p>

            <div v-if="payouts.length" class="space-y-2">
                <div v-for="payout in payouts" :key="payout.id" class="surface-quiet rounded-2xl px-4 py-3 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <p class="font-semibold text-zinc-800 min-w-0 break-words">{{ payout.period_label.charAt(0).toUpperCase() + payout.period_label.slice(1) }}</p>
                    <p class="text-sm font-bold text-zinc-800">{{ money(payout.amount) }}</p>
                    <StatusBadge :label="payout.paid ? `Pago em ${payout.paid_at}` : `A receber em ${payout.due_on}`" :color="payout.paid ? 'green' : 'amber'" />
                </div>
            </div>
            <p v-else class="text-sm text-zinc-500">Nenhum repasse ainda. Ele aparece aqui quando um cliente seu estiver ativo.</p>
        </section>
    </AdminLayout>
</template>
