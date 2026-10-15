<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PlanForm from './Partials/PlanForm.vue'

defineProps({
    services: { type: Array, default: () => [] },
})

const form = useForm({
    name: '',
    description: '',
    price: null,
    limited: true,
    includes_delivery: false,
    uses_per_cycle: 4,
    per_week: false,
    per_package: false,
    restricted: false,
    weekdays: [],
    starts_at: '',
    ends_at: '',
    active: true,
    service_ids: [],
})

function submit() {
    form.post('/painel/clube')
}
</script>

<template>
    <Head title="Novo plano" />

    <PanelLayout title="Novo plano" subtitle="Um plano mensal para o cliente fiel">
        <form @submit.prevent="submit">
            <PlanForm :form="form" :services="services" />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Criar plano' }}
                </button>
                <Link
                    href="/painel/clube"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
