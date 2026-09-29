<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PromotionForm from './Partials/PromotionForm.vue'

const props = defineProps({
    promotion: { type: Object, required: true },
    services: { type: Array, default: () => [] },
    windows: { type: Array, default: () => [] },
    discountTypes: { type: Array, default: () => [] },
    occasions: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.promotion.name,
    description: props.promotion.description || '',
    discount_type: props.promotion.discount_type,
    discount_value: props.promotion.discount_value,
    applies_by: props.promotion.applies_by,
    starts_on: props.promotion.starts_on,
    ends_on: props.promotion.ends_on,
    code: props.promotion.code || '',
    max_uses: props.promotion.max_uses,
    active: props.promotion.active,
    service_ids: props.promotion.services.map((service) => service.id),
})

function submit() {
    form.put(`/painel/promocoes/${props.promotion.id}`)
}
</script>

<template>
    <Head title="Editar promoção" />

    <PanelLayout title="Editar promoção" :subtitle="promotion.name">
        <form @submit.prevent="submit">
            <PromotionForm :form="form" :services="services" :windows="windows" :discount-types="discountTypes" :occasions="occasions" />

            <p class="text-xs text-zinc-500 mt-4">Mudar o desconto não altera quem já agendou: cada agendamento guarda o valor do dia em que foi feito.</p>

            <div class="flex items-center gap-3 mt-6">
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60">
                    {{ form.processing ? 'Salvando...' : 'Salvar promoção' }}
                </button>
                <Link href="/painel/promocoes" class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors">
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
