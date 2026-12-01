<script setup>
import { computed } from "vue";

const props = defineProps({
  book: { type: Object, required: true },
  page: { type: Object, required: true },
  pageIndex: { type: Number, required: true },
});

const names = computed(() => (props.book.subtitle || "").split("·")[0].trim());

function formatDate(value) {
  return value
    ? new Date(`${value}T00:00:00`).toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
      })
    : "";
}
</script>

<template>
  <article
    v-if="page.kind === 'cover'"
    class="public-book-page public-book-page--cover"
    :class="`public-book-page--${book.theme_key}`"
  >
    <img
      v-if="book.cover_image_url"
      class="public-book-cover-image"
      :src="`${book.cover_image_url}?v=${book.updated_at || book.id}`"
      alt=""
      fetchpriority="high"
    />
    <div class="public-book-cover-glow" aria-hidden="true"></div>
    <div class="public-book-cover-frame">
      <span class="public-book-kicker"
        >KENANGAN KITA · EDISI
        {{ String(book.edition_number).padStart(2, "0") }}</span
      >
      <span class="public-book-cover-flower" aria-hidden="true">✿</span>
      <h1>{{ book.title }}</h1>
      <p>{{ book.subtitle }}</p>
      <span class="public-book-cover-rule"></span>
      <small>SEBUAH PERJALANAN YANG TERUS TUMBUH</small>
      <span class="public-book-cover-heart" aria-hidden="true">♥</span>
    </div>
  </article>
  <article
    v-else-if="page.kind === 'dedication'"
    class="public-book-page public-book-page--dedication"
  >
    <span class="public-book-page-number">01</span>
    <span class="public-book-kicker">UNTUK CERITA KITA</span>
    <div class="public-book-dedication-mark" aria-hidden="true">❧</div>
    <h2>{{ names || "Untuk kita berdua" }}</h2>
    <p>
      {{
        book.dedication ||
        "Untuk semua langkah kecil yang membawa kita sejauh ini, dan untuk semua cerita yang masih menunggu di depan."
      }}
    </p>
    <span class="public-book-page-footer"
      >Tahun ke-{{ book.edition_number }}</span
    >
  </article>
  <article
    v-else-if="page.kind === 'moment'"
    class="public-book-page public-book-page--moment"
    :class="`public-book-page--${page.layout}`"
  >
    <div v-if="page.image_url" class="public-book-moment-photo">
      <img
        :src="page.image_url"
        :alt="`Kenangan: ${page.title}`"
        :loading="pageIndex < 3 ? 'eager' : 'lazy'"
      />
    </div>
    <div v-else class="public-book-moment-placeholder">
      <span aria-hidden="true">✿</span><small>KENANGAN KITA</small>
    </div>
    <div class="public-book-moment-copy">
      <span class="public-book-kicker">{{
        formatDate(page.moment_date) || "SEBUAH MOMEN BERSAMA"
      }}</span>
      <span class="public-book-moment-sparkle" aria-hidden="true">✧</span>
      <h2>{{ page.title }}</h2>
      <p v-if="page.story">{{ page.story }}</p>
      <span class="public-book-page-number">{{
        String(pageIndex).padStart(2, "0")
      }}</span>
    </div>
  </article>
  <article v-else class="public-book-page public-book-page--closing">
    <div class="public-book-closing-flower" aria-hidden="true">✿</div>
    <span class="public-book-kicker">CERITA KITA TERUS BERLANJUT</span>
    <h2>Untuk semua momen indah.</h2>
    <p>{{ names }}</p>
    <span class="public-book-closing-confetti" aria-hidden="true"
      >✧　✦　✿　✧</span
    >
    <span class="public-book-closing-credit">Dibuat dengan MENUJU</span>
  </article>
</template>
