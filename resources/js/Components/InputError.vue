<script setup>
defineProps({
    message: String,
})
</script>

<template>
    <p v-if="message" role="alert" class="text-sm text-red-600 mt-1.5">{{ message }}</p>
</template>
