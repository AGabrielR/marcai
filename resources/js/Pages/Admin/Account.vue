<script setup>
import { Head, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import PasswordForm from '@/Components/PasswordForm.vue'
import ProfilePhotoForm from '@/Components/ProfilePhotoForm.vue'
import InputError from '@/Components/InputError.vue'

const props = defineProps({
    pix: { type: Object, default: null },
})

const pixForm = useForm({
    pix_key: props.pix?.key || '',
    pix_name: props.pix?.name || '',
})

function savePix() {
    pixForm.put('/admin/minha-conta/pix', { preserveScroll: true })
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Head title="Minha conta" />

    <AdminLayout title="Minha conta" :subtitle="pix ? 'Foto, senha e chave Pix para receber as comissões' : 'Foto e dados de acesso'">
        <ProfilePhotoForm action="/admin/minha-conta/foto" />

        <section v-if="pix" class="surface p-5 sm:p-6 mb-6 max-w-2xl" data-pix-form>
            <h2 class="text-sm font-bold text-zinc-800 mb-1">Chave Pix</h2>
            <p class="text-xs text-zinc-500 mb-5">É para ela que vão as suas comissões, todo dia 10.</p>

            <form @submit.prevent="savePix" class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Chave</label>
                    <input v-model="pixForm.pix_key" type="text" placeholder="CPF, e-mail, telefone ou chave aleatória" :class="inputClass" />
                    <InputError :message="pixForm.errors.pix_key" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Nome do titular</label>
                    <input v-model="pixForm.pix_name" type="text" placeholder="Como aparece no banco" :class="inputClass" />
                    <InputError :message="pixForm.errors.pix_name" />
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" :disabled="pixForm.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">
                        Salvar chave Pix
                    </button>
                </div>
            </form>
        </section>

        <PasswordForm action="/admin/minha-conta/senha" />
    </AdminLayout>
</template>
