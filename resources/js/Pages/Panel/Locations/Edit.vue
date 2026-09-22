<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import LocationForm from './Partials/LocationForm.vue'

const props = defineProps({
    location: { type: Object, required: true },
})

const form = useForm({
    name: props.location.name,
    address: props.location.address || '',
    reference: props.location.reference || '',
    active: props.location.active,
    sort_order: props.location.sort_order,
})

function submit() {
    form.put(`/painel/locais/${props.location.id}`)
}
</script>

<template>
    <Head :title="location.name" />

    <PanelLayout :title="location.name" subtitle="Editar local">
        <form @submit.prevent="submit">
            <LocationForm :form="form" />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    href="/painel/locais"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Voltar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
