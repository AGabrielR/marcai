<script setup>
import { onMounted, ref, useAttrs, useId } from 'vue'

defineProps({
    value: String,
    required: { type: Boolean, default: false },
})

const attrs = useAttrs()
const label = ref(null)
const labelId = useId()

onMounted(() => {
    const parent = label.value?.parentElement

    if (attrs.for || !parent) {
        return
    }

    const controls = parent.querySelectorAll('input:not([type="hidden"]), select, textarea')

    if (controls.length !== 1 || parent.querySelectorAll('label').length !== 1 || controls[0].closest('label') || controls[0].hasAttribute('aria-labelledby')) {
        return
    }

    controls[0].id ||= `${labelId}-field`
    label.value.htmlFor = controls[0].id
})
</script>

<template>
    <label ref="label" :id="labelId" class="block text-sm font-semibold text-zinc-700 mb-1.5">
        {{ value }}
        <span v-if="required" class="text-teal-600">*</span>
    </label>
</template>
