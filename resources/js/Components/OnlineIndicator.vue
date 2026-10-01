<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { createEcho } from '@/echo'

const page = usePage()
const counts = ref(page.props.onlineNow)

let channel = null

const users = computed(() => counts.value?.users ?? 0)
const visitors = computed(() => counts.value?.visitors ?? 0)

const description = computed(() => {
    const people = users.value === 1 ? '1 pessoa com login' : `${users.value} pessoas com login`
    const guests = visitors.value === 1 ? '1 visitante' : `${visitors.value} visitantes`

    return `Online agora: ${people} e ${guests}`
})

function onChange(event) {
    if (typeof event?.users === 'number') {
        counts.value = { users: event.users, visitors: event.visitors ?? 0 }
    }
}

watch(() => page.props.onlineNow, (value) => {
    if (value) {
        counts.value = value
    }
})

onMounted(() => {
    const echo = createEcho(page.props.reverb)

    if (!echo) {
        return
    }

    try {
        channel = echo.private('platform.presence')
        channel.listen('.presence.changed', onChange)
    } catch {
        channel = null
    }
})

onBeforeUnmount(() => {
    try {
        channel?.stopListening('.presence.changed', onChange)
    } catch {
    }
})
</script>

<template>
    <Link
        v-if="counts"
        href="/admin/acessos"
        class="flex items-center gap-1.5 h-10 px-2.5 rounded-lg text-zinc-500 hover:text-teal-600 hover:bg-teal-50 transition-colors"
        :title="description"
        :aria-label="description"
        data-online-indicator
    >
        <span class="relative">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.13a9.38 9.38 0 0 0 2.63.37 9.34 9.34 0 0 0 4.12-.95 4.13 4.13 0 0 0-7.53-2.49M15 19.13v-.01c0-1.11-.29-2.16-.79-3.07M15 19.13v.1A12.32 12.32 0 0 1 8.62 21c-2.33 0-4.51-.64-6.37-1.77v-.11a6.38 6.38 0 0 1 11.96-3.07M12 6.38a3.38 3.38 0 1 1-6.75 0 3.38 3.38 0 0 1 6.75 0Zm8.25 2.25a2.63 2.63 0 1 1-5.25 0 2.63 2.63 0 0 1 5.25 0Z" />
            </svg>
            <span
                v-if="users > 0"
                class="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full bg-emerald-500 ring-2 ring-white"
            />
        </span>
        <span class="text-sm font-semibold tabular-nums">{{ users }}</span>
    </Link>
</template>
