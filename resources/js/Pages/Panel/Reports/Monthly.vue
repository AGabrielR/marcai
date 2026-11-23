<script setup>
import { computed, ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import { formatMoney as money } from '@/format'

const props = defineProps({
    report: { type: Object, required: true },
})

const productsAre = ref('made')

const sections = computed(() => [
    {
        key: 'resale',
        title: 'I – Revenda de mercadorias (comércio)',
        total: props.report.sells_products && productsAre.value === 'resold' ? props.report.products : 0,
        totalLabel: 'Total das receitas com revenda de mercadorias (I)',
    },
    {
        key: 'industry',
        title: 'II – Venda de produtos industrializados (indústria)',
        total: props.report.sells_products && productsAre.value === 'made' ? props.report.products : 0,
        totalLabel: 'Total das receitas com venda de produtos industrializados (II)',
    },
    {
        key: 'services',
        title: 'III – Prestação de serviços',
        total: props.report.services,
        totalLabel: 'Total das receitas com prestação de serviços (III)',
    },
])

function print() {
    window.print()
}
</script>

<template>
    <Head :title="`Receitas de ${report.month_label}`" />

    <PanelLayout title="Relatório mensal das receitas" :subtitle="report.month_label">
        <template #actions>
            <button type="button" @click="print" class="px-4 py-2 rounded-xl text-sm font-semibold brand-solid" data-print-report>
                Salvar em PDF
            </button>
        </template>

        <div class="max-w-3xl space-y-4">
            <div class="surface p-4 sm:p-5 space-y-3 print:hidden">
                <p class="text-sm text-zinc-600">
                    No modelo que o MEI preenche todo mês e guarda. O Marcaí soma o que entrou: atendimentos concluídos no mês e mensalidades pagas no mês.
                    As linhas de "com" e "sem documento fiscal" ficam para você preencher, porque o sistema não emite nota.
                </p>
                <div v-if="report.sells_products" class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-zinc-600">Os seus produtos são</span>
                    <button
                        type="button"
                        @click="productsAre = 'made'"
                        class="px-3 py-1.5 rounded-full text-sm font-semibold"
                        :class="productsAre === 'made' ? 'brand-solid' : 'bg-white border border-zinc-300 text-zinc-600'"
                    >
                        Feitos por você
                    </button>
                    <button
                        type="button"
                        @click="productsAre = 'resold'"
                        class="px-3 py-1.5 rounded-full text-sm font-semibold"
                        :class="productsAre === 'resold' ? 'brand-solid' : 'bg-white border border-zinc-300 text-zinc-600'"
                    >
                        Comprados para revender
                    </button>
                </div>
                <Link href="/painel/relatorios" class="inline-block px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">Voltar</Link>
            </div>

            <article id="monthly-report" class="surface p-5 sm:p-8 theme-static bg-white text-zinc-900 space-y-5" data-monthly-report>
                <header class="space-y-1">
                    <h2 class="text-base sm:text-lg font-bold uppercase tracking-wide break-words">Relatório mensal das receitas brutas</h2>
                    <p class="text-sm break-words">Período de apuração: <strong>{{ report.month_label }}</strong></p>
                    <p class="text-sm break-words">Negócio: <strong>{{ report.business }}</strong></p>
                    <p class="text-sm">CNPJ: ______________________________</p>
                    <p class="text-sm">Empreendedor individual: ______________________________</p>
                </header>

                <section v-for="section in sections" :key="section.key" class="space-y-1.5 text-sm">
                    <h3 class="font-bold break-words">{{ section.title }}</h3>
                    <div class="flex flex-wrap justify-between gap-x-4">
                        <span class="min-w-0 break-words">Receita com dispensa de emissão de documento fiscal</span>
                        <span>R$ ____________</span>
                    </div>
                    <div class="flex flex-wrap justify-between gap-x-4">
                        <span class="min-w-0 break-words">Receita com documento fiscal emitido</span>
                        <span>R$ ____________</span>
                    </div>
                    <div class="flex flex-wrap justify-between gap-x-4 font-semibold">
                        <span class="min-w-0 break-words">{{ section.totalLabel }}</span>
                        <span class="tabular-nums">{{ money(section.total) }}</span>
                    </div>
                </section>

                <div class="flex flex-wrap justify-between gap-x-4 text-sm font-bold pt-3 border-t border-zinc-300">
                    <span class="min-w-0 break-words">IV – Total geral das receitas brutas no mês (I + II + III)</span>
                    <span class="tabular-nums" data-monthly-total>{{ money(report.total) }}</span>
                </div>

                <div class="text-sm space-y-6 pt-2">
                    <p>Local e data: ______________________________</p>
                    <p>Assinatura do empresário: ______________________________</p>
                </div>

                <p class="text-xs text-zinc-600">
                    Encontram-se anexados a este relatório os documentos fiscais comprobatórios das entradas de mercadorias e serviços tomados
                    referentes ao período e as notas fiscais relativas às operações ou prestações realizadas eventualmente emitidas.
                </p>

                <section class="pt-4 border-t border-dashed border-zinc-300 text-xs text-zinc-600 space-y-1.5">
                    <p class="font-semibold text-zinc-700">Apoio do Marcaí (não faz parte do modelo)</p>
                    <p>{{ report.count }} {{ report.sells_products ? 'pedidos entregues' : 'atendimentos concluídos' }}<template v-if="report.subscriptions"> e {{ money(report.subscriptions) }} em mensalidades de assinatura</template>.</p>
                    <div v-for="row in report.by_method" :key="row.method" class="flex flex-wrap justify-between gap-x-4">
                        <span class="break-words">{{ row.method }} ({{ row.count }})</span>
                        <span class="tabular-nums">{{ money(row.amount) }}</span>
                    </div>
                </section>
            </article>
        </div>
    </PanelLayout>
</template>

<style>
@media print {
    @page {
        size: A4;
        margin: 16mm;
    }

    body * {
        visibility: hidden !important;
    }

    #monthly-report,
    #monthly-report * {
        visibility: visible !important;
    }

    #monthly-report {
        position: absolute;
        inset: 0 auto auto 0;
        width: 100%;
        box-shadow: none !important;
        padding: 0 !important;
    }
}
</style>
