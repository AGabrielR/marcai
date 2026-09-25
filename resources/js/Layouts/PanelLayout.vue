<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import FlashMessage from '@/Components/FlashMessage.vue'
import NotificationCenter from '@/Components/NotificationCenter.vue'
import NotificationBell from '@/Components/NotificationBell.vue'
import ThemeToggle from '@/Components/ThemeToggle.vue'
import InstallAppButton from '@/Components/InstallAppButton.vue'
import { readableOn, readableMuted, readableInk, readableInkDark } from '@/contrast'

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
})

const page = usePage()
const sidebarOpen = ref(false)

const user = computed(() => page.props.auth?.user)
const tenant = computed(() => page.props.tenant)
const currentPath = computed(() => page.props.currentPath || '')
const impersonating = computed(() => page.props.impersonating)

async function leaveImpersonation() {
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
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-black/50 lg:hidden"
            @click="sidebarOpen = false"
        />

        <aside
            class="theme-static fixed inset-y-3 left-3 z-40 w-[248px] transition-transform lg:translate-x-0 dock flex flex-col overflow-hidden"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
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
                    <p class="text-sm font-bold leading-tight truncate" :style="{ color: 'var(--brand-dark-contrast)' }">{{ tenant?.name }}</p>
                    <p class="text-xs opacity-70">Painel do cliente</p>
                </div>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 pb-3 space-y-0.5">
                <Link
                    v-for="item in navigation"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-3 px-3 py-2.5 rounded-2xl text-[13.5px] font-medium transition-all"
                    :class="isActive(item.href) ? '' : 'dock-item'"
                    :style="isActive(item.href)
                        ? { backgroundColor: 'var(--brand)', color: 'var(--brand-contrast)' }
                        : {}"
                >
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
                    </svg>
                    {{ item.label }}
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
            </nav>

            <div class="px-4 pb-4 pt-3">
                <p class="text-sm font-semibold truncate" :style="{ color: 'var(--brand-dark-contrast)' }">{{ user?.name }}</p>
                <p class="text-xs opacity-70 mb-3 truncate">{{ user?.email }}</p>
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
                    Você está no painel de <span class="font-bold">{{ tenant?.name }}</span> como administrador.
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

            <header class="sticky top-0 z-20 flex items-center gap-3 sm:gap-4 min-h-[72px] py-4 px-4 sm:px-6 lg:px-9 glass">
                <button type="button" class="lg:hidden text-zinc-600 shrink-0 -ml-1 p-1" @click="sidebarOpen = !sidebarOpen">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div class="min-w-0 flex-1">
                    <h1 class="text-lg sm:text-2xl font-bold text-zinc-900 truncate tracking-tight">{{ title }}</h1>
                    <p v-if="subtitle" class="text-xs text-zinc-500 truncate">{{ subtitle }}</p>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <InstallAppButton />
                    <ThemeToggle />
                    <NotificationBell />
                    <slot name="actions" />
                </div>
            </header>

            <main class="px-4 sm:px-6 lg:px-9 pb-10 pt-1">
                <FlashMessage />
                <slot />
            </main>
        </div>

        <NotificationCenter />
    </div>
</template>
