<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import AttachmentPicker from '@/Components/AttachmentPicker.vue'

const props = defineProps({
    audiences: { type: Array, default: () => [] },
    modes: { type: Array, default: () => [] },
})

const form = useForm({
    title: '',
    body: '',
    audience: props.audiences[0]?.value ?? null,
    mode: null,
    link_url: '',
    link_label: '',
    highlight: false,
    attachments: [],
})

function submit() {
    form.post('/admin/comunicados')
}
</script>

<template>
    <Head title="Novo comunicado" />

    <AdminLayout title="Novo comunicado" subtitle="Chega no sino do painel de cada negócio">
        <form @submit.prevent="submit" class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <section class="surface p-5 sm:p-6 space-y-5">
                    <div>
                        <InputLabel value="Título" required />
                        <TextInput v-model="form.title" maxlength="120" placeholder="Ex: Lançamos a tela de Clientes" />
                        <InputError :message="form.errors.title" />
                    </div>

                    <div>
                        <InputLabel value="Mensagem" required />
                        <textarea
                            v-model="form.body"
                            rows="8"
                            maxlength="5000"
                            placeholder="Conte a novidade. As quebras de linha são mantidas."
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <InputError :message="form.errors.body" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <InputLabel value="Link (opcional)" />
                            <TextInput v-model="form.link_url" placeholder="/painel/clientes ou https://..." />
                            <InputError :message="form.errors.link_url" />
                        </div>
                        <div>
                            <InputLabel value="Texto do botão" />
                            <TextInput v-model="form.link_label" maxlength="40" placeholder="Ex: Conhecer" />
                            <InputError :message="form.errors.link_label" />
                        </div>
                    </div>

                    <div>
                        <InputLabel value="Imagens (opcional)" />
                        <AttachmentPicker v-model="form.attachments" :errors="form.errors" />
                    </div>
                </section>
            </div>

            <div class="space-y-6">
                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-3">Quem recebe</h2>
                    <div class="space-y-2">
                        <button
                            v-for="audience in audiences"
                            :key="audience.value"
                            type="button"
                            @click="form.audience = audience.value"
                            class="w-full px-4 py-2.5 rounded-xl border text-sm font-semibold text-left transition-colors"
                            :class="form.audience === audience.value
                                ? 'bg-teal-600 text-white border-teal-600'
                                : 'border-zinc-300 text-zinc-600 hover:bg-zinc-50'"
                        >
                            {{ audience.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.audience" />

                    <template v-if="form.audience !== 5">
                    <InputLabel value="Tipo de negócio" class="mt-5" />
                    <select
                        v-model="form.mode"
                        class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    >
                        <option :value="null">Todos os negócios</option>
                        <option v-for="mode in modes" :key="mode.value" :value="mode.value">Só quem vende {{ mode.label.toLowerCase() }}</option>
                    </select>
                    <InputError :message="form.errors.mode" />
                    </template>
                    <p v-else class="text-xs text-zinc-500 mt-4">Chega no sino da área do vendedor, em Minhas vendas.</p>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Destaque</h2>
                    <p class="text-xs text-zinc-500 mb-4">
                        Com destaque, abre sozinho uma vez no próximo acesso ao painel. Use para lançamentos.
                    </p>
                    <StatusToggle v-model="form.highlight" active-label="Abre sozinho" inactive-label="Só no sino" />
                </section>

                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                    >
                        {{ form.processing ? 'Enviando...' : 'Enviar' }}
                    </button>
                    <Link
                        href="/admin/comunicados"
                        class="px-5 py-2.5 bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 text-sm font-semibold rounded-full transition-colors"
                    >
                        Cancelar
                    </Link>
                </div>
                <p class="text-xs text-zinc-500">Depois de enviado, o comunicado não é editado: só removido.</p>
            </div>
        </form>
    </AdminLayout>
</template>
