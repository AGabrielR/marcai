<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { isIos, isStandalone, pushDiagnostic, pushSubscribed, subscribeToPush, syncPushSubscription, unsubscribeFromPush } from '@/pwa'
import {
    clearHistory,
    history,
    markHistoryRead,
    notificationStatus,
    requestNotificationPermission,
    setSoundEnabled,
    soundEnabled,
    playChime,
} from '@/notifications'
import { openAnnouncement } from '@/announcements'

const page = usePage()

const status = ref('default')
const sound = ref(true)
const open = ref(false)
const push = ref(false)
const busy = ref(false)
const showSettings = ref(false)

const pushAvailable = computed(() => Boolean(page.props.push?.enabled && page.props.push?.public_key))
const announcements = computed(() => page.props.inbox?.items || [])
const unread = computed(() => history.value.filter((item) => !item.read).length + (page.props.inbox?.unread || 0))
const entries = computed(() => [
    ...history.value.map((item) => ({ ...item, source: 'local' })),
    ...announcements.value.map((item) => ({
        key: `announcement-${item.id}`,
        kind: 'announcement',
        source: 'server',
        title: item.title,
        name: item.sender,
        detail: item.body,
        at: item.published_at,
        read: item.read,
        announcement: item,
    })),
].sort((a, b) => new Date(b.at).getTime() - new Date(a.at).getTime()))
const needsSetup = computed(() => status.value !== 'granted')

const icons = {
    created: 'M12 6v6l4 2',
    reminder: 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0',
    payment: 'M3 10h18M7 15h4',
    announcement: 'M4 13V9a1 1 0 0 1 1-1h3l7-4v14l-7-4H5a1 1 0 0 1-1-1Zm4 1 1.5 5M19 9a3 3 0 0 1 0 4',
}

function openEntry(entry) {
    if (entry.source !== 'server') {
        return
    }

    close()
    openAnnouncement(entry.announcement)
}

function relative(at) {
    const diff = Math.round((Date.now() - new Date(at).getTime()) / 60000)

    if (!Number.isFinite(diff)) {
        return ''
    }

    if (diff < 1) {
        return 'agora'
    }

    if (diff < 60) {
        return `há ${diff} min`
    }

    if (diff < 1440) {
        return `há ${Math.floor(diff / 60)} h`
    }

    return new Date(at).toLocaleDateString('pt-BR')
}

function toggle() {
    open.value = !open.value
}

function close() {
    open.value = false
}

function onKey(event) {
    if (event.key === 'Escape') {
        close()
    }
}

function lockScroll(locked) {
    try {
        document.body.style.overflow = locked ? 'hidden' : ''
    } catch {
        // sem acesso ao body: a gaveta continua utilizável
    }
}

watch(open, (value) => {
    lockScroll(value && window.innerWidth < 640)

    if (value) {
        markHistoryRead()
    }
})

