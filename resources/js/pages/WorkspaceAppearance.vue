<script setup>
import { computed, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import { WORKSPACE_THEMES, safeTheme } from '../lib/workspaceAppearance.js';

const page = usePage();
const staff = useForm({ theme: safeTheme(page.props.appearance?.staff) });
const personal = useForm({ theme: page.props.appearance?.personal || null });
const previewAccount = ref('personal');
const previewTheme = computed(() => safeTheme(previewAccount.value === 'staff' ? staff.theme : personal.theme || staff.theme));
const status = ref('');
const busy = computed(() => staff.processing || personal.processing);

function saveStaff() {
    if (busy.value) return;
    status.value = '';
    staff.patch('/admin/appearance/staff', { preserveScroll: true,
        onSuccess: () => { status.value = 'Общая тема сотрудников сохранена.'; } });
}
function savePersonal() {
    if (busy.value) return;
    status.value = '';
    personal.patch('/admin/appearance/personal', { preserveScroll: true,
        onSuccess: () => { status.value = 'Личная тема сохранена. Настройки сотрудников не изменились.'; } });
}
function restoreOriginal() {
    if (busy.value) return;
    personal.theme = 'original';
    savePersonal();
}
</script>

<template>
    <AppLayout>
        <Head title="Оформление" />
        <section class="appearance-settings">
            <header>
                <p class="appearance-eyebrow">DESIGN SYSTEM 2.1 / SAFE SHELL</p>
                <h1>Оформление</h1>
                <p>Единый сайт и данные. Тема по умолчанию для команды. Каждый сотрудник может выбрать личную светлую, тёмную, оригинальную или новогоднюю тему на главной.</p>
            </header>
            <div class="appearance-panels">
                <form class="appearance-panel" @submit.prevent="saveStaff">
                    <h2>Общая тема сотрудников</h2>
                    <p>Применяется ко всем пользователям без личного выбора.</p>
                    <label for="staff-theme">Тема команды</label>
                    <select id="staff-theme" v-model="staff.theme" :disabled="busy">
                        <option v-for="theme in WORKSPACE_THEMES" :key="theme.id" :value="theme.id">{{ theme.name }}</option>
                    </select>
                    <p v-if="staff.errors.theme" role="alert">{{ staff.errors.theme }}</p>
                    <button type="submit" :disabled="busy">Сохранить общую тему</button>
                </form>
                <form class="appearance-panel" @submit.prevent="savePersonal">
                    <h2>Моя личная тема</h2>
                    <p>Сохраняется только для твоего аккаунта, в том числе на других устройствах.</p>
                    <label for="personal-theme">Личная тема</label>
                    <select id="personal-theme" v-model="personal.theme" :disabled="busy">
                        <option :value="null">Как у сотрудников</option>
                        <option v-for="theme in WORKSPACE_THEMES" :key="theme.id" :value="theme.id">{{ theme.name }}</option>
                    </select>
                    <p v-if="personal.errors.theme" role="alert">{{ personal.errors.theme }}</p>
                    <button type="submit" :disabled="busy">Сохранить личную тему</button>
                    <button type="button" class="appearance-secondary" :disabled="busy" @click="restoreOriginal">Вернуться к оригинальной теме</button>
                </form>
            </div>
            <p v-if="status" class="appearance-status" role="status">{{ status }}</p>
            <section class="appearance-panel">
                <h2>Предпросмотр</h2>
                <p>Выбор в списках не меняет действующую тему, пока не нажата соответствующая кнопка сохранения.</p>
                <div class="appearance-preview-controls">
                    <button type="button" :aria-pressed="previewAccount === 'personal'" @click="previewAccount = 'personal'">Мой аккаунт</button>
                    <button type="button" :aria-pressed="previewAccount === 'staff'" @click="previewAccount = 'staff'">Сотрудник</button>
                </div>
                <div class="appearance-preview" :data-workspace-theme="previewTheme">
                    <aside><strong>ZAMPOLIT73</strong><span class="appearance-active">Главная</span><span>Проекты</span><span>AI Исследования</span></aside>
                    <div class="appearance-preview-content">
                        <div class="appearance-preview-card"><small>WORKSPACE</small><h3>Привет, {{ previewAccount === 'personal' ? (page.props.auth?.user?.greeting_name || 'коллега') : 'Юлия' }}!</h3></div>
                        <div class="appearance-preview-grid">
                            <div class="appearance-preview-card">IRLIX Intelligence</div>
                            <div class="appearance-preview-card">Sales Hub</div>
                        </div>
                    </div>
                </div>
                <p>Тема применяется к навигации, главной, каталогу и адаптированным рабочим инструментам. Служебные страницы и утилиты сохраняют собственное оформление.</p>
            </section>
        </section>
    </AppLayout>
</template>

<style scoped>
.appearance-settings { max-width: 1120px; margin: 0 auto; color: var(--ws-ink); }
.appearance-settings header { margin-bottom: 24px; }
.appearance-eyebrow { font-size: 11px; font-weight: 800; letter-spacing: .08em; color: var(--ws-accent); }
.appearance-settings h1 { font-size: clamp(32px, 5vw, 52px); line-height: 1.1; margin: 8px 0; font-weight: 750; }
.appearance-settings p { color: var(--ws-muted); font-size: 14px; line-height: 1.55; margin: 8px 0; }
.appearance-panels { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,280px),1fr)); gap: 16px; margin-bottom: 16px; }
.appearance-panel { display: grid; align-content: start; gap: 10px; padding: clamp(14px,3vw,24px); border: 1px solid var(--ws-line); border-radius: var(--ws-radius); background: var(--ws-surface); min-width: 0; }
.appearance-panel h2 { font-size: 19px; font-weight: 700; margin: 0; }
.appearance-panel label { font-size: 13px; font-weight: 650; }
.appearance-panel select { width: 100%; min-width: 0; min-height: 44px; padding: 8px; background: var(--ws-surface); color: var(--ws-ink); border: 1px solid var(--ws-line); border-radius: var(--ws-radius); }
.appearance-panel button { min-height: 44px; padding: 8px 12px; background: var(--ws-accent); color: var(--ws-on-accent); border: 1px solid var(--ws-accent); border-radius: var(--ws-radius); font-weight: 650; cursor: pointer; }
.appearance-panel button:disabled { opacity: .6; cursor: wait; }
.appearance-panel .appearance-secondary { background: var(--ws-surface); color: var(--ws-ink); border-color: var(--ws-line); }
.appearance-preview-controls { display: flex; flex-wrap: wrap; gap: 8px; }
.appearance-preview-controls button[aria-pressed="false"] { background: var(--ws-surface); color: var(--ws-ink); border-color: var(--ws-line); }
.appearance-status { padding: 12px; border: 1px solid var(--ws-line); background: var(--ws-surface); }
.appearance-preview { display: grid; grid-template-columns: minmax(95px, .32fr) minmax(0,1fr); border: 1px solid var(--ws-line); border-radius: var(--ws-radius); overflow: hidden; min-width: 0; }
.appearance-preview aside { display: flex; flex-direction: column; gap: 10px; padding: 12px 8px; color: var(--ws-side-ink); background: var(--ws-side); border-right: 1px solid var(--ws-side-line); font-size: 11px; overflow-wrap: anywhere; }
.appearance-preview aside strong { font-size: 10px; }
.appearance-active { padding: 6px; border-radius: var(--ws-radius); background: var(--ws-active); color: var(--ws-active-ink); }
.appearance-preview-content { background: var(--ws-bg); padding: 12px; display: grid; gap: 10px; color: var(--ws-ink); }
.appearance-preview-card { min-width: 0; padding: 12px; background: var(--ws-surface); border: 1px solid var(--ws-line); border-radius: var(--ws-radius); overflow-wrap: anywhere; font-size: 12px; }
.appearance-preview-card h3 { font-size: clamp(16px,3vw,26px); margin: 4px 0; font-weight: 700; }
.appearance-preview-card small { color: var(--ws-accent); }
.appearance-preview-grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,120px),1fr)); gap: 8px; }
.appearance-preview[data-workspace-theme="original"] .appearance-preview-card { border-width: 3px; box-shadow: 3px 3px 0 var(--ws-accent); }
</style>
