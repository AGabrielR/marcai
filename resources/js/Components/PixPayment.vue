<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { formatMoney } from '@/format'

const props = defineProps({
    payment: { type: Object, required: true },
    startUrl: { type: String, required: true },
    statusUrl: { type: String, required: true },
    autoStart: { type: Boolean, default: false },
    laterKey: { type: String, default: null },
    deadline: { type: String, default: null },
    requiredTitle: { type: String, default: 'Falta o Pix para garantir o horário' },
})

const emit = defineEmits(['paid', 'expired'])

const state = ref(props.payment)
const starting = ref(false)
const error = ref(null)
const copied = ref(false)
const now = ref(Date.now())
const later = ref(readLater())

let poller = null
let ticker = null

function readLater() {
    if (!props.laterKey) {
        return false
    }

    try {
        return localStorage.getItem(props.laterKey) === '1'
    } catch {
        return false
    }
}

function payLater() {
    later.value = true

    try {
        localStorage.setItem(props.laterKey, '1')
    } catch {
        //
    }
}

function payNow() {
    later.value = false

    try {
        localStorage.removeItem(props.laterKey)
    } catch {
        //
    }

    start()
}

const pix = computed(() => state.value?.pix || null)
const target = computed(() => props.deadline || pix.value?.expires_at || null)
const secondsLeft = computed(() => (target.value ? Math.max(0, Math.floor((new Date(target.value).getTime() - now.value) / 1000)) : null))
const countdown = computed(() => {
    if (secondsLeft.value === null) {
        return null
    }

    const minutes = Math.floor(secondsLeft.value / 60)
    const seconds = String(secondsLeft.value % 60).padStart(2, '0')

    return `${minutes}:${seconds}`
})

async function start() {
    if (starting.value) {
        return
    }

    starting.value = true
    error.value = null

    try {
        const { data } = await axios.post(props.startUrl)
        state.value = data.payment
        watchPayment()
    } catch (failure) {
        error.value = failure?.response?.data?.errors?.payment?.[0]
            || failure?.response?.data?.message
            || 'Não foi possível gerar o Pix agora. Tente de novo em instantes.'
    } finally {
        starting.value = false
    }
}

async function check() {
    try {
        const { data } = await axios.get(props.statusUrl)
        state.value = data.payment

        if (data.payment?.state === 'paid') {
            stopPolling()
            emit('paid', data)
        } else if (data.payment?.state === 'expired' || !data.payment) {
            stopPolling()
            emit('expired', data)
        }
    } catch {
        //
    }
}

function watchPayment() {
    stopPolling()

    if (pix.value) {
        poller = setInterval(check, 5000)
    }
}

function stopPolling() {
    if (poller) {
        clearInterval(poller)
        poller = null
    }
}

async function copy() {
    try {
        await navigator.clipboard.writeText(pix.value.code)
        copied.value = true
        setTimeout(() => { copied.value = false }, 2500)
    } catch {
        error.value = 'Não deu para copiar sozinho. Toque e segure no código para copiar.'
    }
}

watch(() => props.payment, (value) => {
    state.value = value
})

watch(secondsLeft, (value) => {
    if (value === 0 && pix.value) {
        check()
    }
})

onMounted(() => {
    ticker = setInterval(() => { now.value = Date.now() }, 1000)

    if (pix.value) {
        watchPayment()
    } else if (props.autoStart && state.value?.state === 'open') {
        start()
    }
})

onBeforeUnmount(() => {
    stopPolling()

    if (ticker) {
        clearInterval(ticker)
    }
})
</script>

