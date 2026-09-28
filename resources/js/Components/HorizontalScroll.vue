<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

defineProps({
    innerClass: { type: String, default: 'flex gap-2' },
})

const scroller = ref(null)
const moreStart = ref(false)
const moreEnd = ref(false)

let observer = null

function measure() {
    const element = scroller.value

    if (!element) {
        return
    }

    moreStart.value = element.scrollLeft > 2
    moreEnd.value = element.scrollLeft + element.clientWidth < element.scrollWidth - 2
}

function revealActive() {
    const active = scroller.value?.querySelector('[data-active="true"]')

    if (!active || !scroller.value) {
        return
    }

    const element = scroller.value
    const left = active.offsetLeft - (element.clientWidth - active.offsetWidth) / 2

    element.scrollLeft = Math.max(0, left)
}

onMounted(async () => {
    await nextTick()
    revealActive()
    measure()

    try {
        observer = new ResizeObserver(measure)
        observer.observe(scroller.value)
    } catch {
        window.addEventListener('resize', measure)
    }
})

onBeforeUnmount(() => {
    observer?.disconnect()
    window.removeEventListener('resize', measure)
})
</script>

<template>
    <div class="relative min-w-0" :data-more-start="moreStart" :data-more-end="moreEnd">
        <div
            ref="scroller"
            class="overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
            :class="[innerClass, {
                '[mask-image:linear-gradient(to_right,black_calc(100%-2.5rem),transparent)]': moreEnd && !moreStart,
                '[mask-image:linear-gradient(to_left,black_calc(100%-2.5rem),transparent)]': moreStart && !moreEnd,
                '[mask-image:linear-gradient(to_right,transparent,black_2.5rem,black_calc(100%-2.5rem),transparent)]': moreStart && moreEnd,
            }]"
            @scroll.passive="measure"
        >
            <slot />
        </div>
    </div>
</template>
