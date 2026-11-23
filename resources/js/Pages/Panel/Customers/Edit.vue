<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import PhoneInput from '@/Components/PhoneInput.vue'

const props = defineProps({
    customer: { type: Object, required: true },
})

const form = useForm({
    name: props.customer.name,
    phone: props.customer.phone || '',
    email: props.customer.email || '',
    notes: props.customer.notes || '',
})

function submit() {
    form.put(`/painel/clientes/${props.customer.id}`)
}
</script>

<template>
    <Head :title="customer.name" />

    <PanelLayout :title="customer.name" subtitle="Editar cliente">
        <form @submit.prevent="submit" class="max-w-2xl">
            <section class="surface p-5 sm:p-6">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel value="Nome" required />
                        <TextInput v-model="form.name" placeholder="Ex: Juliana Alves" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div v-if="!customer.dependent">
                        <InputLabel value="Telefone" required />
                        <PhoneInput v-model="form.phone" />
                        <InputError :message="form.errors.phone" />
                    </div>
                    <p v-else class="text-sm text-zinc-500">
                        Usa o telefone de {{ customer.guardian?.name }}, {{ customer.phone }}.
                    </p>

                    <div>
                        <InputLabel value="E-mail" />
                        <TextInput v-model="form.email" type="email" placeholder="juliana@exemplo.com" />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel value="Observações" />
                        <textarea
                            v-model="form.notes"
                            rows="4"
                            placeholder="Ex: prefere horário cedo, alergia a esmalte X"
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <p class="text-xs text-zinc-500 mt-1">Aparece no detalhe de cada atendimento, só para você.</p>
                        <InputError :message="form.errors.notes" />
                    </div>
                </div>

                <p class="text-xs text-zinc-500 mt-4">
                    Trocar o telefone não muda os agendamentos antigos: eles guardam o que foi digitado na hora.
                </p>
            </section>

            <div class="flex items-center gap-3 mt-6">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                >
                    {{ form.processing ? 'Salvando...' : 'Salvar alterações' }}
                </button>
                <Link
                    :href="`/painel/clientes/${customer.id}`"
                    class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                >
                    Voltar
                </Link>
            </div>
        </form>
    </PanelLayout>
</template>
