<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'

const props = defineProps({
    report: { type: Object, required: true },
})

const form = useForm({})

function resolve() {
    form.post(`/admin/saude/${props.report.id}/resolver`, { preserveScroll: true })
}

const details = [
    ['Origem', 'source_label'],
    ['Onde', 'location'],
    ['Ocorrências', 'occurrences'],
    ['Primeira vez', 'first_seen_at'],
    ['Última vez', 'last_seen_at'],
    ['Reaberto em', 'reopened_at'],
    ['Resolvido em', 'resolved_at'],
    ['Cliente', 'tenant_slug'],
    ['Usuário', 'user_id'],
    ['Papel', 'user_role'],
    ['Aparelho', 'device'],
    ['Tela', 'viewport'],
    ['Página traduzida', 'translated_label'],
    ['Método', 'method'],
    ['URL', 'url'],
    ['Navegador (completo)', 'user_agent'],
]
</script>

<template>
    <Head title="Erro" />

    <AdminLayout :title="report.exception_class.split('\\').pop()" subtitle="Detalhe do grupo de erro">
        <template #actions>
            <button
                v-if="!report.resolved_at"
                type="button"
                @click="resolve"
                :disabled="form.processing"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 bg-teal-600 hover:bg-teal-700 disabled:opacity-60 text-white text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Marcar como resolvido</span>
                <span class="sm:hidden">Resolver</span>
            </button>
        </template>

        <Link href="/admin/saude" class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 mb-4">
            ← Saúde do sistema
        </Link>

        <div class="space-y-4">
            <section class="surface p-5 sm:p-6">
                <p class="text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-2 break-all">{{ report.exception_class }}</p>
                <p class="text-sm text-zinc-700 break-words whitespace-pre-line" data-error-message>{{ report.message }}</p>
            </section>

            <section class="surface p-5 sm:p-6">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3">
                    <template v-for="[label, key] in details" :key="key">
                        <div v-if="report[key] !== null && report[key] !== undefined && report[key] !== ''">
                            <dt class="text-xs font-semibold text-zinc-400">{{ label }}</dt>
                            <dd class="text-sm text-zinc-700 break-all">{{ report[key] }}</dd>
                        </div>
                    </template>
                </dl>
            </section>

            <section v-if="report.trace" class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-700 mb-3">Stack</h2>
                <pre class="text-xs text-zinc-600 overflow-x-auto whitespace-pre surface-quiet rounded-xl p-4">{{ report.trace }}</pre>
            </section>
        </div>
    </AdminLayout>
</template>
