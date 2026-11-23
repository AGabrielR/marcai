<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'

defineProps({
    locations: { type: Array, default: () => [] },
})

function toggle(location) {
    router.patch(`/painel/locais/${location.id}/toggle`, {}, { preserveScroll: true })
}

function destroy(location) {
    if (!confirm(`Remover o local "${location.name}"?`)) {
        return
    }

    router.delete(`/painel/locais/${location.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head title="Locais" />

    <PanelLayout title="Locais" subtitle="Onde os atendimentos acontecem">
        <template #actions>
            <Link
                href="/painel/locais/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo local</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div v-if="locations.length" class="space-y-2.5">
            <div
                v-for="location in locations"
                :key="location.id"
                class="flex flex-wrap sm:flex-nowrap items-start sm:items-center gap-x-3 gap-y-2 sm:gap-4 surface-row px-4 sm:px-5 py-4"
            >
                <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl brand-soft flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z" />
                        <circle cx="12" cy="10" r="2.5" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words min-w-0">{{ location.name }}</p>
                        <StatusBadge :label="location.active ? 'Ativo' : 'Inativo'" :color="location.active ? 'green' : 'zinc'" />
                    </div>
                    <p class="text-xs text-zinc-500 break-words mt-0.5">{{ location.address || 'Sem endereço' }}</p>
                    <p v-if="location.reference" class="text-xs text-zinc-600 break-words">{{ location.reference }}</p>
                </div>

                <div class="hidden lg:flex flex-col items-end shrink-0 mr-2">
                    <p class="text-sm font-bold text-zinc-700">{{ location.appointments_count }}</p>
                    <p class="text-xs text-zinc-600">agendamentos</p>
                </div>

                <div class="w-full sm:w-auto flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                    <button
                        type="button"
                        @click="toggle(location)"
                        :title="location.active ? 'Inativar local' : 'Ativar local'"
                        class="p-2 rounded-lg text-zinc-500 brand-hover transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                        </svg>
                    </button>
                    <Link
                        :href="`/painel/locais/${location.id}/editar`"
                        title="Editar local"
                        class="p-2 rounded-lg text-zinc-500 brand-hover transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                        </svg>
                    </Link>
                    <button
                        type="button"
                        @click="destroy(location)"
                        title="Remover local"
                        class="p-2 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50 transition-colors"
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
            title="Nenhum local cadastrado"
            description="Sem locais, o agendamento não pergunta onde será o atendimento."
        >
            <template #action>
                <Link
                    href="/painel/locais/novo"
                    class="inline-flex items-center gap-2 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
                >
                    Criar Primeiro Local
                </Link>
            </template>
        </EmptyState>
    </PanelLayout>
</template>
