<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { readableOn } from '@/contrast'
import { trackClick, trackVisit, withSource } from '@/funnel'
import { formatMoney } from '@/format'

import painelAgenda from '@/../images/vitrine/painel-agenda.webp'
import painelRelatorios from '@/../images/vitrine/painel-relatorios.webp'
import painelPedidos from '@/../images/vitrine/painel-pedidos.webp'
import painelMobile from '@/../images/vitrine/painel-mobile.webp'
import painelClientes from '@/../images/vitrine/painel-clientes.webp'
import painelCliente from '@/../images/vitrine/painel-cliente.webp'
import painelEquipe from '@/../images/vitrine/painel-equipe.webp'
import painelComunicados from '@/../images/vitrine/painel-comunicados.webp'
import painelCobrancas from '@/../images/vitrine/painel-cobrancas.webp'
import painelNovoAgendamento from '@/../images/vitrine/painel-novo-agendamento.webp'
import painelClube from '@/../images/vitrine/painel-clube.webp'
import painelPromocoes from '@/../images/vitrine/painel-promocoes.webp'
import servicoDeSempre from '@/../images/vitrine/servico-de-sempre.webp'
import produtoDeSempre from '@/../images/vitrine/produto-de-sempre.webp'
import tatuagemPedido from '@/../images/vitrine/tatuagem-pedido.webp'
import tatuagemSinal from '@/../images/vitrine/tatuagem-sinal.webp'
import tatuagemRascunho from '@/../images/vitrine/tatuagem-rascunho.webp'
import painelOrcamentos from '@/../images/vitrine/painel-orcamentos.webp'
import domicilioOnde from '@/../images/vitrine/domicilio-onde.webp'
import domicilioDados from '@/../images/vitrine/domicilio-dados.webp'
import domicilioConfirmado from '@/../images/vitrine/domicilio-confirmado.webp'
import painelDomicilio from '@/../images/vitrine/painel-domicilio.webp'
import videoAgendamento from '@/../images/vitrine/agendamento.mp4'
import posterAgendamento from '@/../images/vitrine/agendamento-poster.webp'
import tempoAgendamento from '@/../images/vitrine/agendamento.json'
import videoPedido from '@/../images/vitrine/pedido.mp4'
import posterPedido from '@/../images/vitrine/pedido-poster.webp'
import tempoPedido from '@/../images/vitrine/pedido.json'

const customWork = {
    phones: [
        { image: tatuagemPedido, label: '1. O pedido', hint: 'Ideia, local, tamanho e fotos' },
        { image: tatuagemSinal, label: '2. O sinal', hint: 'Pix e comprovante pela página' },
        { image: tatuagemRascunho, label: '3. O rascunho', hint: 'Aprova ou pede ajuste' },
    ],
    items: [
        'Você responde com o valor e o tempo, e a pessoa só vê horários em que a sessão inteira cabe',
        'O sinal segura o horário: sem Pix no prazo, ele volta a ficar livre sozinho',
        'O comprovante chega com aviso no celular, e você confirma com um toque',
        'O rascunho vai pela página, e a pessoa aprova ou pede ajuste por lá',
        'Trabalho grande em várias sessões, com o valor dividido entre elas',
    ],
}

const homeService = {
    phones: [
        { image: domicilioOnde, label: '1. Onde', hint: 'No local ou em casa, com a região' },
        { image: domicilioDados, label: '2. O endereço', hint: 'Rua e ponto de referência' },
        { image: domicilioConfirmado, label: '3. Confirmado', hint: 'Deslocamento já no valor' },
    ],
    items: [
        'Você cadastra as regiões que atende, com o tempo para chegar em cada uma',
        'Os horários oferecidos já descontam o tempo de ida até a casa da cliente',
        'Taxa de deslocamento opcional por região, somada ao valor na hora',
        'Serviço só no local, só em casa ou a cliente escolhe',
        'Na agenda, o deslocamento aparece antes da visita, com o endereço e o mapa a um toque',
    ],
}

const showcase = {
    servicos: {
        video: videoAgendamento,
        poster: posterAgendamento,
        moments: tempoAgendamento.momentos,
        steps: [
            { label: 'Escolhe o serviço', hint: 'Com foto, preço e duração na tela' },
            { label: 'Escolhe o dia', hint: 'Só aparece dia em que você atende' },
            { label: 'Escolhe a hora', hint: 'Horário ocupado some sozinho' },
            { label: 'Confirma', hint: 'Nome e telefone, sem criar conta' },
        ],
    },
    produtos: {
        video: videoPedido,
        poster: posterPedido,
        moments: tempoPedido.momentos,
        steps: [
            { label: 'Monta o carrinho', hint: 'Com foto, preço e quantidade' },
            { label: 'Retirada ou entrega', hint: 'Com o endereço e a taxa somada na hora' },
            { label: 'Escolhe o dia', hint: 'Só aparece dia em que você produz' },
            { label: 'Escolhe a janela', hint: 'Com limite de pedidos por horário' },
            { label: 'Confirma', hint: 'Nome e telefone, sem criar conta' },
        ],
    },
}

const panels = [
    { key: 'agenda', label: 'Agenda do dia', body: 'Quem vem, a que horas e com quem. O dia inteiro numa tela.', image: painelAgenda },
    { key: 'pedidos', label: 'Pedidos', body: 'Cada pedido com os itens, o total e o endereço da entrega.', image: painelPedidos },
    { key: 'clientes', label: 'Clientes', body: 'Cada cliente com o histórico e quanto já gastou. Veja quem não vem há 30, 60 ou 90 dias e chame no WhatsApp com um toque.', image: painelClientes },
    { key: 'equipe', label: 'Equipe', body: 'Cada pessoa com o próprio acesso. O barbeiro vê só a agenda dele, a recepção vê o dia inteiro, e configuração e dinheiro ficam só com você.', image: painelEquipe },
    { key: 'comunicados', label: 'Comunicados', body: 'Recado para a equipe inteira ou para quem você escolher, com foto. Chega no celular de cada um, e você vê quem já leu.', image: painelComunicados },
]

