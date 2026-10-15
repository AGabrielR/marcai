<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PlanForm from './Partials/PlanForm.vue'

const props = defineProps({
    plan: { type: Object, required: true },
    services: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.plan.name,
    description: props.plan.description || '',
    price: props.plan.price,
    limited: props.plan.uses_per_cycle !== null,
    includes_delivery: Boolean(props.plan.includes_delivery),
    uses_per_cycle: props.plan.uses_per_cycle,
    per_week: Boolean(props.plan.per_week),
    per_package: Boolean(props.plan.per_package),
    restricted: props.plan.weekdays !== null || props.plan.starts_at !== null,
    weekdays: props.plan.weekdays ?? [0, 1, 2, 3, 4, 5, 6],
    starts_at: props.plan.starts_at || '',
    ends_at: props.plan.ends_at || '',
    active: props.plan.active,
    service_ids: props.plan.services.map((service) => service.id),
})

function submit() {
    form.put(`/painel/clube/${props.plan.id}`)
}
</script>

<template>
    <Head title="Editar plano" />

    <PanelLayout title="Editar plano" :subtitle="plan.name">
        <form @submit.prevent="submit">
            <PlanForm :form="form" :services="services" />

            <p class="text-xs text-zinc-500 mt-4">
                Mudar a mensalidade não altera o que já foi combinado com quem já assina: cada assinatura guarda o valor do dia em que entrou.
            </p>

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar plano' }}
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
