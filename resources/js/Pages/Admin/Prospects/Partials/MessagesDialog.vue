<script setup>
import { computed, ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import Dialog from './Dialog.vue'
import InputError from '@/Components/InputError.vue'

const props = defineProps({
    messages: { type: Object, required: true },
    niches: { type: Array, default: () => [] },
})

const emit = defineEmits(['close'])
const page = usePage()

let nextId = 0

function withIds(variants) {
    return variants.map((variant) => ({ ...variant, uid: ++nextId }))
}

const form = useForm({
    variants: withIds(props.messages.current),
})

const previewing = ref(null)

const kinds = [
    { key: 'requested', title: 'Para quem pediu a página pelo site', hint: 'Sai sozinha na fila, em primeiro.' },
    { key: 'first', title: 'Primeira mensagem', hint: 'Para quem ainda não recebeu nada.' },
    { key: 'switch', title: 'Primeira mensagem para quem já usa outro sistema', hint: 'Entra no lugar da primeira quando o contato está marcado como "usa outro sistema".' },
    { key: 'tested', title: 'Quando alguém testou a página', hint: 'Sai sozinha na fila, logo depois do teste.' },
    { key: 'follow_up', title: 'Para retomar (quem não respondeu)', hint: '' },
]

const channels = [
    { value: 'any', label: 'WhatsApp e Instagram' },
    { value: 'whatsapp', label: 'Só WhatsApp' },
    { value: 'instagram', label: 'Só Instagram' },
]

const firstName = computed(() => (page.props.auth?.user?.name || 'Você').split(' ')[0])

const labels = {
    '{negocio}': 'nome do negócio',
    '{nome}': 'quem atende (ou o negócio)',
    '{link}': 'link da página',
    '{cidade}': 'cidade',
    '{meu_nome}': 'seu primeiro nome',
    '{pagina}': '"página de agendamento" ou "de pedidos"',
    '{tipo}': '"agendamento" ou "pedidos e encomendas"',
    '{itens}': '"serviços" ou "produtos"',
    '{exemplo}': 'o que o cliente faz, pelo segmento ("marcar um corte")',
    '{beneficio}': 'o que o cliente faz sozinho',
    '{diferenciais}': 'lista do que o Marcaí tem de diferente',
    '{sistema}': 'o sistema que ele usa hoje',
    '{teste}': 'o que ele marcou ou pediu na página',
    '{validade}': 'até quando a página fica no ar',
    '{planos}': 'link dos planos e valores no site',
    '{sair}': 'a frase para pedir para não receber mais',
}

function nicheFor(variant) {
    return props.niches.find((niche) => niche.value === variant.niche) || props.niches[0] || { label: 'Barbearia', products: false, example: 'marcar um corte' }
}

function sample(variant) {
    const niche = nicheFor(variant)
    const products = Boolean(niche.products)

    return {
        '{negocio}': products ? 'Doces da Ana' : 'Barbearia do Zé',
        '{nome}': products ? 'Ana' : 'Zé',
        '{link}': products ? 'https://doces-da-ana.marcaionline.com.br' : 'https://barbearia-do-ze.marcaionline.com.br',
        '{cidade}': 'Campo Grande',
        '{meu_nome}': firstName.value,
        '{pagina}': products ? 'página de pedidos' : 'página de agendamento',
        '{tipo}': products ? 'pedidos e encomendas' : 'agendamento',
        '{itens}': products ? 'produtos' : 'serviços',
        '{exemplo}': niche.example,
        '{beneficio}': products
            ? 'o cliente monta o pedido, escolhe o dia e se retira ou recebe em casa, sem ficar trocando mensagem'
            : 'o cliente escolhe o serviço, o dia e o horário sozinho, sem esperar você responder no WhatsApp',
        '{diferenciais}': '• o cliente agenda sem criar conta, sem senha e sem baixar aplicativo\n• a página tem o seu logo e as suas cores, e abre rápido no celular',
        '{sistema}': 'o Trinks',
        '{teste}': products ? 'Bolo de pote para 03/10/2026 às 10:00' : 'Corte masculino para 03/10/2026 às 10:00',
        '{validade}': '15/10',
        '{planos}': 'https://marcaionline.com.br/?origem=prospeccao#planos',
        '{sair}': props.messages.opt_out,
    }
}

function preview(variant) {
    return Object.entries(sample(variant)).reduce((result, [token, value]) => result.split(token).join(value), variant.text || '')
}

function variantsOf(kind) {
    return form.variants.filter((variant) => variant.kind === kind)
}

function indexOf(variant) {
    return form.variants.indexOf(variant)
}

function add(kind) {
    const base = variantsOf(kind)[0] || props.messages.defaults.find((variant) => variant.kind === kind)
    const position = form.variants.reduce((last, variant, index) => (variant.kind === kind ? index : last), form.variants.length - 1)

    form.variants.splice(position + 1, 0, { kind, channel: 'any', niche: null, text: base?.text || '', uid: ++nextId })
}

function remove(variant) {
    form.variants.splice(indexOf(variant), 1)
}

function restoreAll() {
    if (confirm('Voltar todas as mensagens ao padrão do Marcaí? As suas variações somem.')) {
        form.variants = withIds(props.messages.defaults)
    }
}

const atLimit = computed(() => form.variants.length >= props.messages.max)

function submit() {
    form
        .transform((data) => ({ variants: data.variants.map(({ uid, ...variant }) => variant) }))
        .put('/admin/prospeccao/mensagens', {
            preserveScroll: true,
            onSuccess: () => emit('close'),
        })
}

const inputClass = 'w-full rounded-xl border border-zinc-300 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition'
const selectClass = 'rounded-xl border border-zinc-300 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-teal-500'
</script>

<template>
    <Dialog title="Mensagens prontas" subtitle="O texto que vai para cada contato, já com o nome e o link de cada um." wide @close="$emit('close')">
        <form @submit.prevent="submit" class="space-y-6" data-messages-form>
            <div class="rounded-xl bg-zinc-50 px-4 py-3 text-xs text-zinc-600 space-y-1">
                <p>
                    <strong>Variações:</strong> quando há mais de um texto para o mesmo caso, cada contato recebe um deles, alternando, para as
                    mensagens não saírem todas iguais. Um texto de um segmento específico vale antes do geral, e um texto só de WhatsApp ou
                    só de Instagram vale antes do que serve para os dois.
                </p>
                <p><strong>{sair}</strong> vira: "{{ messages.opt_out }}"</p>
            </div>

            <div class="flex flex-wrap gap-1.5">
                <span v-for="token in messages.placeholders" :key="token" class="px-2 py-1 rounded-lg bg-zinc-100 text-xs text-zinc-600" :title="labels[token]">
                    <strong class="font-mono">{{ token }}</strong> {{ labels[token] }}
                </span>
            </div>

            <section v-for="kind in kinds" :key="kind.key" class="space-y-3" :data-kind="kind.key">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-zinc-800">{{ kind.title }}</h3>
                        <p v-if="kind.hint" class="text-xs text-zinc-500">{{ kind.hint }}</p>
                    </div>
                    <button
                        type="button"
                        @click="add(kind.key)"
                        :disabled="atLimit"
                        class="ml-auto px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 disabled:opacity-60"
                        data-add-variant
                    >
                        Adicionar variação
                    </button>
                </div>

                <p v-if="!variantsOf(kind.key).length" class="text-xs text-zinc-500">Sem texto seu aqui: vale o padrão do Marcaí.</p>

                <div v-for="(variant, position) in variantsOf(kind.key)" :key="variant.uid" class="surface-quiet rounded-2xl p-3 sm:p-4 space-y-2" data-variant>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-zinc-500">Variação {{ position + 1 }}</span>
                        <select v-model="variant.channel" :class="selectClass" aria-label="Canal">
                            <option v-for="item in channels" :key="item.value" :value="item.value">{{ item.label }}</option>
                        </select>
                        <select v-model="variant.niche" :class="selectClass" aria-label="Segmento">
                            <option :value="null">Todos os segmentos</option>
                            <option v-for="niche in niches" :key="niche.value" :value="niche.value">{{ niche.label }}</option>
                        </select>
                        <div class="flex items-center gap-1 ml-auto">
                            <button
                                type="button"
                                @click="previewing = previewing === variant.uid ? null : variant.uid"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50"
                            >
                                {{ previewing === variant.uid ? 'Fechar prévia' : 'Ver como fica' }}
                            </button>
                            <button
                                type="button"
                                @click="remove(variant)"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50"
                            >
                                Remover
                            </button>
                        </div>
                    </div>
                    <textarea v-model="variant.text" rows="6" :class="inputClass" :aria-label="`${kind.title}, variação ${position + 1}`" />
                    <InputError :message="form.errors[`variants.${indexOf(variant)}.text`]" />
                    <div v-if="previewing === variant.uid" class="rounded-xl bg-white px-4 py-3">
                        <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-1">Pré-visualização · {{ nicheFor(variant).label }}</p>
                        <p class="text-sm text-zinc-700 whitespace-pre-line break-words">{{ preview(variant) }}</p>
                    </div>
                </div>
            </section>

            <InputError :message="form.errors.variants" />

            <p class="text-xs text-zinc-500">
                As mensagens são só suas: cada pessoa da equipe tem as próprias. Quem não responde volta para a fila
                {{ messages.follow_up_days[0] }} dias depois da primeira mensagem e de novo {{ messages.follow_up_days[1] }} dias depois; aí sai da fila.
            </p>

            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" @click="restoreAll" class="mr-auto px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Voltar tudo ao padrão</button>
                <button type="button" @click="$emit('close')" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-teal-600 hover:bg-teal-700 text-white disabled:opacity-60">Salvar</button>
            </div>
        </form>
    </Dialog>
</template>
