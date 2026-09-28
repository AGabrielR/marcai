<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import MetricCard from '@/Components/MetricCard.vue'
import EnpsCard from '@/Components/EnpsCard.vue'
import BarChart from '@/Components/BarChart.vue'
import { formatMoney as money } from '@/format'

defineProps({
    report: { type: Object, required: true },
    reviews: { type: Object, required: true },
})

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