onMounted(async () => {
    status.value = notificationStatus()
    sound.value = soundEnabled()
    push.value = await pushSubscribed()

    if (push.value && pushAvailable.value) {
        push.value = await syncPushSubscription(page.props.push.public_key)
    }

    document.addEventListener('keydown', onKey)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey)
    lockScroll(false)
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

    if (next) {
        const result = await subscribeToPush(page.props.push.public_key)
        push.value = result.ok
    } else {
        push.value = !(await unsubscribeFromPush())
    }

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
    <div>
        <button
            type="button"
            @click="toggle"
            class="p-2 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 transition-colors relative"
            :title="needsSetup ? 'Ativar notificações' : 'Notificações'"
        >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0m6 0H9" />
            </svg>
            <span
                v-if="unread"
                class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center"
            >
                {{ unread > 9 ? '9+' : unread }}
            </span>
            <span
                v-else-if="needsSetup"
                class="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-amber-500"
            />
        </button>

        <Teleport to="body">
            <div v-if="open" class="fixed inset-0 z-50 bg-black/40 sm:bg-transparent" @click="close" />

            <div
                v-if="open"
                class="fixed z-50 bg-white shadow-xl shadow-zinc-900/10 ring-1 ring-zinc-900/5 flex flex-col
                       inset-x-0 bottom-0 rounded-t-3xl max-h-[85vh]
                       sm:inset-x-auto sm:bottom-auto sm:right-4 sm:top-[76px] sm:w-[22rem] sm:rounded-2xl sm:max-h-[70vh]"
            >
                <div class="h-1 w-10 rounded-full bg-zinc-300 mx-auto mt-2.5 sm:hidden" />

                <div class="flex items-center gap-2 px-5 pt-4 pb-3 shrink-0">
                    <p class="text-sm font-bold text-zinc-800 flex-1">Notificações</p>
                    <button
                        v-if="history.length"
                        type="button"
                        @click="clearHistory"
                        class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-white border border-zinc-300 text-zinc-600 hover:text-red-600 hover:border-red-200 hover:bg-red-50 transition-colors"
                    >
                        Limpar
                    </button>
                    <button
                        type="button"
                        @click="showSettings = !showSettings"
                        class="p-1.5 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 transition-colors"
                        :class="showSettings ? 'bg-zinc-100 text-zinc-700' : ''"
                        title="Preferências"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.3 4.3a1 1 0 0 1 1-.8h1.4a1 1 0 0 1 1 .8l.2 1.3a7 7 0 0 1 1.6.9l1.2-.5a1 1 0 0 1 1.2.4l.7 1.2a1 1 0 0 1-.2 1.3l-1 .8a7 7 0 0 1 0 1.8l1 .8a1 1 0 0 1 .2 1.3l-.7 1.2a1 1 0 0 1-1.2.4l-1.2-.5a7 7 0 0 1-1.6.9l-.2 1.3a1 1 0 0 1-1 .8h-1.4a1 1 0 0 1-1-.8l-.2-1.3a7 7 0 0 1-1.6-.9l-1.2.5a1 1 0 0 1-1.2-.4l-.7-1.2a1 1 0 0 1 .2-1.3l1-.8a7 7 0 0 1 0-1.8l-1-.8a1 1 0 0 1-.2-1.3l.7-1.2a1 1 0 0 1 1.2-.4l1.2.5a7 7 0 0 1 1.6-.9l.2-1.3ZM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" />
                        </svg>
                    </button>
                    <button type="button" @click="close" class="p-1.5 rounded-lg text-zinc-500 hover:text-zinc-700 hover:bg-zinc-100 sm:hidden">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                <div v-if="showSettings || needsSetup" class="px-5 pb-4 space-y-2.5 shrink-0 border-b border-zinc-100">
                    <button
                        v-if="status === 'default'"
                        type="button"
                        @click="enable"
                        class="w-full px-4 py-2.5 brand-solid text-sm font-semibold rounded-xl transition-colors"
                    >
                        Ativar notificações
                    </button>

                    <p v-else-if="status === 'denied'" class="text-xs text-amber-600">
                        O navegador bloqueou as notificações. Libere nas permissões do site para voltar a receber.
                    </p>

                    <p v-else-if="status === 'unsupported'" class="text-xs text-zinc-500">
                        Este navegador não suporta notificações. O aviso continua aparecendo na tela.
                    </p>

                    <button
                        v-if="pushAvailable && status === 'granted'"
                        type="button"
                        :disabled="busy"
                        @click="togglePush()"
                        class="flex items-center gap-3 w-full px-4 py-2.5 rounded-xl border transition-all disabled:opacity-60"
                        :class="push ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                    >
                        <div class="w-10 h-6 rounded-full transition-colors relative shrink-0" :class="push ? 'bg-green-500' : 'bg-zinc-300'">
                            <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="push ? 'left-5' : 'left-1'" />
                        </div>
                        <span class="text-sm font-medium text-left">
                            {{ push ? 'Avisa com o app fechado' : 'Só com o painel aberto' }}
                        </span>
                    </button>

                    <p v-if="pushDiagnostic" class="text-xs text-amber-600 leading-relaxed">
                        {{ pushDiagnostic }}
                    </p>

                    <p v-if="isIos && !isStandalone" class="text-xs text-zinc-500 leading-relaxed">
                        No iPhone, o aviso com o app fechado só funciona depois de instalar na tela de início:
                        toque em compartilhar e em "Adicionar à Tela de Início".
                    </p>

                    <button
                        type="button"
                        @click="toggleSound"
                        class="flex items-center gap-3 w-full px-4 py-2.5 rounded-xl border transition-all"
                        :class="sound ? 'border-green-300 bg-green-50 text-green-700' : 'border-zinc-300 bg-zinc-50 text-zinc-600'"
                    >
                        <div class="w-10 h-6 rounded-full transition-colors relative shrink-0" :class="sound ? 'bg-green-500' : 'bg-zinc-300'">
                            <div class="absolute top-1 w-4 h-4 bg-white rounded-full shadow transition-all" :class="sound ? 'left-5' : 'left-1'" />
                        </div>
                        <span class="text-sm font-medium">{{ sound ? 'Com som' : 'Sem som' }}</span>
                    </button>
                </div>

                <div class="overflow-y-auto flex-1 px-3 py-3">
                    <div v-if="!entries.length" class="text-center px-4 py-10">
                        <div class="w-12 h-12 rounded-2xl brand-soft flex items-center justify-center mx-auto mb-3">
                            <svg class="w-6 h-6 brand-text" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0m6 0H9" />
                            </svg>
                        </div>
                        <p class="text-sm font-semibold text-zinc-700">Nada por aqui ainda</p>
                        <p class="text-xs text-zinc-500 mt-1">
                            Pedidos, agendamentos e comunicados novos aparecem nesta lista assim que chegarem.
                        </p>
                    </div>

                    <component
                        :is="item.source === 'server' ? 'button' : 'div'"
                        v-for="item in entries"
                        :key="item.key"
                        :type="item.source === 'server' ? 'button' : undefined"
                        :data-announcement="item.source === 'server' ? item.announcement.id : undefined"
                        @click="openEntry(item)"
                        class="w-full text-left flex items-start gap-3 px-3 py-3 rounded-2xl hover:bg-zinc-50 transition-colors"
                    >
                        <div class="w-9 h-9 rounded-xl brand-soft flex items-center justify-center shrink-0 mt-0.5">
                            <svg class="w-4 h-4 brand-text" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="icons[item.kind] || icons.created" />
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline gap-2">
                                <p class="text-sm font-semibold text-zinc-800 break-words">{{ item.title }}</p>
                                <span class="text-[11px] text-zinc-600 shrink-0 ml-auto">{{ relative(item.at) }}</span>
                            </div>
                            <p class="text-sm text-zinc-600 break-words">{{ item.name }}</p>
                            <p v-if="item.detail" class="text-xs text-zinc-500 mt-0.5">{{ item.detail }}</p>
                        </div>
                        <span
                            v-if="item.source === 'server' && !item.read"
                            class="w-2 h-2 rounded-full bg-red-500 shrink-0 mt-2"
                            aria-label="Não lido"
                        />
                    </component>
                </div>
            </div>
        </Teleport>
    </div>
</template>
