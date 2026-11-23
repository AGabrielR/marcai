<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { computed, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import BarChart from '@/Components/BarChart.vue'
import { formatMoney as money } from '@/format'

const props = defineProps({
    report: { type: Object, required: true },
    exportPeriods: { type: Array, default: () => [] },
})

const page = usePage()
const products = computed(() => Boolean(page.props.tenant?.sells_products))
const noun = computed(() => (products.value ? ['pedido', 'pedidos'] : ['atendimento', 'atendimentos']))

function plural(count, [one, many]) {
    return `${count} ${count === 1 ? one : many}`
}

function choosePeriod(value) {
    router.get('/painel/relatorios', { periodo: value }, { preserveScroll: true, preserveState: true, replace: true })
}

function change(current, previous, inverse = false) {
    if (!previous) {
        return { text: current ? `sem movimento em ${props.report.previous_label}` : '', tone: 'muted' }
    }

    const percent = Math.round(((current - previous) / previous) * 100)

    if (percent === 0) {
        return { text: `igual a ${props.report.previous_label}`, tone: 'muted' }
    }

    const up = percent > 0
    const good = inverse ? !up : up

    return {
        text: `${up ? '▲' : '▼'} ${Math.abs(percent)}% sobre ${props.report.previous_label}`,
        tone: good ? 'good' : 'bad',
    }
}

const cards = computed(() => {
    const summary = props.report.summary
    const previous = props.report.previous

    return [
        {
            key: 'revenue',
            label: 'Faturamento',
            value: money(summary.revenue),
            detail: summary.club_revenue ? `${money(summary.club_revenue)} de mensalidades` : `${plural(summary.concluded, products.value ? ['entregue', 'entregues'] : ['concluído', 'concluídos'])}`,
            change: change(summary.revenue, previous.revenue),
        },
        {
            key: 'appointments',
            label: products.value ? 'Pedidos' : 'Atendimentos',
            value: summary.appointments,
            detail: 'Sem contar os cancelados',
            change: change(summary.appointments, previous.appointments),
        },
        {
            key: 'ticket',
            label: 'Ticket médio',
            value: money(summary.average_ticket),
            detail: `Por ${noun.value[0]} ${products.value ? 'entregue' : 'concluído'}`,
            change: change(summary.average_ticket, previous.average_ticket),
        },
        {
            key: 'cancellations',
            label: 'Cancelamentos',
            value: summary.cancellations,
            detail: `${summary.cancel_rate}% do que foi marcado`,
            change: change(summary.cancellations, previous.cancellations, true),
        },
    ]
})

const toneClass = {
    good: 'text-green-700',
    bad: 'text-red-600',
    muted: 'text-zinc-500',
}

const metric = ref('revenue')
const metrics = computed(() => [
    { key: 'revenue', label: 'Faturamento' },
    { key: 'appointments', label: products.value ? 'Pedidos' : 'Atendimentos' },
    { key: 'cancellations', label: 'Cancelamentos' },
])

const breakdowns = computed(() => [
    { key: 'item', title: products.value ? 'Por produto' : 'Por serviço', rows: props.report.by_item, unit: products.value ? ['unidade', 'unidades'] : noun.value },
    { key: 'professional', title: 'Por profissional', rows: props.report.by_professional, unit: noun.value },
    { key: 'method', title: 'Por forma de pagamento', rows: props.report.by_method, unit: ['pagamento', 'pagamentos'] },
].filter((block) => block.key === 'item' || block.rows.length))

const LIMIT = 5
const expanded = ref({})

function visibleRows(block) {
    return expanded.value[block.key] ? block.rows : block.rows.slice(0, LIMIT)
}

function share(block, row) {
    const total = block.rows.reduce((sum, item) => sum + item.revenue, 0)

    return total > 0 ? Math.round((row.revenue / total) * 100) : 0
}

const exportPeriod = ref(props.exportPeriods[1]?.value || props.exportPeriods[0]?.value || '')
const selectedExport = computed(() => props.exportPeriods.find((option) => option.value === exportPeriod.value))
</script>

<template>
    <Head title="Relatórios" />

    <PanelLayout title="Relatórios" subtitle="Quanto entrou, de onde veio e como foi o período">
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <HorizontalScroll class="w-fit max-w-full" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                    <button
                        v-for="option in report.options"
                        :key="option.value"
                        type="button"
                        :data-active="report.period === option.value"
                        :aria-pressed="report.period === option.value"
                        @click="choosePeriod(option.value)"
                        class="shrink-0 whitespace-nowrap px-4 py-1.5 text-sm font-semibold rounded-full transition-all"
                        :class="report.period === option.value ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                    >
                        {{ option.label }}
                    </button>
                </HorizontalScroll>
                <p class="text-xs text-zinc-500 sm:ml-auto" data-report-range>
                    {{ report.from_label === report.to_label ? report.from_label : `${report.from_label} a ${report.to_label}` }} · comparado com {{ report.previous_label }}
                </p>
            </div>

            <section class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4" aria-label="Resumo do período">
                <div v-for="card in cards" :key="card.key" class="surface-row px-4 sm:px-5 py-4 flex flex-col gap-1" :data-report-card="card.key">
                    <p class="text-xs font-semibold text-zinc-500">{{ card.label }}</p>
                    <p class="text-base min-[360px]:text-xl sm:text-2xl font-bold text-zinc-900 break-words tabular-nums">{{ card.value }}</p>
                    <p class="text-xs text-zinc-500 break-words">{{ card.detail }}</p>
                    <p v-if="card.change.text" class="text-xs font-semibold break-words" :class="toneClass[card.change.tone]">{{ card.change.text }}</p>
                </div>
            </section>

            <p v-if="report.period === 'mes' && report.summary.expected > report.summary.revenue" class="text-sm text-zinc-600 -mt-2" data-report-expected>
                Previsto até o fim do mês: <strong class="text-zinc-800">{{ money(report.summary.expected) }}</strong>, somando o que ainda não foi {{ products ? 'entregue' : 'concluído' }}.
            </p>

            <section v-if="report.series.length" class="surface p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 mb-5">
                    <h2 class="text-sm font-bold text-zinc-800">Dia a dia</h2>
                    <HorizontalScroll class="w-fit max-w-full sm:ml-auto" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                        <button
                            v-for="option in metrics"
                            :key="option.key"
                            type="button"
                            :data-active="metric === option.key"
                            :aria-pressed="metric === option.key"
                            @click="metric = option.key"
                            class="px-3 py-2.5 sm:py-1.5 text-xs font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                            :class="metric === option.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                        >
                            {{ option.label }}
                        </button>
                    </HorizontalScroll>
                </div>
                <BarChart :series="report.series" :metric="metric" />
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <div v-for="block in breakdowns" :key="block.key" class="surface p-5 sm:p-6" :data-breakdown="block.key">
                    <h2 class="text-sm font-bold text-zinc-800">{{ block.title }}</h2>

                    <p v-if="!block.rows.length" class="text-sm text-zinc-500 mt-3">Nada no período.</p>

                    <ul v-else class="mt-3 space-y-3">
                        <li v-for="row in visibleRows(block)" :key="row.label" class="space-y-1.5">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                                <p class="text-sm font-semibold text-zinc-800 break-words min-w-0">{{ row.label }}</p>
                                <p class="text-sm font-bold text-zinc-900 tabular-nums">{{ money(row.revenue) }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <div class="h-1.5 flex-1 rounded-full bg-zinc-100 overflow-hidden" aria-hidden="true">
                                    <div class="h-full rounded-full" :style="{ width: `${share(block, row)}%`, backgroundColor: 'var(--brand)' }" />
                                </div>
                                <p class="text-xs text-zinc-500 whitespace-nowrap tabular-nums">{{ plural(row.count, block.unit) }} · {{ share(block, row) }}%</p>
                            </div>
                        </li>
                    </ul>

                    <button
                        v-if="block.rows.length > LIMIT"
                        type="button"
                        @click="expanded[block.key] = !expanded[block.key]"
                        class="mt-4 px-3 py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50"
                    >
                        {{ expanded[block.key] ? 'Mostrar menos' : `Ver todos (${block.rows.length})` }}
                    </button>
                </div>
            </section>

            <p class="text-xs text-zinc-500">
                Faturamento é o que foi {{ products ? 'entregue' : 'concluído' }} no período mais as mensalidades pagas. A porcentagem de cada linha é a parte dela no faturamento.
            </p>

            <section class="surface p-5 sm:p-6" data-accounting-export>
                <h2 class="text-sm font-bold text-zinc-800">Para a contabilidade</h2>
                <p class="text-sm text-zinc-500 mt-1">Planilha do mês ou do ano e o relatório mensal do MEI, sem nome nem telefone de cliente.</p>

                <div class="mt-4 flex flex-col sm:flex-row sm:items-end gap-3">
                    <div class="sm:w-64">
                        <label for="export-period" class="block text-xs font-semibold text-zinc-500 mb-1">Período</label>
                        <select
                            id="export-period"
                            v-model="exportPeriod"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="option in exportPeriods" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </div>

                    <a :href="`/painel/relatorios/planilha?periodo=${exportPeriod}`" class="inline-flex justify-center px-4 py-2.5 rounded-xl text-sm font-semibold brand-solid" data-export-csv>
                        Baixar planilha
                    </a>

                    <Link
                        v-if="selectedExport?.monthly"
                        :href="`/painel/relatorios/receitas-do-mes?mes=${exportPeriod}`"
                        class="inline-flex justify-center px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                        data-export-monthly
                    >
                        Relatório mensal (MEI)
                    </Link>
                </div>
            </section>
        </div>
    </PanelLayout>
</template>
