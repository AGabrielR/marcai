<script setup>
import { computed, onMounted, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { pushSubscribed, subscribeToPush, unsubscribeFromPush } from '@/pwa'
import {
    notificationStatus,
    requestNotificationPermission,
    setSoundEnabled,
    soundEnabled,
    playChime,
} from '@/notifications'

const page = usePage()

const status = ref('default')
const sound = ref(true)
const open = ref(false)
const push = ref(false)
const busy = ref(false)

const pushAvailable = computed(() => Boolean(page.props.push?.enabled && page.props.push?.public_key))

onMounted(async () => {
    status.value = notificationStatus()
    sound.value = soundEnabled()
    push.value = await pushSubscribed()
})

async function enable() {
    status.value = await requestNotificationPermission()

    if (status.value !== 'granted') {
        return
    }

    playChime()

    await togglePush(true)
}

async function togglePush(force = null) {
    if (busy.value || !pushAvailable.value) {
        return
    }

    const next = force === null ? !push.value : force

    busy.value = true

    push.value = next
        ? await subscribeToPush(page.props.push.public_key)
        : !(await unsubscribeFromPush())

    busy.value = false
}

function toggleSound() {
    sound.value = !sound.value
    setSoundEnabled(sound.value)

    if (sound.value) {
        playChime()
    }
}
</script>

<template>
    <div class="relative">
        <button
            type="button"
            @click="open = !open"
            class="p-2 rounded-lg text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100 transition-colors relative"
            :title="status === 'granted' ? 'Notificações ligadas' : 'Ativar notificações'"
        >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0m6 0H9" />
            </svg>
            <span
                v-if="status !== 'granted'"
                class="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-amber-500"
            />
        </button>

        <div
            v-if="open"
            class="absolute right-0 mt-2 w-72 bg-white rounded-2xl shadow-xl shadow-zinc-900/10 ring-1 ring-zinc-900/5 p-4 z-50"
        >
            <p class="text-sm font-bold text-zinc-800">Avisos em tempo real</p>
            <p class="text-xs text-zinc-500 mt-1">
                Receba um alerta assim que chegar um pedido ou agendamento, mesmo com esta aba em segundo plano.
            </p>

            <button
                v-if="status === 'default'"
                type="button"
                @click="enable"
                class="w-full mt-3 px-4 py-2.5 brand-solid text-white text-sm font-semibold rounded-xl transition-colors"
            >
                Ativar notificações
            </button>

            <p v-else-if="status === 'granted'" class="mt-3 text-xs font-semibold text-green-600">
                Notificações ativadas neste aparelho.
            </p>

            <p v-else-if="status === 'denied'" class="mt-3 text-xs text-amber-600">
                O navegador bloqueou as notificações. Libere nas permissões do site para voltar a receber.
            </p>

            <p v-else class="mt-3 text-xs text-zinc-500">
                Este navegador não suporta notificações. O aviso continua aparecendo na tela.
            </p>

            <button
                v-if="pushAvailable && status === 'granted'"
                type="button"
                :disabled="busy"
                @click="togglePush()"
                class="flex items-center gap-3 w-full mt-3 px-4 py-2.5 rounded-xl border transition-all disabled:opacity-60"
                :class="push ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
            >
                <div class="w-10 h-6 rounded-full transition-colors relative shrink-0" :class="push ? 'bg-green-500' : 'bg-zinc-300'">
                    <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="push ? 'left-5' : 'left-1'" />
                </div>
                <span class="text-sm font-medium text-left">
                    {{ push ? 'Avisa com o app fechado' : 'Só com o painel aberto' }}
                </span>
            </button>

            <button
                type="button"
                @click="toggleSound"
                class="flex items-center gap-3 w-full mt-3 px-4 py-2.5 rounded-xl border transition-all"
                :class="sound ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
            >
                <div class="w-10 h-6 rounded-full transition-colors relative" :class="sound ? 'bg-green-500' : 'bg-zinc-300'">
                    <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="sound ? 'left-5' : 'left-1'" />
                </div>
                <span class="text-sm font-medium">{{ sound ? 'Com som' : 'Sem som' }}</span>
            </button>
        </div>
    </div>
</template>
