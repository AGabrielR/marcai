<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import ProfessionalForm from './Partials/ProfessionalForm.vue'

defineProps({
    locations: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
})

const form = useForm({
    name: '',
    role: '',
    email: '',
    phone: '',
    location_ids: [],
    service_ids: [],
    color: '#0D9488',
    active: true,
    sort_order: 0,
    photo: null,
    deposit_to_self: false,
    pix_key: '',
    pix_name: '',
})

function submit() {
    form.post('/painel/profissionais')
}
</script>

<template>
    <Head title="Novo profissional" />

    <PanelLayout title="Novo profissional" subtitle="Cadastre quem atende na sua agenda">
        <form @submit.prevent="submit">
            <ProfessionalForm :form="form" :locations="locations" :services="services" />

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Criar profissional' }}
                </button>
                <Link
                    href="/painel/profissionais"
                    class="px-5 py-2.5 text-center bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
