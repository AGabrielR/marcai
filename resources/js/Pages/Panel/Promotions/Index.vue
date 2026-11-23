<script setup>
import { computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { formatMoney } from '@/format'

defineProps({
    promotions: { type: Array, default: () => [] },
})

const page = usePage()
const catalogLabel = computed(() => (page.props.tenant?.labels?.catalog || 'Serviços').toLowerCase())

function toggle(promotion) {
    router.patch(`/painel/promocoes/${promotion.id}/toggle`, {}, { preserveScroll: true })
}

function destroy(promotion) {
    if (!confirm(`Remover a promoção "${promotion.name}"? Quem já agendou com ela mantém o desconto.`)) {
        return
    }

    router.delete(`/painel/promocoes/${promotion.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head title="Promoções" />

    <PanelLayout title="Promoções" subtitle="Descontos por período, automáticos ou com cupom">
        <template #actions>
            <Link href="/painel/promocoes/nova" class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors">
                <span class="hidden sm:inline">Nova promoção</span>
                <span class="sm:hidden">Nova</span>
            </Link>
        </template>

        <div v-if="promotions.length" class="space-y-2.5">
            <div
                v-for="promotion in promotions"
                :key="promotion.id"
                class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4 surface-row px-4 sm:px-5 py-4"
                data-promotion
            >
                <div class="min-w-12 h-12 px-2.5 rounded-xl brand-soft flex items-center justify-center shrink-0 self-start sm:self-center font-bold text-sm whitespace-nowrap">
                    {{ promotion.label }}
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words min-w-0">{{ promotion.name }}</p>
                        <StatusBadge :label="promotion.status.label" :color="promotion.status.color" />
                        <span v-if="promotion.code" class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-zinc-100 text-zinc-600">{{ promotion.code }}</span>
                    </div>
                    <p class="text-sm text-zinc-600 mt-0.5 break-words">{{ promotion.applies_label }} · {{ promotion.period }}</p>
                    <p class="text-xs text-zinc-500 mt-0.5 break-words">
                        {{ promotion.services.length ? promotion.services.map((service) => service.name).join(', ') : `Todos os ${catalogLabel}` }}
                        <template v-if="promotion.max_uses"> · limite de {{ promotion.max_uses }} usos</template>
                    </p>
                </div>

                <div class="flex sm:flex-col gap-4 sm:gap-0 sm:items-end shrink-0 sm:mr-2">
                    <p class="text-sm font-bold text-zinc-700">{{ promotion.uses }} {{ promotion.uses === 1 ? 'uso' : 'usos' }}</p>
                    <p class="text-xs text-zinc-600">{{ formatMoney(promotion.revenue) }} com {{ formatMoney(promotion.discount_given) }} de desconto</p>
                </div>

                <div class="flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                    <button type="button" @click="toggle(promotion)" :title="promotion.active ? 'Desativar promoção' : 'Ativar promoção'" class="p-2 rounded-lg text-zinc-500 brand-hover transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                        </svg>
                    </button>
                    <Link :href="`/painel/promocoes/${promotion.id}/editar`" title="Editar promoção" class="p-2 rounded-lg text-zinc-500 brand-hover transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                        </svg>
                    </Link>
                    <button type="button" @click="destroy(promotion)" title="Remover promoção" class="p-2 rounded-lg text-zinc-500 hover:text-red-500 hover:bg-red-50 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m2 0v12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V7" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <EmptyState
            v-else
            title="Nenhuma promoção ainda"
            description="Crie um desconto para uma data especial: Dia das Mães, Black Friday, Natal. Pode ser automático ou com cupom."
        >
            <template #action>
                <Link href="/painel/promocoes/nova" class="inline-flex items-center gap-2 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors">
                    Criar a primeira promoção
                </Link>
            </template>
        </EmptyState>
    </PanelLayout>
</template>
