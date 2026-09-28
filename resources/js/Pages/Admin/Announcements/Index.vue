<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'

defineProps({
    announcements: { type: Array, default: () => [] },
})

function destroy(announcement) {
    if (!confirm(`Remover "${announcement.title}"? Ele some do sino de quem recebeu.`)) {
        return
    }

    router.delete(`/admin/comunicados/${announcement.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head title="Comunicados" />

    <AdminLayout title="Comunicados" subtitle="Novidades do sistema para quem usa o painel">
        <template #actions>
            <Link
                href="/admin/comunicados/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo comunicado</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div v-if="announcements.length" class="space-y-2.5">
            <div
                v-for="announcement in announcements"
                :key="announcement.id"
                class="surface-row px-4 sm:px-5 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4"
            >
                <Link
                    :href="`/admin/comunicados/${announcement.id}`"
                    class="min-w-0 flex-1 rounded-xl -m-1 p-1 hover:bg-zinc-50 transition-colors"
                >
                    <div class="flex items-center gap-2 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words min-w-0">{{ announcement.title }}</p>
                        <StatusBadge v-if="announcement.highlight" label="Destaque" color="teal" />
                    </div>
                    <p class="text-sm text-zinc-500 truncate" :title="announcement.excerpt" data-truncate-ok>{{ announcement.excerpt }}</p>
                    <p class="text-xs text-zinc-400 mt-0.5">
                        {{ announcement.audience }}<span v-if="announcement.mode"> · só {{ announcement.mode.toLowerCase() }}</span>
                        · {{ announcement.published_at }}
                        <span v-if="announcement.attachments_count"> · {{ announcement.attachments_count === 1 ? '1 imagem' : `${announcement.attachments_count} imagens` }}</span>
                    </p>
                </Link>

                <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 border-t sm:border-t-0 border-zinc-100 pt-3 sm:pt-0">
                    <p class="text-sm font-semibold text-zinc-700">
                        Lido por {{ announcement.read }} de {{ announcement.recipients }}
                    </p>
                    <button
                        type="button"
                        @click="destroy(announcement)"
                        title="Remover comunicado"
                        class="p-2 rounded-lg text-zinc-400 hover:text-red-500 hover:bg-red-50 transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhum comunicado enviado"
            description="Divulgue novidades do sistema: o comunicado chega no sino de cada painel e, com o aviso ligado, no celular."
        >
            <template #action>
                <Link
                    href="/admin/comunicados/novo"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors"
                >
                    Escrever o Primeiro
                </Link>
            </template>
        </EmptyState>
    </AdminLayout>
</template>
