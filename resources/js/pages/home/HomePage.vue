<script setup>
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';

import { formatRupiah } from '../../utils/money';
const props = defineProps({ workspaceId: { type: [String, Number], required: true }, workspace: { type: Object, required: true } });
const loading = ref(true);
const error = ref('');
const data = ref(null);

const coupleNames = computed(() => [props.workspace.partner_one_name, props.workspace.partner_two_name].filter(Boolean).join(' & '));
const daysLabel = computed(() => {
    const days = data.value?.workspace.days_until_wedding;
    if (days === null || days === undefined) return 'Tanggal pernikahan belum ditentukan';
    if (days < 0) return 'Tanggal pernikahan telah lewat';
    if (days === 0) return 'Hari istimewa kalian tiba hari ini';
    return `Hari pernikahan tinggal ${days} hari lagi`;
});

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const response = await axios.get(`/api/workspaces/${props.workspaceId}/home`);
        data.value = response.data;
    } catch {
        error.value = 'Beranda belum berhasil dimuat. Coba lagi.';
    } finally {
        loading.value = false;
    }
}

async function snoozePriority(key) {
    try {
        await axios.post(`/api/workspaces/${props.workspaceId}/home/priorities/snooze`, { key });
        await load();
    } catch {
        error.value = 'Pengingat belum berhasil ditunda. Coba lagi.';
    }
}

function formatDate(value) {
    if (!value) return 'Belum ada tenggat';
    return new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long' });
}

onMounted(load);
</script>

