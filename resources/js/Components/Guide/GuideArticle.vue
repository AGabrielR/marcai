<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { normalize, pick, rich, sectionText, visibleGroups } from '@/guides/render'
import { guideImage, guideImageSize } from '@/guides/images'

const props = defineProps({
    embedded: { type: Boolean, default: false },
    guide: { type: Object, required: true },
    mode: { type: String, default: null },
})

const query = ref('')
const copied = ref(null)
const activeId = ref(null)
let observer = null

const groups = computed(() => visibleGroups(props.guide, props.mode))
const terms = computed(() => normalize(query.value).split(/\s+/).filter(Boolean))

const shownGroups = computed(() => {
    if (!terms.value.length) {
        return groups.value
    }

    return groups.value
        .map((group) => ({
            ...group,
            sections: group.sections.filter((section) => {
                const text = normalize(sectionText(section, props.mode))

                return terms.value.every((term) => text.includes(term))
            }),
        }))
        .filter((group) => group.sections.length)
})

const shownCount = computed(() => shownGroups.value.reduce((total, group) => total + group.sections.length, 0))

function text(value) {
    return pick(value, props.mode)
}

function html(value) {
    return rich(pick(value, props.mode))
}

function sectionUrl(id) {
    return `${window.location.origin}${window.location.pathname}#${id}`
}

async function copyLink(id) {
    try {
        await navigator.clipboard.writeText(sectionUrl(id))
        copied.value = id
        setTimeout(() => {
            if (copied.value === id) {
                copied.value = null
            }
        }, 2500)
    } catch {
        copied.value = null
    }
}

function goTo(id) {
    query.value = ''

    nextTick(() => {
        document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })

        try {
            history.replaceState(history.state, '', `#${id}`)
        } catch {
        }
    })
}

function printGuide() {
    window.print()
}

onMounted(() => {
    const hash = decodeURIComponent(window.location.hash.slice(1))

    if (hash) {
        const jump = () => document.getElementById(hash)?.scrollIntoView({ block: 'start' })

        setTimeout(jump, 150)
        window.addEventListener('load', jump, { once: true })
    }

    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver((entries) => {
            const visible = entries.filter((entry) => entry.isIntersecting)

            if (visible.length) {
                activeId.value = visible[0].target.id
            }
        }, { rootMargin: '-15% 0px -75% 0px' })

        observeSections()
    }
})

function observeSections() {
    if (!observer) {
        return
    }

    observer.disconnect()
    document.querySelectorAll('[data-guide-section]').forEach((element) => observer.observe(element))
}

