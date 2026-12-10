<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import { newYearCountdown } from '../lib/newYearCountdown.js';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const appearance = useForm({ theme: null });
const effectiveTheme = computed(() => page.props.appearance?.effective || 'original');
const personalTheme = computed(() => page.props.appearance?.personal ?? null);
const quickThemes = [
    { id: 'corporate-light', label: 'Corporate', icon: 'sun' },
    { id: 'executive-dark', label: 'Dark', icon: 'moon' },
    { id: 'original', label: 'Original', icon: 'original' },
    { id: 'new-year', label: 'New Year', icon: 'snowflake' },
];
const winterTheme = computed(() => effectiveTheme.value === 'new-year');
const winterMotion = ref(true);
const reducedMotion = ref(false);
const winterMotionKey = computed(() => 'zampolit73.winter-motion.' + (user.value?.id ?? 'guest'));
const snowflakes = Array.from({length: 18}, (_, i) => ({
    left: ((i * 37 + 11) % 100) + '%',
    size: (2 + i % 4) + 'px',
    duration: (9 + i % 7) + 's',
    delay: -(i * 1.7) + 's',
}));
function toggleWinterMotion() {
    winterMotion.value = !winterMotion.value;
    try { localStorage.setItem(winterMotionKey.value, winterMotion.value ? 'on' : 'off'); } catch {}
}
function chooseTheme(theme) {
    if (appearance.processing || personalTheme.value === theme) return;
    appearance.clearErrors();
    appearance.theme = theme;
    appearance.patch('/appearance/personal', { preserveScroll: true });
}
const greetingName = computed(() => user.value?.greeting_name?.trim() || '');
const greetingScale = computed(() => `${Math.min(16, 112 / Math.max(1, [...greetingName.value].length))}vw`);
const now = ref(new Date());
const countdown = computed(() => newYearCountdown(now.value));
let timer = null;