<template>
    <div class="rounded-3xl bg-zinc-50 px-5 py-5" data-pix-payment>
        <template v-if="state?.state === 'paid'">
            <p class="text-sm font-bold text-zinc-900">Pagamento recebido pelo Pix</p>
            <p class="text-xs text-zinc-500 mt-1">
                {{ formatMoney(state.amount) }} confirmados.
                <template v-if="state.remaining > 0">O restante, {{ formatMoney(state.remaining) }}, é pago no local.</template>
            </p>
        </template>

        <template v-else-if="state?.state === 'expired'">
            <p class="text-sm font-bold text-zinc-900">O tempo para pagar acabou</p>
            <p class="text-xs text-zinc-500 mt-1">O horário foi liberado. Se ainda quiser, é só agendar de novo.</p>
        </template>

        <template v-else-if="pix">
            <p class="text-sm font-bold text-zinc-900">Pague {{ formatMoney(pix.amount) }} pelo Pix</p>
            <p v-if="state.deposit" class="text-xs text-zinc-500 mt-1">É o sinal. O restante, {{ formatMoney(state.total - state.amount) }}, é pago no local.</p>
            <p class="text-xs text-zinc-500 mt-1">
                Abra o app do seu banco, escolha Pix e leia o QR code ou use o copia e cola.
                <template v-if="countdown">Vale por mais <b class="text-zinc-700">{{ countdown }}</b>.</template>
            </p>

            <div class="theme-static mx-auto mt-4 w-56 h-56 rounded-2xl bg-white p-2 [&_svg]:w-full [&_svg]:h-full" v-html="pix.qr" data-pix-qr />

            <p class="mt-4 rounded-2xl bg-white px-4 py-3 text-[11px] font-mono text-zinc-600 break-all select-all" data-pix-code>{{ pix.code }}</p>

            <button
                type="button"
                @click="copy"
                class="w-full mt-3 py-3.5 rounded-2xl text-[15px] font-bold active:opacity-80"
                :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                data-pix-copy
            >
                {{ copied ? 'Código copiado' : 'Copiar código Pix' }}
            </button>
            <p class="text-[11px] text-zinc-600 text-center mt-3">Assim que o banco confirmar, esta tela muda sozinha.</p>
        </template>

        <template v-else-if="state?.state === 'open'">
            <template v-if="state.mode === 'required'">
                <p class="text-sm font-bold text-zinc-900">{{ starting ? 'Gerando o Pix...' : requiredTitle }}</p>
                <p v-if="state.deposit" class="text-xs text-zinc-500 mt-1">É um sinal de {{ formatMoney(state.amount) }}. O restante, {{ formatMoney(state.total - state.amount) }}, é pago no local.</p>
                <button
                    v-if="!starting"
                    type="button"
                    @click="start"
                    class="w-full mt-3 py-3.5 rounded-2xl text-[15px] font-bold active:opacity-80"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    Gerar o Pix de {{ formatMoney(state.amount) }}
                </button>
            </template>

            <template v-else-if="later">
                <p class="text-sm text-zinc-600">Combinado: você paga no local.</p>
                <button type="button" @click="payNow" class="mt-2 px-4 py-2 rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 active:opacity-70">
                    Prefiro pagar agora no Pix
                </button>
            </template>

            <template v-else>
                <p class="text-sm font-bold text-zinc-900">Quer já deixar pago?</p>
                <p v-if="state.club_amount > 0" class="text-xs text-zinc-500 mt-1">A sua assinatura cobre {{ formatMoney(state.club_amount) }}. Falta {{ formatMoney(state.total) }}.</p>
                <div class="grid gap-2 mt-3">
                    <button
                        type="button"
                        :disabled="starting"
                        @click="start"
                        class="w-full py-3.5 rounded-2xl text-[15px] font-bold active:opacity-80 disabled:opacity-60"
                        :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                        data-pix-now
                    >
                        {{ starting ? 'Gerando o Pix...' : `Pagar agora no Pix · ${formatMoney(state.amount)}` }}
                    </button>
                    <button type="button" @click="payLater" class="w-full py-3.5 rounded-2xl bg-zinc-100 text-zinc-600 text-[15px] font-bold active:bg-zinc-200" data-pix-later>
                        Pagar no local
                    </button>
                </div>
            </template>
        </template>

        <p v-if="error" class="text-sm text-red-600 mt-3">{{ error }}</p>
    </div>
</template>
