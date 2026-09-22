<script setup>
defineProps({
    value: String,
    required: { type: Boolean, default: false },
})
</script>

<template>
    <label class="block text-sm font-semibold text-zinc-700 mb-1.5">
        {{ value }}
        <span v-if="required" class="text-teal-600">*</span>
    </label>
</template>