watch(shownGroups, () => nextTick(observeSections))

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
    <div :class="embedded ? 'xl:grid xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8' : 'lg:grid lg:grid-cols-[230px_minmax(0,1fr)] lg:gap-10'" data-guide>
        <nav aria-label="Neste guia" class="hidden print:hidden" :class="embedded ? 'xl:block' : 'lg:block'">
            <div class="sticky overflow-y-auto pr-2 space-y-5" :class="embedded ? 'top-24 max-h-[calc(100vh-7rem)]' : 'top-6 max-h-[calc(100vh-3rem)]'" data-guide-toc>
                <div v-for="group in groups" :key="group.id">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 mb-1.5">{{ group.title }}</p>
                    <a
                        v-for="section in group.sections"
                        :key="section.id"
                        :href="`#${section.id}`"
                        @click.prevent="goTo(section.id)"
                        class="block rounded-lg px-2.5 py-1.5 text-sm transition-colors"
                        :class="activeId === section.id ? 'brand-soft font-semibold' : 'text-zinc-600 hover:bg-zinc-100'"
                        :aria-current="activeId === section.id ? 'location' : undefined"
                    >
                        {{ text(section.title) }}
                    </a>
                </div>
            </div>
        </nav>

        <div class="min-w-0">
            <div class="flex flex-col sm:flex-row gap-2 sm:items-center mb-5 print:hidden">
                <label for="guide-search" class="sr-only">Buscar no guia</label>
                <input
                    id="guide-search"
                    v-model="query"
                    type="search"
                    autocomplete="off"
                    placeholder="Buscar no guia: assinatura, férias, cupom…"
                    class="flex-1 min-w-0 rounded-xl border border-zinc-300 bg-white px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition"
                    data-guide-search
                />
                <button
                    type="button"
                    @click="printGuide"
                    class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors"
                >
                    Salvar em PDF
                </button>
            </div>

            <p v-if="terms.length" class="text-sm text-zinc-500 mb-4 print:hidden" role="status" data-guide-results>
                {{ shownCount === 0 ? 'Nenhuma parte do guia fala disso.' : shownCount === 1 ? '1 parte do guia fala disso.' : `${shownCount} partes do guia falam disso.` }}
                <button v-if="shownCount === 0" type="button" @click="query = ''" class="ml-1 px-2 py-0.5 rounded-full bg-white border border-zinc-300 font-semibold text-zinc-600 hover:bg-zinc-50">Ver o guia inteiro</button>
            </p>

            <details v-if="!terms.length" class="surface mb-6 print:hidden" :class="embedded ? 'xl:hidden' : 'lg:hidden'" data-guide-mobile-toc>
                <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-zinc-700">Neste guia</summary>
                <div class="px-4 pb-4 space-y-4">
                    <div v-for="group in groups" :key="group.id">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-zinc-600 mb-1">{{ group.title }}</p>
                        <a
                            v-for="section in group.sections"
                            :key="section.id"
                            :href="`#${section.id}`"
                            @click.prevent="goTo(section.id)"
                            class="block py-1.5 text-sm text-zinc-600 break-words"
                        >
                            {{ text(section.title) }}
                        </a>
                    </div>
                </div>
            </details>

            <div class="space-y-10">
                <div v-for="group in shownGroups" :key="group.id" class="space-y-4">
                    <h2 :id="`grupo-${group.id}`" class="text-xs font-bold uppercase tracking-wider brand-text">{{ group.title }}</h2>

                    <section
                        v-for="section in group.sections"
                        :id="section.id"
                        :key="section.id"
                        class="surface p-5 sm:p-7 scroll-mt-20 break-inside-avoid-page"
                        data-guide-section
                    >
                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 mb-4">
                            <h3 class="text-lg sm:text-xl font-bold text-zinc-900 break-words min-w-0">{{ text(section.title) }}</h3>
                            <button
                                type="button"
                                @click="copyLink(section.id)"
                                class="shrink-0 px-3 py-2.5 sm:py-1.5 rounded-lg text-xs font-semibold bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50 transition-colors print:hidden"
                                :aria-label="`Copiar o link de ${text(section.title)}`"
                                data-guide-copy
                            >
                                {{ copied === section.id ? 'Link copiado' : 'Copiar link' }}
                            </button>
                        </div>

                        <div class="space-y-4 text-[15px] leading-relaxed text-zinc-600 guide-body">
                            <template v-for="(block, index) in section.blocks" :key="index">
                                <p v-if="block.p" v-html="html(block.p)" />

                                <h4 v-else-if="block.h" class="pt-2 text-base font-bold text-zinc-800">{{ text(block.h) }}</h4>

                                <ul v-else-if="block.list" class="space-y-2">
                                    <li v-for="(item, itemIndex) in text(block.list)" :key="itemIndex" class="flex gap-2.5">
                                        <span class="mt-2 w-1.5 h-1.5 rounded-full shrink-0" :style="{ backgroundColor: 'var(--brand)' }" aria-hidden="true" />
                                        <span class="min-w-0" v-html="html(item)" />
                                    </li>
                                </ul>

                                <ol v-else-if="block.steps" class="space-y-3">
                                    <li v-for="(step, stepIndex) in text(block.steps)" :key="stepIndex" class="flex gap-3">
                                        <span class="w-7 h-7 rounded-full brand-solid text-sm font-bold flex items-center justify-center shrink-0" aria-hidden="true">{{ stepIndex + 1 }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-zinc-800">{{ text(step.title) }}</span>
                                            <span class="block" v-html="html(step.text)" />
                                        </span>
                                    </li>
                                </ol>

                                <div v-else-if="block.tip" class="surface-sunken rounded-xl px-4 py-3 text-sm">
                                    <span class="block text-[11px] font-bold uppercase tracking-wider brand-text mb-0.5">Bom saber</span>
                                    <span v-html="html(block.tip)" />
                                </div>

                                <blockquote v-else-if="block.quote" class="rounded-xl brand-soft px-4 py-3 text-sm">
                                    <span class="block text-[11px] font-bold uppercase tracking-wider mb-0.5">Na conversa</span>
                                    “{{ text(block.quote) }}”
                                </blockquote>

                                <figure v-else-if="block.image" :class="block.phone ? 'max-w-[260px] mx-auto' : ''">
                                    <a
                                        :href="guideImage(text(block.image))"
                                        target="_blank"
                                        rel="noopener"
                                        class="block rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                                        :aria-label="`Ampliar a imagem: ${text(block.caption)}`"
                                    >
                                        <img
                                            :src="guideImage(text(block.image))"
                                            v-bind="guideImageSize(text(block.image))"
                                            :alt="text(block.caption)"
                                            loading="lazy"
                                            decoding="async"
                                            class="w-full h-auto rounded-2xl shadow-sm bg-zinc-100"
                                        />
                                    </a>
                                    <figcaption class="text-xs text-zinc-500 mt-2 text-center break-words">
                                        {{ text(block.caption) }}<span v-if="!block.phone" class="sm:hidden print:hidden"> Toque para ampliar.</span>
                                    </figcaption>
                                </figure>

                                <div v-else-if="block.gallery" class="grid grid-cols-2 gap-3" :class="text(block.gallery).length > 2 ? 'sm:grid-cols-4' : 'sm:grid-cols-2 max-w-lg mx-auto'">
                                    <figure v-for="(item, itemIndex) in text(block.gallery)" :key="itemIndex">
                                        <img
                                            :src="guideImage(text(item.image))"
                                            v-bind="guideImageSize(text(item.image))"
                                            :alt="text(item.caption)"
                                            loading="lazy"
                                            decoding="async"
                                            class="w-full h-auto rounded-2xl shadow-sm bg-zinc-100"
                                        />
                                        <figcaption class="text-xs text-zinc-500 mt-2 text-center break-words">{{ text(item.caption) }}</figcaption>
                                    </figure>
                                </div>

                                <div v-else-if="block.faq" class="divide-y divide-zinc-100">
                                    <div v-for="(item, itemIndex) in text(block.faq)" :key="itemIndex" class="py-3 first:pt-0 last:pb-0">
                                        <p class="font-semibold text-zinc-800">{{ text(item.q) }}</p>
                                        <p class="mt-1" v-html="html(item.a)" />
                                    </div>
                                </div>

                                <div v-else-if="block.compare" class="space-y-2">
                                    <div class="hidden sm:grid grid-cols-[1fr_1.2fr_1.2fr] gap-3 px-4 text-[11px] font-bold uppercase tracking-wider text-zinc-600">
                                        <span />
                                        <span v-for="header in block.compare.headers" :key="header">{{ header }}</span>
                                    </div>
                                    <div v-for="row in block.compare.rows" :key="row[0]" class="surface-quiet rounded-xl px-4 py-3 sm:grid sm:grid-cols-[1fr_1.2fr_1.2fr] sm:gap-3 text-sm">
                                        <p class="font-semibold text-zinc-800 break-words">{{ row[0] }}</p>
                                        <p v-for="(cell, cellIndex) in row.slice(1)" :key="cellIndex" class="mt-1 sm:mt-0 break-words">
                                            <span class="sm:hidden font-semibold text-zinc-500">{{ block.compare.headers[cellIndex] }}: </span>{{ cell }}
                                        </p>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.guide-body {
    overflow-wrap: anywhere;
}

:global(.dark) .guide-body :deep(a) {
    color: var(--brand-ink-dark);
}

.guide-body :deep(strong) {
    font-weight: 600;
    color: var(--color-zinc-800);
}

.guide-body :deep(a) {
    color: var(--brand-ink);
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 2px;
}
</style>
