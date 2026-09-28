<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { readableOn } from '@/contrast'

defineProps({
    professionals: { type: Array, default: () => [] },
    enabled: { type: Boolean, default: false },
})

function toggle(professional) {
    router.patch(`/painel/profissionais/${professional.id}/toggle`, {}, { preserveScroll: true })
}

function destroy(professional) {
    if (!confirm(`Remover o profissional "${professional.name}"?`)) {
        return
    }

    router.delete(`/painel/profissionais/${professional.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head title="Profissionais" />

    <PanelLayout title="Profissionais" subtitle="Quem atende, cada um com sua agenda">
        <template #actions>
            <Link
                href="/painel/profissionais/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo profissional</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div v-if="!enabled && professionals.length" class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4">
            <p class="text-sm font-semibold text-amber-800">Agenda por profissional está desligada</p>
            <p class="text-xs text-amber-700 mt-1">
                Ligue em Configurações → Agendamento para que cada profissional tenha a própria agenda
                e apareça para quem agenda.
            </p>
        </div>

        <div v-if="professionals.length" class="space-y-2.5">
            <div
                v-for="professional in professionals"
                :key="professional.id"
                class="surface-row px-4 sm:px-5 py-4"
            >
                <div class="flex flex-wrap sm:flex-nowrap items-start sm:items-center gap-x-4 gap-y-2">
                    <div
                        class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl flex items-center justify-center font-bold shrink-0"
                        :style="{ backgroundColor: professional.color, color: readableOn(professional.color) }"
                    >
                        {{ professional.name.charAt(0).toUpperCase() }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                            <p class="font-semibold text-zinc-800 break-words min-w-0">{{ professional.name }}</p>
                            <StatusBadge :label="professional.active ? 'Ativo' : 'Inativo'" :color="professional.active ? 'green' : 'zinc'" />
                        </div>
                        <p class="text-xs text-zinc-500 break-words mt-0.5">{{ professional.role || 'Sem função' }}</p>
                        <p class="text-xs text-zinc-400 break-words">
                            {{ professional.locations?.length ? professional.locations.join(', ') : 'Todas as unidades' }}
                        </p>
                        <p class="text-xs text-zinc-400 mt-1 sm:hidden">{{ professional.appointments_count }} agendamentos</p>
                    </div>

                    <div class="hidden sm:flex flex-col items-end shrink-0 mr-2">
                        <p class="text-sm font-bold text-zinc-700">{{ professional.appointments_count }}</p>
                        <p class="text-xs text-zinc-400">agendamentos</p>
                    </div>

                    <div class="w-full sm:w-auto flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <button
                            type="button"
                            @click="toggle(professional)"
                            :title="professional.active ? 'Inativar' : 'Ativar'"
                            class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                            </svg>
                        </button>
                        <Link
                            :href="`/painel/profissionais/${professional.id}/editar`"
                            title="Editar"
                            class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                            </svg>
                        </Link>
                        <button
                            type="button"
                            @click="destroy(professional)"
                            title="Remover"
                            class="p-2 rounded-lg text-zinc-400 hover:text-red-500 hover:bg-red-50 transition-colors"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhum profissional cadastrado"
            description="Cadastre a equipe para que cada pessoa tenha a própria agenda."
        >
            <template #action>
                <Link
                    href="/painel/profissionais/novo"
                    class="inline-flex items-center gap-2 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
                >
                    Criar Primeiro Profissional
                </Link>
            </template>
        </EmptyState>
    </PanelLayout>
</template>
