<script setup>
import { computed } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import FilePicker from '@/Components/FilePicker.vue'
import InputError from '@/Components/InputError.vue'
import MoneyInput from '@/Components/MoneyInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import TextInput from '@/Components/TextInput.vue'

const props = defineProps({
    enabled: { type: Boolean, default: false },
    draft: { type: Object, default: null },
    existing: { type: Object, default: () => ({ services: 0, hours: false }) },
    interval: { type: Number, default: 30 },
})

const page = usePage()
const labels = computed(() => page.props.tenant?.labels || {})
const isOrders = computed(() => page.props.tenant?.sells_products === true)
const itemsLabel = computed(() => (labels.value.catalog || 'Serviços').toLowerCase())

const readForm = useForm({ text: '', image: null })

const applyForm = useForm({
    services: (props.draft?.services || []).map((item) => ({ ...item })),
    days: props.draft?.days || [],
    apply_hours: (props.draft?.days || []).length > 0 && !props.existing.hours,
})

const placeholder = computed(() => isOrders.value
    ? 'Ex.: Bolo de pote R$ 12, brigadeiro gourmet R$ 3,50 a unidade, torta de limão R$ 65. Entrego de terça a sábado, das 9h às 18h.'
    : 'Ex.: Corte masculino R$ 40, 30 min. Barba R$ 30, 30 min. Corte e barba R$ 65, 1 hora. Atendo de segunda a sexta das 9h às 19h, com almoço das 12h às 13h, e sábado das 8h às 14h.')

function read() {
    readForm.post('/painel/configurar-com-ia/ler', { forceFormData: true, preserveScroll: true })
}

function addItem() {
    applyForm.services.push({ name: '', description: null, price: null, minutes: null })
}

function removeItem(index) {
    applyForm.services.splice(index, 1)
}

function apply() {
    applyForm.post('/painel/configurar-com-ia/cadastrar', { preserveScroll: true })
}

function restart() {
    router.delete('/painel/configurar-com-ia', { preserveScroll: true })
}

function ranges(day) {
    return day.ranges.map((range) => `${range.opens_at} às ${range.closes_at}`).join(' e ')
}
</script>

