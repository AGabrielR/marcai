<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { formatDate } from '@/format'
import { readableOn } from '@/contrast'

defineProps({
    metrics: { type: Object, default: () => ({}) },
    recentAppointments: { type: Array, default: () => [] },
    topTenants: { type: Array, default: () => [] },
    funnel: { type: Object, default: null },
})

const percent = (value) => (value === null || value === undefined ? '—' : `${String(value).replace('.', ',')}%`)

const cards = [
    { key: 'tenants', label: 'Clientes cadastrados', icon: 'M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m10-4.13a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z' },
    { key: 'active', label: 'Clientes ativos', icon: 'm5 13 4 4L19 7' },
    { key: 'inactive', label: 'Clientes inativos', icon: 'M18 12H6' },
    { key: 'appointments_today', label: 'Agendamentos hoje', icon: 'M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z' },
]

</script>

<template>
    <Head title="Visão geral" />

    <AdminLayout title="Visão geral" subtitle="Resumo de todos os clientes da plataforma">
        <template #actions>
            <Link
                href="/admin/tenants/create"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo cliente</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-8">
            <div v-for="card in cards" :key="card.key" class="surface-row px-4 sm:px-5 py-4">
                <div class="w-10 h-10 bg-teal-50 rounded-xl flex items-center justify-center mb-3">
                    <svg class="w-5 h-5 text-teal-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="card.icon" />
                    </svg>
                </div>
                <p class="text-2xl font-bold text-zinc-800">{{ metrics[card.key] ?? 0 }}</p>
                <p class="text-xs text-zinc-500 mt-0.5">{{ card.label }}</p>
            </div>
        </div>

        <Link
            v-if="funnel"
            href="/admin/acessos?aba=funil"
            class="surface-row px-4 sm:px-5 py-4 mb-8 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6 hover:bg-zinc-50 transition-colors"
            data-funnel-card
        >
            <div class="min-w-0 sm:flex-1">
                <p class="font-semibold text-zinc-800">Funil dos últimos 30 dias</p>
                <p class="text-xs text-zinc-500 mt-0.5">Da visita na landing até a apresentação marcada</p>
            </div>
            <div class="grid grid-cols-3 gap-4 sm:gap-8 text-left sm:text-right">
                <div>
                    <p class="text-lg sm:text-xl font-bold text-zinc-800">{{ funnel.totals.visits }}</p>
                    <p class="text-xs text-zinc-500">visitas</p>
                </div>
                <div>
                    <p class="text-lg sm:text-xl font-bold text-zinc-800">{{ funnel.totals.booked }}</p>
                    <p class="text-xs text-zinc-500">marcadas</p>
                </div>
                <div>
                    <p class="text-lg sm:text-xl font-bold text-teal-600">{{ percent(funnel.rates.overall) }}</p>
                    <p class="text-xs text-zinc-500">conversão</p>
                </div>
            </div>
        </Link>

        <div class="grid gap-6 lg:grid-cols-5">
            <section class="lg:col-span-3">
                <h2 class="text-sm font-semibold text-zinc-700 mb-3">Agendamentos recentes</h2>

                <div v-if="recentAppointments.length" class="space-y-2.5">
                    <div
                        v-for="appointment in recentAppointments"
                        :key="appointment.id"
                        class="flex items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                    >
                        <div class="w-11 h-11 rounded-xl bg-zinc-100 flex flex-col items-center justify-center shrink-0">
                            <span class="text-xs font-bold text-zinc-700">{{ appointment.start_time }}</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-zinc-800 text-sm break-words">{{ appointment.customer_name }}</p>
                            <p class="text-xs text-zinc-500 break-words">
                                {{ appointment.tenant }} · {{ appointment.service }} · {{ formatDate(appointment.scheduled_date) }}
                            </p>
                        </div>
                        <StatusBadge :label="appointment.status.label" :color="appointment.status.color" />
                    </div>
                </div>

                <div v-else class="text-center py-14 surface">
                    <p class="text-sm font-semibold text-zinc-700">Nenhum agendamento registrado</p>
                    <p class="text-xs text-zinc-500 mt-1">Assim que um cliente final agendar, ele aparece aqui.</p>
                </div>
            </section>

            <section class="lg:col-span-2">
                <h2 class="text-sm font-semibold text-zinc-700 mb-3">Clientes com mais agendamentos</h2>

                <div v-if="topTenants.length" class="space-y-2.5">
                    <Link
                        v-for="tenant in topTenants"
                        :key="tenant.id"
                        :href="`/admin/tenants/${tenant.id}/edit`"
                        class="flex items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                    >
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
                            <p class="text-xs text-zinc-500">{{ tenant.appointments_count }} agendamentos</p>
                        </div>
                        <StatusBadge
                            :label="tenant.active ? 'Ativo' : 'Inativo'"
                            :color="tenant.active ? 'green' : 'zinc'"
                        />
                    </Link>
                </div>

                <div v-else class="text-center py-14 surface">
                    <p class="text-sm font-semibold text-zinc-700">Nenhum cliente cadastrado</p>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
