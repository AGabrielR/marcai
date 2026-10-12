<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import ProfessionalForm from './Partials/ProfessionalForm.vue'

const props = defineProps({
    professional: { type: Object, required: true },
    hasLogin: { type: Boolean, default: false },
    locations: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.professional.name,
    role: props.professional.role || '',
    email: props.professional.email || '',
    phone: props.professional.phone || '',
    location_ids: props.professional.location_ids || [],
    service_ids: props.professional.service_ids || [],
    color: props.professional.color,
    active: props.professional.active,
    sort_order: props.professional.sort_order,
    deposit_to_self: Boolean(props.professional.deposit_to_self),
    pix_key: props.professional.pix_key || '',
    pix_name: props.professional.pix_name || '',
})

function submit() {
    form.put(`/painel/profissionais/${props.professional.id}`)
}
</script>

<template>
    <Head :title="professional.name" />

    <PanelLayout :title="professional.name" subtitle="Editar profissional">
        <form @submit.prevent="submit">
            <ProfessionalForm
                :form="form"
                :locations="locations"
                :services="services"
                :photo-url="professional.photo_url"
                :photo-action="`/painel/profissionais/${professional.id}/foto`"
                :has-login="hasLogin"
            />

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    href="/painel/profissionais"
                    class="px-5 py-2.5 text-center bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Voltar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
