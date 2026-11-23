<script setup>
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import PanelLayout from '@/Layouts/PanelLayout.vue'
import { readableInk, readableOn } from '@/contrast'

const props = defineProps({
    url: { type: String, required: true },
    displayUrl: { type: String, required: true },
    qr: { type: String, required: true },
    shared: { type: Boolean, default: false },
})

const page = usePage()
const tenant = computed(() => page.props.tenant || {})
const isOrders = computed(() => tenant.value.sells_products === true)
const brand = computed(() => tenant.value.primary_color || '#0D9488')
const brandText = computed(() => readableOn(brand.value))
const brandInk = computed(() => readableInk(brand.value))
const copied = ref(false)

const headline = computed(() => (isOrders.value ? 'Faça seu pedido pelo celular' : 'Agende pelo celular'))
const subline = computed(() => (isOrders.value
    ? 'Escolha, monte o carrinho e combine a retirada ou a entrega.'
    : 'Escolha o serviço, o dia e o horário em menos de um minuto.'))

const instagramText = computed(() => (isOrders.value
    ? `Faça seu pedido pelo link: ${props.displayUrl}`
    : `Agende pelo link: ${props.displayUrl}`))

function markShared() {
    if (!props.shared) {
        router.post('/painel/divulgar/compartilhado', {}, { preserveScroll: true, preserveState: true })
    }
}

async function copy(text) {
    try {
        await navigator.clipboard.writeText(text)
        copied.value = text
        setTimeout(() => {
            copied.value = false
        }, 2500)
    } catch {
        copied.value = false
    }

    markShared()
}

function printPoster() {
    markShared()
    window.print()
}

function downloadQr() {
    try {
        const blob = new Blob([props.qr], { type: 'image/svg+xml' })
        const link = document.createElement('a')
        link.href = URL.createObjectURL(blob)
        link.download = `qrcode-${tenant.value.slug || 'marcai'}.svg`
        link.click()
        setTimeout(() => URL.revokeObjectURL(link.href), 1000)
    } catch {
        return
    }

    markShared()
}
</script>

<template>
    <Head title="Divulgar" />

    <PanelLayout title="Divulgar" subtitle="O seu link, o QR code e um cartaz pronto para o balcão">
        <div class="grid gap-6 lg:grid-cols-[1fr_minmax(0,420px)]" data-promote>
            <div class="space-y-4 print:hidden">
                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-1">Seu link</h2>
                    <p class="text-xs text-zinc-500 mb-4">É por ele que o cliente {{ isOrders ? 'faz o pedido' : 'agenda' }} sozinho, sem instalar nada.</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="flex-1 min-w-0 rounded-xl bg-zinc-50 px-4 py-2.5 text-sm font-semibold text-zinc-800 break-all">{{ displayUrl }}</p>
                        <button type="button" @click="copy(url)" class="px-4 py-2.5 rounded-xl text-sm font-semibold brand-solid">
                            {{ copied === url ? 'Copiado!' : 'Copiar link' }}
                        </button>
                    </div>
                </section>

                <section class="surface p-5 sm:p-6">
                    <h2 class="text-sm font-bold text-zinc-800 mb-3">Onde colocar</h2>
                    <ul class="space-y-3 text-sm text-zinc-600">
                        <li>
                            <p class="font-semibold text-zinc-800">Bio do Instagram</p>
                            <p class="text-xs text-zinc-500 break-words">"{{ instagramText }}"</p>
                            <button type="button" @click="copy(instagramText)" class="mt-1 px-3 py-2.5 sm:py-1.5 rounded-lg bg-white border border-zinc-300 text-xs font-semibold brand-text hover:bg-zinc-50">
                                {{ copied === instagramText ? 'Copiado!' : 'Copiar texto' }}
                            </button>
                        </li>
                        <li>
                            <p class="font-semibold text-zinc-800">Status e mensagem automática do WhatsApp</p>
                            <p class="text-xs text-zinc-500">{{ isOrders ? 'Quem pedir pelo WhatsApp recebe o link e monta o pedido sozinho.' : 'Quem pedir horário pelo WhatsApp recebe o link e resolve sozinho.' }}</p>
                        </li>
                        <li>
                            <p class="font-semibold text-zinc-800">Balcão, espelho e vitrine</p>
                            <p class="text-xs text-zinc-500">Imprima o cartaz ao lado: o cliente aponta a câmera e já cai na sua página.</p>
                        </li>
                    </ul>
                </section>

                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="printPoster" class="px-5 py-2.5 rounded-full text-sm font-semibold brand-solid" data-print-poster>
                        Imprimir ou salvar em PDF
                    </button>
                    <button type="button" @click="downloadQr" class="px-5 py-2.5 rounded-full text-sm font-semibold bg-white text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-50">
                        Baixar só o QR code
                    </button>
                </div>
                <p class="text-xs text-zinc-600">No celular, a impressão abre o "Salvar como PDF" do próprio navegador.</p>
            </div>

            <div class="poster-wrap">
                <article id="poster" class="poster theme-static" :style="{ '--poster-brand': brand, '--poster-brand-text': brandText, '--poster-ink': brandInk }" data-poster>
                    <header class="poster-top">
                        <img v-if="tenant.logo_url" :src="tenant.logo_url" alt="" class="poster-logo" />
                        <p class="poster-name">{{ tenant.name }}</p>
                    </header>

                    <div class="poster-body">
                        <p class="poster-headline">{{ headline }}</p>
                        <p class="poster-sub">{{ subline }}</p>

                        <div class="poster-qr" v-html="qr" />

                        <p class="poster-hint">Aponte a câmera do celular</p>
                        <p class="poster-url">{{ displayUrl }}</p>
                    </div>

                    <footer class="poster-foot">Sem baixar aplicativo e sem criar conta</footer>
                </article>
            </div>
        </div>
    </PanelLayout>
