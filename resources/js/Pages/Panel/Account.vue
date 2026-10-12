<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import PasswordForm from '@/Components/PasswordForm.vue'
import ProfilePhotoForm from '@/Components/ProfilePhotoForm.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'

const props = defineProps({
    depositPix: { type: Object, default: null },
})

const pixForm = useForm({
    pix_key: props.depositPix?.pix_key || '',
    pix_name: props.depositPix?.pix_name || '',
})

function savePix() {
    pixForm.put('/painel/minha-conta/pix', { preserveScroll: true })
}
</script>

<template>
    <Head title="Minha conta" />

    <PanelLayout title="Minha conta" subtitle="Sua foto e seus dados de acesso ao painel">
        <ProfilePhotoForm action="/painel/minha-conta/foto" />

        <section v-if="depositPix" class="surface p-5 sm:p-6 mb-6 max-w-lg" data-deposit-pix>
            <h2 class="text-sm font-bold text-zinc-800 mb-1">Chave Pix para o sinal dos orçamentos</h2>
            <p class="text-xs text-zinc-500 mb-1">
                <template v-if="depositPix.to_self">Hoje o sinal dos seus orçamentos vai direto para esta chave. Mantenha ela certa.</template>
                <template v-else>Hoje o sinal dos seus orçamentos vai para {{ depositPix.studio }}. Se o estúdio decidir mandar para você, é esta chave que vale.</template>
            </p>
            <p class="text-xs text-zinc-500 mb-5">Quem liga ou desliga o sinal na sua chave é o dono do estúdio.</p>

            <form @submit.prevent="savePix" class="space-y-4">
                <div>
                    <InputLabel value="Chave Pix" :required="depositPix.to_self" />
                    <TextInput v-model="pixForm.pix_key" placeholder="E-mail, celular, CPF ou chave aleatória" maxlength="140" />
                    <InputError :message="pixForm.errors.pix_key" />
                </div>
                <div>
                    <InputLabel value="Nome do titular" />
                    <TextInput v-model="pixForm.pix_name" placeholder="Como aparece no app do banco" maxlength="120" />
                    <InputError :message="pixForm.errors.pix_name" />
                </div>
                <button type="submit" :disabled="pixForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60">
                    Salvar chave Pix
                </button>
            </form>
        </section>

        <PasswordForm action="/painel/minha-conta/senha" />
    </PanelLayout>
</template>
