<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import TeamMemberForm from './Partials/TeamMemberForm.vue'

const props = defineProps({
    member: { type: Object, required: true },
    professionals: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.member.name,
    email: props.member.email || '',
    phone: props.member.phone || '',
    password: '',
    professional_id: props.member.professional?.id ?? null,
    active: props.member.active,
})

function submit() {
    form.put(`/painel/equipe/${props.member.id}`)
}
</script>

<template>
    <Head :title="member.name" />

    <PanelLayout :title="member.name" subtitle="Editar acesso da equipe">
        <form @submit.prevent="submit">
            <TeamMemberForm :form="form" :professionals="professionals" :member-id="member.id" editing />

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    href="/painel/equipe"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Voltar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
