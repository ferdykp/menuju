<script setup>
import axios from 'axios';
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import MomentBookReader from './MomentBookReader.vue';

const route = useRoute();
const loading = ref(true);
const error = ref('');
const book = ref(null);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(`/api/public/moment-books/${route.params.slug}`);
        book.value = data.book;
    } catch {
        error.value = 'Buku ini belum tersedia atau tautannya sudah dinonaktifkan.';
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <main class="public-book" :class="`public-book--${book?.theme_key || 'celebration'}`">
        <div v-if="loading" class="public-book-loading" role="status"><div class="public-book-loading__seal">✿</div><span>Membuka cerita kalian…</span></div>
        <div v-else-if="error" class="public-book-error"><div class="public-book-error__icon">✧</div><p>{{ error }}</p><span>Periksa kembali tautan yang kalian terima.</span></div>
        <template v-else>
            <header class="public-book-header"><span class="public-book-brand" aria-hidden="true"><img :src="'/images/brand/menuju-logo.png'" alt="" /></span><span class="public-book-header__edition">{{ book.subtitle }}</span></header>
            <MomentBookReader :book="book" />
        </template>
    </main>
</template>