const clocks = [
    { label: 'Москва', zone: 'Europe/Moscow', number: '01' },
    { label: 'Ульяновск', zone: 'Europe/Ulyanovsk', number: '02' },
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
    reducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    try { winterMotion.value = localStorage.getItem(winterMotionKey.value) !== 'off'; } catch {}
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
                        <svg v-else-if="theme.icon === 'original'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18"/><path d="M3 9h18M9 9v12m3-7h6m-6 3h6"/>
                        </svg>
                        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                            <path d="M12 2v20M3.34 7l17.32 10M3.34 17l17.32-10M9 4l3 3 3-3M9 20l3-3 3 3M3.5 10.5l4.1-1.1-1.1-4.1M20.5 13.5l-4.1 1.1 1.1 4.1M6.5 18.7l1.1-4.1-4.1-1.1M17.5 5.3l-1.1 4.1 4.1 1.1"/>
                        </svg>
                        {{ theme.label }}
                    </button>
                    <button type="button" class="home-theme__reset" :aria-pressed="personalTheme === null"
                        :disabled="appearance.processing" @click="chooseTheme(null)">Как у команды</button>
                </div>
                <p v-if="appearance.errors.theme" class="home-theme__error" role="alert">{{ appearance.errors.theme }}</p>
                <span v-if="appearance.processing" class="sr-only" role="status">Сохранение темы…</span>
            </section>
            <section class="home-card home-card--compact" :class="{ 'winter-home': winterTheme }" aria-labelledby="home-title">
                <div v-if="winterTheme" class="winter-art" :class="{ 'winter-art--animated': winterMotion }" aria-hidden="true">
                    <svg class="winter-garland" viewBox="0 0 600 38" preserveAspectRatio="none">
                        <path d="M0 2 Q75 44 150 2 Q225 44 300 2 Q375 44 450 2 Q525 44 600 2" fill="none" stroke="#709487" stroke-width="1.5"/>
                        <circle v-for="i in 24" :key="i" :cx="12.5+(i-1)*25" :cy="2+21*(1-Math.pow(((i-1)%6-2.5)/3,2))" r="3" :fill="['#e8c57c','#d27b7b','#9bcfb4'][i%3]" :style="{animationDelay: (i%4)*.6+'s'}"/>
                    </svg>
                    <svg class="winter-trees" viewBox="0 0 260 210">
                        <path d="M0 187 Q62 166 130 185 T260 178 V210H0Z" fill="#dbe9ee" opacity=".12"/>
                        <g fill="#234f48"><path d="M206 32l-38 61h16l-43 57h28l-35 43h142l-38-43h24l-40-57h20Z"/><path d="M65 71L33 119h13L9 167h19L0 198h130l-27-31h17l-37-48h13Z" opacity=".65"/></g>
                        <path d="M136 15L94 83h19l-49 63h29l-41 54h168l-41-54h29l-49-63h19Z" fill="#397365"/>
                        <path d="M136 3l3 10 11 1-8 7 2 11-8-6-9 6 3-11-8-7 11-1Z" fill="#e8c57c"/>
                        <path d="M113 88q22 18 49 0M88 144q45 25 96 0" fill="none" stroke="#b1d4c7" opacity=".65" stroke-width="1.5"/>
                        <g fill="#e8c57c"><circle cx="119" cy="103" r="3"/><circle cx="155" cy="119" r="3"/><circle cx="101" cy="156" r="3"/><circle cx="172" cy="171" r="3"/><circle cx="136" cy="179" r="3"/></g>
                    </svg>
                    <div v-if="winterMotion" class="winter-snow">
                        <i v-for="(flake, i) in snowflakes" :key="i" :style="{left: flake.left, width: flake.size, height: flake.size, animationDuration: flake.duration, animationDelay: flake.delay}"/>
                    </div>
                </div>
                <div class="home-card__top-rule"></div>
                <div class="home-card__diagonal"></div>
                <div class="home-card__bottom-rule"></div>

                <p class="home-card__eyebrow">{{ winterTheme ? 'ZAMPOLIT73 / NEW YEAR' : 'ZAMPOLIT73 / PROJECT' }}</p>

                <h1 id="home-title" class="home-card__title">
                    <template v-if="greetingName">
                        Привет,<br><span class="home-greeting-name" :style="{ '--greeting-scale': greetingScale }">{{ greetingName }}!</span>
                    </template>
                    <template v-else>Привет!</template>
                </h1>

                <p class="home-card__brand">ZAMPOLIT73PROJECT</p>

                <p class="home-card__description">
                    {{ winterTheme ? 'С Новым годом! Удачных сделок и новых возможностей.' : 'Laravel · Vue · PWA · HTTPS' }}
                </p>

                <button v-if="winterTheme && !reducedMotion" type="button" class="winter-motion-toggle" :aria-pressed="winterMotion" @click="toggleWinterMotion">
                    {{ winterMotion ? 'Отключить анимацию' : 'Включить анимацию' }}
                </button>
                <Link v-if="!user" href="/login" class="home-card__login">Войти</Link>
            </section>

            <section class="home-status home-clocks" aria-label="Время и отсчёт до Нового года">
                <article v-for="clock in clocks" :key="clock.zone" class="home-status__card home-clock">
                    <p class="home-status__label">{{ clock.number }} / {{ clock.label }}</p>
                    <time class="home-status__value home-clock__time">{{ formatTime(clock.zone) }}</time>
                    <p class="home-status__meta">{{ formatDate(clock.zone) }}</p>
                </article>
                <article class="home-status__card home-clock home-clock--countdown">
                    <p class="home-status__label">03 / До Нового года</p>
                    <div class="home-status__value home-clock__time countdown-value" role="timer" aria-live="off">
                        <span class="countdown-days">{{ countdown.days }} дн.</span>
                        <span class="countdown-hms">{{ countdown.hours }}:{{ countdown.minutes }}:{{ countdown.seconds }}</span>
                    </div>
                    <p class="home-status__meta">01.01.{{ countdown.year }} · Ульяновск</p>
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

.home-page .home-card.winter-home { isolation: isolate; min-height: 260px; padding-top: 44px; }
.winter-art { position: absolute; inset: 0; overflow: hidden; pointer-events: none; z-index: -1; background: linear-gradient(115deg, #142b3c 35%, #173b46); }
.winter-garland { position: absolute; top: 0; left: 0; width: 100%; height: 30px; }
.winter-art--animated .winter-garland circle { animation: winter-glow 3s ease-in-out infinite alternate; }
.winter-trees { position: absolute; right: 0; bottom: 0; width: min(37%,260px); height: auto; opacity: .85; }
.winter-snow { position: absolute; inset: 0; overflow: hidden; }
.winter-snow i { position: absolute; top: -8px; border-radius: 50%; background: #edf4fa; opacity: .55; animation: winter-fall linear infinite; }
.home-page .winter-home .home-card__title, .home-page .winter-home .home-card__description { max-width: 70%; }
.winter-motion-toggle { justify-self: start; min-height: 44px; padding: 8px 12px; border: 1px solid var(--ws-line); border-radius: var(--ws-radius); background: var(--ws-surface); color: var(--ws-ink); font-size: 12px; cursor: pointer; }
.winter-motion-toggle:focus-visible { outline: 2px solid var(--ws-accent); outline-offset: 2px; }
@keyframes winter-fall { from { transform: translateY(0); } to { transform: translate(18px, 420px); } }
@keyframes winter-glow { from { opacity: .55; } to { opacity: 1; } }
@media (max-width: 520px) {
    .winter-trees { opacity: .27; width: 46%; }
    .home-page .winter-home .home-card__title, .home-page .winter-home .home-card__description { max-width: 100%; }
    .home-theme__actions .home-theme__reset { flex-basis: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .winter-snow { display: none; }
    .winter-art--animated .winter-garland circle { animation: none; }
}

.home-clock--countdown { min-width: 0; }
.home-page .home-clock--countdown .countdown-value { display: flex; flex-wrap: wrap; align-items: baseline; gap: 5px 9px; font-size: clamp(19px, 2.1vw, 30px); line-height: 1.15; letter-spacing: 0; }
.countdown-days, .countdown-hms { white-space: nowrap; text-transform: none; }
.home-clock--countdown .home-status__meta { overflow-wrap: anywhere; }
</style>
