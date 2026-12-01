<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import MomentBookPageFace from './MomentBookPageFace.vue';

const props = defineProps({ book: { type: Object, required: true } });
const PAGE_TURN_DURATION = 520;
const pageIndex = ref(0);
const direction = ref('forward');
const turning = ref(false);
const turningFromIndex = ref(null);
const touchStartX = ref(null);
const prefersReducedMotion = ref(false);
let motionQuery;
let motionChangeHandler;
let turningTimer;
const preloadedImages = new Set();

const pages = computed(() => [
    { kind: 'cover' },
    { kind: 'dedication' },
    ...props.book.pages.map((page) => ({ kind: 'moment', ...page })),
    { kind: 'closing' },
]);
const current = computed(() => pages.value[pageIndex.value]);
const turningFrom = computed(() => turningFromIndex.value === null ? null : pages.value[turningFromIndex.value]);
const progress = computed(() => pages.value.length ? Math.round(((pageIndex.value + 1) / pages.value.length) * 100) : 0);
const counter = computed(() => `${String(pageIndex.value + 1).padStart(2, '0')} / ${String(pages.value.length).padStart(2, '0')}`);

function turnPage(nextIndex) {
    if (turning.value || nextIndex < 0 || nextIndex >= pages.value.length || nextIndex === pageIndex.value) return;
    direction.value = nextIndex > pageIndex.value ? 'forward' : 'backward';
    preloadImage(nextIndex);
    preloadImage(nextIndex + (direction.value === 'forward' ? 1 : -1));
    window.clearTimeout(turningTimer);
    if (prefersReducedMotion.value) {
        turningFromIndex.value = null;
        pageIndex.value = nextIndex;
        return;
    }
    turningFromIndex.value = pageIndex.value;
    turning.value = true;
    pageIndex.value = nextIndex;
    turningTimer = window.setTimeout(() => {
        turning.value = false;
        turningFromIndex.value = null;
    }, PAGE_TURN_DURATION + 24);
}

function preloadImage(index) {
    const imageUrl = pages.value[index]?.image_url;
    if (!imageUrl || preloadedImages.has(imageUrl)) return;
    preloadedImages.add(imageUrl);
    const image = new Image();
    image.decoding = 'async';
    image.src = imageUrl;
}

function next() { turnPage(pageIndex.value + 1); }
function previous() { turnPage(pageIndex.value - 1); }
function handleKeydown(event) {
    if (event.key === 'ArrowRight' || event.key === 'PageDown') { event.preventDefault(); next(); }
    if (event.key === 'ArrowLeft' || event.key === 'PageUp') { event.preventDefault(); previous(); }
}
function touchStart(event) { touchStartX.value = event.changedTouches?.[0]?.clientX ?? null; }
function touchEnd(event) {
    if (touchStartX.value === null) return;
    const delta = (event.changedTouches?.[0]?.clientX ?? touchStartX.value) - touchStartX.value;
    if (Math.abs(delta) > 45) delta < 0 ? next() : previous();
    touchStartX.value = null;
}

onMounted(() => {
    motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    prefersReducedMotion.value = motionQuery.matches;
    motionChangeHandler = (event) => { prefersReducedMotion.value = event.matches; };
    motionQuery.addEventListener?.('change', motionChangeHandler);
    window.addEventListener('keydown', handleKeydown);
    preloadImage(1);
    preloadImage(2);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    motionQuery?.removeEventListener?.('change', motionChangeHandler);
    window.clearTimeout(turningTimer);
});
</script>

<template>
    <div class="public-book-reader">
        <section class="public-book-stage" aria-label="Buku Perjalanan Kita">
            <div class="public-book-sparkle public-book-sparkle--one" aria-hidden="true">✧</div>
            <div class="public-book-sparkle public-book-sparkle--two" aria-hidden="true">✿</div>
            <div class="public-book-sparkle public-book-sparkle--three" aria-hidden="true">✦</div>
            <div class="public-book-romance public-book-romance--heart" aria-hidden="true">♥</div>
            <div class="public-book-romance public-book-romance--petal" aria-hidden="true">✿</div>
            <button class="public-book-arrow public-book-arrow--left" type="button" :disabled="pageIndex === 0 || turning" aria-label="Halaman sebelumnya" @click="previous">‹</button>
            <div class="public-book-shell" :class="{ 'is-page-turning': turning }" @touchstart.passive="touchStart" @touchend.passive="touchEnd">
                <div class="public-book-back" aria-hidden="true"></div>
                <div class="public-book-binder" aria-hidden="true">
                    <span class="public-book-binder__rail"></span>
                    <span v-for="ring in 6" :key="ring" class="public-book-binder__ring"></span>
                </div>
                <div class="public-book-pages">
                    <div class="public-book-page-wrap" :class="[`public-book-page-wrap--${current?.kind}`, { 'is-revealing-forward': turning && direction === 'forward', 'is-revealing-backward': turning && direction === 'backward' }]">
                        <MomentBookPageFace :book="book" :page="current" :page-index="pageIndex" />
                        <span class="public-book-page-wrap__turn-shadow" aria-hidden="true"></span>
                    </div>
                    <div v-if="turning && turningFrom" :key="turningFromIndex" class="public-book-turn-sheet" :class="`public-book-turn-sheet--${direction}`" aria-hidden="true">
                        <MomentBookPageFace :book="book" :page="turningFrom" :page-index="turningFromIndex" />
                        <span class="public-book-turn-sheet__back" aria-hidden="true"></span>
                        <span class="public-book-turn-sheet__shade" aria-hidden="true"></span>
                    </div>
                </div>
                <span class="public-book-spine" aria-hidden="true"></span>
            </div>
            <button class="public-book-arrow public-book-arrow--right" type="button" :disabled="pageIndex === pages.length - 1 || turning" aria-label="Halaman selanjutnya" @click="next">›</button>
        </section>
        <footer class="public-book-controls">
            <div class="public-book-progress"><span :style="{ width: `${progress}%` }"></span></div>
            <div class="public-book-controls__row">
                <button type="button" :disabled="pageIndex === 0 || turning" @click="previous">← Sebelumnya</button>
                <span aria-live="polite">{{ counter }}</span>
                <button type="button" :disabled="pageIndex === pages.length - 1 || turning" @click="next">Berikutnya →</button>
            </div>
        </footer>
    </div>
</template>
