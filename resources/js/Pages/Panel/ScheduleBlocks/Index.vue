<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'

defineProps({
    blocks: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
})

function formatDate(value) {
    const [year, month, day] = value.split('-')

    return `${day}/${month}/${year}`
}

function period(block) {
    if (block.starts_on === block.ends_on) {
        return formatDate(block.starts_on)
    }

    return `${formatDate(block.starts_on)} a ${formatDate(block.ends_on)}`
}

function window(block) {
    return block.all_day ? 'Dia inteiro' : `das ${block.starts_at} às ${block.ends_at}`
}

function scope(block) {
    const parts = []

    if (block.location) {
        parts.push(block.location)
    }

    if (block.professional) {
        parts.push(block.professional)
    }

    return parts.length ? parts.join(' · ') : 'Todo o negócio'
}

function destroy(block) {
    if (!confirm('Reabrir este período? Os horários voltam a ficar disponíveis.')) {
        return
    }

    router.delete(`/painel/bloqueios/${block.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head title="Férias e bloqueios" />

    <PanelLayout title="Férias e bloqueios" subtitle="Dias e horários em que você não vai atender">
        <template #actions>
            <Link
                href="/painel/bloqueios/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-white text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Fechar um período</span>
                <span class="sm:hidden">Fechar</span>
            </Link>
        </template>

        <div v-if="summary.pending_conflicts" class="surface p-4 sm:p-5 mb-5 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-sm font-bold text-zinc-800">
                    {{ summary.pending_conflicts }} agendamento(s) caem em período fechado
                </p>
                <p class="text-xs text-zinc-500 mt-0.5">
                    Eles continuam na agenda até você remarcar ou cancelar. Abra o período abaixo para resolver.
                </p>
            </div>
        </div>

        <div v-if="blocks.length" class="space-y-2.5">
            <div v-for="block in blocks" :key="block.id" class="surface-row px-4 sm:px-5 py-4">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <p class="font-semibold text-zinc-800">{{ block.reason || 'Fechado' }}</p>
                            <span
                                v-if="block.conflicts_count"
                                class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700"
                            >
                                {{ block.conflicts_count }} para remarcar
                            </span>
                            <span v-else class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-50 text-green-700">
                                Sem conflito
                            </span>
                        </div>
                        <p class="text-xs text-zinc-500 mt-0.5">
                            {{ period(block) }} · {{ window(block) }}
                            <span v-if="block.days > 1"> · {{ block.days }} dias</span>
                        </p>
                        <p class="text-xs text-zinc-400 mt-0.5">{{ scope(block) }}</p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 pt-3 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                        <Link
                            :href="`/painel/bloqueios/${block.id}`"
                            class="px-3.5 py-2 rounded-xl border border-zinc-300 text-sm font-semibold text-zinc-600 brand-hover transition-colors"
                        >
                            Ver agendamentos
                        </Link>
                        <Link
                            :href="`/painel/bloqueios/${block.id}/editar`"
                            title="Editar período"
                            class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5m-1.5-9.5a2.1 2.1 0 0 1 3 3L12 16l-4 1 1-4Z" />
                            </svg>
                        </Link>
                        <button
                            type="button"
                            @click="destroy(block)"
                            title="Reabrir período"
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
            title="Nenhum período fechado"
            description="Cadastre aqui as férias, o feriado ou o dia em que você vai fechar mais cedo. Os horários somem da página pública na hora."
        >
            <template #action>
                <Link
                    href="/painel/bloqueios/novo"
                    class="inline-flex items-center gap-2 mt-5 px-5 py-2.5 brand-solid text-white text-sm font-semibold rounded-xl transition-colors"
                >
                    Fechar um período
                </Link>
            </template>
        </EmptyState>
    </PanelLayout>
</template>