const gestao = [
    { key: 'agendar', label: 'Agenda pelo painel', body: 'Cliente pediu pelo WhatsApp ou no balcão? Você agenda em segundos, até pacote recorrente: toda quinta, por 8 semanas, pulando o que já está ocupado.', image: painelNovoAgendamento },
    { key: 'receber', label: 'A receber', body: 'O que já foi feito e ainda não foi pago, com o valor na frente. Cobre pelo WhatsApp com a mensagem pronta e marque o pagamento: Pix, dinheiro ou cartão.', image: painelCobrancas },
    { key: 'faturamento', label: 'Faturamento', body: 'Quanto entrou de verdade e quanto está previsto, no dia, na semana e no mês. Sem planilha e sem caderninho.', image: painelRelatorios },
    { key: 'historico', label: 'Histórico do cliente', body: 'Quantas vezes veio, quanto gastou, quando foi a última visita e o que já está marcado.', image: painelCliente },
    { key: 'clube', label: 'Clube de assinatura', body: 'Venda pacote mensal: 4 manicures por R$ 120 ou barba à vontade. O sistema conta quantas vezes o cliente usou, cobre o atendimento sozinho e organiza a mensalidade. Pode valer só nos dias e horários mais vazios. Sem pagamento em 5 dias, a assinatura se encerra.', image: painelClube },
    { key: 'promocoes', label: 'Promoções', body: 'Dia das Mães, Black Friday, Natal: desconto percentual ou fixo, automático ou com cupom, para quem agenda no período ou para quem marca para o período. A página mostra o preço riscado sozinha.', image: painelPromocoes },
]

const regulars = [
    { label: 'Por horário', image: servicoDeSempre },
    { label: 'Sob encomenda', image: produtoDeSempre },
]

const video = ref(null)
const tocando = ref(false)
const autoplay = ref(true)

function tentarTocar(fromStart = false) {
    const el = video.value

    if (!el) {
        return
    }

    el.muted = true

    try {
        if (el.error) {
            el.load()
        }

        if (fromStart === true || el.ended || (el.duration && el.currentTime >= el.duration - 0.1)) {
            el.currentTime = 0
        }
    } catch {
        tocando.value = false
    }

    Promise.resolve(el.play())
        .then(() => { tocando.value = true })
        .catch(() => { tocando.value = false })
}

function onTempo() {
    const atual = video.value?.currentTime ?? 0
    let indice = 0

    current.value.moments.forEach((momento, i) => {
        if (atual >= momento) {
            indice = i
        }
    })

    stepIndex.value = indice
}

const demoPoints = [
    'Trinta minutos, por vídeo ou telefone',
    'Você agenda pelo sistema, não por formulário',
    'Levo a demonstração com o seu tipo de negócio',
    'Sem compromisso e sem cartão',
]

const mode = ref('servicos')
const stepIndex = ref(0)
const panelKey = ref('agenda')
const gestaoKey = ref('agendar')

const current = computed(() => showcase[mode.value])
const flow = computed(() => current.value.steps)
const currentStep = computed(() => flow.value[Math.min(stepIndex.value, flow.value.length - 1)])
const currentPanel = computed(() => panels.find((item) => item.key === panelKey.value) || panels[0])
const currentGestao = computed(() => gestao.find((item) => item.key === gestaoKey.value) || gestao[0])

let observer = null

function reducedMotion() {
    try {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches
    } catch {
        return false
    }
}

async function pickMode(value) {
    if (mode.value === value) {
        return
    }

    mode.value = value
    stepIndex.value = 0
    tocando.value = false

    await nextTick()
    tentarTocar(true)
}

function pickStep(index) {
    stepIndex.value = index

    const el = video.value

    if (!el) {
        return
    }

    try {
        el.currentTime = current.value.moments[index] ?? 0
    } catch {
        tocando.value = false
    }

    tentarTocar()
}

onMounted(() => {
    document.documentElement.classList.add('reveal-ready')

    const anchor = window.location.hash.slice(1)

    if (anchor) {
        setTimeout(() => document.getElementById(anchor)?.scrollIntoView(), 250)
    }

    if (!('IntersectionObserver' in window)) {
        document.querySelectorAll('[data-reveal]').forEach((el) => el.classList.add('is-visible'))
        return
    }

    observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.target.dataset.reveal !== undefined && entry.isIntersecting) {
                entry.target.classList.add('is-visible')
                observer.unobserve(entry.target)
            }
        })
    }, { rootMargin: '0px 0px -10% 0px', threshold: 0.05 })

    document.querySelectorAll('[data-reveal]').forEach((el) => observer.observe(el))

    autoplay.value = !reducedMotion()

    trackVisit().then((value) => {
        source.value = value
    })

    const stage = document.getElementById('vitrine')

    if (stage) {
        new IntersectionObserver((entries) => {
            if (!video.value) {
                return
            }

            if (entries[0].isIntersecting) {
                if (autoplay.value) {
                    tentarTocar()
                }
            } else {
                video.value.pause()
            }
        }, { threshold: 0.25 }).observe(stage)
    }
})

onBeforeUnmount(() => {
    observer?.disconnect()
    document.documentElement.classList.remove('reveal-ready')
})

const props = defineProps({
    tenants: { type: Array, default: () => [] },
    demoUrl: { type: String, default: null },
    contact: { type: Object, default: () => ({}) },
    plans: { type: Array, default: () => [] },
})

const annual = ref(true)

const planIncludes = [
    'Página de agendamento ou de pedidos com o seu nome, logo e cores',
    'O cliente marca sozinho, sem criar conta e sem baixar aplicativo',
    'Aviso no celular na hora de cada agendamento ou pedido',
    'Mensagem pronta no WhatsApp, sem cobrança por mensagem',
    'Cadastro de clientes e "repetir o da última vez" com um toque',
    'Cartaz com QR code para o balcão',
]

function planLimit(value, one, many, unlimited) {
    if (value === null || value === undefined) {
        return unlimited
    }

    return `${value} ${value === 1 ? one : many}`
}

function planWhatsapp(plan) {
    const message = encodeURIComponent(
        `Olá, Antonio! Vi o Marcaí e quero o plano ${plan.name}${annual.value ? ' anual' : ' mensal'}.`
    )

    return `https://wa.me/${props.contact.phone_digits}?text=${message}`
}

const source = ref('')
const demoHref = computed(() => withSource(props.demoUrl, source.value))
const freePageHref = computed(() => (source.value ? `/pagina-gratis?origem=${encodeURIComponent(source.value)}` : '/pagina-gratis'))

