<script setup>
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import TextInput from '@/Components/TextInput.vue'
import StatusToggle from '@/Components/StatusToggle.vue'
import AttachmentPicker from '@/Components/AttachmentPicker.vue'

const props = defineProps({
    audiences: { type: Array, default: () => [] },
    members: { type: Array, default: () => [] },
})

const CHOSEN = 4

const form = useForm({
    title: '',
    body: '',
    audience: props.audiences[0]?.value ?? null,
    user_ids: [],
    link_url: '',
    link_label: '',
    highlight: false,
    attachments: [],
})

const choosing = computed(() => form.audience === CHOSEN)

function toggleMember(id) {
    form.user_ids = form.user_ids.includes(id)
        ? form.user_ids.filter((item) => item !== id)
        : [...form.user_ids, id]
}

function submit() {
    form.transform((data) => ({ ...data, user_ids: choosing.value ? data.user_ids : [] }))
        .post('/painel/comunicados')
}
</script>

<template>
    <Head title="Novo comunicado" />

    <PanelLayout title="Novo comunicado" subtitle="Chega no sino da equipe e, com o aviso ligado, no celular">
        <form @submit.prevent="submit" class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <section class="surface p-5 sm:p-6 space-y-5">
                    <div>
                        <InputLabel value="Título" required />
                        <TextInput v-model="form.title" maxlength="120" placeholder="Ex: Sábado abrimos às 8h" />
                        <InputError :message="form.errors.title" />
                    </div>

                    <div>
                        <InputLabel value="Mensagem" required />
                        <textarea
                            v-model="form.body"
                            rows="7"
                            maxlength="5000"
                            placeholder="Escreva o recado. As quebras de linha são mantidas."
                            class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                        />
                        <InputError :message="form.errors.body" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <InputLabel value="Link (opcional)" />
                            <TextInput v-model="form.link_url" placeholder="/painel/agendamentos ou https://..." />
                            <InputError :message="form.errors.link_url" />
                        </div>
                        <div>
                            <InputLabel value="Texto do botão" />
                            <TextInput v-model="form.link_label" maxlength="40" placeholder="Ex: Ver agenda" />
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
                            :class="form.audience === audience.value ? 'brand-solid' : 'border-zinc-300 text-zinc-600 hover:bg-zinc-50'"
                        >
                            {{ audience.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.audience" />

                    <div v-if="choosing" class="mt-4 space-y-1.5">
                        <p v-if="!members.length" class="text-xs text-zinc-500">
                            Ninguém da equipe tem acesso ativo. Crie os acessos em Equipe.
                        </p>
                        <label
                            v-for="member in members"
                            :key="member.id"
                            class="flex items-center gap-3 px-3 py-2 rounded-xl hover:bg-zinc-50 cursor-pointer"
                        >
                            <input
                                type="checkbox"
                                :checked="form.user_ids.includes(member.id)"
                                @change="toggleMember(member.id)"
                                class="rounded border-zinc-300"
                            />
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-zinc-800 break-words">{{ member.name }}</span>
                                <span v-if="member.professional" class="block text-xs text-zinc-500 break-words">{{ member.professional }}</span>
                            </span>
                        </label>
                        <InputError :message="form.errors.user_ids || form.errors['user_ids.0']" />
                    </div>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Destaque</h2>
                    <p class="text-xs text-zinc-500 mb-4">
                        Com destaque, o comunicado abre sozinho uma vez, na próxima vez que a pessoa entrar no painel.
                    </p>
                    <StatusToggle v-model="form.highlight" active-label="Abre sozinho" inactive-label="Só no sino" />
                </section>

                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full transition-colors disabled:opacity-60"
                    >
                        {{ form.processing ? 'Enviando...' : 'Enviar' }}
                    </button>
                    <Link
                        href="/painel/comunicados"
                        class="px-5 py-2.5 bg-white hover:bg-zinc-50 text-zinc-600 text-sm font-semibold rounded-full ring-1 ring-zinc-200 transition-colors"
                    >
                        Cancelar
                    </Link>
                </div>
                <p class="text-xs text-zinc-500">Depois de enviado, o comunicado não é editado: só removido.</p>
            </div>
        </form>
    </PanelLayout>
</template>
