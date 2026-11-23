<script setup>
import { computed, ref, watch } from 'vue'
import { useSidebarScroll } from '@/sidebarScroll'
import { Link, router, usePage } from '@inertiajs/vue3'
import { helpSectionFor } from '@/guides/render'
import axios from 'axios'
import FlashMessage from '@/Components/FlashMessage.vue'
import NotificationCenter from '@/Components/NotificationCenter.vue'
import AnnouncementModal from '@/Components/AnnouncementModal.vue'
import NotificationBell from '@/Components/NotificationBell.vue'
import ThemeToggle from '@/Components/ThemeToggle.vue'
import InstallAppButton from '@/Components/InstallAppButton.vue'
import Avatar from '@/Components/Avatar.vue'
import { readableOn, readableMuted, readableInk, readableInkDark } from '@/contrast'

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
})

const page = usePage()
const sidebarOpen = ref(false)

const user = computed(() => page.props.auth?.user)
const menu = ref(null)
const { remember: rememberMenu } = useSidebarScroll('panel', menu)
const accountUrl = computed(() => (user.value?.is_staff ? '/painel/minha-conta' : '/painel/configuracoes?aba=password'))
const tenant = computed(() => page.props.tenant)
const currentPath = computed(() => page.props.currentPath || '')
const helpUrl = computed(() => {
    const mode = tenant.value?.sells_products ? 'p' : 's'

    return currentPath.value.startsWith('/painel/ajuda') ? '/painel/ajuda' : `/painel/ajuda#${helpSectionFor(currentPath.value, mode)}`
})
const impersonating = computed(() => page.props.impersonating)

const labels = computed(() => tenant.value?.labels || {})

