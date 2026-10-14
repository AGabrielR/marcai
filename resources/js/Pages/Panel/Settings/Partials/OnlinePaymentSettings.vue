<script setup>
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import PasswordInput from '@/Components/PasswordInput.vue'
import NumberInput from '@/Components/NumberInput.vue'
import { formatMoney } from '@/format'

const props = defineProps({
    settings: { type: Object, required: true },
})

const connectForm = useForm({
    access_token: '',
    webhook_secret: '',
})

const rulesForm = useForm({
    mode: props.settings.mode,
    deposit: props.settings.deposit_percent ? 'deposit' : 'total',
    deposit_percent: props.settings.deposit_percent || 30,
    hold_minutes: props.settings.hold_minutes,
})

const modes = [
    { value: 1, label: 'Não pedir', text: 'O site continua como hoje. O cliente paga no local.' },
    { value: 2, label: 'Oferecer', text: 'Depois de agendar, o cliente escolhe entre pagar agora no Pix ou pagar no local.' },
    { value: 3, label: 'Exigir', text: 'O horário só fica garantido depois do Pix. Sem pagamento no prazo, ele é liberado sozinho.' },
]

const requiring = computed(() => Number(rulesForm.mode) === 3)
const testForm = useForm({})

function runTest() {
    testForm.post('/painel/configuracoes/pagamento-online/teste', { preserveScroll: true })
}

const guide = computed(() => [
    {
        title: 'Tenha uma conta no Mercado Pago com chave Pix',
        text: 'É a conta que vai receber. Sem chave Pix cadastrada nela, o Mercado Pago não gera o Pix.',
        done: props.settings.connected,
    },
    {
        title: 'Crie uma aplicação no painel de desenvolvedor',
        text: 'Em Suas integrações, crie uma aplicação de Checkout Transparente e escolha a API de Orders. Depois ative as credenciais de produção.',
        done: props.settings.connected,
    },
    {
        title: 'Copie o Access Token de produção e conecte',
        text: 'É a credencial mais longa, começa com APP_USR- e termina num número. A Public Key é curta e não serve.',
        done: props.settings.connected,
    },
    {
        title: 'Teste a conexão',
        text: 'O botão Testar a conexão gera um Pix de R$ 1,00 na sua conta e cancela na hora, sem cobrar ninguém.',
        done: props.settings.connected && Boolean(props.settings.tested_at),
    },
    {
        title: 'Escolha como pedir o Pix',
        text: 'Oferecer deixa o cliente escolher; Exigir só garante o horário com o Pix pago.',
        done: props.settings.mode !== 1,
    },
    {
        title: 'Faça um agendamento de verdade e pague de outra conta',
        text: 'O Mercado Pago não deixa a mesma conta pagar a si mesma. Depois, é só devolver pelo app do Mercado Pago, se quiser.',
        done: props.settings.recent.length > 0,
    },
])
const doneCount = computed(() => guide.value.filter((step) => step.done).length)
const allDone = computed(() => doneCount.value === guide.value.length)
const copied = ref(false)

async function copyUrl() {
    try {
        await navigator.clipboard.writeText(props.settings.notification_url)
        copied.value = true
        setTimeout(() => { copied.value = false }, 2500)
    } catch {
        copied.value = false
    }
}

function connect() {
    connectForm.post('/painel/configuracoes/pagamento-online/conta', {
        preserveScroll: true,
        onSuccess: () => connectForm.reset(),
    })
}

function disconnect() {
    if (!window.confirm('Desconectar a conta? O site deixa de pedir Pix na hora.')) {
        return
    }

    router.delete('/painel/configuracoes/pagamento-online/conta', { preserveScroll: true })
}

