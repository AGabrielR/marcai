<script setup>
import { computed } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import Dialog from './Dialog.vue'
import InputError from '@/Components/InputError.vue'

const props = defineProps({
    messages: { type: Object, required: true },
})

const emit = defineEmits(['close'])
const page = usePage()

const form = useForm({
    first: props.messages.current.first,
    switch: props.messages.current.switch,
    tested: props.messages.current.tested,
    follow_up: props.messages.current.follow_up,
})

const firstName = computed(() => (page.props.auth?.user?.name || 'Você').split(' ')[0])

const sample = computed(() => ({
    '{negocio}': 'Barbearia do Zé',
    '{nome}': 'Zé',
    '{link}': 'https://barbearia-do-ze.marcaionline.com.br',
    '{cidade}': 'Campo Grande',
    '{meu_nome}': firstName.value,
    '{pagina}': 'página de agendamento',
    '{tipo}': 'agendamento',
    '{beneficio}': 'o cliente escolhe o serviço, o dia e o horário sozinho, sem esperar você responder no WhatsApp',
    '{diferenciais}': '• o cliente agenda sem criar conta, sem senha e sem baixar aplicativo\n• a página tem o seu logo e as suas cores, e abre rápido no celular\n• quem volta repete o último horário com um toque\n• você recebe o aviso no celular na hora, e cada profissional tem a própria agenda',
    '{sistema}': 'o Trinks',
    '{teste}': 'Corte masculino para 03/10/2026 às 10:00',
    '{validade}': '15/10',
    '{planos}': 'https://marcaionline.com.br/?origem=prospeccao#planos',
}))

const labels = {
    '{negocio}': 'nome do negócio',
    '{nome}': 'quem atende (ou o negócio)',
    '{link}': 'link da página',
    '{cidade}': 'cidade',
    '{meu_nome}': 'seu primeiro nome',
    '{pagina}': '"página de agendamento" ou "de pedidos"',
    '{tipo}': '"agendamento" ou "pedidos e encomendas"',
    '{beneficio}': 'o que o cliente faz sozinho',
    '{diferenciais}': 'lista do que o Marcaí tem de diferente',
    '{sistema}': 'o sistema que ele usa hoje',
    '{teste}': 'o que ele marcou ou pediu na página',
    '{validade}': 'até quando a página fica no ar',
    '{planos}': 'link dos planos e valores no site',
}

const titles = {
    requested: 'Para quem pediu a página pelo site (sai sozinha na fila, em primeiro)',
    first: 'Primeira mensagem',
    switch: 'Primeira mensagem para quem já usa outro sistema',
    tested: 'Quando alguém testou a página (sai sozinha na fila)',
    follow_up: 'Para retomar (quem não respondeu)',
}

function preview(text) {
    return Object.entries(sample.value).reduce((result, [token, value]) => result.split(token).join(value), text || '')
}

function restore(key) {
    form[key] = props.messages.defaults[key]
}

function submit() {
    form.put('/admin/prospeccao/mensagens', {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    })
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
</script>

<template>
    <Dialog title="Mensagens prontas" subtitle="O texto que vai para cada contato, já com o nome e o link de cada um." wide @close="$emit('close')">
        <form @submit.prevent="submit" class="space-y-5">
            <div class="flex flex-wrap gap-1.5">
                <span v-for="token in messages.placeholders" :key="token" class="px-2 py-1 rounded-lg bg-zinc-100 text-xs text-zinc-600" :title="labels[token]">
                    <strong class="font-mono">{{ token }}</strong> {{ labels[token] }}
                </span>
            </div>

            <div v-for="key in ['first', 'switch', 'tested', 'follow_up']" :key="key">
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <label class="text-sm font-semibold text-zinc-700">{{ titles[key] }}</label>
                    <button type="button" @click="restore(key)" class="ml-auto px-2.5 py-1 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Voltar ao padrão</button>
                </div>
                <textarea v-model="form[key]" rows="7" :class="inputClass" />
                <InputError :message="form.errors[key]" />
                <div class="mt-2 rounded-xl bg-zinc-50 px-4 py-3">
                    <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-1">Pré-visualização</p>
                    <p class="text-sm text-zinc-700 whitespace-pre-line break-words">{{ preview(form[key]) }}</p>
                </div>
            </div>

            <p class="text-xs text-zinc-500">
                As mensagens são só suas: cada pessoa da equipe tem as próprias. Quem não responde volta para a fila
                {{ messages.follow_up_days[0] }} dias depois da primeira mensagem e de novo {{ messages.follow_up_days[1] }} dias depois; aí sai da fila.
            </p>

            <div class="flex justify-end gap-2">
                <button type="button" @click="$emit('close')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">Salvar</button>
            </div>
        </form>
    </Dialog>
</template>
