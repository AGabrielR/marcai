<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    funnel: { type: Object, required: true },
    periods: { type: Array, default: () => [7, 30, 90] },
})

const COLORS = {
    instagram: '#EC4899',
    facebook: '#3B82F6',
    google: '#F59E0B',
    whatsapp: '#22C55E',
    tiktok: '#18181B',
    youtube: '#EF4444',
    linkedin: '#0EA5E9',
    paginas: '#14B8A6',
    indicacao: '#84CC16',
    prospeccao: '#0D9488',
    direto: '#A1A1AA',
    outros: '#57534E',
}

const colorOf = (key) => COLORS[key] || '#A1A1AA'
const percent = (value) => (value === null || value === undefined ? '—' : `${String(value).replace('.', ',')}%`)
const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`

const steps = computed(() => [
    { key: 'visits', label: 'Visitas na landing', value: props.funnel.totals.visits },
    { key: 'demo_clicks', label: 'Cliques em "marcar apresentação"', value: props.funnel.totals.demo_clicks, rate: props.funnel.rates.click, rateLabel: 'das visitas' },
    { key: 'booked', label: 'Apresentações marcadas', value: props.funnel.totals.booked, rate: props.funnel.rates.booking, rateLabel: 'dos cliques' },
])

const extras = computed(() => [
    { key: 'pages', label: 'Páginas grátis pedidas', value: props.funnel.totals.pages ?? 0 },
    { key: 'whatsapp_clicks', label: 'Cliques no WhatsApp', value: props.funnel.totals.whatsapp_clicks },
])

const chartMax = computed(() => Math.max(1, ...props.funnel.series.map((item) => item.visits || 0)))
const labelEvery = computed(() => Math.max(1, Math.ceil(props.funnel.series.length / 10)))
const chartSources = computed(() => props.funnel.sources.filter((source) => source.visits > 0))

function stack(item) {
    return chartSources.value
        .map((source) => ({ key: source.key, label: source.label, value: item.by_source?.[source.key] || 0 }))
        .filter((part) => part.value > 0)
}

const visitsMax = computed(() => Math.max(1, ...props.funnel.sources.map((source) => source.visits)))
const totalVisits = computed(() => props.funnel.totals.visits || 0)

function others(entry) {
    return [
        entry.demo_clicks ? plural(entry.demo_clicks, 'clique em apresentação', 'cliques em apresentação') : null,
        entry.booked ? plural(entry.booked, 'apresentação marcada', 'apresentações marcadas') : null,
        entry.pages ? plural(entry.pages, 'página grátis', 'páginas grátis') : null,
        entry.whatsapp_clicks ? plural(entry.whatsapp_clicks, 'clique no WhatsApp', 'cliques no WhatsApp') : null,
    ].filter(Boolean)
}

const showAllDays = ref(false)
const days = computed(() => (showAllDays.value ? props.funnel.daily : props.funnel.daily.slice(0, 14)))

function pickPeriod(days) {
    router.get('/admin/acessos', { aba: 'funil', dias: days }, { preserveScroll: true, preserveState: true })
}
</script>

<template>
    <div class="space-y-6" data-funnel>
        <section class="surface p-5 sm:p-6" data-funnel-today>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="font-semibold text-zinc-800">Hoje</h3>
                <p class="text-xs text-zinc-500">Atualiza ao tocar em Atualizar</p>
            </div>

            <div class="mt-3 flex flex-wrap items-end gap-x-6 gap-y-2">
                <p class="text-3xl font-bold text-zinc-800">{{ funnel.today.visits }}</p>
                <p class="text-sm text-zinc-500 pb-1">{{ funnel.today.visits === 1 ? 'visita na landing' : 'visitas na landing' }}</p>
            </div>

            <div v-if="funnel.today.sources.some((source) => source.visits)" class="mt-4 flex flex-wrap gap-2">
                <span
                    v-for="source in funnel.today.sources.filter((item) => item.visits)"
                    :key="source.key"
                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-zinc-100 text-sm text-zinc-700"
                    data-funnel-today-source
                >
                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: colorOf(source.key) }" />
                    {{ source.label }}
                    <span class="font-bold">{{ source.visits }}</span>
                </span>
            </div>
            <p v-else class="mt-3 text-sm text-zinc-500">Ninguém visitou a landing hoje ainda.</p>

            <p v-if="others(funnel.today).length" class="mt-3 text-sm text-zinc-600">{{ others(funnel.today).join(' · ') }}</p>
        </section>

        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="option in periods"
                :key="option"
                type="button"
                @click="pickPeriod(option)"
                class="px-4 py-2 text-sm font-semibold rounded-xl border transition-colors"
                :class="funnel.days === option ? 'bg-teal-600 text-white border-teal-600' : 'bg-white border-zinc-300 text-zinc-600 hover:bg-zinc-50'"
            >
                {{ option }} dias
            </button>
            <span class="text-xs text-zinc-500">{{ funnel.from_label }} a {{ funnel.to_label }}</span>
        </div>

        <section class="grid gap-3 sm:grid-cols-3" data-funnel-steps>
            <div v-for="step in steps" :key="step.key" class="surface p-5">
                <p class="text-3xl font-bold text-zinc-800">{{ step.value }}</p>
                <p class="text-sm text-zinc-600 mt-1">{{ step.label }}</p>
                <p v-if="step.rate !== undefined" class="mt-3 inline-block px-2.5 py-1 rounded-lg text-xs font-semibold bg-teal-100 text-teal-700">
                    {{ percent(step.rate) }} {{ step.rateLabel }}
                </p>
            </div>
        </section>

        <section class="grid gap-3 grid-cols-2">
            <div v-for="extra in extras" :key="extra.key" class="surface px-5 py-4 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <p class="text-2xl font-bold text-zinc-800">{{ extra.value }}</p>
                <p class="text-sm text-zinc-600">{{ extra.label }}</p>
            </div>
        </section>

        <section class="surface p-5 sm:p-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-5">
                <h3 class="font-semibold text-zinc-800">Visitas por {{ funnel.days > 31 ? 'semana' : 'dia' }}</h3>
                <p class="text-xs text-zinc-500">Conversão geral: {{ percent(funnel.rates.overall) }} das visitas viram apresentação</p>
            </div>

            <div class="flex items-end gap-1 sm:gap-1.5 h-40" data-funnel-chart>
                <div v-for="(item, index) in funnel.series" :key="item.date" class="flex-1 flex flex-col items-center gap-1.5 min-w-0 h-full">
                    <div class="w-full flex-1 flex flex-col justify-end" :title="`${item.label_full}: ${plural(item.visits, 'visita', 'visitas')}`">
                        <div
                            v-if="!item.visits"
                            class="w-full h-1 rounded-full bg-zinc-200"
                        />
                        <div
                            v-else
                            class="w-full rounded-t-md overflow-hidden flex flex-col-reverse"
                            :style="{ height: `${Math.max(4, (item.visits / chartMax) * 100)}%` }"
                        >
                            <div
                                v-for="part in stack(item)"
                                :key="part.key"
                                :style="{ flexGrow: part.value, backgroundColor: colorOf(part.key) }"
                                :title="`${part.label}: ${part.value}`"
                            />
                        </div>
                    </div>
                    <span class="h-3 text-[10px] text-zinc-500 leading-none whitespace-nowrap">
                        {{ index % labelEvery === 0 || index === funnel.series.length - 1 ? item.label : '' }}
                    </span>
                </div>
            </div>

            <div v-if="chartSources.length" class="mt-4 flex flex-wrap gap-x-4 gap-y-1.5">
                <span v-for="source in chartSources" :key="source.key" class="inline-flex items-center gap-1.5 text-xs text-zinc-600">
                    <span class="w-2.5 h-2.5 rounded-full" :style="{ backgroundColor: colorOf(source.key) }" />
                    {{ source.label }}
                </span>
            </div>
        </section>

        <section>
            <h3 class="font-semibold text-zinc-800 mb-3">De onde vieram no período</h3>

            <div v-if="funnel.sources.length" class="space-y-2">
                <div v-for="source in funnel.sources" :key="source.key" class="surface-row px-4 sm:px-5 py-4" data-funnel-source>
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <p class="font-semibold text-zinc-800 break-words inline-flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: colorOf(source.key) }" />
                            {{ source.label }}
                        </p>
                        <p class="text-sm text-zinc-600">
                            <span class="font-bold text-zinc-800">{{ plural(source.visits, 'visita', 'visitas') }}</span>
                            <span v-if="totalVisits"> · {{ Math.round((source.visits / totalVisits) * 100) }}%</span>
                        </p>
                    </div>
                    <div class="mt-2.5 h-2 rounded-full bg-zinc-100 overflow-hidden">
                        <div class="h-full rounded-full" :style="{ width: `${(source.visits / visitsMax) * 100}%`, backgroundColor: colorOf(source.key) }" />
                    </div>
                    <p v-if="others(source).length" class="mt-2.5 text-sm text-zinc-600">{{ others(source).join(' · ') }}</p>
                </div>
            </div>
            <p v-else class="surface px-5 py-6 text-sm text-zinc-500">Nenhuma visita registrada no período.</p>
        </section>

        <section>
            <h3 class="font-semibold text-zinc-800 mb-3">Dia a dia</h3>

            <div v-if="funnel.daily.length" class="space-y-2">
                <div v-for="day in days" :key="day.date" class="surface-row px-4 sm:px-5 py-4" data-funnel-day>
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <p class="font-semibold text-zinc-800">{{ day.label }}</p>
                        <p class="text-sm font-bold text-zinc-800">{{ plural(day.visits, 'visita', 'visitas') }}</p>
                    </div>
                    <div v-if="day.sources.some((source) => source.visits)" class="mt-2.5 flex flex-wrap gap-1.5">
                        <span
                            v-for="source in day.sources.filter((item) => item.visits)"
                            :key="source.key"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-zinc-100 text-xs text-zinc-700"
                        >
                            <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: colorOf(source.key) }" />
                            {{ source.label }} <span class="font-bold">{{ source.visits }}</span>
                        </span>
                    </div>
                    <p v-if="others(day).length" class="mt-2 text-sm text-zinc-600">{{ others(day).join(' · ') }}</p>
                </div>

                <button
                    v-if="funnel.daily.length > 14"
                    type="button"
                    @click="showAllDays = !showAllDays"
                    class="px-4 py-2 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                >
                    {{ showAllDays ? 'Mostrar só os 14 últimos dias com movimento' : `Ver todos os ${funnel.daily.length} dias com movimento` }}
                </button>
            </div>
            <p v-else class="surface px-5 py-6 text-sm text-zinc-500">Nenhum movimento no período.</p>
        </section>

        <div class="surface-sunken border-0 px-5 py-4 text-sm text-zinc-600 leading-relaxed space-y-2">
            <p>
                <span class="font-semibold text-zinc-800">Direto</span> é quem abriu o link sem o navegador dizer de onde veio: digitou o endereço,
                usou um favorito ou abriu por um aplicativo que esconde a origem (o WhatsApp e o Instagram costumam fazer isso).
                <span class="font-semibold text-zinc-800">Páginas dos negócios</span> é quem chegou a partir da página de um cliente ou de uma demonstração.
            </p>
            <p>
                Para a origem aparecer certa, use links com <span class="font-semibold wrap-anywhere">?origem=</span>: na bio,
                <span class="font-semibold wrap-anywhere">marcaionline.com.br/?origem=instagram</span>; num status ou grupo,
                <span class="font-semibold wrap-anywhere">?origem=whatsapp</span>.
            </p>
            <p class="text-xs text-zinc-500">Só totais por dia e por origem: nada de IP, nome ou aparelho. A mesma pessoa conta uma vez por dia em cada etapa.</p>
        </div>
    </div>
</template>
