<script setup>
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { useConfirmDialog } from '../../composables/useConfirmDialog';
import { useUnsavedForm } from '../../composables/useUnsavedForm';
import MomentBookReader from './MomentBookReader.vue';

const props = defineProps({ workspaceId: { type: [String, Number], required: true }, workspace: { type: Object, required: true } });
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const notice = ref('');
const previewOpen = ref(false);
const relationshipDate = ref(props.workspace.relationship_started_on || '');
const reminderEnabled = ref(props.workspace.anniversary_reminder_enabled ?? true);
const reminderDays = ref(Number(props.workspace.anniversary_reminder_days ?? 7));
const anniversary = ref(null);
const books = ref([]);
const book = ref(null);
const pageDraft = ref(null);
const editingPageId = ref(null);
const bookSnapshot = ref('');
const pageSnapshot = ref('');
const coverInput = ref(null);
const pageImageInput = ref(null);
const pageImageDraft = ref(null);
const pageImagePreviewUrl = ref('');
const anniversaryInput = ref(null);
const previewButton = ref(null);
const previewModal = ref(null);
const MAX_MOMENT_IMAGE_BYTES = 8 * 1024 * 1024;
const { open: confirmOpen, options: confirmOptions, confirm: askConfirm, finish: finishConfirm } = useConfirmDialog();

const coupleNames = computed(() => [props.workspace.partner_one_name, props.workspace.partner_two_name].filter(Boolean).join(' & '));
const relationshipDateMax = computed(() => {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: props.workspace.timezone || 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(new Date()).reduce((values, part) => ({ ...values, [part.type]: part.value }), {});
    return `${parts.year}-${parts.month}-${parts.day}`;
});
const daysToAnniversary = computed(() => anniversary.value?.days_until ?? null);
const editionNumber = computed(() => anniversary.value?.edition_number ?? 1);
const bookFormState = computed(() => book.value ? JSON.stringify({ title: book.value.title, subtitle: book.value.subtitle, dedication: book.value.dedication, theme_key: book.value.theme_key }) : '');
const bookDirty = computed(() => Boolean(book.value && bookSnapshot.value && bookFormState.value !== bookSnapshot.value));
const pageFormState = computed(() => pageDraft.value ? JSON.stringify({ title: pageDraft.value.title, moment_date: pageDraft.value.moment_date, story: pageDraft.value.story, layout: pageDraft.value.layout }) : '');
const pageDirty = computed(() => Boolean(pageDraft.value && (pageImageDraft.value || pageFormState.value !== pageSnapshot.value)));

function clearPageImageDraft() {
    if (pageImagePreviewUrl.value) URL.revokeObjectURL(pageImagePreviewUrl.value);
    pageImageDraft.value = null;
    pageImagePreviewUrl.value = '';
}

function discardBook() { book.value = null; pageDraft.value = null; editingPageId.value = null; clearPageImageDraft(); }
function discardPageDraft() { pageDraft.value = null; editingPageId.value = null; clearPageImageDraft(); }
const bookGuard = useUnsavedForm({
    isOpen: computed(() => Boolean(book.value)), isDirty: bookDirty, confirm: askConfirm, onDiscard: discardBook,
    title: 'Perubahan buku belum disimpan', message: 'Jika berpindah sekarang, perubahan pada sampul dan pembuka buku akan dibuang.',
});
const pageGuard = useUnsavedForm({
    isOpen: computed(() => Boolean(pageDraft.value)), isDirty: pageDirty, confirm: askConfirm, onDiscard: discardPageDraft,
    title: 'Perubahan halaman belum disimpan', message: 'Jika menutup sekarang, perubahan pada kenangan ini akan dibuang.',
});

function blankPage() {
    return { title: '', moment_date: '', story: '', layout: 'photo-left' };
}

