<script setup>
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import BarChart from '@/Components/BarChart.vue'
import MetricCard from '@/Components/MetricCard.vue'

const props = defineProps({
    funnel: { type: Object, required: true },
    periods: { type: Array, default: () => [7, 30, 90] },
})

const percent = (value) => (value === null || value === undefined ? '—' : `${String(value).replace('.', ',')}%`)

const stages = computed(() => [
    { key: 'visits', label: 'Visitas na landing', value: props.funnel.totals.visits },
    { key: 'demo_clicks', label: 'Cliques em apresentação', value: props.funnel.totals.demo_clicks, rate: props.funnel.rates.click, rateLabel: 'das visitas' },
    { key: 'booked', label: 'Apresentações marcadas', value: props.funnel.totals.booked, rate: props.funnel.rates.booking, rateLabel: 'dos cliques' },
    { key: 'pages', label: 'Páginas grátis pedidas', value: props.funnel.totals.pages ?? 0 },
    { key: 'whatsapp_clicks', label: 'Cliques no WhatsApp', value: props.funnel.totals.whatsapp_clicks },
])

function pickPeriod(days) {
    router.get('/admin/acessos', { aba: 'funil', dias: days }, { preserveScroll: true, preserveState: true })
}
</script>

<template>
    <div class="space-y-6" data-funnel>
        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="days in periods"
                :key="days"
                type="button"
                @click="pickPeriod(days)"
                class="px-4 py-2 text-sm font-semibold rounded-xl border transition-colors"
                :class="funnel.days === days ? 'bg-teal-600 text-white border-teal-600' : 'bg-white border-zinc-300 text-zinc-600 hover:bg-zinc-50'"
            >
                {{ days }} dias
            </button>
            <span class="text-xs text-zinc-400">{{ funnel.from_label }} a {{ funnel.to_label }}</span>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            <MetricCard
                v-for="stage in stages"
                :key="stage.key"
                :label="stage.label"
                :value="stage.value"
                :hint="stage.rate !== undefined ? `${percent(stage.rate)} ${stage.rateLabel}` : ''"
            />
        </div>

        <div class="surface p-4 sm:p-5">
            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
                <h3 class="font-semibold text-zinc-800">Visitas por {{ funnel.days > 31 ? 'semana' : 'dia' }}</h3>
                <p class="text-xs text-zinc-500">Conversão geral: {{ percent(funnel.rates.overall) }} das visitas viram apresentação</p>
            </div>
            <BarChart :series="funnel.series" metric="visits" />
        </div>

        <div>
            <h3 class="font-semibold text-zinc-800 mb-3">De onde vieram</h3>

            <div v-if="funnel.sources.length" class="space-y-2">
                <div v-for="source in funnel.sources" :key="source.key" class="surface-row px-4 sm:px-5 py-4" data-funnel-source>
                    <p class="font-semibold text-zinc-800 break-words">{{ source.label }}</p>
                    <div class="mt-2 grid grid-cols-2 sm:grid-cols-5 gap-x-4 gap-y-1 text-sm text-zinc-600">
                        <span>{{ source.visits }} visitas</span>
                        <span>{{ source.demo_clicks }} cliques em apresentação</span>
                        <span>{{ source.booked }} apresentações</span>
                        <span>{{ source.pages ?? 0 }} páginas grátis</span>
                        <span>{{ source.whatsapp_clicks }} no WhatsApp</span>
                    </div>
                </div>
            </div>
            <p v-else class="surface px-5 py-6 text-sm text-zinc-500">Nenhuma visita registrada no período.</p>
        </div>

        <p class="text-xs text-zinc-400 leading-relaxed">
            Só totais por dia e por origem: nada de IP, nome ou aparelho. A mesma pessoa conta uma vez por dia em cada etapa.
            Para saber o que veio do Instagram, use o link <span class="font-semibold text-zinc-500 wrap-anywhere">marcaionline.com.br/?origem=instagram</span> na bio.
        </p>
    </div>
</template>
