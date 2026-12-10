<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const appearance = useForm({ theme: null });
const effectiveTheme = computed(() => page.props.appearance?.effective || 'original');
const personalTheme = computed(() => page.props.appearance?.personal ?? null);
const quickThemes = [
    { id: 'corporate-light', label: 'Corporate', icon: 'sun' },
    { id: 'executive-dark', label: 'Dark', icon: 'moon' },
    { id: 'original', label: 'Original', icon: 'original' },
];
function chooseTheme(theme) {
    if (appearance.processing || personalTheme.value === theme) return;
    appearance.clearErrors();
    appearance.theme = theme;
    appearance.patch('/appearance/personal', { preserveScroll: true });
}
const greetingName = computed(() => user.value?.greeting_name?.trim() || '');
const greetingScale = computed(() => `${Math.min(16, 112 / Math.max(1, [...greetingName.value].length))}vw`);
const now = ref(new Date());
let timer = null;

const clocks = [
    { label: 'Москва', zone: 'Europe/Moscow', number: '01' },
    { label: 'Ульяновск', zone: 'Europe/Ulyanovsk', number: '02' },
    { label: 'Берлин', zone: 'Europe/Berlin', number: '03' },
];

const formatTime = (zone) => new Intl.DateTimeFormat('ru-RU', {
    timeZone: zone,
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
}).format(now.value);

const formatDate = (zone) => new Intl.DateTimeFormat('ru-RU', {
    timeZone: zone,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
}).format(now.value);

onMounted(() => {
    timer = window.setInterval(() => {
        now.value = new Date();
    }, 1000);
});

onUnmounted(() => {
    if (timer) window.clearInterval(timer);
});
</script>

<template>
    <AppLayout>
        <Head title="Главная" />

        <main class="home-page">
            <section v-if="user" class="home-theme" aria-label="Личная тема оформления">
                <div class="home-theme__copy">
                    <strong>Оформление</strong>
                    <span>Только для твоего аккаунта</span>
                </div>
                <div class="home-theme__actions" role="group" aria-label="Выбор темы">
                    <button v-for="theme in quickThemes" :key="theme.id" type="button"
                        :aria-pressed="effectiveTheme === theme.id"
                        :disabled="appearance.processing" @click="chooseTheme(theme.id)">
                        <svg v-if="theme.icon === 'sun'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/>
                        </svg>
                        <svg v-else-if="theme.icon === 'moon'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20.9 13.35A9 9 0 0 1 10.65 3.1 9 9 0 1 0 20.9 13.35Z"/>
                        </svg>
                        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18"/><path d="M3 9h18M9 9v12m3-7h6m-6 3h6"/>
                        </svg>
                        {{ theme.label }}
                    </button>
                    <button type="button" class="home-theme__reset" :aria-pressed="personalTheme === null"
                        :disabled="appearance.processing" @click="chooseTheme(null)">Как у команды</button>
                </div>
                <p v-if="appearance.errors.theme" class="home-theme__error" role="alert">{{ appearance.errors.theme }}</p>
                <span v-if="appearance.processing" class="sr-only" role="status">Сохранение темы…</span>
            </section>
            <section class="home-card home-card--compact" aria-labelledby="home-title">
                <div class="home-card__top-rule"></div>
                <div class="home-card__diagonal"></div>
                <div class="home-card__bottom-rule"></div>

                <p class="home-card__eyebrow">ZAMPOLIT73 / PROJECT</p>

                <h1 id="home-title" class="home-card__title">
                    <template v-if="greetingName">
                        Привет,<br><span class="home-greeting-name" :style="{ '--greeting-scale': greetingScale }">{{ greetingName }}!</span>
                    </template>
                    <template v-else>Привет!</template>
                </h1>

                <p class="home-card__brand">ZAMPOLIT73PROJECT</p>

                <p class="home-card__description">
                    Laravel · Vue · PWA · HTTPS
                </p>

                <Link v-if="!user" href="/login" class="home-card__login">Войти</Link>
            </section>

            <section class="home-status home-clocks" aria-label="Мировое время">
                <article v-for="clock in clocks" :key="clock.zone" class="home-status__card home-clock">
                    <p class="home-status__label">{{ clock.number }} / {{ clock.label }}</p>
                    <time class="home-status__value home-clock__time">{{ formatTime(clock.zone) }}</time>
                    <p class="home-status__meta">{{ formatDate(clock.zone) }}</p>
                </article>
            </section>
        </main>
    </AppLayout>
</template>

<style scoped>
.home-greeting-name {
    font-size: clamp(24px, var(--greeting-scale), 1em);
    overflow-wrap: anywhere;
}

.home-theme { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 12px 16px; margin-bottom: 14px; color: var(--ws-ink); background: var(--ws-surface); border: 1px solid var(--ws-line); border-radius: var(--ws-radius); min-width: 0; }
.home-theme__copy { display: grid; gap: 3px; min-width: 0; }
.home-theme__copy strong { font-size: 14px; font-weight: 700; }
.home-theme__copy span { font-size: 12px; color: var(--ws-muted); }
.home-theme__actions { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; min-width: 0; }
.home-theme__actions button { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 44px; padding: 8px 13px; background: var(--ws-bg); color: var(--ws-ink); border: 1px solid var(--ws-line); border-radius: var(--ws-radius); font-size: 13px; font-weight: 650; cursor: pointer; }
.home-theme__actions button[aria-pressed="true"] { color: var(--ws-on-accent); background: var(--ws-accent); border-color: var(--ws-accent); }
.home-theme__actions button:focus-visible { outline: 2px solid var(--ws-accent); outline-offset: 2px; }
.home-theme__actions button:disabled { opacity: .65; cursor: wait; }
.home-theme__actions svg { width: 17px; height: 17px; flex: 0 0 17px; }
.home-theme__error { width: 100%; margin: 0; color: var(--ws-ink); font-size: 13px; }
@media (max-width: 520px) {
    .home-theme { padding: 10px; }
    .home-theme__actions { width: 100%; }
    .home-theme__actions button { flex: 1 1 100px; padding: 8px; }
    .home-theme__actions .home-theme__reset { flex-basis: 100px; }
}
</style>
