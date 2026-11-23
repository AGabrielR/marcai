<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { computed, ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import MetricCard from '@/Components/MetricCard.vue'
import EnpsCard from '@/Components/EnpsCard.vue'
import BarChart from '@/Components/BarChart.vue'
import { formatMoney as money } from '@/format'

const props = defineProps({
    report: { type: Object, required: true },
    reviews: { type: Object, required: true },
    exportPeriods: { type: Array, default: () => [] },
})

const period = ref(props.exportPeriods[1]?.value || props.exportPeriods[0]?.value || '')
const selectedPeriod = computed(() => props.exportPeriods.find((option) => option.value === period.value))

const metric = ref('appointments')

const metrics = [
    { key: 'appointments', label: 'Atendimentos' },
    { key: 'cancellations', label: 'Cancelamentos' },
    { key: 'revenue', label: 'Faturamento' },
]

</script>

<template>
    <Head title="Relatórios" />

    <PanelLayout title="Relatórios" subtitle="Atendimentos, cancelamentos e faturamento">
        <div class="space-y-6">
            <section v-for="period in report.periods" :key="period.key">
                <div class="flex items-baseline justify-between gap-3 mb-3">
                    <h2 class="text-sm font-bold text-zinc-700">{{ period.label }}</h2>
                    <p class="text-xs text-zinc-400">{{ period.from_label }} → {{ period.to_label }}</p>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                    <MetricCard label="Atendimentos" :value="period.appointments" />
                    <MetricCard label="Cancelamentos" :value="period.cancellations" tone="red" />
                    <MetricCard label="Faturamento" :value="money(period.revenue)" tone="green" hint="Concluídos" />
                    <MetricCard label="Previsto" :value="money(period.expected)" hint="Agendados e confirmados" />
                </div>
            </section>

            <section class="surface p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 mb-5">
                    <h2 class="text-sm font-bold text-zinc-700">Últimos 14 dias</h2>

                    <HorizontalScroll class="w-fit max-w-full sm:ml-auto" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
                        <button
                            v-for="option in metrics"
                            :key="option.key"
                            type="button"
                            @click="metric = option.key"
                            class="px-3 py-1.5 text-xs font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                            :class="metric === option.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                        >
                            {{ option.label }}
                        </button>
                    </HorizontalScroll>
                </div>

                <BarChart :series="report.daily_series" :metric="metric" />
            </section>

            <section class="surface p-5 sm:p-6" data-accounting-export>
                <h2 class="text-sm font-bold text-zinc-700">Para a contabilidade</h2>
                <p class="text-sm text-zinc-500 mt-1">
                    O que entrou no período: atendimentos concluídos e mensalidades pagas, sem nome nem telefone de cliente.
                </p>

                <div class="mt-4 flex flex-col sm:flex-row sm:items-end gap-3">
                    <div class="sm:w-64">
                        <label for="export-period" class="block text-xs font-semibold text-zinc-500 mb-1">Período</label>
                        <select
                            id="export-period"
                            v-model="period"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        >
                            <option v-for="option in exportPeriods" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </div>

                    <a
                        :href="`/painel/relatorios/planilha?periodo=${period}`"
                        class="inline-flex justify-center px-4 py-2.5 rounded-xl text-sm font-semibold brand-solid"
                        data-export-csv
                    >
                        Baixar planilha
                    </a>

                    <Link
                        v-if="selectedPeriod?.monthly"
                        :href="`/painel/relatorios/receitas-do-mes?mes=${period}`"
                        class="inline-flex justify-center px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                        data-export-monthly
                    >
                        Relatório mensal (MEI)
                    </Link>
                </div>

                <p class="text-xs text-zinc-400 mt-3">
                    A planilha abre no Excel. O relatório mensal segue o modelo do MEI e você salva em PDF. Nenhum dos dois substitui a nota fiscal.
                </p>
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <EnpsCard
                    title="Avaliação de quem agendou"
                    :summary="reviews.customers"
                    :aspects="reviews.customers.aspects"
                />
                <EnpsCard
                    title="Sua avaliação do sistema"
                    :summary="reviews.own"
                    :aspects="reviews.own.aspects"
                />
            </section>
        </div>
    </PanelLayout>
</template>
