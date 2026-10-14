<script setup>
import { computed, onBeforeUnmount, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { formatMoney } from '@/format'
import { brandStyleFor } from '@/brand'

const props = defineProps({
    plans: { type: Array, default: null },
    businessName: { type: String, default: '' },
    products: { type: Boolean, default: false },
})

const emit = defineEmits(['close'])

const page = usePage()
const brandStyle = computed(() => brandStyleFor(page.props.tenant))

function lockScroll(locked) {
    try {
        document.body.style.overflow = locked ? 'hidden' : ''
    } catch {
        return
    }
}

watch(() => props.plans, (plans) => lockScroll(Boolean(plans?.length)))

onBeforeUnmount(() => lockScroll(false))
</script>

<template>
    <Teleport to="body">
        <div v-if="plans?.length" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center" :style="brandStyle" role="dialog" aria-modal="true" data-club-offer>
            <div class="absolute inset-0 bg-black/50" @click="emit('close')" />

            <div class="relative w-full sm:max-w-md bg-white rounded-t-[32px] sm:rounded-[32px] px-6 pt-6 pb-8 max-h-[88vh] overflow-y-auto">
                <div class="w-10 h-1 rounded-full bg-zinc-200 mx-auto mb-5 sm:hidden" />

                <p class="text-xs font-bold uppercase tracking-widest brand-text">Assinatura</p>
                <h2 class="text-xl font-bold text-zinc-900 mt-1 leading-tight">{{ products ? 'Tem assinatura para este produto' : 'Tem assinatura para este serviço' }}</h2>
                <p class="text-sm text-zinc-500 mt-1.5">
                    {{ products ? 'Quem assina paga uma mensalidade e não paga cada item.' : 'Quem assina paga uma mensalidade e não paga cada atendimento.' }}
                </p>

                <div class="space-y-3 mt-5">
                    <div v-for="plan in plans" :key="plan.id" class="rounded-3xl bg-zinc-50 px-5 py-4">
                        <p class="text-[15px] font-bold text-zinc-900 break-words">{{ plan.name }}</p>
                        <p class="text-sm text-zinc-600 mt-0.5">
                            <span class="font-bold text-zinc-900">{{ formatMoney(plan.price) }}</span> por mês · {{ plan.uses_label }}
                        </p>
                        <p v-if="plan.schedule_label" class="text-sm font-semibold brand-text mt-1 break-words" data-club-schedule>Válido: {{ plan.schedule_label }}</p>
                        <p v-if="plan.includes_delivery" class="text-sm text-zinc-600 mt-1">Entrega inclusa</p>
                        <p v-if="plan.description" class="text-sm text-zinc-500 mt-1.5 break-words">{{ plan.description }}</p>
                        <a
                            v-if="plan.join_url"
                            :href="plan.join_url"
                            target="_blank"
                            rel="noopener"
                            class="mt-3 flex items-center justify-center gap-2 w-full py-3 rounded-2xl text-sm font-bold bg-green-50 text-green-700 active:opacity-80"
                        >
                            Quero assinar
                        </a>
                    </div>
                </div>

                <p class="text-xs text-zinc-500 mt-4 leading-relaxed">
                    A assinatura é feita direto com {{ businessName || 'o negócio' }}.
                    <strong class="text-zinc-700">Já é assinante?</strong> Pode seguir: o seu plano é considerado no valor final<template v-if="plans?.some((plan) => plan.schedule_label)"> quando {{ products ? 'a janela estiver' : 'o horário estiver' }} dentro do que o plano cobre</template>.
                </p>

                <button
                    type="button"
                    @click="emit('close')"
                    class="mt-5 w-full py-4 rounded-2xl text-[15px] font-bold transition-opacity active:opacity-80"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    {{ products ? 'Continuar pedido' : 'Continuar agendamento' }}
                </button>
            </div>
        </div>
    </Teleport>
</template>
