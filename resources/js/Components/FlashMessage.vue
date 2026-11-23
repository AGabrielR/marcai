<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

const page = usePage()

const success = computed(() => page.props.flash?.success)
const error = computed(() => page.props.flash?.error)
</script>

<template>
    <div role="status" aria-live="polite" :class="success ? 'mb-5' : ''">
        <div v-if="success" class="flex items-center gap-3 rounded-2xl border border-green-200 bg-green-50 px-5 py-3.5">
            <svg class="w-5 h-5 text-green-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
            </svg>
            <p class="text-sm font-medium text-green-800">{{ success }}</p>
        </div>
    </div>
    <div v-if="error" role="alert" class="mb-5">
        <div class="flex items-center gap-3 rounded-2xl border border-red-200 bg-red-50 px-5 py-3.5">
            <svg class="w-5 h-5 text-red-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
            </svg>
            <p class="text-sm font-medium text-red-800">{{ error }}</p>
        </div>
    </div>
</template>
