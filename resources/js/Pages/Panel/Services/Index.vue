<script setup>
import { computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import StatusBadge from '@/Components/StatusBadge.vue'
import { formatPrice } from '@/format'
import { readableOn } from '@/contrast'

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})
const isOrders = computed(() => page.props.tenant?.sells_products === true)

const props = defineProps({
    services: { type: Array, default: () => [] },
    slotInterval: { type: Number, default: 30 },
    assistant: { type: Boolean, default: false },
})

function durationLabel(slots) {
    const total = slots * props.slotInterval
    const hours = Math.floor(total / 60)
    const minutes = total % 60

    if (hours && minutes) {
        return `${hours}h${String(minutes).padStart(2, '0')}`
    }

    return hours ? `${hours}h` : `${minutes} min`
}


function toggle(service) {
    router.patch(`/painel/servicos/${service.id}/toggle`, {}, { preserveScroll: true })
}

function destroy(service) {
    if (!confirm(`Remover o serviço "${service.name}"?`)) {
        return
    }

    router.delete(`/painel/servicos/${service.id}`, { preserveScroll: true })
}
</script>

<template>
    <Head :title="labels.catalog || 'Serviços'" />

    <PanelLayout
        :title="labels.catalog || 'Serviços'"
        :subtitle="isOrders ? 'O que o cliente pode pedir' : `Cada horário da agenda tem ${slotInterval} minutos`"
    >
        <template #actions>
            <Link
                v-if="assistant"
                href="/painel/configurar-com-ia"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50"
                data-setup-assistant-link
            >
                Preencher com IA
            </Link>
            <Link
                href="/painel/servicos/novo"
                class="inline-flex items-center gap-2 px-4 sm:px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
            >
                <span class="hidden sm:inline">Novo {{ (labels.catalog_singular || 'serviço').toLowerCase() }}</span>
                <span class="sm:hidden">Novo</span>
            </Link>
        </template>

        <div v-if="services.length" class="space-y-2.5">
            <div
                v-for="service in services"
                :key="service.id"
                class="flex flex-wrap sm:flex-nowrap items-start sm:items-center gap-x-3 gap-y-2 sm:gap-4 surface-row px-4 sm:px-5 py-4"
            >
                <img
                    v-if="service.image_url"
                    :src="service.image_url"
                    :alt="service.name"
                    loading="lazy"
                    class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover shrink-0"
                />
                <div
                    v-else
                    class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl flex items-center justify-center font-bold shrink-0"
                    :style="{ backgroundColor: service.color, color: readableOn(service.color) }"
                >
                    {{ service.name.charAt(0).toUpperCase() }}
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-x-2 gap-y-1 flex-wrap">
                        <p class="font-semibold text-zinc-800 break-words min-w-0">{{ service.name }}</p>
                        <StatusBadge :label="service.active ? 'Ativo' : 'Inativo'" :color="service.active ? 'green' : 'zinc'" />
                        <span v-if="!isOrders" class="px-2.5 py-1 rounded-full text-xs font-semibold brand-soft whitespace-nowrap">
                            {{ service.slots }}x · {{ durationLabel(service.slots) }}
                        </span>
                        <span v-if="service.capacity" class="px-2.5 py-1 rounded-full text-xs font-semibold bg-zinc-100 text-zinc-600 whitespace-nowrap" data-class-badge>
                            Turma de {{ service.capacity }}
                        </span>
                    </div>
                    <p class="text-xs font-semibold text-zinc-600 mt-0.5">{{ formatPrice(service.price) }}</p>
                    <p v-if="service.description" class="text-xs text-zinc-500 break-words">{{ service.description }}</p>
                </div>

                <div class="hidden lg:flex flex-col items-end shrink-0 mr-2">
                    <p class="text-sm font-bold text-zinc-700">{{ service.appointments_count }}</p>
                    <p class="text-xs text-zinc-400">agendamentos</p>
                </div>

                <div class="w-full sm:w-auto flex items-center justify-end gap-1 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-zinc-100">
                    <button
                        type="button"
                        @click="toggle(service)"
                        :title="service.active ? 'Inativar serviço' : 'Ativar serviço'"
                        class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.36 6.64A9 9 0 1 1 5.64 6.64M12 2v10" />
                        </svg>
                    </button>
                    <Link
                        :href="`/painel/servicos/${service.id}/editar`"
                        title="Editar serviço"
                        class="p-2 rounded-lg text-zinc-400 brand-hover transition-colors"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.9 3.9 3.2 3.2L8 19.2l-4.2 1 1-4.2L16.9 3.9Z" />
                        </svg>
                    </Link>
                    <button
                        type="button"
                        @click="destroy(service)"
                        title="Remover serviço"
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
            :title="labels.catalog_empty || 'Nenhum serviço cadastrado'"
            description="Cadastre os serviços que seus clientes poderão agendar."
        >
            <template #action>
                <div class="flex flex-wrap justify-center gap-3">
                    <Link
                        v-if="assistant"
                        href="/painel/configurar-com-ia"
                        class="inline-flex items-center gap-2 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors"
                    >
                        Preencher com IA
                    </Link>
                    <Link
                        href="/painel/servicos/novo"
                        class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold rounded-full transition-colors"
                        :class="assistant ? 'bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50' : 'brand-solid'"
                    >
                        Criar Primeiro Serviço
                    </Link>
                </div>
            </template>
        </EmptyState>
    </PanelLayout>
</template>
