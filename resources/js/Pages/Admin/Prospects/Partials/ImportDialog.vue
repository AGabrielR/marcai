<script setup>
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import Dialog from './Dialog.vue'
import InputError from '@/Components/InputError.vue'

const props = defineProps({
    niches: { type: Array, required: true },
    pagesLeft: { type: Number, default: 0 },
    demoDays: { type: Number, default: 14 },
})

const emit = defineEmits(['close'])

const form = useForm({
    list: '',
    niche: props.niches[0]?.value || 'barbearia',
    city: '',
    create_demo: true,
})

const lines = computed(() => form.list.split(/\n/).filter((line) => line.trim() !== '').length)

function submit() {
    form.post('/admin/prospeccao/importar', {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}
</script>

<template>
    <Dialog title="Importar lista" subtitle="Um contato por linha: nome, WhatsApp e, se tiver, o Instagram." wide @close="$emit('close')">
        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <textarea
                    v-model="form.list"
                    rows="9"
                    placeholder="Barbearia do Zé (67) 99999-1234 @barbeariadoze&#10;Studio Ana; 67 98888-0000&#10;@salaodamaria"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-3 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    data-import-list
                />
                <p class="text-xs text-zinc-400 mt-1">
                    {{ lines }} {{ lines === 1 ? 'linha' : 'linhas' }}. Pode digitar, colar de uma planilha ou do Google Maps: selecione a lista de
                    resultados (ou o painel de cada lugar), copie e cole aqui, um depois do outro. O sistema acha o nome, o telefone e o
                    Instagram sozinho e ignora nota, endereço e horário. Quem pediu para não receber mensagens fica de fora.
                </p>
                <InputError :message="form.errors.list" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Segmento</label>
                    <p class="text-xs text-zinc-500 mb-1.5">Vindo do Google Maps, cada negócio fica com o segmento da própria categoria (ou do nome). Este vale para quem não tiver.</p>
                    <select v-model="form.niche" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500">
                        <option v-for="niche in niches" :key="niche.value" :value="niche.value">{{ niche.label }}</option>
                    </select>
                    <InputError :message="form.errors.niche" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-zinc-700 mb-1">Cidade</label>
                    <p class="text-xs text-zinc-500 mb-1.5">Quando o endereço do Google Maps traz a cidade, ela é usada. Esta vale para os outros.</p>
                    <input v-model="form.city" type="text" placeholder="Campo Grande" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition" />
                    <InputError :message="form.errors.city" />
                </div>
            </div>

            <label class="flex items-start gap-3 rounded-xl bg-zinc-50 px-4 py-3">
                <input v-model="form.create_demo" type="checkbox" class="mt-1 rounded border-zinc-300 text-teal-600 focus:ring-teal-500" />
                <span class="text-sm text-zinc-700">
                    Já criar a página de demonstração de cada um
                    <span class="block text-xs text-zinc-500 mt-0.5">
                        Com o nome, a cor do segmento e serviços de exemplo. Fica no ar por {{ demoDays }} dias.
                        Ainda dá para criar {{ pagesLeft }} {{ pagesLeft === 1 ? 'página' : 'páginas' }} nesta semana.
                    </span>
                </span>
            </label>

            <div class="flex justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">
                    {{ form.processing ? 'Importando…' : 'Importar' }}
                </button>
            </div>
        </form>
    </Dialog>
</template>
