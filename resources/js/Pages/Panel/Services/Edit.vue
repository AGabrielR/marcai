<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import ServiceForm from './Partials/ServiceForm.vue'

const props = defineProps({
    service: { type: Object, required: true },
    slotInterval: { type: Number, default: 30 },
    quoteForms: { type: Array, default: () => [] },
    places: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.service.name,
    description: props.service.description || '',
    price: props.service.price ?? '',
    slots: props.service.slots,
    capacity: props.service.capacity ?? null,
    quote_form: props.service.quote_form ?? null,
    place: props.service.place ?? 1,
    color: props.service.color,
    image: null,
    remove_image: false,
    active: props.service.active,
    sort_order: props.service.sort_order,
})

function submit() {
    form
        .transform((data) => ({ ...data, _method: 'PUT' }))
        .post(`/painel/servicos/${props.service.id}`, { forceFormData: true })
}
</script>

<template>
    <Head :title="service.name" />

    <PanelLayout :title="service.name" subtitle="Editar serviço">
        <form @submit.prevent="submit">
            <ServiceForm :form="form" :slot-interval="slotInterval" :quote-forms="quoteForms" :places="places" :current-image="service.image_url" />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    href="/painel/servicos"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Voltar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