function requestFailureMessage(exception, fallback) {
    const status = exception.response?.status;
    if (status === 413) return 'Server menolak ukuran foto. Batas aplikasi 8 MB; pilih foto lebih kecil atau naikkan batas unggah pada server.';
    if (status === 419) return 'Sesi sudah berakhir. Muat ulang halaman lalu coba simpan lagi.';
    if (!exception.response) return 'Server tidak mengirim balasan. Periksa koneksi dan batas unggah server, lalu coba lagi.';
    return exception.response.data?.message || fallback;
}

async function load(preserveBookDraft = true) {
    const localBookDraft = book.value ? { title: book.value.title, subtitle: book.value.subtitle, dedication: book.value.dedication, theme_key: book.value.theme_key } : null;
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(`/api/workspaces/${props.workspaceId}/moment-books`);
        relationshipDate.value = data.relationship_started_on || '';
        reminderEnabled.value = data.reminder_enabled;
        reminderDays.value = Number(data.reminder_days ?? 7);
        anniversary.value = data.anniversary;
        books.value = data.books;
        if (book.value) {
            const freshBook = books.value.find((item) => item.id === book.value.id) || null;
            book.value = freshBook && preserveBookDraft ? { ...freshBook, ...localBookDraft } : freshBook;
        }
    } catch {
        error.value = 'Momen kalian belum berhasil dimuat. Coba lagi.';
    } finally {
        loading.value = false;
    }
}

async function saveSettings() {
    saving.value = true;
    error.value = '';
    notice.value = '';
    try {
        await axios.put(`/api/workspaces/${props.workspaceId}/moment-books/settings`, {
            relationship_started_on: relationshipDate.value,
            reminder_enabled: reminderEnabled.value,
            reminder_days: reminderDays.value,
        });
        notice.value = 'Tanggal dan pengingat anniversary tersimpan.';
        await load();
    } catch (exception) {
        error.value = exception.response?.data?.message || 'Pengaturan belum berhasil disimpan. Coba lagi.';
    } finally {
        saving.value = false;
    }
}

async function createBook() {
    saving.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(`/api/workspaces/${props.workspaceId}/moment-books`);
        await load();
        book.value = data.book;
        bookSnapshot.value = bookFormState.value;
        pageDraft.value = blankPage();
        pageSnapshot.value = pageFormState.value;
        notice.value = 'Edisi baru siap diisi dengan kenangan kalian.';
    } catch (exception) {
        error.value = exception.response?.data?.message || 'Buku perjalanan belum berhasil dibuat. Coba lagi.';
    } finally {
        saving.value = false;
    }
}