const navigation = computed(() => [
    {
        label: labels.value.agenda || 'Agenda do dia',
        href: '/painel/dashboard',
        staff: true,
        icon: 'M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z',
    },
    {
        label: labels.value.booking || 'Agendamentos',
        href: '/painel/agendamentos',
        staff: true,
        icon: 'M9 12h6m-6 4h6m2 5H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5.6a2 2 0 0 1 1.4.6l4.4 4.4a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2Z',
    },
    {
        label: 'Marcaí IA',
        href: '/painel/assistente',
        module: 'assistant',
        badge: 'Novo',
        highlight: true,
        icon: 'M9.8 4.6 11 8l3.4 1.2L11 10.4 9.8 13.8 8.6 10.4 5.2 9.2 8.6 8l1.2-3.4ZM17 13l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7.7-2ZM5 17h6M5 20h10',
    },
    {
        label: 'Clientes',
        href: '/painel/clientes',
        icon: 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1',
    },
    {
        label: 'Assinaturas',
        href: '/painel/clube',
        module: 'club',
        icon: 'M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7Zm10-2v14',
    },
    {
        label: 'Promoções',
        href: '/painel/promocoes',
        module: 'promotions',
        icon: 'M7 7h.01M3 11.6V5a2 2 0 0 1 2-2h6.6a2 2 0 0 1 1.4.6l7.4 7.4a2 2 0 0 1 0 2.8l-6.6 6.6a2 2 0 0 1-2.8 0L3.6 13a2 2 0 0 1-.6-1.4Z',
    },
    {
        label: labels.value.catalog || 'Serviços',
        href: '/painel/servicos',
        icon: 'M11 4h2m-1 0v16m-7-8h14M7 8l10 8M17 8 7 16',
    },
    {
        label: 'Orçamentos',
        href: '/painel/orcamentos',
        onlyQuotes: true,
        icon: 'M9 12h6m-6 4h6m2 5H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5.6a1 1 0 0 1 .7.3l5.4 5.4a1 1 0 0 1 .3.7V19a2 2 0 0 1-2 2Z',
    },
    {
        label: 'Profissionais',
        href: '/painel/profissionais',
        icon: 'M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m10-4.13a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z',
    },
    {
        label: 'Comunicados',
        href: '/painel/comunicados',
        module: 'announcements',
        icon: 'M4 13V9a1 1 0 0 1 1-1h3l7-4v14l-7-4H5a1 1 0 0 1-1-1Zm4 1 1.5 5M19 9a3 3 0 0 1 0 4',
    },
    {
        label: 'Equipe',
        href: '/painel/equipe',
        icon: 'M15 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1m6.5-8a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM19 8v6m3-3h-6',
    },
    {
        label: 'Locais',
        href: '/painel/locais',
        icon: 'M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Zm0-8.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
    },
    {
        label: 'A receber',
        href: '/painel/cobrancas',
        module: 'payments',
        icon: 'M3 10h18M7 15h4m-6 5h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z',
    },
    {
        label: 'Férias e bloqueios',
        href: '/painel/bloqueios',
        icon: 'M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Zm4.5-6.5 5 5m0-5-5 5',
    },
    {
        label: 'Relatórios',
        href: '/painel/relatorios',
        icon: 'M4 19h16M7 16V9m5 7V5m5 11v-4',
    },
    {
        label: 'Avaliações',
        href: '/painel/avaliacoes',
        module: 'reviews',
        icon: 'm12 4 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 9.7l5.4-.8L12 4Z',
    },
    {
        label: 'Divulgar',
        href: '/painel/divulgar',
        icon: 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5ZM13.5 14.25h2.25v2.25H13.5v-2.25ZM18 18.75h2.25V21H18v-2.25ZM18 14.25h2.25v2.25H18v-2.25ZM13.5 18.75h2.25V21H13.5v-2.25Z',
    },
    {
        label: 'Histórico',
        href: '/painel/historico',
        icon: 'M12 8v4l3 2m6-2a9 9 0 1 1-3-6.7M21 4v4h-4',
    },
    {
        label: 'Configurações',
        href: '/painel/configuracoes',
        icon: 'M10.3 4.3a1 1 0 0 1 1-.8h1.4a1 1 0 0 1 1 .8l.2 1.3a7 7 0 0 1 1.6.9l1.2-.5a1 1 0 0 1 1.2.4l.7 1.2a1 1 0 0 1-.2 1.3l-1 .8a7 7 0 0 1 0 1.8l1 .8a1 1 0 0 1 .2 1.3l-.7 1.2a1 1 0 0 1-1.2.4l-1.2-.5a7 7 0 0 1-1.6.9l-.2 1.3a1 1 0 0 1-1 .8h-1.4a1 1 0 0 1-1-.8l-.2-1.3a7 7 0 0 1-1.6-.9l-1.2.5a1 1 0 0 1-1.2-.4l-.7-1.2a1 1 0 0 1 .2-1.3l1-.8a7 7 0 0 1 0-1.8l-1-.8a1 1 0 0 1-.2-1.3l.7-1.2a1 1 0 0 1 1.2-.4l1.2.5a7 7 0 0 1 1.6-.9l.2-1.3ZM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
    },
    {
        label: 'Minha conta',
        href: '/painel/minha-conta',
        icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 9a7 7 0 0 1 14 0',
        onlyStaff: true,
    },
]
    .filter((item) => !(tenant.value?.sells_products && ['/painel/profissionais'].includes(item.href)))
    .filter((item) => !item.module || tenant.value?.modules?.[item.module] !== false)
    .filter((item) => !item.onlyQuotes || tenant.value?.has_quotes)
    .filter((item) => (user.value?.is_staff ? item.staff || item.onlyStaff : !item.onlyStaff)))

const brandStyle = computed(() => ({
    '--brand': tenant.value?.primary_color || '#0D9488',
    '--brand-dark': tenant.value?.secondary_color || '#18181B',
    '--brand-contrast': readableOn(tenant.value?.primary_color || '#0D9488'),
    '--brand-dark-contrast': readableOn(tenant.value?.secondary_color || '#18181B'),
    '--brand-dark-muted': readableMuted(tenant.value?.secondary_color || '#18181B'),
    '--brand-ink': readableInk(tenant.value?.primary_color || '#0D9488'),
    '--brand-ink-dark': readableInkDark(tenant.value?.primary_color || '#0D9488'),
}))