</template>

<style>
.poster-wrap {
    container-type: inline-size;
}

.poster {
    width: 100%;
    aspect-ratio: 210 / 297;
    background: #fff;
    color: #18181b;
    border-radius: 24px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 24px 48px -24px rgba(24, 24, 27, 0.35);
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.poster-top {
    background: var(--poster-brand);
    color: var(--poster-brand-text);
    padding: 7cqw 8cqw 6cqw;
    display: flex;
    align-items: center;
    gap: 4cqw;
}

.poster-logo {
    width: 14cqw;
    height: 14cqw;
    object-fit: contain;
    border-radius: 3cqw;
    background: #fff;
    padding: 1.2cqw;
}

.poster-name {
    font-size: 6.4cqw;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.02em;
    overflow-wrap: anywhere;
}

.poster-body {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 4cqw 8cqw;
}

.poster-headline {
    font-size: 8.4cqw;
    font-weight: 800;
    line-height: 1.05;
    letter-spacing: -0.03em;
}

.poster-sub {
    font-size: 3.6cqw;
    color: #52525b;
    margin-top: 2.4cqw;
    max-width: 70cqw;
}

.poster-qr {
    width: 56cqw;
    margin-top: 6cqw;
    padding: 2cqw;
    border-radius: 4cqw;
    border: 0.8cqw solid var(--poster-ink);
    background: #fff;
}

.poster-qr svg {
    width: 100%;
    height: auto;
    display: block;
}

.poster-hint {
    font-size: 3.6cqw;
    font-weight: 700;
    margin-top: 4cqw;
}

.poster-url {
    font-size: 3.8cqw;
    font-weight: 800;
    color: var(--poster-ink);
    margin-top: 1cqw;
    overflow-wrap: anywhere;
}

.poster-foot {
    font-size: 3cqw;
    color: #71717a;
    text-align: center;
    padding: 0 8cqw 6cqw;
}

@media print {
    @page {
        size: A4;
        margin: 0;
    }

    body * {
        visibility: hidden !important;
    }

    #poster,
    #poster * {
        visibility: visible !important;
    }

    .poster-wrap {
        position: fixed;
        inset: 0;
        width: 210mm;
        height: 297mm;
    }

    #poster {
        position: absolute;
        inset: 0;
        width: 210mm;
        height: 297mm;
        border-radius: 0;
        box-shadow: none;
    }
}
</style>