async function editBook(item) {
    if (pageDraft.value && !await pageGuard.requestClose()) return;
    if (book.value && !await bookGuard.requestClose()) return;
    book.value = {
        ...item,
        pages: (item.pages || []).map((page) => ({ ...page })),
    };
    bookSnapshot.value = bookFormState.value;
    pageDraft.value = null;
    editingPageId.value = null;
    notice.value = '';
    error.value = '';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function saveBook() {
    if (!book.value) return;
    saving.value = true;
    error.value = '';
    try {
        const { data } = await axios.patch(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}`, {
            title: book.value.title,
            subtitle: book.value.subtitle,
            dedication: book.value.dedication,
            theme_key: book.value.theme_key,
        });
        book.value = { ...book.value, ...data.book };
        await load(false);
        bookSnapshot.value = bookFormState.value;
        notice.value = 'Sampul dan cerita pembuka tersimpan.';
    } catch (exception) {
        error.value = exception.response?.data?.message || 'Perubahan buku belum tersimpan. Coba lagi.';
    } finally {
        saving.value = false;
    }
}

async function startNewPage() {
    if (pageDraft.value && !await pageGuard.requestClose()) return;
    clearPageImageDraft();
    editingPageId.value = null;
    pageDraft.value = blankPage();
    pageSnapshot.value = pageFormState.value;
}

async function editPage(page) {
    if (pageDraft.value && !await pageGuard.requestClose()) return;
    clearPageImageDraft();
    editingPageId.value = page.id;
    pageDraft.value = { ...page };
    pageSnapshot.value = pageFormState.value;
}

async function closePageDraft() {
    if (await pageGuard.requestClose()) return;
}

async function closeBook() {
    if (pageDraft.value && !await pageGuard.requestClose()) return;
    await bookGuard.requestClose();
}

async function savePage() {
    if (!book.value || !pageDraft.value) return;
    saving.value = true;
    error.value = '';
    let pageContentSaved = false;
    let uploadingPageImage = false;
    try {
        const payload = { ...pageDraft.value, moment_date: pageDraft.value.moment_date || null };
        if (editingPageId.value) {
            await axios.patch(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/pages/${editingPageId.value}`, payload);
            pageContentSaved = true;
        } else {
            const { data } = await axios.post(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/pages`, payload);
            pageContentSaved = true;
            editingPageId.value = data.page.id;
            await load();
        }
        if (pageImageDraft.value && editingPageId.value) {
            const body = new FormData();
            body.append('image', pageImageDraft.value);
            uploadingPageImage = true;
            await axios.post(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/pages/${editingPageId.value}/image`, body);
            uploadingPageImage = false;
            clearPageImageDraft();
        }
        await load();
        pageDraft.value = null;
        pageSnapshot.value = '';
        notice.value = 'Halaman kenangan tersimpan.';
    } catch (exception) {
        const fallback = pageContentSaved && uploadingPageImage
            ? 'Cerita berhasil disimpan, tetapi foto belum berhasil diunggah. Coba pilih foto yang lebih kecil atau ulangi unggah.'
            : 'Halaman belum berhasil disimpan. Coba lagi.';
        const uploadRejected = uploadingPageImage && pageContentSaved && exception.response?.status === 413;
        const message = uploadRejected
            ? 'Cerita berhasil disimpan, tetapi server menolak ukuran foto. Pilih foto lebih kecil atau naikkan batas unggah server.'
            : pageContentSaved && uploadingPageImage
                ? `Cerita berhasil disimpan, tetapi foto gagal diunggah. ${requestFailureMessage(exception, fallback)}`
                : requestFailureMessage(exception, fallback);
        if (editingPageId.value) await load();
        error.value = message;
    } finally {
        saving.value = false;
    }
}

async function removePage(page) {
    if (!window.confirm(`Hapus halaman “${page.title}”?`)) return;
    try {
        await axios.delete(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/pages/${page.id}`);
        await load();
        notice.value = 'Halaman kenangan dihapus.';
    } catch {
        error.value = 'Halaman belum berhasil dihapus. Coba lagi.';
    }
}

async function movePage(index, direction) {
    const ordered = [...book.value.pages];
    const target = index + direction;
    if (target < 0 || target >= ordered.length) return;
    [ordered[index], ordered[target]] = [ordered[target], ordered[index]];
    try {
        await Promise.all(ordered.map((page, sort_order) => axios.patch(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/pages/${page.id}`, { sort_order })));
        await load();
    } catch {
        error.value = 'Urutan halaman belum berhasil diubah.';
    }
}

