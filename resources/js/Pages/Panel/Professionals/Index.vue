<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import RowAction from '@/Components/RowAction.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import Avatar from '@/Components/Avatar.vue'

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
                    <Avatar :name="professional.name" :photo="professional.photo_url" :color="professional.color" size-class="w-11 h-11 sm:w-12 sm:h-12" rounded-class="rounded-xl" text-class="text-base" />

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                            <p class="font-semibold text-zinc-800 break-words min-w-0">{{ professional.name }}</p>
                            <StatusBadge :label="professional.active ? 'Ativo' : 'Inativo'" :color="professional.active ? 'green' : 'zinc'" />
                        </div>
                        <p class="text-xs text-zinc-500 break-words mt-0.5">{{ professional.role || 'Sem função' }}</p>
                        <p class="text-xs text-zinc-600 break-words">
                            {{ professional.locations?.length ? professional.locations.join(', ') : 'Todas as unidades' }}
                        </p>
                        <p class="text-xs text-zinc-600 mt-1 sm:hidden">{{ professional.appointments_count }} agendamentos</p>
                    </div>

                    <div class="hidden sm:flex flex-col items-end shrink-0 mr-2">
                        <p class="text-sm font-bold text-zinc-700">{{ professional.appointments_count }}</p>
                        <p class="text-xs text-zinc-600">agendamentos</p>
                    </div>

                    <div class="w-full sm:w-auto flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <RowAction kind="power" @click="toggle(professional)" :label="professional.active ? 'Inativar' : 'Ativar'" />
                        <RowAction kind="edit" :href="`/painel/profissionais/${professional.id}/editar`" label="Editar" />
                        <RowAction kind="trash" @click="destroy(professional)" label="Remover" />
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
