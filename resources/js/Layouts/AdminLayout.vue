<script setup>
import ThemeToggle from '@/Components/ThemeToggle.vue'
import InstallAppButton from '@/Components/InstallAppButton.vue'
import Avatar from '@/Components/Avatar.vue'
import OnlineIndicator from '@/Components/OnlineIndicator.vue'
import SellerInbox from '@/Components/SellerInbox.vue'
import AnnouncementModal from '@/Components/AnnouncementModal.vue'
import { computed, ref, watch } from 'vue'
import { useSidebarScroll } from '@/sidebarScroll'
import { Link, router, usePage } from '@inertiajs/vue3'
import FlashMessage from '@/Components/FlashMessage.vue'

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
})

const page = usePage()
const sidebarOpen = ref(false)

const user = computed(() => page.props.auth?.user)
const menu = ref(null)
const { remember: rememberMenu } = useSidebarScroll('admin', menu)
const currentPath = computed(() => page.props.currentPath || '')

const isSeller = computed(() => page.props.auth?.user?.is_seller === true)

const navigation = computed(() => isSeller.value ? [
    {
        label: 'Minhas vendas',
        href: '/admin/minhas-vendas',
        icon: 'M4 19h16M7 16V9m5 7V5m5 11v-4',
    },
    {
        label: 'Prospecção',
        href: '/admin/prospeccao',
        icon: 'M21 21l-4.35-4.35M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm-3-7h6m-3-3v6',
    },
    {
        label: 'Meus clientes',
        href: '/admin/tenants',
        icon: 'M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m10-4.13a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z',
    },
    {
        label: 'Materiais',
        href: '/admin/materiais',
        icon: 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
    },
    {
        label: 'Minha conta',
        href: '/admin/minha-conta',
        icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0',
    },
] : [
    {
        label: 'Visão geral',
        href: '/admin/dashboard',
        icon: 'M3 12l9-9 9 9M5 10v10h14V10',
    },
    {
        label: 'Prospecção',
        href: '/admin/prospeccao',
        icon: 'M21 21l-4.35-4.35M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm-3-7h6m-3-3v6',
    },
    {
        label: 'Clientes',
        href: '/admin/tenants',
        icon: 'M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m10-4.13a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z',
    },
    {
        label: 'Financeiro',
        href: '/admin/financeiro',
        icon: 'M12 2v20m5-16H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
    },
    {
        label: 'Relatórios',
        href: '/admin/relatorios',
        icon: 'M4 19h16M7 16V9m5 7V5m5 11v-4',
    },
    {
        label: 'Comunicados',
        href: '/admin/comunicados',
        icon: 'M4 13V9a1 1 0 0 1 1-1h3l7-4v14l-7-4H5a1 1 0 0 1-1-1Zm4 1 1.5 5M19 9a3 3 0 0 1 0 4',
    },
    {
        label: 'Acessos',
        href: '/admin/acessos',
        icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0M19 8v6m3-3h-6',
    },
    {
        label: 'Saúde do sistema',
        href: '/admin/saude',
        icon: 'M3 12h4l3-8 4 16 3-8h4',
    },
    {
        label: 'Materiais',
        href: '/admin/materiais',
        icon: 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
    },
    {
        label: 'Minha conta',
        href: '/admin/minha-conta',
        icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0',
    },
])

function isActive(href) {
    return currentPath.value === href || currentPath.value.startsWith(href + '/')
}

function logout() {
    router.post('/logout')
}

watch(currentPath, () => {
    sidebarOpen.value = false
})
</script>

<template>
    <div>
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
            class="theme-static fixed inset-y-3 left-3 z-40 w-[248px] text-zinc-300 transition-[transform,visibility] lg:translate-x-0 dock flex flex-col overflow-hidden"
            :style="{ '--brand-dark': '#18181B' }"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-[calc(100%+1rem)] max-lg:invisible'"
        >
            <div class="flex items-center gap-3 px-5 pt-5 pb-4">
                <img src="/brand/marcai-mark.svg" alt="Marcaí" class="w-9 h-9 rounded-xl shrink-0" />
                <div>
                    <p class="text-sm font-bold text-white leading-tight">Marcaí</p>
                    <p class="text-xs text-zinc-600">Administração</p>
                </div>
            </div>

            <nav ref="menu" class="flex-1 overflow-y-auto px-3 pb-3 space-y-0.5" @scroll.passive="rememberMenu">
                <p class="px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-zinc-500">Gestão</p>
                <Link
                    v-for="item in navigation"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-2xl text-[13.5px] font-medium transition-all"
                    :class="isActive(item.href) ? 'bg-white/10 text-white shadow-inner' : 'hover:bg-white/5 hover:text-white'"
                    :data-active="isActive(item.href)"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
                    </svg>
                    {{ item.label }}
                </Link>
            </nav>

            <div class="px-4 pb-4 pt-3">
                <div class="sm:hidden flex items-center gap-1 -ml-2 mb-2">
                    <ThemeToggle variant="dock" />
                    <InstallAppButton variant="dock" />
                </div>
                <Link href="/admin/minha-conta" class="flex items-center gap-3 mb-3 -mx-1 px-1 py-1 rounded-2xl hover:bg-white/10 transition-colors" title="Foto e senha" data-account-link>
                    <Avatar :name="user?.name" :photo="user?.photo_url" color="#0D9488" size-class="w-10 h-10" rounded-class="rounded-xl" />
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-white break-words">{{ user?.name }}</span>
                        <span class="block text-xs text-zinc-600 break-all">{{ user?.email }}</span>
                    </span>
                </Link>
                <button
                    type="button"
                    @click="logout"
                    class="w-full px-3 py-2.5 rounded-2xl text-sm font-semibold bg-white/10 hover:bg-white/20 text-white transition-colors"
                >
                    Sair
                </button>
            </div>
        </aside>

        <div class="lg:pl-[272px]">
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
                    <OnlineIndicator v-if="$page.props.onlineNow" />
                    <SellerInbox v-if="$page.props.inbox" />
                    <InstallAppButton class="hidden sm:inline-flex" />
                    <ThemeToggle class="hidden sm:flex" />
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
        <AnnouncementModal v-if="$page.props.inbox" />
    </div>
</template>
