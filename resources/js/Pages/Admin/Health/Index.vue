<script setup>
import HorizontalScroll from '@/Components/HorizontalScroll.vue'
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'

const props = defineProps({
    day: { type: Array, required: true },
    week: { type: Array, required: true },
    failedJobs: { type: Array, required: true },
    failedJobsCount: { type: Number, required: true },
    retentionDays: { type: Number, required: true },
    deploy: { type: Object, default: null },
})

const requesting = ref(false)

function requestDeploy() {
    if (!confirm('Publicar agora o que está esperando? O site pode oscilar por alguns segundos durante a troca.')) {
        return
    }

    requesting.value = true
    router.post('/admin/saude/publicar', {}, { preserveScroll: true, onFinish: () => { requesting.value = false } })
}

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
        <section v-if="deploy" class="surface p-4 sm:p-6 mb-6 space-y-4" data-deploy-card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-base font-bold text-zinc-800">Atualização do sistema</h2>
                    <p class="text-sm text-zinc-500 mt-0.5">O que chega no main é publicado sozinho às {{ deploy.window }}.</p>
                </div>
                <button
                    type="button"
                    @click="requestDeploy"
                    :disabled="requesting || Boolean(deploy.request)"
                    class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold disabled:opacity-60"
                    data-deploy-now
                >
                    {{ deploy.request ? 'Pedido enviado' : 'Publicar agora' }}
                </button>
            </div>

            <p v-if="deploy.request" class="rounded-xl bg-teal-50 px-4 py-3 text-sm text-teal-800" data-deploy-request>
                {{ deploy.request.by }} pediu para publicar em {{ deploy.request.at }}. O servidor confere a cada 2 minutos; o aviso chega no Telegram.
            </p>

            <div v-if="deploy.known" class="grid gap-3 sm:grid-cols-2">
                <div class="surface-quiet rounded-2xl px-4 py-3">
                    <p class="text-xs font-semibold text-zinc-500">No ar</p>
                    <p class="text-sm font-semibold text-zinc-800 mt-1 break-words">
                        <span class="font-mono text-xs text-zinc-500">{{ deploy.deployed?.sha }}</span> {{ deploy.deployed?.subject }}
                    </p>
                    <p v-if="deploy.deployed_at" class="text-xs text-zinc-500 mt-1">Publicado em {{ deploy.deployed_at }}</p>
                </div>
                <div class="surface-quiet rounded-2xl px-4 py-3">
                    <p class="text-xs font-semibold text-zinc-500">Esperando a janela da noite</p>
                    <p v-if="!deploy.pending.length" class="text-sm text-zinc-600 mt-1">Nada esperando.</p>
                    <ul v-else class="mt-1 space-y-1">
                        <li v-for="item in deploy.pending" :key="item.sha" class="text-sm text-zinc-700 break-words">
                            <span class="font-mono text-xs text-zinc-500">{{ item.sha }}</span> {{ item.subject }}
                        </li>
                    </ul>
                </div>
            </div>
            <p v-else class="text-sm text-zinc-500">O servidor ainda não informou a situação. Ela aparece depois da próxima conferência, em até 2 minutos.</p>
            <p v-if="deploy.checked_at" class="text-xs text-zinc-400">Conferido em {{ deploy.checked_at }}.</p>
        </section>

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
                    <span v-if="report.device">{{ report.device }}</span>
                    <span v-if="report.translated" class="text-amber-600">traduzida</span>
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