async function uploadImage(event, target) {
    const image = event.target.files?.[0];
    event.target.value = '';
    if (!image || !book.value) return;
    if (image.size > MAX_MOMENT_IMAGE_BYTES) {
        error.value = 'Ukuran foto maksimal 8 MB. Pilih foto yang lebih kecil.';
        notice.value = '';
        return;
    }
    const body = new FormData();
    body.append('image', image);
    saving.value = true;
    error.value = '';
    try {
        if (target === 'cover') await axios.post(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/cover`, body);
        await load();
        notice.value = 'Foto berhasil ditambahkan.';
    } catch (exception) {
        error.value = requestFailureMessage(exception, 'Foto belum berhasil diunggah. Gunakan JPG, PNG, atau WebP hingga 8 MB.');
    } finally {
        saving.value = false;
    }
}

function selectPageImage(event) {
    const image = event.target.files?.[0];
    event.target.value = '';
    if (!image) return;
    if (image.size > MAX_MOMENT_IMAGE_BYTES) {
        error.value = 'Ukuran foto maksimal 8 MB. Pilih foto yang lebih kecil.';
        notice.value = '';
        return;
    }
    clearPageImageDraft();
    pageImageDraft.value = image;
    pageImagePreviewUrl.value = URL.createObjectURL(image);
    notice.value = '';
    error.value = '';
}

async function publishBook(published) {
    if (bookDirty.value) {
        await saveBook();
        if (bookDirty.value) return;
    }
    saving.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(`/api/workspaces/${props.workspaceId}/moment-books/${book.value.id}/publish`, { published });
        book.value = { ...book.value, ...data.book };
        await load();
        book.value = books.value.find((item) => item.id === data.book.id) || book.value;
        notice.value = published ? 'Buku diterbitkan. Tautannya siap dibagikan.' : 'Tautan buku dinonaktifkan.';
    } catch (exception) {
        error.value = exception.response?.data?.message || 'Status buku belum berhasil diperbarui.';
    } finally {
        saving.value = false;
    }
}

async function openPreview() {
    if (pageDraft.value) return;
    if (bookDirty.value) {
        await saveBook();
        if (bookDirty.value) return;
    }
    previewOpen.value = true;
    await nextTick();
    previewModal.value?.focus();
}

async function closePreview() {
    previewOpen.value = false;
    await nextTick();
    previewButton.value?.focus();
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(book.value.share_url);
        notice.value = 'Tautan buku disalin.';
    } catch {
        error.value = 'Tautan belum berhasil disalin. Salin dari tombol Lihat buku.';
    }
}

function formatLongDate(date) {
    return date ? new Date(`${date}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : 'Tanggal belum ditambahkan';
}

onMounted(load);
onBeforeUnmount(clearPageImageDraft);
</script>

<template>
    <section class="moments-page">
        <div v-if="loading" class="moments-skeleton" aria-label="Memuat Momen Kita"><span></span><span></span><span></span></div>
        <div v-else-if="error && !books.length" class="page-error" role="alert"><p>{{ error }}</p><button class="button button--quiet" type="button" @click="load">Coba lagi</button></div>
        <template v-else>
            <header class="moments-heading">
                <div><div class="eyebrow"><span class="eyebrow__dot"></span> CERITA YANG KALIAN RAYAKAN</div><h1>Momen Kita</h1><p>Simpan cerita kecil dan besar dalam buku perjalanan yang bisa kalian bagikan.</p></div>
                <span class="moments-heading__mark" aria-hidden="true">✳</span>
            </header>

            <div v-if="notice" class="moments-notice" role="status"><span>{{ notice }}</span><button type="button" aria-label="Tutup pemberitahuan" @click="notice = ''">×</button></div>
            <div v-if="error" class="moments-error" role="alert">{{ error }}</div>

            <div class="moments-layout">
                <main class="moments-main">
                    <section v-if="!book" class="moments-reminder">
                        <div class="moments-reminder__ornament" aria-hidden="true">✿</div>
                        <div class="moments-reminder__copy">
                            <span class="eyebrow">{{ daysToAnniversary === null ? 'MULAI DARI CERITA KALIAN' : 'ANNIVERSARY BERIKUTNYA' }}</span>
                            <h2>{{ daysToAnniversary === null ? 'Kapan perjalanan kalian dimulai?' : daysToAnniversary === 0 ? 'Anniversary kalian hari ini' : `Anniversary tinggal ${daysToAnniversary} hari` }}</h2>
                            <p>{{ daysToAnniversary === null ? 'Tambahkan tanggal jadian untuk menyiapkan pengingat dan edisi buku tahunan.' : `${coupleNames || 'Kalian'} · ${formatLongDate(relationshipDate)}` }}</p>
                        </div>
                        <button v-if="books.length" class="button button--primary" type="button" @click="editBook(books[0])">Lanjutkan buku</button>
                        <button v-else-if="relationshipDate" class="button button--primary" type="button" :disabled="saving" @click="createBook"><span>{{ saving ? 'Menyiapkan…' : 'Buat edisi tahun ini' }}</span><FaIcon :icon="['fas','arrow-right']" aria-hidden="true" /></button>
                        <button v-else class="button button--primary" type="button" @click="anniversaryInput?.focus()">Atur tanggal jadian</button>
                    </section>

                    <section v-if="book" class="moments-editor" aria-labelledby="book-editor-title">
                        <div class="moments-editor__top"><button class="text-link" type="button" @click="closeBook"><FaIcon :icon="['fas','arrow-left']" aria-hidden="true" /> Semua edisi</button><span class="moments-edition">EDISI TAHUN KE-{{ book.edition_number }}</span><button ref="previewButton" class="moments-preview-button" type="button" :disabled="Boolean(pageDraft) || saving" @click="openPreview"><FaIcon :icon="['fas','eye']" aria-hidden="true" /> Pratinjau</button></div>
                        <div class="moments-editor__grid">
                            <div class="moments-cover-preview" :class="`moments-cover-preview--${book.theme_key}`">
                                <img v-if="book.cover_image_url" :src="`${book.cover_image_url}?v=${book.updated_at || book.id}`" alt="Sampul buku perjalanan" />
                                <div class="moments-cover-preview__content"><span>BUKU PERJALANAN KITA</span><strong>{{ book.title || 'Kisah Kita' }}</strong><small>{{ book.subtitle || `Tahun ke-${book.edition_number}` }}</small></div>
                                <button class="moments-cover-preview__upload" type="button" @click="coverInput?.click()"><FaIcon :icon="['fas','camera']" aria-hidden="true" /> Ganti foto sampul</button>
                                <input ref="coverInput" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" @change="uploadImage($event, 'cover')" />
                            </div>
                            <div class="moments-book-fields">
                                <div class="moments-form-heading"><div><span class="eyebrow">SAMPUL BUKU</span><h2 id="book-editor-title">Siapkan cerita kalian</h2></div><span class="moments-sparkle" aria-hidden="true">✧</span></div>
                                <label class="moments-field">Judul buku<input v-model="book.title" maxlength="120" placeholder="Buku Perjalanan Kita" /></label>
                                <label class="moments-field">Nama dan edisi<input v-model="book.subtitle" maxlength="180" placeholder="Nama kalian · Tahun ke-1" /></label>
                                <label class="moments-field">Catatan pembuka<textarea v-model="book.dedication" rows="3" maxlength="1200" placeholder="Tuliskan beberapa kata untuk membuka buku ini…"></textarea></label>
                                <div class="moments-field"><span>Tema buku</span><div class="moments-themes"><button v-for="theme in [{ id: 'celebration', label: 'Perayaan' }, { id: 'garden', label: 'Taman' }, { id: 'sunset', label: 'Senja' }]" :key="theme.id" type="button" :class="{ 'is-selected': book.theme_key === theme.id }" @click="book.theme_key = theme.id">{{ theme.label }}</button></div></div>
                                <button class="button button--primary" type="button" :disabled="saving" @click="saveBook">Simpan sampul</button>
                            </div>
                        </div>

                        <div class="moments-pages-heading"><div><span class="eyebrow">ISI BUKU</span><h2>Halaman kenangan <span>{{ book.pages.length }}</span></h2><p>Tambahkan cerita sesuai urutan yang ingin kalian kenang.</p></div><button class="button button--quiet" type="button" @click="startNewPage"><FaIcon :icon="['fas','plus']" aria-hidden="true" /> Tambah momen</button></div>
                        <form v-if="pageDraft" class="moments-page-form" @submit.prevent="savePage">
                            <div class="moments-page-form__heading"><div><span class="eyebrow">{{ editingPageId ? 'EDIT KENANGAN' : 'HALAMAN BARU' }}</span><h3>{{ editingPageId ? 'Perbarui cerita' : 'Tambahkan satu momen' }}</h3></div><button class="icon-button" type="button" aria-label="Tutup form" @click="closePageDraft">×</button></div>
                            <div class="moments-page-form__fields"><label class="moments-field">Judul momen<input v-model="pageDraft.title" maxlength="120" required placeholder="Liburan pertama kita" /></label><label class="moments-field">Tanggal<input v-model="pageDraft.moment_date" type="date" /></label></div>
                            <label class="moments-field">Ceritakan momen ini<textarea v-model="pageDraft.story" rows="4" maxlength="1200" placeholder="Apa yang ingin kalian ingat dari hari itu?"></textarea></label>
                            <label class="moments-field">Tata letak halaman<select v-model="pageDraft.layout"><option value="photo-left">Foto di kiri</option><option value="photo-right">Foto di kanan</option><option value="photo-full">Foto memenuhi halaman</option><option value="note">Halaman cerita</option></select></label>
                            <div class="moments-photo-upload"><img v-if="pageImagePreviewUrl || (editingPageId && book.pages.find((p) => p.id === editingPageId)?.image_url)" :src="pageImagePreviewUrl || book.pages.find((p) => p.id === editingPageId)?.image_url" alt="Pratinjau foto momen" /><div><button class="button button--quiet" type="button" @click="pageImageInput?.click()"><FaIcon :icon="['fas','image']" aria-hidden="true" /> {{ pageImageDraft ? 'Ganti foto' : editingPageId && book.pages.find((p) => p.id === editingPageId)?.image_url ? 'Ganti foto' : 'Tambah foto momen' }}</button><small>{{ pageImageDraft ? 'Foto akan diunggah saat halaman disimpan.' : 'Opsional · JPG, PNG, atau WebP · maksimal 8 MB' }}</small></div><input ref="pageImageInput" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" @change="selectPageImage" /></div>
                            <div class="moments-form-actions"><button class="button button--quiet" type="button" @click="closePageDraft">Batal</button><button class="button button--primary" type="submit" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Simpan halaman' }}</button></div>
                        </form>

                        <div v-if="!book.pages.length && !pageDraft" class="moments-empty-pages"><span aria-hidden="true">✧</span><h3>Setiap perjalanan punya cerita</h3><p>Mulai dari satu kenangan yang ingin kalian simpan di buku ini.</p><button class="button button--primary" type="button" @click="startNewPage">Tambah momen pertama</button></div>
                        <ol v-else class="moments-page-list"><li v-for="(page, index) in book.pages" :key="page.id" class="moments-page-row"><div class="moments-page-row__thumb"><img v-if="page.image_url" :src="page.image_url" :alt="`Foto ${page.title}`" /><span v-else aria-hidden="true">✿</span></div><div class="moments-page-row__copy"><span>{{ formatLongDate(page.moment_date) }}</span><strong>{{ page.title }}</strong><p>{{ page.story || 'Belum ada cerita untuk momen ini.' }}</p></div><div class="moments-page-row__actions"><button type="button" :disabled="index === 0" :aria-label="`Pindahkan ${page.title} ke atas`" @click="movePage(index, -1)">↑</button><button type="button" :disabled="index === book.pages.length - 1" :aria-label="`Pindahkan ${page.title} ke bawah`" @click="movePage(index, 1)">↓</button><button type="button" :aria-label="`Edit ${page.title}`" @click="editPage(page)">Edit</button><button type="button" :aria-label="`Hapus ${page.title}`" @click="removePage(page)">Hapus</button></div></li></ol>

                        <div class="moments-publish-bar"><div><strong>{{ book.published_at ? 'Buku sudah bisa dibagikan' : 'Buku hanya terlihat oleh kalian' }}</strong><span>{{ book.published_at ? 'Tautan publik dapat dinonaktifkan kapan saja.' : 'Terbitkan setelah pratinjau terasa pas.' }}</span></div><div v-if="book.published_at" class="moments-publish-actions"><a class="button button--quiet" :href="book.share_url" target="_blank" rel="noopener">Lihat buku</a><button class="button button--quiet" type="button" @click="copyLink">Salin tautan</button><button class="button button--danger-quiet" type="button" :disabled="saving" @click="publishBook(false)">Nonaktifkan</button></div><button v-else class="button button--primary" type="button" :disabled="saving || !book.pages.length || Boolean(pageDraft)" @click="publishBook(true)"><FaIcon :icon="['fas','link']" aria-hidden="true" /> Terbitkan buku</button></div>
                    </section>

                    <section v-else-if="relationshipDate && books.length" class="moments-edition-list"><div class="moments-edition-list__heading"><div><span class="eyebrow">KUMPULAN CERITA KALIAN</span><h2>Edisi perjalanan</h2></div><button class="button button--primary" type="button" :disabled="saving || books.some((item) => item.edition_number === editionNumber)" @click="createBook"><FaIcon :icon="['fas','plus']" aria-hidden="true" /> {{ books.some((item) => item.edition_number === editionNumber) ? 'Edisi tahun ini sudah ada' : 'Buat edisi tahun ini' }}</button></div><button v-for="item in books" :key="item.id" class="moments-edition-card" type="button" @click="editBook(item)"><span class="moments-edition-card__cover" :class="`moments-cover-preview--${item.theme_key}`"><img v-if="item.cover_image_url" :src="`${item.cover_image_url}?v=${item.updated_at || item.id}`" :alt="`Sampul ${item.title}`" /><span>TAHUN KE-{{ item.edition_number }}</span></span><span class="moments-edition-card__copy"><small>{{ item.published_at ? 'SUDAH DIBAGIKAN' : 'DRAF' }}</small><strong>{{ item.title }}</strong><span>{{ item.subtitle || 'Buku perjalanan kalian' }}</span><span>{{ item.pages.length }} halaman kenangan</span></span><FaIcon :icon="['fas','arrow-right']" aria-hidden="true" /></button></section>
                    <div v-else-if="relationshipDate" class="moments-first-edition-note"><span aria-hidden="true">✧</span><p>Buku edisi pertama kalian akan muncul di sini setelah kalian mulai mengisinya.</p></div>
                </main>

                <aside class="moments-settings">
                    <div class="moments-settings__top"><span class="eyebrow">TANGGAL PENTING</span><span class="moments-settings__icon" aria-hidden="true">✿</span></div>
                    <h2>Awal cerita kalian</h2>
                    <p>Tanggal ini dipakai untuk menghitung anniversary dan edisi buku setiap tahun.</p>
                    <label class="moments-field">Tanggal jadian<input ref="anniversaryInput" v-model="relationshipDate" type="date" :max="relationshipDateMax" /></label>
                    <label class="moments-check"><input v-model="reminderEnabled" type="checkbox" /><span><strong>Ingatkan kami setiap tahun</strong><small>Pengingat tampil di area Momen Kita.</small></span></label>
                    <label class="moments-field">Ingatkan kami<select v-model.number="reminderDays"><option :value="0">Pada hari anniversary</option><option :value="1">1 hari sebelumnya</option><option :value="3">3 hari sebelumnya</option><option :value="7">7 hari sebelumnya</option><option :value="14">14 hari sebelumnya</option></select></label>
                    <button class="button button--quiet moments-settings__save" type="button" :disabled="saving || !relationshipDate" @click="saveSettings">Simpan pengaturan</button>
                    <div class="moments-settings__note"><FaIcon :icon="['fas','lock']" aria-hidden="true" /><span>Tanggal ini hanya terlihat oleh anggota workspace kalian.</span></div>
                </aside>
            </div>
        </template>
        <Teleport to="body">
            <div v-if="previewOpen && book" ref="previewModal" class="moments-preview-modal public-book" :class="`public-book--${book.theme_key}`" role="dialog" aria-modal="true" aria-label="Pratinjau buku perjalanan" tabindex="-1" @keydown.esc.stop.prevent="closePreview">
                <header><span>PRATINJAU BUKU PERJALANAN</span><button type="button" aria-label="Tutup pratinjau" @click="closePreview">Tutup <span aria-hidden="true">×</span></button></header>
                <MomentBookReader :book="book" />
            </div>
        </Teleport>
        <ConfirmDialog :open="confirmOpen" :title="confirmOptions.title" :message="confirmOptions.message" :confirm-label="confirmOptions.confirmLabel" :destructive="confirmOptions.destructive" @cancel="finishConfirm(false)" @confirm="finishConfirm(true)" />
    </section>
</template>
