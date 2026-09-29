<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PromotionForm from './Partials/PromotionForm.vue'

const props = defineProps({
    services: { type: Array, default: () => [] },
    windows: { type: Array, default: () => [] },
    discountTypes: { type: Array, default: () => [] },
    occasions: { type: Array, default: () => [] },
    today: { type: String, default: '' },
})

const form = useForm({
    name: '',
    description: '',
    discount_type: 1,
    discount_value: 10,
    applies_by: 2,
    starts_on: props.today,
    ends_on: props.today,
    code: '',
    max_uses: null,
    active: true,
    service_ids: [],
})

function submit() {
    form.post('/painel/promocoes')
}
</script>

<template>
    <Head title="Nova promoção" />

    <PanelLayout title="Nova promoção" subtitle="Desconto por período, automático ou com cupom">
        <form @submit.prevent="submit">
            <PromotionForm :form="form" :services="services" :windows="windows" :discount-types="discountTypes" :occasions="occasions" />

            <div class="flex items-center gap-3 mt-6">
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60">
                    {{ form.processing ? 'Salvando...' : 'Criar promoção' }}
                </button>
                <Link href="/painel/promocoes" class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors">
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
