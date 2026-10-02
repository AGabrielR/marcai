<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
    name: { type: String, default: 'Marcaí' },
})

const otherBrowser = /CriOS|FxiOS|EdgiOS|OPiOS/i.test(typeof navigator !== 'undefined' ? navigator.userAgent : '')

const steps = computed(() => (otherBrowser
    ? ['share-top', 'sheet', 'confirm', 'home']
    : ['more', 'menu', 'sheet', 'confirm', 'home']))

const current = ref(0)
let timer = null

function play() {
    stop()

    try {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return
        }
    } catch {
        return
    }

    timer = setInterval(() => {
        current.value = (current.value + 1) % steps.value.length
    }, 2800)
}

function stop() {
    if (timer) {
        clearInterval(timer)
        timer = null
    }
}

function choose(index) {
    current.value = index
    play()
}

const frame = computed(() => steps.value[current.value])

onMounted(play)
onBeforeUnmount(stop)
</script>

<template>
    <div data-ios-install-guide>
        <div class="theme-static rounded-3xl bg-zinc-100 py-5 flex justify-center">
            <div class="relative w-[172px] h-[312px] rounded-[30px] border-[6px] border-zinc-900 bg-white overflow-hidden shadow-lg">
                <div class="absolute top-1.5 left-1/2 -translate-x-1/2 w-14 h-4 rounded-full bg-zinc-900" />

                <template v-if="frame !== 'home'">
                    <div class="px-3 pt-8 space-y-2">
                        <div v-if="frame === 'share-top'" class="relative flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1.5">
                            <span class="text-[8px] text-zinc-500 flex-1 truncate" data-truncate-ok>marcaionline.com.br</span>
                            <span class="relative w-5 h-5 rounded-full bg-white flex items-center justify-center text-blue-500">
                                <span class="absolute inset-0 rounded-full ring-2 ring-blue-500 animate-ping" />
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0L8 7m4-4 4 4M5 11v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8" /></svg>
                            </span>
                        </div>
                        <div class="h-16 rounded-xl" style="background: var(--brand, #0D9488); opacity: .85" />
                        <div class="h-2.5 w-3/4 rounded-full bg-zinc-200" />
                        <div class="h-2.5 w-1/2 rounded-full bg-zinc-200" />
                        <div class="h-9 rounded-lg bg-zinc-100" />
                        <div class="h-9 rounded-lg bg-zinc-100" />
                    </div>

                    <div v-if="frame === 'more' || frame === 'menu'" class="absolute bottom-3 inset-x-2.5 flex items-center gap-1.5">
                        <span class="w-7 h-7 rounded-full bg-white shadow flex items-center justify-center text-zinc-700 text-[10px]">‹</span>
                        <span class="flex-1 h-7 rounded-full bg-white shadow px-2 flex items-center text-[8px] text-zinc-500">marcaionline.com.br</span>
                        <span class="relative w-7 h-7 rounded-full bg-white shadow flex items-center justify-center text-zinc-800 text-[11px] font-bold tracking-tighter">
                            <span v-if="frame === 'more'" class="absolute inset-0 rounded-full ring-2 ring-blue-500 animate-ping" />
                            •••
                        </span>
                    </div>

                    <div v-if="frame === 'menu'" class="absolute bottom-12 right-2.5 w-[118px] rounded-2xl bg-white shadow-xl border border-zinc-100 py-1 text-[9px] text-zinc-700">
                        <div class="relative flex items-center justify-between px-2.5 py-1.5 bg-blue-50 font-semibold text-blue-600">
                            Compartilhar
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0L8 7m4-4 4 4M5 11v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8" /></svg>
                            <span class="absolute inset-0 ring-2 ring-blue-500 rounded animate-pulse" />
                        </div>
                        <div class="px-2.5 py-1.5">Adicionar favorito</div>
                        <div class="px-2.5 py-1.5">Nova aba</div>
                    </div>

                    <div v-if="frame === 'sheet'" class="absolute inset-x-0 bottom-0 h-[62%] rounded-t-2xl bg-zinc-50 shadow-2xl px-2.5 pt-2.5 space-y-1.5 text-[9px] text-zinc-700">
                        <div class="mx-auto w-8 h-1 rounded-full bg-zinc-300 mb-2" />
                        <div class="rounded-lg bg-white px-2.5 py-2">Copiar</div>
                        <div class="relative rounded-lg bg-white px-2.5 py-2 flex items-center justify-between font-semibold text-zinc-900">
                            Adicionar à Tela de Início
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="4" /><path stroke-linecap="round" d="M12 8v8M8 12h8" /></svg>
                            <span class="absolute inset-0 rounded-lg ring-2 ring-blue-500 animate-pulse" />
                        </div>
                        <div class="rounded-lg bg-white px-2.5 py-2">Adicionar aos Favoritos</div>
                        <div class="rounded-lg bg-white px-2.5 py-2">Imprimir</div>
                    </div>

                    <div v-if="frame === 'confirm'" class="absolute inset-0 bg-zinc-50 px-2.5 pt-7 text-[9px] text-zinc-700">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-blue-500">Cancelar</span>
                            <span class="font-semibold text-zinc-900">Tela de Início</span>
                            <span class="relative font-bold text-blue-600 px-1">
                                Adicionar
                                <span class="absolute -inset-1 rounded ring-2 ring-blue-500 animate-pulse" />
                            </span>
                        </div>
                        <div class="rounded-xl bg-white p-2 flex items-center gap-2">
                            <img src="/app-icon-180.png" alt="" class="w-8 h-8 rounded-lg" />
                            <span class="font-semibold text-zinc-900 truncate" data-truncate-ok>{{ props.name }}</span>
                        </div>
                        <div class="rounded-xl bg-white p-2 mt-2 flex items-center justify-between">
                            Abrir como App Web
                            <span class="w-6 h-3.5 rounded-full bg-green-500 relative"><span class="absolute right-0.5 top-0.5 w-2.5 h-2.5 rounded-full bg-white" /></span>
                        </div>
                    </div>
                </template>

                <div v-else class="absolute inset-0 bg-gradient-to-b from-sky-300 to-indigo-400 px-3 pt-9">
                    <div class="grid grid-cols-4 gap-2.5">
                        <span v-for="index in 7" :key="index" class="aspect-square rounded-lg bg-white/40" />
                        <span class="relative aspect-square">
                            <img src="/app-icon-180.png" alt="" class="w-full h-full rounded-lg" />
                            <span class="absolute -inset-1 rounded-xl ring-2 ring-white animate-ping" />
                        </span>
                    </div>
                    <p class="mt-1 text-right text-[7px] font-semibold text-white truncate" data-truncate-ok>{{ props.name }}</p>
                </div>
            </div>
        </div>

        <ol class="mt-4 space-y-1.5">
            <li v-for="(step, index) in steps" :key="step">
                <button
                    type="button"
                    @click="choose(index)"
                    class="w-full flex items-start gap-3 rounded-2xl px-3 py-2.5 text-left text-sm transition-colors"
                    :class="index === current ? 'bg-zinc-100 text-zinc-900' : 'text-zinc-500 hover:bg-zinc-50'"
                >
                    <span
                        class="w-6 h-6 rounded-lg text-xs font-bold flex items-center justify-center shrink-0 mt-px"
                        :class="index === current ? 'brand-solid' : 'bg-zinc-100 text-zinc-500'"
                    >{{ index + 1 }}</span>
                    <span class="min-w-0 leading-relaxed">
                        <template v-if="step === 'more'">Toque em <b>•••</b>, no canto da barra do Safari.</template>
                        <template v-else-if="step === 'menu'">Toque em <b>Compartilhar</b>.</template>
                        <template v-else-if="step === 'share-top'">Toque em <b>Compartilhar</b> (o quadrado com a seta), ao lado do endereço.</template>
                        <template v-else-if="step === 'sheet'">Desça a lista e toque em <b>Adicionar à Tela de Início</b>.</template>
                        <template v-else-if="step === 'confirm'">Deixe <b>Abrir como App Web</b> ligado e toque em <b>Adicionar</b>.</template>
                        <template v-else>Pronto. Abra sempre pelo ícone novo: é por ele que os avisos chegam.</template>
                    </span>
                </button>
            </li>
        </ol>

        <p v-if="!otherBrowser" class="mt-3 text-xs text-zinc-500 leading-relaxed">
            Em iPhone com sistema mais antigo, o <b>Compartilhar</b> já aparece direto na barra de baixo: comece pelo passo 2.
        </p>
    </div>
</template>
