<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import BlockForm from './Partials/BlockForm.vue'

defineProps({
    locations: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
})

const today = new Date().toISOString().slice(0, 10)

const form = useForm({
    reason: '',
    starts_on: today,
    ends_on: today,
    all_day: true,
    starts_at: '',
    ends_at: '',
    location_id: null,
    professional_id: null,
    pauses_access: false,
})

function submit() {
    form.post('/painel/bloqueios')
}
</script>

<template>
    <Head title="Fechar um período" />

    <PanelLayout title="Fechar um período" subtitle="Férias, feriado ou um dia em que você vai sair mais cedo">
        <form @submit.prevent="submit">
            <BlockForm :form="form" :locations="locations" :professionals="professionals" />

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Fechar período' }}
                </button>
                <Link
                    href="/painel/bloqueios"
                    class="px-5 py-2.5 text-center bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
