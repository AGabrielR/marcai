<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { computed, ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'

const props = defineProps({
    day: { type: Array, required: true },
    week: { type: Array, required: true },
    failedJobs: { type: Array, required: true },
    failedJobsCount: { type: Number, required: true },
    retentionDays: { type: Number, required: true },
})

const period = ref('day')

const tabs = computed(() => [
    { key: 'day', label: 'Últimas 24h', count: props.day.length },
    { key: 'week', label: '7 dias', count: props.week.length },
])

const groups = computed(() => (period.value === 'day' ? props.day : props.week))

function sourceClass(report) {
    return report.source === 2 ? 'bg-emerald-50 text-emerald-700' : 'bg-blue-50 text-blue-700'
}

function shortClass(name) {
    return String(name).split('\\').pop()
}
</script>

<template>
    <Head title="Saúde do sistema" />

    <AdminLayout title="Saúde do sistema" subtitle="Erros do servidor e do navegador, agrupados pela origem">
        <HorizontalScroll class="w-full sm:w-fit mb-6" inner-class="flex gap-1 surface-quiet p-1 rounded-full">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                @click="period = tab.key"
                class="flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-full transition-all whitespace-nowrap shrink-0"
                :class="period === tab.key ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'"
            >
                {{ tab.label }}
                <span
                    class="px-1.5 py-0.5 rounded-md text-xs font-bold"
                    :class="period === tab.key ? 'bg-teal-100 text-teal-700' : 'bg-zinc-200 text-zinc-500'"
                >
                    {{ tab.count }}
                </span>
            </button>
        </HorizontalScroll>

        <div v-if="groups.length" class="space-y-2.5" data-error-groups>
            <Link
                v-for="report in groups"
                :key="report.id"
                :href="`/admin/saude/${report.id}`"
                class="block surface-row px-4 sm:px-5 py-4 hover:bg-zinc-50 transition-colors"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md text-xs font-semibold" :class="sourceClass(report)">
                        {{ report.source_label }}
                    </span>
                    <span class="font-semibold text-zinc-800 text-sm break-all">{{ shortClass(report.exception_class) }}</span>
                    <span v-if="report.resolved_at" class="px-2 py-0.5 rounded-md text-xs font-semibold bg-zinc-100 text-zinc-500">
                        Resolvido
                    </span>
                    <span v-else-if="report.reopened_at" class="px-2 py-0.5 rounded-md text-xs font-semibold bg-teal-100 text-teal-700">
                        Reaberto
                    </span>
                    <span class="ml-auto text-xs font-bold text-zinc-500">{{ report.occurrences }}×</span>
                </div>

                <p class="mt-1.5 text-sm text-zinc-600 break-words line-clamp-2" :title="report.message" data-truncate-ok>{{ report.message }}</p>

                <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-400">
                    <span v-if="report.location" class="break-all">{{ report.location }}</span>
                    <span v-if="report.tenant_slug">{{ report.tenant_slug }}</span>
                    <span>Última: {{ report.last_seen_at }}</span>
                </div>
            </Link>
        </div>

        <EmptyState
            v-else
            :title="period === 'day' ? 'Nenhum erro nas últimas 24h' : 'Nenhum erro nos últimos 7 dias'"
            :description="`Grupos resolvidos ou parados há mais de ${retentionDays} dias são apagados sozinhos.`"
        />

        <section class="mt-10">
            <div class="flex items-baseline justify-between gap-3 mb-3">
                <h2 class="text-sm font-bold text-zinc-700">Jobs que falharam</h2>
                <p class="text-xs text-zinc-400">{{ failedJobsCount }} no total</p>
            </div>

            <div v-if="failedJobs.length" class="space-y-2.5">
                <div v-for="job in failedJobs" :key="job.id" class="surface-row px-4 sm:px-5 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-zinc-800 text-sm break-all">{{ job.name }}</span>
                        <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-zinc-100 text-zinc-500">{{ job.queue }}</span>
                        <span class="ml-auto text-xs text-zinc-400">{{ job.failed_at }}</span>
                    </div>
                    <p class="mt-1.5 text-sm text-zinc-600 break-words">{{ job.error }}</p>
                </div>
            </div>

            <p v-else class="surface px-5 py-6 text-sm text-zinc-500">Nenhum job falhou.</p>
        </section>
    </AdminLayout>
</template>
