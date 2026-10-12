<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import BlockForm from './Partials/BlockForm.vue'

const props = defineProps({
    block: { type: Object, required: true },
    locations: { type: Array, default: () => [] },
    professionals: { type: Array, default: () => [] },
})

const form = useForm({
    reason: props.block.reason || '',
    starts_on: props.block.starts_on,
    ends_on: props.block.ends_on,
    all_day: props.block.all_day,
    starts_at: props.block.starts_at || '',
    ends_at: props.block.ends_at || '',
    location_id: props.block.location_id,
    professional_id: props.block.professional_id,
    pauses_access: props.block.pauses_access,
})

function submit() {
    form.put(`/painel/bloqueios/${props.block.id}`)
}
</script>

<template>
    <Head title="Editar período" />

    <PanelLayout title="Editar período" subtitle="Ajuste as datas, o horário ou quem para de atender">
        <form @submit.prevent="submit">
            <BlockForm :form="form" :locations="locations" :professionals="professionals" />

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    :href="`/painel/bloqueios/${block.id}`"
                    class="px-5 py-2.5 text-center bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
