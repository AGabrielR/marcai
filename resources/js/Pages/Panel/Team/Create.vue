<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import TeamMemberForm from './Partials/TeamMemberForm.vue'

defineProps({
    professionals: { type: Array, default: () => [] },
})

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    professional_id: null,
    active: true,
})

function submit() {
    form.post('/painel/equipe')
}
</script>

<template>
    <Head title="Novo acesso" />

    <PanelLayout title="Novo acesso" subtitle="Um login para alguém da sua equipe">
        <form @submit.prevent="submit">
            <TeamMemberForm :form="form" :professionals="professionals" />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Criar acesso' }}
                </button>
                <Link
                    href="/painel/equipe"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Cancelar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