function saveRules() {
    rulesForm
        .transform((data) => ({
            mode: data.mode,
            hold_minutes: data.hold_minutes,
            deposit_percent: Number(data.mode) === 3 && data.deposit === 'deposit' ? data.deposit_percent : null,
        }))
        .put('/painel/configuracoes/pagamento-online', { preserveScroll: true })
}
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] items-start" data-online-payment>
        <div class="space-y-6">
            <details class="surface p-5 sm:p-6" :open="!allDone" data-payment-guide>
                <summary class="cursor-pointer">
                    <span class="text-sm font-bold text-zinc-800">Passo a passo para receber Pix pelo site</span>
                    <span class="text-xs text-zinc-500 ml-2">{{ doneCount }} de {{ guide.length }}</span>
                </summary>
                <ol class="mt-4 space-y-3">
                    <li v-for="(step, index) in guide" :key="step.title" class="flex items-start gap-3">
                        <span
                            class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold shrink-0"
                            :class="step.done ? 'brand-solid' : 'bg-zinc-100 text-zinc-500'"
                        >
                            <svg v-if="step.done" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <template v-else>{{ index + 1 }}</template>
                        </span>
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-zinc-800">{{ step.title }}</span>
                            <span class="block text-xs text-zinc-500">{{ step.text }}</span>
                        </span>
                    </li>
                </ol>
            </details>

            <section class="surface p-5 sm:p-6">
                <h2 class="text-sm font-bold text-zinc-800">Conta do {{ settings.gateway }}</h2>

                <template v-if="settings.connected">
                    <p class="text-sm text-zinc-600 mt-2">
                        Conectada: <b class="text-zinc-800 break-words">{{ settings.account }}</b>
                    </p>
                    <p class="text-xs text-zinc-500 mt-1">O dinheiro do Pix cai direto nessa conta.</p>
                    <div class="flex flex-wrap gap-2 mt-4">
                        <button
                            type="button"
                            :disabled="testForm.processing"
                            @click="runTest"
                            class="px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:bg-zinc-50 disabled:opacity-60"
                            data-payment-test
                        >
                            {{ testForm.processing ? 'Testando...' : 'Testar a conexão' }}
                        </button>
                        <button
                            type="button"
                            @click="disconnect"
                            class="px-4 py-2 rounded-xl bg-white border border-zinc-300 text-sm font-semibold text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50"
                        >
                            Desconectar
                        </button>
                    </div>
                    <p class="text-xs text-zinc-500 mt-2">O teste gera um Pix de R$ 1,00 na sua conta e cancela na hora, sem cobrar ninguém.</p>
                    <InputError :message="testForm.errors.test" />
                </template>

                <form v-else @submit.prevent="connect" class="space-y-4 mt-3">
                    <ol class="text-xs text-zinc-500 space-y-1 list-decimal pl-4">
                        <li>Entre no Mercado Pago com a conta que vai receber, e abra o painel de desenvolvedor (Suas integrações).</li>
                        <li>Crie uma aplicação de <b>Checkout Transparente</b> com a <b>API de Orders</b> e abra as <b>credenciais de produção</b>.</li>
                        <li>
                            Copie o <b>Access Token</b> e cole abaixo. Cuidado: a <b>Public Key</b> também começa com APP_USR-, mas é curta. O Access Token é o mais
                            longo (uns 70 caracteres, terminando num número). Client ID e Client Secret não servem. Ele fica guardado criptografado e ninguém do Marcaí vê.
                        </li>
                    </ol>

                    <div>
                        <InputLabel value="Access Token de produção" required />
                        <PasswordInput v-model="connectForm.access_token" autocomplete="off" placeholder="APP_USR-1234567890123456-101215-a1b2c3...-123456789" />
                        <InputError :message="connectForm.errors.access_token" />
                    </div>

                    <details class="rounded-2xl surface-quiet px-4 py-3" data-webhook-help>
                        <summary class="text-sm font-semibold text-zinc-700 cursor-pointer">Aviso automático do Mercado Pago (opcional)</summary>
                        <div class="mt-3 space-y-3 text-xs text-zinc-500">
                            <p>Não é obrigatório. Sem ele o Marcaí confere os Pix sozinho: em poucos segundos com a tela do cliente aberta, e a cada minuto no resto do tempo. Com ele, a confirmação chega na hora.</p>
                            <ol class="space-y-1 list-decimal pl-4">
                                <li>Na sua aplicação do Mercado Pago, abra <b>Webhooks → Configurar notificações</b>, na aba de produção.</li>
                                <li>No campo de endereço (URL), cole o endereço abaixo. Ele <b>não abre no navegador</b>: quem usa é o Mercado Pago.</li>
                                <li>Marque o evento <b>Order (Mercado Pago)</b> e salve.</li>
                                <li>Copie a <b>assinatura secreta</b> que o Mercado Pago mostra e cole no campo abaixo.</li>
                            </ol>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-zinc-700 break-all min-w-0">{{ settings.notification_url }}</span>
                                <button type="button" @click="copyUrl" class="px-3 py-1.5 rounded-xl bg-white border border-zinc-300 text-xs font-semibold text-zinc-600 hover:bg-zinc-50 shrink-0">
                                    {{ copied ? 'Copiado' : 'Copiar endereço' }}
                                </button>
                            </div>
                            <div>
                                <InputLabel value="Assinatura secreta" />
                                <PasswordInput v-model="connectForm.webhook_secret" autocomplete="off" placeholder="Cole aqui, se configurou o aviso" />
                                <InputError :message="connectForm.errors.webhook_secret" />
                            </div>
                        </div>
                    </details>

                    <button type="submit" :disabled="connectForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60">
                        {{ connectForm.processing ? 'Conferindo...' : 'Conectar conta' }}
                    </button>
                </form>
            </section>

            <form @submit.prevent="saveRules" class="surface p-5 sm:p-6 space-y-5">
                <div>
                    <h2 class="text-sm font-bold text-zinc-800">Pagamento ao agendar pelo site</h2>
                    <p class="text-xs text-zinc-500 mt-1">Vale para agendamentos e pedidos feitos pela sua página. O que você marca pelo painel não muda.</p>
                </div>

                <div class="grid gap-2">
                    <label
                        v-for="option in modes"
                        :key="option.value"
                        class="flex items-start gap-3 rounded-2xl px-4 py-3 cursor-pointer surface-quiet"
                        :class="Number(rulesForm.mode) === option.value ? 'ring-2 ring-[var(--brand)]' : ''"
                    >
                        <input v-model="rulesForm.mode" type="radio" :value="option.value" class="mt-1 accent-[var(--brand)]" :disabled="!settings.connected && option.value !== 1" />
                        <span>
                            <span class="block text-sm font-semibold text-zinc-800">{{ option.label }}</span>
                            <span class="block text-xs text-zinc-500">{{ option.text }}</span>
                        </span>
                    </label>
                </div>
                <p v-if="!settings.connected" class="text-xs text-amber-600">Conecte a conta do {{ settings.gateway }} acima para poder escolher Oferecer ou Exigir.</p>
                <InputError :message="rulesForm.errors.mode" />

                <template v-if="requiring">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel value="Quanto pedir" />
                            <select v-model="rulesForm.deposit" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent">
                                <option value="total">O valor inteiro</option>
                                <option value="deposit">Um sinal</option>
                            </select>
                        </div>
                        <div v-if="rulesForm.deposit === 'deposit'">
                            <InputLabel value="Sinal" />
                            <NumberInput v-model="rulesForm.deposit_percent" suffix="%" placeholder="30" :max-digits="3" />
                            <InputError :message="rulesForm.errors.deposit_percent" />
                        </div>
                        <div>
                            <InputLabel value="Prazo para pagar" />
                            <select v-model="rulesForm.hold_minutes" class="w-full rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent">
                                <option v-for="minutes in settings.hold_options" :key="minutes" :value="minutes">{{ minutes }} minutos</option>
                            </select>
                            <p class="text-xs text-zinc-500 mt-1.5">Nesse tempo o horário fica segurado para a pessoa.</p>
                        </div>
                    </div>
                </template>

                <button type="submit" :disabled="rulesForm.processing" class="px-5 py-2.5 brand-solid text-sm font-semibold rounded-full disabled:opacity-60">
                    Salvar
                </button>
            </form>
        </div>

        <div class="space-y-6">
            <section class="surface-sunken p-5 space-y-3 text-xs text-zinc-600">
                <p><b class="text-zinc-800">Quem paga a taxa?</b> O {{ settings.gateway }} desconta a taxa dele de cada Pix, direto na sua conta, conforme o seu contrato com ele. O cliente paga o preço normal, e o Marcaí não fica com nada.</p>
                <p><b class="text-zinc-800">Assinatura:</b> o que a assinatura cobre não é cobrado no Pix. Se ela cobre tudo, o cliente nem vê o pagamento.</p>
                <p><b class="text-zinc-800">Cancelou um atendimento pago?</b> A devolução é feita por você, no app do {{ settings.gateway }}.</p>
                <p><b class="text-zinc-800">Mensalidade da assinatura:</b> a mensagem de cobrança no WhatsApp passa a levar um link para o cliente pagar pelo Pix.</p>
            </section>

            <section v-if="settings.recent.length" class="surface p-5">
                <h2 class="text-sm font-bold text-zinc-800 mb-3">Últimos Pix recebidos</h2>
                <div class="space-y-3">
                    <div v-for="item in settings.recent" :key="item.id" class="text-sm">
                        <p class="font-semibold text-zinc-800 break-words">{{ item.what }}</p>
                        <p class="text-xs text-zinc-500">
                            {{ formatMoney(item.amount) }}
                            <template v-if="item.fee !== null"> · taxa {{ formatMoney(item.fee) }} · você recebe {{ formatMoney(item.net ?? item.amount - item.fee) }}</template>
                            · {{ item.paid_at }}
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