<template>
    <Head title="Preencher com IA" />

    <PanelLayout title="Preencher com IA" :subtitle="`Seus ${itemsLabel} e horários a partir do que você escrever ou fotografar`">
        <section v-if="!enabled" class="surface p-5 sm:p-6 max-w-2xl" data-setup-assistant-off>
            <p class="text-sm text-zinc-600">O preenchimento automático não está disponível agora. Você pode cadastrar normalmente pelo formulário.</p>
            <Link href="/painel/servicos/novo" class="inline-flex mt-4 px-5 py-2.5 brand-solid text-sm font-semibold rounded-full">
                Cadastrar pelo formulário
            </Link>
        </section>

        <form v-else-if="!draft" class="surface p-5 sm:p-6 max-w-2xl space-y-5" data-setup-assistant-read @submit.prevent="read">
            <div>
                <h2 class="text-sm font-bold text-zinc-800 mb-1">Escreva do seu jeito</h2>
                <p class="text-xs text-zinc-500">
                    Cole a sua tabela de preços ou escreva {{ isOrders ? 'o que você vende, com o preço,' : 'cada serviço, com o preço e quanto tempo leva,' }}
                    e os dias e horários em que atende. Nada é salvo antes de você conferir.
                </p>
            </div>

            <div>
                <textarea
                    v-model="readForm.text"
                    rows="7"
                    maxlength="4000"
                    :placeholder="placeholder"
                    class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    data-setup-text
                />
                <InputError :message="readForm.errors.text" />
            </div>

            <div>
                <p class="text-xs font-semibold text-zinc-500 mb-2">Ou mande uma foto da tabela, do cardápio ou do cartaz</p>
                <FilePicker label="Escolher foto" empty="Nenhuma foto escolhida" @picked="readForm.image = $event" />
                <InputError :message="readForm.errors.image" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" :disabled="readForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60" data-setup-read>
                    {{ readForm.processing ? 'Lendo, pode levar alguns segundos...' : 'Preencher para eu conferir' }}
                </button>
                <Link href="/painel/servicos/novo" class="px-5 py-2.5 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50">
                    Cadastrar à mão
                </Link>
            </div>
        </form>

        <form v-else class="max-w-3xl space-y-6" data-setup-assistant-draft @submit.prevent="apply">
            <p v-if="draft.notes" class="surface-sunken rounded-2xl px-4 py-3 text-sm text-zinc-700 break-words">{{ draft.notes }}</p>

            <section>
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="text-sm font-bold text-zinc-800">Confira os {{ itemsLabel }}</h2>
                    <p v-if="!isOrders" class="text-xs text-zinc-500">A agenda anda de {{ interval }} em {{ interval }} minutos; a duração é arredondada para cima.</p>
                </div>

                <div class="space-y-2.5">
                    <div v-for="(item, index) in applyForm.services" :key="index" class="surface-row px-4 sm:px-5 py-4 space-y-3" data-setup-item>
                        <div class="flex items-start gap-3">
                            <div class="flex-1 min-w-0">
                                <TextInput v-model="item.name" placeholder="Nome" maxlength="255" />
                                <InputError :message="applyForm.errors[`services.${index}.name`]" />
                            </div>
                            <button
                                type="button"
                                class="px-3 py-2.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 shrink-0"
                                @click="removeItem(index)"
                            >
                                Tirar
                            </button>
                        </div>
                        <div class="grid gap-3" :class="isOrders ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1 sm:grid-cols-3'">
                            <div>
                                <MoneyInput v-model="item.price" placeholder="Sem preço: sob consulta" />
                                <InputError :message="applyForm.errors[`services.${index}.price`]" />
                            </div>
                            <div v-if="!isOrders">
                                <NumberInput v-model="item.minutes" :placeholder="`Duração (${interval} min se vazio)`" suffix="min" :max-digits="3" />
                                <InputError :message="applyForm.errors[`services.${index}.minutes`]" />
                            </div>
                            <div>
                                <TextInput v-model="item.description" placeholder="Descrição (opcional)" maxlength="1000" />
                            </div>
                        </div>
                    </div>
                </div>

                <button type="button" class="mt-3 px-4 py-2 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50" @click="addItem">
                    Adicionar outro
                </button>
                <InputError :message="applyForm.errors.services" />
            </section>

            <section v-if="applyForm.days.length" class="surface p-5 sm:p-6" data-setup-hours>
                <h2 class="text-sm font-bold text-zinc-800 mb-3">Horários encontrados</h2>
                <div class="space-y-1.5 mb-4">
                    <p v-for="day in applyForm.days" :key="day.weekday" class="text-sm text-zinc-700 break-words">
                        <span class="font-semibold">{{ day.label }}:</span> {{ ranges(day) }}
                    </p>
                </div>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input v-model="applyForm.apply_hours" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-zinc-300 accent-[var(--brand)]" data-setup-apply-hours />
                    <span>
                        <span class="block text-sm font-semibold text-zinc-800">Usar estes horários</span>
                        <span class="block text-xs text-zinc-500">
                            {{ existing.hours ? 'Substitui os horários que você já cadastrou.' : 'Ficam como o seu horário de atendimento.' }}
                            Os dias que não aparecem aqui ficam fechados. Dá para mudar depois em Configurações.
                        </span>
                    </span>
                </label>
            </section>

            <div class="flex flex-wrap gap-3">
                <button type="submit" :disabled="applyForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60" data-setup-apply>
                    {{ applyForm.services.length ? `Cadastrar ${applyForm.services.length} ${applyForm.services.length === 1 ? 'item' : 'itens'}` : 'Salvar horários' }}
                </button>
                <button type="button" class="px-5 py-2.5 rounded-full bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50" @click="restart">
                    Começar de novo
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