const seenBadges = ref(readSeenBadges())

function readSeenBadges() {
    try {
        return JSON.parse(localStorage.getItem('marcai_seen_badges') || '[]')
    } catch {
        return []
    }
}

watch(currentPath, (path) => {
    const badged = navigation.value.find((item) => item.badge && (path === item.href || path.startsWith(item.href + '/')))

    if (!badged || seenBadges.value.includes(badged.href)) {
        return
    }

    seenBadges.value = [...seenBadges.value, badged.href]

    try {
        localStorage.setItem('marcai_seen_badges', JSON.stringify(seenBadges.value))
    } catch {
    }
}, { immediate: true })

function isActive(href) {
    return currentPath.value === href || currentPath.value.startsWith(href + '/')
}

function logout() {
    router.post('/logout')
}

async function leaveImpersonation() {
    // A resposta leva para outra origem, entao pedimos a url por axios (que manda o
    // X-XSRF-TOKEN do cookie) e navegamos na mao.
    try {
        const { data } = await axios.post('/painel/sair-do-cliente')
        window.location.assign(data.url)
    } catch {
        window.location.assign('/painel/dashboard')
    }
}

watch(currentPath, () => {
    sidebarOpen.value = false
})
</script>

<template>
    <div class="min-h-screen" :style="brandStyle">
        <a
            href="#conteudo"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-2.5 focus:rounded-full focus:bg-white focus:text-zinc-900 focus:text-sm focus:font-semibold focus:shadow-lg"
        >
            Pular para o conteúdo
        </a>

        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-black/50 lg:hidden"
            @click="sidebarOpen = false"
        />

        <aside
            class="theme-static fixed inset-y-3 left-3 z-40 w-[248px] transition-[transform,visibility] lg:translate-x-0 dock flex flex-col overflow-hidden"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-[calc(100%+1rem)] max-lg:invisible'"
            :style="{ backgroundColor: 'var(--brand-dark)', color: 'var(--brand-dark-muted)' }"
        >
            <div class="flex items-center gap-3 px-5 pt-5 pb-4">
                <div
                    v-if="!tenant?.logo_url"
                    class="w-9 h-9 rounded-xl flex items-center justify-center font-bold shrink-0"
                    :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                >
                    {{ tenant?.name?.charAt(0)?.toUpperCase() }}
                </div>
                <img v-else :src="tenant.logo_url" :alt="tenant.name" class="w-9 h-9 rounded-xl object-cover shrink-0" />
                <div class="min-w-0">
                    <p
                        class="text-sm font-bold leading-tight line-clamp-2 break-words"
                        :title="tenant?.name"
                        :style="{ color: 'var(--brand-dark-contrast)' }"
                        data-truncate-ok
                    >
                        {{ tenant?.name }}
                    </p>
                    <p class="text-xs opacity-70">Painel do cliente</p>
                </div>
            </div>

            <nav ref="menu" class="flex-1 overflow-y-auto px-3 pb-3 space-y-0.5" @scroll.passive="rememberMenu">
                <Link
                    v-for="item in navigation"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-2xl text-[13.5px] font-medium transition-all"
                    :class="isActive(item.href) ? '' : 'dock-item'"
                    :data-active="isActive(item.href)"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                    :style="isActive(item.href)
                        ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }
                        : item.highlight
                            ? { boxShadow: 'inset 0 0 0 1.5px var(--brand)' }
                            : {}"
                    :data-highlight="item.highlight || null"
                >
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
                    </svg>
                    {{ item.label }}
                    <span
                        v-if="item.badge && !isActive(item.href) && !seenBadges.includes(item.href)"
                        class="ml-auto px-1.5 py-0.5 rounded-md text-xs font-bold uppercase tracking-wide"
                        :style="{ backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }"
                        data-nav-badge
                    >{{ item.badge }}</span>
                </Link>

                <a
                    :href="'/'"
                    target="_blank"
                    class="dock-item flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors"
                >
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6m0 0v6m0-6L10 14M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" />
                    </svg>
                    Página pública
                </a>

                <Link
                    :href="helpUrl"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-2xl text-[13.5px] font-medium transition-all"
                    :class="isActive('/painel/ajuda') ? '' : 'dock-item'"
                    :data-active="isActive('/painel/ajuda')"
                    :aria-current="isActive('/painel/ajuda') ? 'page' : undefined"
                    :style="isActive('/painel/ajuda') ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' } : {}"
                    data-help-link
                >
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3m.1 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    Ajuda
                </Link>
            </nav>

            <div class="px-4 pb-4 pt-3">
                <div class="sm:hidden flex items-center gap-1 -ml-2 mb-2">
                    <ThemeToggle variant="dock" />
                    <InstallAppButton variant="dock" />
                </div>
                <Link :href="accountUrl" class="flex items-center gap-3 mb-3 -mx-1 px-1 py-1 rounded-2xl dock-item" title="Foto e senha" data-account-link>
                    <Avatar :name="user?.name" :photo="user?.photo_url" :color="tenant?.primary_color" size-class="w-10 h-10" rounded-class="rounded-xl" />
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold break-words" :style="{ color: 'var(--brand-dark-contrast)' }">{{ user?.name }}</span>
                        <span class="block text-xs opacity-70 break-all">{{ user?.email }}</span>
                    </span>
                </Link>
                <button
                    type="button"
                    @click="logout"
                    class="dock-button w-full px-3 py-2.5 rounded-2xl text-sm font-semibold transition-colors"
                    :style="{ color: 'var(--brand-dark-contrast)' }"
                >
                    Sair
                </button>
            </div>
        </aside>

        <div class="lg:pl-[272px]">
            <div
                v-if="impersonating"
                class="theme-static sticky top-0 z-30 bg-amber-500 text-amber-950 px-4 sm:px-6 lg:px-9 py-2.5 flex flex-wrap items-center gap-x-3 gap-y-1.5"
            >
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                </svg>
                <p class="text-sm font-semibold min-w-0">
                    Você está no painel de <span class="font-bold">{{ tenant?.name }}</span> pela equipe do Marcaí.
                    O que você fizer aqui fica registrado no nome do cliente.
                </p>
                <button
                    type="button"
                    @click="leaveImpersonation"
                    class="ml-auto shrink-0 px-3 py-1 rounded-full bg-amber-950 text-amber-50 text-xs font-bold hover:bg-amber-900 transition-colors"
                >
                    Sair do painel do cliente
                </button>
            </div>

            <header class="sticky top-0 z-20 flex flex-wrap items-center gap-x-3 gap-y-2 sm:gap-4 min-h-[72px] py-3 sm:py-4 px-4 sm:px-6 lg:px-9 glass">
                <button type="button" class="lg:hidden text-zinc-600 shrink-0 -ml-1 p-2" aria-label="Abrir menu" :aria-expanded="sidebarOpen" @click="sidebarOpen = !sidebarOpen">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div class="min-w-0 flex-1">
                    <h1 class="text-lg sm:text-2xl font-bold text-zinc-900 leading-tight break-words tracking-tight">{{ title }}</h1>
                    <p v-if="subtitle" class="text-xs text-zinc-500 break-words mt-0.5">{{ subtitle }}</p>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <div class="hidden sm:flex items-center gap-1">
                        <InstallAppButton />
                        <ThemeToggle />
                    </div>
                    <NotificationBell />
                </div>
                <div
                    v-if="$slots.actions"
                    class="w-full sm:w-auto flex flex-wrap items-center gap-2 sm:gap-1 max-sm:[&_button]:min-h-10 max-sm:[&_a]:min-h-10 max-sm:[&_button]:min-w-10"
                    data-header-actions
                >
                    <slot name="actions" />
                </div>
            </header>

            <main id="conteudo" tabindex="-1" class="px-4 sm:px-6 lg:px-9 pb-10 pt-1 focus:outline-none">
                <FlashMessage />
                <slot />
            </main>
        </div>

        <NotificationCenter />
        <AnnouncementModal />
    </div>
</template>