const whatsappUrl = computed(() => {
    const message = encodeURIComponent(
        'Olá, Antonio! Vi o Marcaí e quero saber mais sobre o sistema para o meu negócio.'
    )

    return `https://wa.me/${props.contact.phone_digits}?text=${message}`
})

const features = [
    {
        title: 'Seu endereço, sua cara',
        body: 'Cada negócio ganha um endereço próprio, com a sua cor e o seu logotipo. Nada de parecer com os outros.',
        icon: 'M3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18Zm9 9a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    },
    {
        title: 'Seu cliente agenda sozinho',
        body: 'Ele abre o link, escolhe e confirma pelo celular em menos de um minuto. Sem app para instalar, sem criar conta.',
        icon: 'M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z',
    },
    {
        title: 'Aviso antes de cada atendimento',
        body: 'Alguns minutos antes, o painel avisa na tela e com som quem está chegando e o que vai fazer.',
        icon: 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0m6 0H9',
    },
    {
        title: 'Confirmação no WhatsApp',
        body: 'Um toque e o WhatsApp abre com a mensagem pronta, do seu próprio número. Sem custo por mensagem.',
        icon: 'M21 11.5a8.4 8.4 0 0 1-12.3 7.4L3 21l2.2-5.6A8.4 8.4 0 1 1 21 11.5Z',
    },
    {
        title: 'Cada pessoa com sua agenda',
        body: 'Cinco barbeiros na mesma loja? Cada um com a própria agenda e o próprio acesso, vendo só os horários dele.',
        icon: 'M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m10-4.13a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z',
    },
    {
        title: 'Clube de assinatura',
        body: 'O cliente fiel paga por mês: 4 manicures, barba à vontade ou 4 bolos com pedido fixo toda semana. Você sabe quanto vai entrar antes do mês começar.',
        icon: 'M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7Zm10-2v14',
    },
    {
        title: 'O de sempre',
        body: 'Quem volta repete o último atendimento ou pedido com um toque. Menos passos até confirmar, mais gente voltando.',
        icon: 'M4 4v5h5M20 20v-5h-5M5.5 15a7 7 0 0 0 12.4 2.1M18.5 9A7 7 0 0 0 6.1 6.9',
    },
    {
        title: 'Quem sumiu, você chama',
        body: 'Veja quem não vem há 30, 60 ou 90 dias e chame no WhatsApp antes que vire cliente do concorrente.',
        icon: 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-1a6 6 0 0 1 10.5-4M18 15v3l2 1.5M22 18a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
    },
    {
        title: 'Recado para a equipe',
        body: 'Escala do feriado, preço novo, aviso importante: chega no celular de cada um, e você vê quem já leu.',
        icon: 'M4 13V9a1 1 0 0 1 1-1h3l7-4v14l-7-4H5a1 1 0 0 1-1-1Zm4 1 1.5 5M19 9a3 3 0 0 1 0 4',
    },
    {
        title: 'Pronto no primeiro dia',
        body: 'O painel mostra o que falta para a sua página ficar pronta, com um botão para cada ajuste. Dá para receber o primeiro cliente hoje.',
        icon: 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    },
    {
        title: 'Cartaz com QR code',
        body: 'Com o seu logotipo e a sua cor, pronto para imprimir e deixar no balcão. O cliente aponta a câmera e já está na sua página.',
        icon: 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5ZM13.5 14.25h2.25v2.25H13.5v-2.25ZM18 18.75h2.25V21H18v-2.25ZM18 14.25h2.25v2.25H18v-2.25ZM13.5 18.75h2.25V21H13.5v-2.25Z',
    },
    {
        title: 'Sua semana em números',
        body: 'Na tela inicial: quantos marcaram, quantos vieram pelo link sem você digitar e quanto entrou, comparando com a semana anterior.',
        icon: 'M3 3v18h18M7 15l4-4 3 3 5-6',
    },
]

const modes = [
    {
        tag: 'Para quem atende por horário',
        title: 'Barbearia, salão, manicure, estética, tatuagem',
        items: [
            'Serviços com duração própria — combo ocupa dois horários seguidos',
            'Horário de funcionamento por dia, com intervalo de almoço',
            'Pacote recorrente: a mesma pessoa, toda quinta, por 8 semanas',
            'Uma agenda para cada profissional e para cada unidade',
            'Quem volta repete o de sempre com um toque',
            'Clube: pacote mensal, com o uso e a mensalidade controlados',
            'Promoção de data comemorativa, automática ou com cupom',
            'Trabalho sob medida: orçamento com fotos, sinal por Pix e rascunho para aprovar',
            'Atendimento a domicílio: o horário já conta o tempo de chegar, com taxa por região',
        ],
    },
    {
        tag: 'Para quem vende sob encomenda',
        title: 'Confeitaria, marmita, artesanato, hortifrúti',
        items: [
            'Catálogo com preço e o cliente monta o carrinho',
            'Retirada ou entrega, com taxa e endereço',
            'Janela de entrega com limite de pedidos, não horário travado',
            'Pedido chega no painel com alerta sonoro na hora',
            'Cliente repete o último pedido com um toque',
            'Encomenda que chega por mensagem, anotada no painel com carrinho',
            'Clube por item: 4 bolos por mês, com pedido fixo toda semana',
            'Promoção de data comemorativa, automática ou com cupom',
        ],
    },
]
</script>

<template>
    <Head title="Marcaí — agenda e pedidos para o seu negócio" />

    <div class="theme-static min-h-screen bg-zinc-950 overflow-x-clip">
        <header class="max-w-6xl mx-auto px-5 py-6 flex items-center gap-3">
            <img src="/brand/marcai-mark.svg" alt="Marcaí" class="w-10 h-10 rounded-xl" />
            <p class="text-lg font-bold text-white max-[379px]:hidden">Marcaí</p>

            <Link
                href="/login"
                class="ml-auto inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-white/20 text-sm font-semibold text-white hover:bg-white/10 transition-colors whitespace-nowrap"
                data-landing-login
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3" />
                </svg>
                Entrar
            </Link>
            <a
                :href="whatsappUrl"
                @click="trackClick('clique_whatsapp')"
                target="_blank"
                rel="noopener"
                class="px-4 sm:px-5 py-2.5 bg-teal-600 hover:bg-teal-500 text-white text-sm font-semibold rounded-xl transition-colors whitespace-nowrap"
            >
                <span class="sm:hidden">WhatsApp</span>
                <span class="hidden sm:inline">Falar com a gente</span>
            </a>
        </header>

        <section class="max-w-6xl mx-auto px-5 pt-10 sm:pt-16 pb-16 grid lg:grid-cols-[1fr_auto] gap-12 lg:gap-16 items-center">
            <div>
            <p class="text-teal-400 text-sm font-semibold uppercase tracking-wider mb-4">Agenda e pedidos online</p>

            <h1 class="text-4xl sm:text-6xl font-bold text-white max-w-3xl leading-[1.05]">
                Marca aí que a gente cuida do resto.
            </h1>

            <p class="text-zinc-400 mt-6 max-w-2xl text-lg leading-relaxed">
                Seu cliente abre o link, escolhe e confirma pelo celular. Você vê tudo num painel só —
                com aviso na hora, confirmação no WhatsApp e os números do mês sem planilha nenhuma.
            </p>

            <div class="flex flex-col sm:flex-row gap-3 mt-8">
                <Link
                    :href="freePageHref"
                    class="inline-flex items-center justify-center gap-2 px-6 py-4 bg-teal-600 hover:bg-teal-500 text-white text-base font-bold rounded-2xl transition-colors"
                    data-free-page-cta
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v3m0 12v3M3 12h3m12 0h3M5.6 5.6l2.1 2.1m8.6 8.6 2.1 2.1M5.6 18.4l2.1-2.1m8.6-8.6 2.1-2.1" />
                    </svg>
                    Monte sua página grátis
                </Link>

                <a
                    v-if="demoUrl"
                    :href="demoHref"
                    @click="trackClick('clique_apresentacao')"
                    class="inline-flex items-center justify-center gap-2 px-6 py-4 bg-white/5 hover:bg-white/10 text-white text-base font-bold rounded-2xl border border-white/10 transition-colors"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z" />
                    </svg>
                    Agendar apresentação
                </a>

                <a
                    v-else
                    href="#como-funciona"
                    class="inline-flex items-center justify-center gap-2 px-6 py-4 bg-white/5 hover:bg-white/10 text-white text-base font-bold rounded-2xl border border-white/10 transition-colors"
                >
                    Como funciona
                </a>
            </div>

            <p class="text-zinc-500 text-sm mt-5">
                Prefere conversar?
                <a :href="whatsappUrl" @click="trackClick('clique_whatsapp')" target="_blank" rel="noopener" class="font-semibold text-zinc-300 underline underline-offset-4 hover:text-white">
                    Chame {{ contact.name }} no WhatsApp
                </a>
            </p>
            </div>

            <div class="hidden lg:block shrink-0">
                <div class="float-soft relative">
                    <div class="absolute -inset-10 bg-teal-500/20 blur-3xl rounded-full" />
                    <div class="relative w-[280px] rounded-[2.6rem] bg-zinc-800 p-[3px] ring-1 ring-white/20 shadow-2xl shadow-black/60">
                        <div class="rounded-[2.45rem] bg-black p-2">
                            <img
                                :src="painelMobile"
                                alt="Painel do Marcaí no celular"
                                width="780"
                                height="1688"
                                class="w-full rounded-[1.9rem] block"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="vitrine" class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <div class="rounded-[2rem] bg-white/5 border border-white/10 p-6 sm:p-10">
                <div class="flex flex-col sm:flex-row sm:items-end gap-4 mb-8">
                    <div class="flex-1 min-w-0">
                        <h2 class="text-2xl sm:text-3xl font-bold text-white">Veja o que o seu cliente vê</h2>
                        <p class="text-zinc-400 mt-2">
                            Do link até a confirmação, pelo celular, sem instalar nada e sem criar conta.
                        </p>
                    </div>

                    <div class="flex gap-1 bg-black/30 p-1 rounded-2xl w-fit shrink-0">
                        <button
                            type="button"
                            @click="pickMode('servicos')"
                            class="px-4 py-2 text-sm font-semibold rounded-xl transition-colors whitespace-nowrap"
                            :class="mode === 'servicos' ? 'bg-teal-600 text-white' : 'text-zinc-400 hover:text-white'"
                        >
                            Por horário
                        </button>
                        <button
                            type="button"
                            @click="pickMode('produtos')"
                            class="px-4 py-2 text-sm font-semibold rounded-xl transition-colors whitespace-nowrap"
                            :class="mode === 'produtos' ? 'bg-teal-600 text-white' : 'text-zinc-400 hover:text-white'"
                        >
                            Sob encomenda
                        </button>
                    </div>
                </div>

                <div class="grid lg:grid-cols-[auto_1fr] gap-10 lg:gap-14 items-center">
                    <div class="mx-auto lg:mx-0 relative shrink-0">
                        <div class="absolute -inset-8 bg-teal-500/15 blur-3xl rounded-full" />
                        <div class="relative w-[240px] sm:w-[268px] rounded-[2.4rem] bg-zinc-800 p-[3px] ring-1 ring-white/20 shadow-2xl shadow-black/60">
                            <div class="rounded-[2.25rem] bg-black p-1.5">
                            <div class="relative overflow-hidden rounded-[1.9rem] aspect-[780/1688] bg-zinc-950">
                                <video
                                    :key="mode"
                                    ref="video"
                                    :src="current.video"
                                    :poster="current.poster"
                                    :autoplay="autoplay"
                                    muted
                                    loop
                                    playsinline
                                    preload="metadata"
                                    class="absolute inset-0 w-full h-full object-cover object-top"
                                    @timeupdate="onTempo"
                                    @play="tocando = true"
                                    @pause="tocando = false"
                                    @ended="tentarTocar(true)"
                                />

                                <button
                                    v-if="!tocando"
                                    type="button"
                                    @click="tentarTocar()"
                                    class="absolute inset-0 flex items-center justify-center bg-black/30 transition-opacity"
                                    :aria-label="mode === 'servicos' ? 'Ver o agendamento acontecendo' : 'Ver o pedido acontecendo'"
                                >
                                    <span class="w-16 h-16 rounded-full bg-white/95 flex items-center justify-center shadow-xl">
                                        <svg class="w-7 h-7 text-zinc-900 ml-1" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M8 5v14l11-7z" />
                                        </svg>
                                    </span>
                                </button>
                            </div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <button
                            v-for="(item, index) in flow"
                            :key="item.label"
                            type="button"
                            @click="pickStep(index)"
                            class="w-full text-left flex items-start gap-4 px-5 py-4 rounded-2xl border transition-all"
                            :class="currentStep.label === item.label
                                ? 'border-teal-500/60 bg-teal-500/10'
                                : 'border-white/10 bg-transparent hover:bg-white/5'"
                        >
                            <span
                                class="w-8 h-8 rounded-xl flex items-center justify-center text-sm font-bold shrink-0 transition-colors"
                                :class="currentStep.label === item.label ? 'bg-teal-600 text-white' : 'bg-white/10 text-zinc-400'"
                            >
                                {{ index + 1 }}
                            </span>
                            <span class="min-w-0">
                                <span class="block font-bold text-white">{{ item.label }}</span>
                                <span class="block text-sm text-zinc-400 mt-0.5">{{ item.hint }}</span>
                            </span>
                        </button>

                        <p class="text-xs text-zinc-500 pt-3 pl-1">
                            Gravação real do sistema, em velocidade normal. Toque num passo para ir até ele.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <div class="rounded-[2rem] bg-white/5 border border-white/10 p-6 sm:p-10 grid lg:grid-cols-[1fr_auto] gap-10 items-center">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider text-teal-400">Quem volta</p>
                    <h2 class="text-2xl sm:text-3xl font-bold text-white mt-2">O de sempre, com um toque</h2>
                    <p class="text-zinc-400 mt-3 leading-relaxed">
                        Na segunda vez, o seu cliente não começa do zero. O site lembra do aparelho e oferece
                        o de sempre ou o da última vez: um toque escolhe tudo, e falta só o horário.
                    </p>
                    <ul class="mt-6 space-y-3">
                        <li v-for="item in ['Sem senha e sem criar conta, como na primeira vez', 'Serviço, profissional e unidade, ou o carrinho inteiro, sempre com o preço de hoje', 'Aparelho compartilhado? Um toque em “Não é você?” e ele esquece']" :key="item" class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <span class="text-sm text-zinc-300 leading-relaxed">{{ item }}</span>
                        </li>
                    </ul>
                </div>

                <div class="flex gap-4 sm:gap-6 justify-center">
                        <figure class="text-center">
                            <div class="w-[140px] sm:w-[190px] rounded-[1.9rem] bg-zinc-800 p-[3px] ring-1 ring-white/20 shadow-2xl shadow-black/60">
                                <div class="rounded-[1.75rem] bg-black p-1">
                                    <div class="overflow-hidden rounded-[1.5rem] aspect-[780/1688] bg-zinc-950">
                                        <img :src="regulars[0].image" :alt="'O de sempre: ' + 'Por horário'" loading="lazy" class="w-full h-full object-cover object-top" />
                                    </div>
                                </div>
                            </div>
                            <figcaption class="text-xs text-zinc-500 mt-3">Por horário</figcaption>
                        </figure>
                        <figure class="text-center">
                            <div class="w-[140px] sm:w-[190px] rounded-[1.9rem] bg-zinc-800 p-[3px] ring-1 ring-white/20 shadow-2xl shadow-black/60">
                                <div class="rounded-[1.75rem] bg-black p-1">
                                    <div class="overflow-hidden rounded-[1.5rem] aspect-[780/1688] bg-zinc-950">
                                        <img :src="regulars[1].image" :alt="'O de sempre: ' + 'Sob encomenda'" loading="lazy" class="w-full h-full object-cover object-top" />
                                    </div>
                                </div>
                            </div>
                            <figcaption class="text-xs text-zinc-500 mt-3">Sob encomenda</figcaption>
                        </figure>
                </div>
            </div>
        </section>

        <section id="tatuagem" class="max-w-6xl mx-auto px-5 pb-16 scroll-mt-6" data-reveal>
            <div class="rounded-[2rem] bg-white/5 border border-white/10 p-6 sm:p-10">
                <div class="grid lg:grid-cols-[1fr_auto] gap-10 items-center">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-teal-400">Tatuagem e trabalho sob medida</p>
                        <h2 class="text-2xl sm:text-3xl font-bold text-white mt-2">Orçamento, sinal e rascunho, sem se perder no WhatsApp</h2>
                        <p class="text-zinc-400 mt-3 leading-relaxed">
                            Cada tatuagem tem um tamanho e um valor. Em vez da agenda, a pessoa pede o orçamento pela sua página,
                            e cada pedido segue sozinho para a próxima etapa.
                        </p>
                        <ul class="mt-6 space-y-3">
                            <li v-for="item in customWork.items" :key="item" class="flex items-start gap-3">
                                <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                                </svg>
                                <span class="text-sm text-zinc-300 leading-relaxed">{{ item }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="grid grid-cols-3 gap-2.5 sm:gap-4 max-w-[600px] mx-auto w-full lg:w-[560px]">
                        <figure v-for="phone in customWork.phones" :key="phone.label" class="text-center min-w-0">
                            <div class="rounded-[1.4rem] sm:rounded-[1.9rem] bg-zinc-800 p-[3px] ring-1 ring-white/20 shadow-2xl shadow-black/60">
                                <div class="rounded-[1.25rem] sm:rounded-[1.75rem] bg-black p-0.5 sm:p-1">
                                    <div class="overflow-hidden rounded-[1.1rem] sm:rounded-[1.5rem] aspect-[780/1688] bg-zinc-950">
                                        <img :src="phone.image" :alt="phone.label" loading="lazy" class="w-full h-full object-cover object-top" />
                                    </div>
                                </div>
                            </div>
                            <figcaption class="mt-3">
                                <span class="block text-xs sm:text-sm font-semibold text-white">{{ phone.label }}</span>
                                <span class="block text-[11px] sm:text-xs text-zinc-500 mt-0.5">{{ phone.hint }}</span>
                            </figcaption>
                        </figure>
                    </div>
                </div>

                <div class="mt-10">
                    <p class="text-sm font-semibold text-white mb-3">E no seu painel, cada pedido na etapa certa</p>
                    <div class="rounded-2xl bg-zinc-900 ring-1 ring-white/10 overflow-hidden shadow-2xl shadow-black/50">
                        <div class="flex items-center gap-1.5 px-4 py-3 border-b border-white/10">
                            <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                            <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                            <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                        </div>
                        <img :src="painelOrcamentos" alt="Painel de orçamentos com o comprovante do sinal para conferir" loading="lazy" class="w-full aspect-[1800/1125] object-cover object-top bg-zinc-950" />
                    </div>
                </div>
            </div>
        </section>

        <section id="domicilio" class="max-w-6xl mx-auto px-5 pb-16 scroll-mt-6" data-reveal>
            <div class="rounded-[2rem] bg-white/5 border border-white/10 p-6 sm:p-10">
                <div class="grid lg:grid-cols-[auto_1fr] gap-10 items-center">
                    <div class="min-w-0 lg:order-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-teal-400">Atendimento a domicílio</p>
                        <h2 class="text-2xl sm:text-3xl font-bold text-white mt-2">Vai até a cliente? O horário já conta o caminho</h2>
                        <p class="text-zinc-400 mt-3 leading-relaxed">
                            Manicure, cabeleireira, estética ou personal: a cliente marca sozinha pela sua página, diz onde mora,
                            e o tempo de chegar até ela já fica reservado na sua agenda.
                        </p>
                        <ul class="mt-6 space-y-3">
                            <li v-for="item in homeService.items" :key="item" class="flex items-start gap-3">
                                <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                                </svg>
                                <span class="text-sm text-zinc-300 leading-relaxed">{{ item }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="grid grid-cols-3 gap-2.5 sm:gap-4 max-w-[600px] mx-auto w-full lg:w-[560px] lg:order-1">
                        <figure v-for="phone in homeService.phones" :key="phone.label" class="text-center min-w-0">
                            <div class="rounded-[1.4rem] sm:rounded-[1.9rem] bg-zinc-800 p-[3px] ring-1 ring-white/20 shadow-2xl shadow-black/60">
                                <div class="rounded-[1.25rem] sm:rounded-[1.75rem] bg-black p-0.5 sm:p-1">
                                    <div class="overflow-hidden rounded-[1.1rem] sm:rounded-[1.5rem] aspect-[780/1688] bg-zinc-950">
                                        <img :src="phone.image" :alt="phone.label" loading="lazy" class="w-full h-full object-cover object-top" />
                                    </div>
                                </div>
                            </div>
                            <figcaption class="mt-3">
                                <span class="block text-xs sm:text-sm font-semibold text-white">{{ phone.label }}</span>
                                <span class="block text-[11px] sm:text-xs text-zinc-500 mt-0.5">{{ phone.hint }}</span>
                            </figcaption>
                        </figure>
                    </div>
                </div>

                <div class="mt-10">
                    <p class="text-sm font-semibold text-white mb-3">E na sua agenda, o deslocamento antes de cada visita</p>
                    <div class="rounded-2xl bg-zinc-900 ring-1 ring-white/10 overflow-hidden shadow-2xl shadow-black/50">
                        <div class="flex items-center gap-1.5 px-4 py-3 border-b border-white/10">
                            <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                            <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                            <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                        </div>
                        <img :src="painelDomicilio" alt="Agenda do dia com o deslocamento listrado antes de cada visita a domicílio" loading="lazy" class="w-full aspect-[1800/900] object-cover object-top bg-zinc-100" />
                    </div>
                </div>
            </div>
        </section>

        <section class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <div class="text-center max-w-2xl mx-auto mb-8">
                <h2 class="text-2xl sm:text-3xl font-bold text-white">E do seu lado, um painel só</h2>
                <p class="text-zinc-400 mt-2">{{ currentPanel.body }}</p>
            </div>

            <div class="flex gap-1 bg-black/30 p-1 rounded-2xl w-fit mx-auto mb-8 overflow-x-auto max-w-full">
                <button
                    v-for="item in panels"
                    :key="item.key"
                    type="button"
                    @click="panelKey = item.key"
                    class="px-4 sm:px-5 py-2.5 text-sm font-semibold rounded-xl transition-colors whitespace-nowrap shrink-0"
                    :class="panelKey === item.key ? 'bg-teal-600 text-white' : 'text-zinc-400 hover:text-white'"
                >
                    {{ item.label }}
                </button>
            </div>

            <div class="overflow-x-auto lg:overflow-visible -mx-5 px-5 lg:mx-0 lg:px-0">
                <div class="rounded-2xl bg-zinc-900 ring-1 ring-white/10 overflow-hidden shadow-2xl shadow-black/50 min-w-[700px] lg:min-w-0">
                    <div class="flex items-center gap-1.5 px-4 py-3 border-b border-white/10">
                        <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                        <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                        <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                    </div>
                    <div class="relative aspect-[1400/875] bg-zinc-950">
                        <img
                            v-for="item in panels"
                            :key="item.key"
                            :src="item.image"
                            :alt="item.label"
                            loading="lazy"
                            class="absolute inset-0 w-full h-full object-cover object-top transition-opacity duration-500"
                            :class="panelKey === item.key ? 'opacity-100' : 'opacity-0'"
                        />
                    </div>
                </div>
            </div>

            <p class="text-xs text-zinc-500 text-center mt-4 lg:hidden">
                Arraste a imagem para o lado para ver a tela inteira.
            </p>
        </section>

        <section id="gestao" class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <div class="text-center max-w-2xl mx-auto mb-8">
                <p class="text-xs font-semibold uppercase tracking-wider text-teal-400">Também é gestão</p>
                <h2 class="text-2xl sm:text-3xl font-bold text-white mt-2">Seu cliente ainda marca pelo WhatsApp? Tudo bem.</h2>
                <p class="text-zinc-400 mt-3 leading-relaxed">
                    Você agenda pelo painel e o Marcaí organiza o resto: a agenda de cada pessoa, quem ainda
                    não pagou e quanto entrou no mês. O link para o cliente agendar sozinho fica para quando
                    você quiser.
                </p>
            </div>

            <div class="grid lg:grid-cols-[280px_1fr] gap-6 lg:gap-8 items-start">
                <div class="space-y-1.5" data-gestao-menu>
                    <button
                        v-for="item in gestao"
                        :key="item.key"
                        type="button"
                        :aria-expanded="gestaoKey === item.key"
                        @click="gestaoKey = item.key"
                        class="w-full text-left px-4 py-3 rounded-2xl border transition-all"
                        :class="gestaoKey === item.key
                            ? 'border-teal-500/60 bg-teal-500/10'
                            : 'border-transparent bg-transparent hover:bg-white/5'"
                    >
                        <span class="block text-sm font-bold" :class="gestaoKey === item.key ? 'text-white' : 'text-zinc-400'">{{ item.label }}</span>
                        <span v-if="gestaoKey === item.key" class="block text-sm text-zinc-400 mt-1.5 leading-relaxed">{{ item.body }}</span>
                    </button>
                </div>

                <div class="min-w-0">
                    <div class="overflow-x-auto lg:overflow-visible -mx-5 px-5 lg:mx-0 lg:px-0">
                        <div class="rounded-2xl bg-zinc-900 ring-1 ring-white/10 overflow-hidden shadow-2xl shadow-black/50 min-w-[700px] lg:min-w-0">
                            <div class="flex items-center gap-1.5 px-4 py-3 border-b border-white/10">
                                <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                                <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                                <span class="w-2.5 h-2.5 rounded-full bg-zinc-700" />
                            </div>
                            <div class="relative aspect-[1400/875] bg-zinc-950">
                                <img
                                    v-for="item in gestao"
                                    :key="item.key"
                                    :src="item.image"
                                    :alt="item.label"
                                    loading="lazy"
                                    class="absolute inset-0 w-full h-full object-cover object-top transition-opacity duration-500"
                                    :class="gestaoKey === item.key ? 'opacity-100' : 'opacity-0'"
                                />
                            </div>
                        </div>
                    </div>
                    <p class="text-xs text-zinc-500 text-center mt-4 lg:hidden">
                        Arraste a imagem para o lado para ver a tela inteira.
                    </p>
                </div>
            </div>
        </section>

        <section id="como-funciona" class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="feature in features"
                    :key="feature.title"
                    class="bg-white/5 border border-white/10 rounded-3xl p-6"
                >
                    <div class="w-11 h-11 rounded-2xl bg-teal-600/15 flex items-center justify-center mb-4">
                        <svg class="w-5 h-5 text-teal-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="feature.icon" />
                        </svg>
                    </div>
                    <p class="font-bold text-white">{{ feature.title }}</p>
                    <p class="text-sm text-zinc-400 mt-2 leading-relaxed">{{ feature.body }}</p>
                </div>
            </div>
        </section>

        <section class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <div class="grid gap-3 lg:grid-cols-2">
                <div
                    v-for="mode in modes"
                    :key="mode.tag"
                    class="bg-white/5 border border-white/10 rounded-3xl p-7"
                >
                    <p class="text-xs font-semibold uppercase tracking-wider text-teal-400">{{ mode.tag }}</p>
                    <p class="text-xl font-bold text-white mt-2">{{ mode.title }}</p>

                    <ul class="mt-5 space-y-3">
                        <li v-for="item in mode.items" :key="item" class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <span class="text-sm text-zinc-300 leading-relaxed">{{ item }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <section v-if="tenants.length" class="max-w-6xl mx-auto px-5 pb-16" data-reveal>
            <p class="text-xs font-semibold uppercase tracking-wider text-zinc-500 mb-4">Quem já usa</p>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <a
                    v-for="tenant in tenants"
                    :key="tenant.slug"
                    :href="tenant.url"
                    class="flex items-center gap-4 bg-white/5 border border-white/10 rounded-2xl px-5 py-4 hover:border-white/25 transition-colors"
                >
                    <div
                        v-if="!tenant.logo_url"
                        class="w-11 h-11 rounded-xl flex items-center justify-center font-bold shrink-0"
                        :style="{ backgroundColor: tenant.primary_color, color: readableOn(tenant.primary_color) }"
                    >
                        {{ tenant.name.charAt(0).toUpperCase() }}
                    </div>
                    <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-11 h-11 rounded-xl object-cover shrink-0" />

                    <div class="min-w-0">
                        <p class="font-semibold text-white text-sm break-words">{{ tenant.name }}</p>
                        <p class="text-xs text-zinc-500 break-words">{{ tenant.segment || tenant.slug }}</p>
                    </div>
                </a>
            </div>
        </section>

        <section v-if="plans.length" id="planos" class="max-w-6xl mx-auto px-5 pb-16 scroll-mt-24" data-reveal data-plans>
            <div class="flex flex-col sm:flex-row sm:items-end gap-4 mb-8">
                <div class="flex-1 min-w-0">
                    <h2 class="text-2xl sm:text-3xl font-bold text-white">Planos</h2>
                    <p class="text-zinc-400 mt-2">O primeiro mês é grátis, em qualquer plano. Escolha pelo tamanho do seu negócio e troque quando crescer.</p>
                </div>

                <div class="flex gap-1 bg-black/30 p-1 rounded-2xl w-fit shrink-0">
                    <button
                        type="button"
                        @click="annual = false"
                        class="px-4 py-2 text-sm font-semibold rounded-xl transition-colors whitespace-nowrap"
                        :class="!annual ? 'bg-teal-600 text-white' : 'text-zinc-400 hover:text-white'"
                    >
                        Mensal
                    </button>
                    <button
                        type="button"
                        @click="annual = true"
                        class="px-4 py-2 text-sm font-semibold rounded-xl transition-colors whitespace-nowrap"
                        :class="annual ? 'bg-teal-600 text-white' : 'text-zinc-400 hover:text-white'"
                        data-plans-annual
                    >
                        Anual · 2 meses grátis
                    </button>
                </div>
            </div>

            <div class="grid gap-3 lg:grid-cols-3">
                <div
                    v-for="plan in plans"
                    :key="plan.id"
                    class="bg-white/5 border border-white/10 rounded-3xl p-7 flex flex-col"
                    data-plan
                >
                    <p class="text-sm font-semibold uppercase tracking-wider text-teal-400">{{ plan.name }}</p>
                    <p class="mt-3 text-white">
                        <span class="text-3xl sm:text-4xl font-bold">{{ formatMoney(annual ? plan.annual_monthly : plan.price) }}</span>
                        <span class="text-sm text-zinc-400">/mês</span>
                    </p>
                    <p class="text-sm text-zinc-400 mt-1 min-h-[1.25rem]">
                        <template v-if="annual">{{ formatMoney(plan.annual_total) }} por ano, em vez de {{ formatMoney(plan.price * 12) }}</template>
                        <template v-else>Primeiro mês grátis, depois mês a mês</template>
                    </p>
                    <p v-if="plan.description" class="text-sm text-zinc-300 mt-4 break-words">{{ plan.description }}</p>

                    <ul class="mt-6 space-y-3 flex-1">
                        <li class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <span class="text-sm text-zinc-300">{{ planLimit(plan.max_professionals, 'pessoa na equipe', 'pessoas na equipe', 'Equipe sem limite') }}</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <span class="text-sm text-zinc-300">{{ planLimit(plan.max_locations, 'unidade', 'unidades', 'Unidades sem limite') }}</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            <span class="text-sm text-zinc-300">Agendamentos e pedidos sem limite</span>
                        </li>
                    </ul>

                    <a
                        :href="planWhatsapp(plan)"
                        @click="trackClick('clique_whatsapp')"
                        target="_blank"
                        rel="noopener"
                        class="mt-7 inline-flex items-center justify-center px-5 py-3.5 bg-teal-600 hover:bg-teal-500 text-white text-sm font-bold rounded-2xl transition-colors"
                    >
                        Quero o {{ plan.name }}
                    </a>
                </div>
            </div>

            <div class="mt-3 rounded-3xl bg-white/5 border border-white/10 p-6 sm:p-7">
                <p class="text-sm font-semibold text-white">Em todos os planos</p>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    <li v-for="item in planIncludes" :key="item" class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-teal-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                        </svg>
                        <span class="text-sm text-zinc-300 leading-relaxed">{{ item }}</span>
                    </li>
                </ul>
            </div>
        </section>

        <section class="max-w-6xl mx-auto px-5 pb-20" data-reveal>
            <div v-if="demoUrl" class="rounded-3xl bg-teal-600 px-7 sm:px-12 py-12 text-center">
                <p class="text-xs font-semibold uppercase tracking-wider text-white/70">Demonstração</p>

                <h2 class="text-2xl sm:text-3xl font-bold text-white max-w-2xl mx-auto leading-tight mt-2">
                    O jeito mais rápido de entender o Marcaí é usando ele.
                </h2>

                <p class="text-white/80 mt-4 max-w-2xl mx-auto leading-relaxed">
                    Marque uma apresentação de 30 minutos pelo próprio sistema. Você escolhe o dia e a hora,
                    confirma com nome e telefone, e recebe o código na tela — exatamente o que o seu cliente
                    vai fazer. São menos de trinta segundos, e já responde metade das suas dúvidas.
                </p>

                <a
                    :href="demoHref"
                    @click="trackClick('clique_apresentacao')"
                    class="inline-flex items-center justify-center gap-2 mt-8 px-7 py-4 bg-white text-teal-700 text-base font-bold rounded-2xl hover:bg-teal-50 transition-colors"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z" />
                    </svg>
                    Agendar minha apresentação
                </a>
                <Link
                    :href="freePageHref"
                    class="inline-flex items-center justify-center gap-2 mt-3 sm:mt-8 sm:ml-3 px-7 py-4 border border-white/40 text-white text-base font-bold rounded-2xl hover:bg-white/10 transition-colors"
                >
                    Ou monte sua página grátis
                </Link>

                <ul class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-center gap-y-2.5 sm:gap-x-6 mt-8 w-fit sm:max-w-2xl mx-auto text-left">
                    <li v-for="item in demoPoints" :key="item" class="flex items-start gap-2">
                        <svg class="w-4 h-4 text-white/70 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                        </svg>
                        <span class="text-sm text-white/80 leading-relaxed">{{ item }}</span>
                    </li>
                </ul>

                <p class="text-white/70 text-sm mt-7">
                    Prefere conversar antes?
                    <a :href="whatsappUrl" @click="trackClick('clique_whatsapp')" target="_blank" rel="noopener" class="font-semibold text-white underline underline-offset-4 hover:text-teal-50">
                        Chame no WhatsApp
                    </a>
                </p>
            </div>

            <div v-else class="rounded-3xl bg-teal-600 px-7 sm:px-12 py-12 text-center">
                <h2 class="text-2xl sm:text-3xl font-bold text-white max-w-2xl mx-auto leading-tight">
                    Quer ver funcionando com a cara do seu negócio?
                </h2>
                <p class="text-white/80 mt-3 max-w-xl mx-auto">
                    Me chama no WhatsApp que eu monto uma demonstração com os seus serviços e te mostro
                    como ficaria o seu endereço.
                </p>

                <a
                    :href="whatsappUrl"
                    @click="trackClick('clique_whatsapp')"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center justify-center gap-2 mt-7 px-7 py-4 bg-white text-teal-700 text-base font-bold rounded-2xl hover:bg-teal-50 transition-colors"
                >
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M17.5 14.4c-.3-.2-1.8-.9-2-1-.3-.1-.5-.2-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.2-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.5-.6c.1-.2.2-.3.3-.5 0-.2 0-.4-.1-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1.1 2.8 1.2 3c.2.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.5.3-.7.3-1.3.2-1.4-.1-.1-.3-.2-.6-.3ZM12 2a10 10 0 0 0-8.6 15L2 22l5.2-1.4A10 10 0 1 0 12 2Zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7.2 3.9Z" />
                    </svg>
                    {{ contact.phone }}
                </a>

                <p class="text-white/70 text-sm mt-4">{{ contact.name }}</p>
            </div>
        </section>

        <footer class="border-t border-white/10">
            <div class="max-w-6xl mx-auto px-5 py-7 flex flex-col sm:flex-row items-center gap-3">
                <p class="text-sm text-zinc-500">Marcaí · {{ contact.name }} · {{ contact.phone }}</p>
                <div class="sm:ml-auto flex flex-wrap items-center justify-center gap-5">
                    <Link href="/termos" class="text-sm text-zinc-500 hover:text-zinc-300 transition-colors">Termos de Uso</Link>
                    <Link href="/privacidade" class="text-sm text-zinc-500 hover:text-zinc-300 transition-colors">Privacidade</Link>
                    <Link href="/login" class="text-sm text-zinc-500 hover:text-zinc-300 transition-colors">
                        Entrar (clientes e vendedores)
                    </Link>
                </div>
            </div>
        </footer>
    </div>
</template>
