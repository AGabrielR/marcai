<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import MetricCard from '@/Components/MetricCard.vue'
import EnpsCard from '@/Components/EnpsCard.vue'
import BarChart from '@/Components/BarChart.vue'
import { formatMoney as money } from '@/format'
import { readableOn } from '@/contrast'

defineProps({
    report: { type: Object, required: true },
    reviews: { type: Object, required: true },
})

const metric = ref('appointments')
const period = ref('monthly')

const metrics = [
    { key: 'appointments', label: 'Atendimentos' },
    { key: 'cancellations', label: 'Cancelamentos' },
    { key: 'revenue', label: 'Faturamento' },
]

const periods = [
    { key: 'daily', label: 'Hoje' },
    { key: 'weekly', label: '7 dias' },
    { key: 'monthly', label: 'Mês' },
]

</script>

<template>
    <Head title="Relatórios" />

    <AdminLayout title="Relatórios" subtitle="Desempenho da plataforma e de cada cliente">
        <div class="space-y-6">
            <section v-for="item in report.periods" :key="item.key">
                <div class="flex items-baseline justify-between gap-3 mb-3">
                    <h2 class="text-sm font-bold text-zinc-700">{{ item.label }}</h2>
                    <p class="text-xs text-zinc-600">{{ item.from_label }} → {{ item.to_label }}</p>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                    <MetricCard label="Atendimentos" :value="item.appointments" />
                    <MetricCard label="Cancelamentos" :value="item.cancellations" tone="red" />
                    <MetricCard label="Faturamento" :value="money(item.revenue)" tone="green" hint="Concluídos" />
                    <MetricCard label="Previsto" :value="money(item.expected)" hint="Agendados e confirmados" />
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
                            class="px-3 py-2.5 sm:py-1.5 text-xs font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                            :class="metric === option.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                        >
                            {{ option.label }}
                        </button>
                    </HorizontalScroll>
                </div>

                <BarChart :series="report.daily_series" :metric="metric" />
            </section>

            <section>
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 mb-3">
                    <h2 class="text-sm font-bold text-zinc-700">Por cliente</h2>

                    <div class="flex gap-1 surface-quiet p-1 rounded-full w-fit sm:ml-auto">
                        <button
                            v-for="option in periods"
                            :key="option.key"
                            type="button"
                            @click="period = option.key"
                            class="px-3 py-2.5 sm:py-1.5 text-xs font-semibold rounded-full transition-all"
                            :class="period === option.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </div>

                <div class="space-y-2.5">
                    <Link
                        v-for="tenant in report.by_tenant"
                        :key="tenant.id"
                        :href="`/admin/tenants/${tenant.id}/edit`"
                        class="block surface-row px-4 sm:px-5 py-4"
                    >
                        <div class="flex items-center gap-4">
                            <div
                                v-if="!tenant.logo_url"
                                class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                                :style="{ backgroundColor: tenant.primary_color, color: readableOn(tenant.primary_color) }"
                            >
                                {{ tenant.name.charAt(0).toUpperCase() }}
                            </div>
                            <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-10 h-10 rounded-xl object-cover shrink-0" />

                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-zinc-800 text-sm break-words">{{ tenant.name }}</p>
                                <p class="text-xs text-zinc-600">{{ tenant.active ? 'Ativo' : 'Inativo' }}</p>
                            </div>

                            <div class="hidden sm:grid grid-cols-3 gap-6 text-right shrink-0">
                                <div>
                                    <p class="text-sm font-bold text-zinc-700">{{ tenant[period].appointments }}</p>
                                    <p class="text-[11px] text-zinc-600">atendimentos</p>
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-red-500">{{ tenant[period].cancellations }}</p>
                                    <p class="text-[11px] text-zinc-600">cancelados</p>
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-green-600">{{ money(tenant[period].revenue) }}</p>
                                    <p class="text-[11px] text-zinc-600">faturamento</p>
                                </div>
                            </div>
                        </div>

                        <div class="sm:hidden grid grid-cols-2 min-[360px]:grid-cols-3 gap-2 mt-3 pt-3 border-t border-zinc-100 text-center">
                            <div>
                                <p class="text-sm font-bold text-zinc-700">{{ tenant[period].appointments }}</p>
                                <p class="text-[11px] text-zinc-600">atend.</p>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-red-500">{{ tenant[period].cancellations }}</p>
                                <p class="text-[11px] text-zinc-600">cancel.</p>
                            </div>
                            <div class="col-span-2 min-[360px]:col-span-1">
                                <p class="text-sm font-bold text-green-600">{{ money(tenant[period].revenue) }}</p>
                                <p class="text-[11px] text-zinc-600">fatur.</p>
                            </div>
                        </div>
                    </Link>
                </div>
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                <EnpsCard title="Avaliações de quem agenda" :summary="reviews.customers" :aspects="reviews.customers.aspects" />
                <EnpsCard title="Avaliações dos clientes da plataforma" :summary="reviews.tenants" :aspects="reviews.tenants.aspects" />
            </section>

            <section>
                <h2 class="text-sm font-bold text-zinc-700 mb-3">eNPS por cliente</h2>

                <div class="space-y-2.5">
                    <div
                        v-for="tenant in reviews.by_tenant"
                        :key="tenant.id"
                        class="flex items-center gap-4 surface-row px-4 sm:px-5 py-4"
                    >
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0"
                            :style="{ backgroundColor: tenant.primary_color, color: readableOn(tenant.primary_color) }"
                        >
                            {{ tenant.name.charAt(0).toUpperCase() }}
                        </div>

                        <p class="font-semibold text-zinc-800 text-sm break-words flex-1 min-w-0">{{ tenant.name }}</p>

                        <div class="flex gap-6 text-right shrink-0">
                            <div>
                                <p class="text-sm font-bold text-zinc-700">{{ tenant.customers.enps ?? '—' }}</p>
                                <p class="text-[11px] text-zinc-600">clientes finais</p>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-zinc-700">{{ tenant.own.enps ?? '—' }}</p>
                                <p class="text-[11px] text-zinc-600">o próprio cliente</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
