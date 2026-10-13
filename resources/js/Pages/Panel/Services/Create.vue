<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import ServiceForm from './Partials/ServiceForm.vue'

defineProps({
    slotInterval: { type: Number, default: 30 },
    quoteForms: { type: Array, default: () => [] },
    places: { type: Array, default: () => [] },
})

const form = useForm({
    name: '',
    description: '',
    price: '',
    slots: 1,
    capacity: null,
    quote_form: null,
    place: 1,
    color: '#0D9488',
    image: null,
    remove_image: false,
    active: true,
    sort_order: 0,
})

function submit() {
    form.post('/painel/servicos', { forceFormData: true })
}
</script>

<template>
    <Head title="Novo serviço" />

    <PanelLayout title="Novo serviço" subtitle="Cadastre um serviço que pode ser agendado">
        <form @submit.prevent="submit">
            <ServiceForm :form="form" :slot-interval="slotInterval" :quote-forms="quoteForms" :places="places" />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Criar serviço' }}
                </button>
                <Link
                    href="/painel/servicos"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