<template>
    <section class="home-page" aria-labelledby="home-title">
        <div v-if="loading" class="home-skeleton" aria-label="Memuat beranda">
            <div class="skeleton-line skeleton-line--short"></div><div class="skeleton-line skeleton-line--title"></div><div class="skeleton-line"></div>
            <div class="skeleton-row"><div class="skeleton-block"></div><div class="skeleton-block"></div></div>
        </div>
        <div v-else-if="error" class="page-error" role="alert">
            <p>{{ error }}</p><button class="button button--quiet" type="button" @click="load"><FaIcon :icon="['fas', 'rotate']" aria-hidden="true" /> Coba lagi</button>
        </div>
        <template v-else>
            <section class="home-hero">
                <div class="home-hero__copy">
                    <div class="eyebrow"><span class="eyebrow__dot"></span> AGENDA HARIAN PASANGAN</div>
                    <h1 id="home-title">Selamat datang, {{ coupleNames || data.workspace.name }}.</h1>
                    <p>{{ daysLabel }}<span v-if="data.tasks.due_this_week.length">. Ada {{ data.tasks.due_this_week.length }} tugas yang menanti perhatian kalian minggu ini.</span><span v-else>.</span></p>
                </div>
                <div class="home-hero__actions">
                    <RouterLink class="button button--primary" to="/app/tasks"><FaIcon :icon="['fas', 'circle-check']" aria-hidden="true" /> Lihat Checklist</RouterLink>
                    <RouterLink class="button button--quiet" to="/app/tasks?create=1"><FaIcon :icon="['fas', 'plus']" aria-hidden="true" /> Tambah tugas</RouterLink>
                </div>
            </section>

            <RouterLink v-if="data.anniversary_reminder" class="home-anniversary" to="/app/moments">
                <span class="home-anniversary__icon"><FaIcon :icon="['fas', 'heart']" aria-hidden="true" /></span>
                <span class="home-anniversary__copy"><small>MOMEN KALIAN SEGERA TIBA</small><strong>{{ data.anniversary_reminder.days_until === 0 ? 'Anniversary kalian hari ini' : `Anniversary tinggal ${data.anniversary_reminder.days_until} hari` }}</strong><span>Siapkan buku perjalanan tahun ke-{{ data.anniversary_reminder.edition_number }}.</span></span>
                <span class="home-anniversary__action">Buka Momen Kita <FaIcon :icon="['fas', 'arrow-right']" aria-hidden="true" /></span>
            </RouterLink>

            <section class="home-priorities" aria-labelledby="home-priorities-title">
                <div class="home-priorities__heading"><div><span class="eyebrow">SARAN DARI DATA TERKINI</span><h2 id="home-priorities-title">Perlu perhatian</h2></div><span>{{ data.priorities.length ? `${data.priorities.length} prioritas` : 'Semua tertinjau' }}</span></div>
                <div v-if="data.priorities.length" class="home-priorities__list"><article v-for="priority in data.priorities" :key="priority.key" class="home-priority" :class="`home-priority--${priority.level}`"><RouterLink :to="priority.href" class="home-priority__link"><span class="home-priority__icon"><FaIcon :icon="['fas', priority.level === 'urgent' ? 'triangle-exclamation' : 'circle-info']" aria-hidden="true" /></span><span><strong>{{ priority.title }}</strong><small>{{ priority.detail }}</small></span><FaIcon :icon="['fas','arrow-right']" aria-hidden="true" /></RouterLink><button class="home-priority__snooze" type="button" @click="snoozePriority(priority.key)">Tunda 7 hari</button></article></div>
                <p v-else class="home-priorities__empty">Belum ada tenggat yang memerlukan perhatian. Prioritas akan muncul saat ada tugas, pembayaran, atau RSVP yang perlu ditindaklanjuti.</p>
            </section>

            <section class="home-metrics" aria-label="Progres rencana dan bersama">
                    <article class="home-metric">
                        <span class="home-metric__label">PROGRES CHECKLIST</span>
                        <h2>Kesiapan rencana</h2>
                        <template v-if="data.tasks.total">
                            <div class="home-metric__value"><strong><AnimatedNumber :value="data.tasks.completed" /> <small>dari {{ data.tasks.total }} selesai</small></strong><b><AnimatedNumber :value="data.tasks.completion_percent" suffix="%" /></b></div>
                            <div class="progress-track"><span :style="{ width: `${data.tasks.completion_percent}%` }"></span></div>
                            <p>{{ data.tasks.open }} tugas masih perlu perhatian</p>
                        </template>
                        <div v-else class="home-card-empty"><p>Checklist kalian masih kosong. Tambahkan langkah pertama agar persiapan lebih mudah diikuti.</p><RouterLink class="button button--quiet" to="/app/tasks?create=1"><FaIcon :icon="['fas','plus']" aria-hidden="true" /> Buat tugas</RouterLink></div>
                    </article>
                    <article class="home-metric home-metric--compact">
                        <span class="home-metric__label">KAS BERSAMA</span><h2>Target tabungan</h2>
                        <template v-if="data.finance.savings_target">
                            <div class="home-metric__value"><strong><AnimatedNumber :value="data.finance.saved" currency /></strong><b><AnimatedNumber :value="Math.min(100, Math.round(data.finance.saved / data.finance.savings_target * 100))" suffix="%" /></b></div>
                            <div class="progress-track"><span :style="{ width: `${Math.min(100, data.finance.saved / data.finance.savings_target * 100)}%` }"></span></div>
                            <p>dari target {{ formatRupiah(data.finance.savings_target) }}</p><RouterLink class="text-link" to="/app/savings">Lihat tabungan <FaIcon :icon="['fas', 'arrow-right']" aria-hidden="true" /></RouterLink>
                        </template>
                        <div v-else class="home-card-empty"><p>{{ data.finance.saved ? `${formatRupiah(data.finance.saved)} sudah terkumpul. Buat target untuk melihat progresnya.` : 'Belum ada target tabungan. Tentukan tujuan bersama dan pantau progresnya di sini.' }}</p><RouterLink class="button button--quiet" to="/app/savings"><FaIcon :icon="['fas','arrow-right']" aria-hidden="true" /> Atur tabungan</RouterLink></div>
                    </article>
                    <article class="home-metric home-metric--compact">
                        <span class="home-metric__label">KEHADIRAN UNDANGAN</span><h2>Konfirmasi tamu</h2>
                        <template v-if="data.guests.total">
                            <div class="home-metric__value"><strong><AnimatedNumber :value="data.guests.attending" /> <small>hadir</small></strong><b><AnimatedNumber :value="Math.round(data.guests.attending / data.guests.total * 100)" suffix="%" /></b></div>
                            <div class="progress-track"><span :style="{ width: `${Math.min(100, data.guests.attending / data.guests.total * 100)}%` }"></span></div>
                            <p>{{ data.guests.invited }} undangan terkirim dari {{ data.guests.total }} tamu</p><RouterLink class="text-link" to="/app/guests">Lihat daftar tamu <FaIcon :icon="['fas', 'arrow-right']" aria-hidden="true" /></RouterLink>
                        </template>
                        <div v-else class="home-card-empty"><p>Belum ada tamu di daftar. Tambahkan tamu untuk mengelola undangan dan konfirmasi kehadiran.</p><RouterLink class="button button--quiet" to="/app/guests"><FaIcon :icon="['fas','arrow-right']" aria-hidden="true" /> Kelola tamu</RouterLink></div>
                    </article>
                    <article class="home-next">
                        <div class="eyebrow"><span class="eyebrow__dot"></span> LANGKAH PENTING BERIKUTNYA</div>
                        <div class="home-next__heading"><h2>Minggu ini</h2><RouterLink class="text-link" to="/app/tasks">Lihat semua <FaIcon :icon="['fas', 'arrow-right']" aria-hidden="true" /></RouterLink></div>
                        <div v-if="data.tasks.due_this_week.length" class="home-task-list">
                            <RouterLink v-for="task in data.tasks.due_this_week" :key="task.id" class="home-task" to="/app/tasks">
                                <span class="home-task__marker"></span>
                                <span class="home-task__copy"><strong>{{ task.title }}</strong><small>{{ task.category }} · {{ task.assignee?.name ?? 'Belum ditugaskan' }}</small></span>
                                <span class="home-task__date">{{ formatDate(task.due_at) }}</span>
                            </RouterLink>
                        </div>
                        <div v-else class="home-task-empty">Belum ada tugas dengan tenggat minggu ini. Tambahkan tugas agar prioritas terdekat muncul di sini.<RouterLink class="button button--quiet" to="/app/tasks?create=1"><FaIcon :icon="['fas','plus']" aria-hidden="true" /> Tambah tugas</RouterLink></div>
                    </article>
                    <article class="home-payment">
                        <div class="eyebrow"><span class="eyebrow__dot"></span> JATUH TEMPO TERDEKAT</div>
                        <template v-if="data.next_payment"><h2>{{ data.next_payment.title }}</h2><p>{{ formatDate(data.next_payment.due_at) }}</p><strong>{{ formatRupiah(data.next_payment.total_amount) }}</strong><RouterLink class="button button--primary" to="/app/budgets">Lihat pembayaran</RouterLink></template>
                        <div v-else class="home-task-empty">Belum ada pembayaran terjadwal. Catat kewajiban agar jatuh temponya mudah dipantau.<RouterLink class="button button--quiet" to="/app/budgets?tab=payments"><FaIcon :icon="['fas','arrow-right']" aria-hidden="true" /> Atur pembayaran</RouterLink></div>
                        <div v-if="data.next_event" class="home-event"><span class="eyebrow">ACARA BERIKUTNYA</span><strong>{{ data.next_event.title }}</strong><small>{{ formatDate(data.next_event.event_date) }} · {{ data.next_event.venue_name || 'Lokasi belum ditentukan' }}</small><RouterLink class="text-link" to="/app/events">Lihat acara <FaIcon :icon="['fas','arrow-right']" /></RouterLink></div>
                        <div v-else class="home-event home-event--empty"><span class="eyebrow">ACARA BERIKUTNYA</span><p>Belum ada acara terjadwal.</p><RouterLink class="text-link" to="/app/events">Atur acara <FaIcon :icon="['fas','arrow-right']" /></RouterLink></div>
                    </article>
            </section>
            <section v-if="data.tasks.total && data.tasks.open === 0" class="home-congrats"><FaIcon :icon="['fas', 'circle-check']" aria-hidden="true" /><span>Semua tugas selesai. Luangkan waktu untuk menikmati progres kalian.</span></section>
        </template>
    </section>
</template>
