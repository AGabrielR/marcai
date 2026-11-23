<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { formatMoney } from '@/format'

const props = defineProps({
    summary: { type: Object, required: true },
})

const page = usePage()
const isOrders = computed(() => page.props.tenant?.sells_products === true)
const noun = computed(() => (isOrders.value ? ['pedido', 'pedidos'] : ['agendamento', 'agendamentos']))

function plural(count, [one, many]) {
    return `${count} ${count === 1 ? one : many}`
}

function change(current, previous) {
    if (!previous) {
        return current > 0 ? { text: 'novo', up: true } : null
    }

    const diff = Math.round(((current - previous) / previous) * 100)

    if (diff === 0) {
        return { text: 'igual à semana anterior', up: null }
    }

    return { text: `${diff > 0 ? '+' : ''}${diff}% sobre a semana anterior`, up: diff > 0 }
}

const receivedChange = computed(() => change(props.summary.received, props.summary.received_previous))
const revenueChange = computed(() => change(props.summary.revenue, props.summary.revenue_previous))
</script>

<template>
    <section class="surface p-4 sm:p-5 mb-6" data-week-summary>
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 mb-4">
            <h2 class="text-sm font-bold text-zinc-800">Sua semana</h2>
            <p class="text-xs text-zinc-500">{{ summary.from_label }} a {{ summary.to_label }}</p>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="surface-quiet px-3 sm:px-4 py-3">
                <p class="text-base min-[360px]:text-xl font-bold text-zinc-800">{{ summary.received }}</p>
                <p class="text-xs text-zinc-500">{{ isOrders ? 'pedidos recebidos' : 'agendamentos recebidos' }}</p>
                <p v-if="receivedChange" class="text-xs mt-1" :class="receivedChange.up === true ? 'text-green-600' : receivedChange.up === false ? 'text-red-500' : 'text-zinc-600'">{{ receivedChange.text }}</p>
            </div>
            <div class="surface-quiet px-3 sm:px-4 py-3">
                <p class="text-base min-[360px]:text-xl font-bold text-zinc-800">{{ summary.via_site }}</p>
                <p class="text-xs text-zinc-500">pelo seu link, sem você digitar</p>
            </div>
            <div class="surface-quiet px-3 sm:px-4 py-3">
                <p class="text-base min-[360px]:text-xl font-bold text-zinc-800">{{ formatMoney(summary.revenue) }}</p>
                <p class="text-xs text-zinc-500">entrou (concluídos e assinaturas)</p>
                <p v-if="revenueChange" class="text-xs mt-1" :class="revenueChange.up === true ? 'text-green-600' : revenueChange.up === false ? 'text-red-500' : 'text-zinc-600'">{{ revenueChange.text }}</p>
            </div>
            <div class="surface-quiet px-3 sm:px-4 py-3">
                <p class="text-base min-[360px]:text-xl font-bold text-zinc-800">{{ summary.new_customers }}</p>
                <p class="text-xs text-zinc-500">{{ summary.new_customers === 1 ? 'cliente novo' : 'clientes novos' }}</p>
            </div>
        </div>

        <p class="text-xs text-zinc-500 mt-3 break-words">
            <template v-if="summary.top">{{ isOrders ? 'Mais pedido' : 'Mais agendado' }}: <span class="font-semibold text-zinc-700">{{ summary.top.name }}</span> ({{ summary.top.count }}).</template>
            <template v-if="summary.cancellations">{{ ' ' }}{{ plural(summary.cancellations, ['cancelamento', 'cancelamentos']) }} no período.</template>
            {{ ' ' }}<Link href="/painel/relatorios" class="font-semibold brand-text">Ver relatórios</Link>
        </p>
    </section>
</template>
