import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import { chromium } from 'playwright';

const base = 'http://127.0.0.1:8765';
const themes = ['corporate-light', 'executive-navy', 'executive-dark', 'original', 'new-year'];
const pages = [
    ['/', '.home-page'], ['/projects', '.projects-page'],
    ['/admin/appearance', '.appearance-settings'],
    ['/projects/irlix-sales/research', '.research-page'],
    ['/projects/sales-hub', '.saleshub'],
    ['/projects/sales-hub/companies', '.saleshub'],
    ['/projects/sales-hub/analytics', '.saleshub'],
    ['/projects/sales-hub/import', '.saleshub'],
    ['/projects/sales-hub/access', '.saleshub'],
    ['/projects/vacancy-source', '.vacancy-source-page'],
    ['/projects/kommersant-ranking', '.kr-page'],
    ['/projects/cio-presentations', '.cio-page'],
    ['/projects/irlix-sales', '.sales-page'],
    ['/admin/users', '.admin-users-page'],
    ['/admin/telegram-reader', '.reader-page'],
];
const browser = await chromium.launch({headless: true});
const errors = [];
let checks = 0;
await mkdir('browser-qa', {recursive:true});

async function context() {
    const ctx = await browser.newContext({viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:true});
    await ctx.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
    return ctx;
}
async function login(ctx, name, password) {
    const page = await ctx.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login');
    await page.locator('#username').fill(name);
    await page.locator('#password').fill(password);
    await page.locator('button[type=submit]').click();
    await page.waitForURL(base + '/');
    await page.locator('.home-page').waitFor();
    return page;
}
async function open(page,path,selector,theme) {
    const response = await page.goto(base+path);
    assert.equal(response.status(),200,path);
    await page.locator(selector).waitFor({state:'visible'});
    await page.locator('.content[data-workspace-theme="'+theme+'"]').waitFor();
    await page.locator('.sidebar[data-workspace-theme="'+theme+'"]').waitFor({state:'attached'});
    await page.evaluate(() => document.fonts.ready);
    await page.waitForFunction(() => {
        const el = document.querySelector('.content > .page-transition');
        return el && !el.classList.contains('page-enter-active') && !el.classList.contains('page-enter-from') && Number(getComputedStyle(el).opacity) >= 0.99;
    });
}
async function saveTheme(page, kind, theme) {
    await page.goto(base+'/admin/appearance');
    const select = page.locator('#'+kind+'-theme');
    await select.selectOption(theme);
    const response = page.waitForResponse(r=>r.url()===base+'/admin/appearance/'+kind && r.request().method()==='PATCH');
    await select.locator('..').getByRole('button',{name:kind==='personal'?'Сохранить личную тему':'Сохранить общую тему'}).click();
    assert.ok((await response).status()<400);
    await page.locator('.appearance-status').waitFor();
}
async function checkViewport(page,path,selector,theme,width) {
    await page.setViewportSize({width,height:900});
    await open(page,path,selector,theme);
    const metrics = await page.locator(selector).evaluate(el=>({
        viewport:document.documentElement.clientWidth,
        document:document.documentElement.scrollWidth,
        root:el.getBoundingClientRect().width,
        parent:el.parentElement.getBoundingClientRect().width,
    }));
    // The legacy layout is a baseline, not a new regression. Tables may scroll
    // inside their own container; new themes must not overflow the document.
    if(theme!=='original') {
        assert.ok(metrics.document <= metrics.viewport+2,JSON.stringify({path,theme,width,metrics}));
        assert.ok(metrics.root <= metrics.parent+2,JSON.stringify({path,theme,width,metrics}));
    }
    const key=(path==='/'?'home':path.replaceAll('/','-').slice(1));
    await page.screenshot({path:'browser-qa/'+theme+'-'+width+'-'+key+'.png',animations:'disabled'});
    checks++;
    console.log('PASS',theme,width,path,JSON.stringify(metrics));
}
try {
    const adminContext=await context();
    const staffContext=await context();
    const admin=await login(adminContext,'admin','change-me-admin');
    const staff=await login(staffContext,'user','change-me-user');
    await saveTheme(admin,'staff','corporate-light');
    for(const theme of themes) {
        await admin.setViewportSize({width:1440,height:900});
        await admin.goto(base+'/admin/appearance');
        const before=await admin.locator('.content').getAttribute('data-workspace-theme');
        await admin.locator('#personal-theme').selectOption(theme);
        await admin.locator('.appearance-preview[data-workspace-theme="'+theme+'"]').waitFor();
        assert.equal(await admin.locator('.content').getAttribute('data-workspace-theme'),before,'preview persisted unexpectedly');
        await saveTheme(admin,'personal',theme);
        await open(staff,'/','.home-page','corporate-light');
        for(const width of [1440,320]) {
            for(const [path,selector] of pages) await checkViewport(admin,path,selector,theme,width);
        }
        await admin.setViewportSize({width:1440,height:900});
        await open(admin,'/projects/irlix-sales/research','.research-page',theme);
        await admin.getByRole('button',{name:/ВСТАВИТЬ JSON/}).click();
        await admin.locator('#research-import-paste').fill('{');
        await admin.getByRole('button',{name:/ПРОВЕРИТЬ И ИСПРАВИТЬ JSON/}).click();
        await admin.locator('.research-import-error').first().waitFor({state:'visible'});
        await admin.getByRole('button',{name:/ЗАГРУЗИТЬ ФАЙЛ/}).click();
        await admin.locator('#research-import-file').waitFor({state:'visible'});
        await open(admin,'/projects/vacancy-source','.vacancy-source-page',theme);
        assert.ok(await admin.locator('.vacancy-primary').isDisabled(),'empty investigation must not start');
        await admin.locator('#vacancy-input').fill('Синтетическая тестовая вакансия — запрос не отправлять.');
        assert.ok(await admin.locator('.vacancy-primary').isEnabled());
        await open(admin,'/projects/sales-hub','.saleshub',theme);
        await admin.getByRole('button',{name:'Расширенный поиск'}).click();
        await admin.locator('.filter-grid.advanced').waitFor();
        await admin.getByRole('button',{name:'Свернуть'}).click();
        await admin.locator('.filter-grid.advanced').waitFor({state:'hidden'});
    }
    // Complete a safe, real server repair on the versioned synthetic example.
    await saveTheme(admin,'personal','executive-dark');
    await open(admin,'/projects/irlix-sales/research','.research-page','executive-dark');
    const sample=JSON.parse(await readFile('docs/IRLIX_COMPANY_REPORT_EXAMPLE.json','utf8'));
    sample.id='inn-9900000017';
    sample.company.inn='9900000017';
    sample.company.name='QA — условная компания';
    await admin.getByRole('button',{name:/ВСТАВИТЬ JSON/}).click();
    await admin.locator('#research-import-paste').fill(JSON.stringify(sample));
    await admin.getByRole('button',{name:/ПРОВЕРИТЬ И ИСПРАВИТЬ JSON/}).click();
    await admin.locator('.research-repair-result').waitFor();
    await admin.locator('.research-import-preview').waitFor();
    const download=admin.waitForEvent('download');
    await admin.getByRole('button',{name:/СКАЧАТЬ ИСПРАВЛЕННЫЙ JSON/}).click();
    assert.ok((await download).suggestedFilename().endsWith('.json'));
    await admin.locator('.research-import-preview input[type=checkbox]').last().check();
    await admin.getByRole('button',{name:'СОХРАНИТЬ ИССЛЕДОВАНИЕ'}).click();
    await admin.locator('.research-import-result').filter({hasText:sample.company.name}).waitFor();
    await admin.locator('#research-search').fill(sample.company.name);
    await admin.locator('.research-list-item').filter({hasText:sample.company.name}).click();
    const exported=admin.waitForEvent('download');
    await admin.getByRole('button',{name:/ЭКСПОРТ JSON/}).click();
    assert.equal((await exported).suggestedFilename(),sample.id+'.json');
    admin.once('dialog', dialog=>dialog.accept(sample.company.name));
    await admin.getByRole('button',{name:'УДАЛИТЬ ИССЛЕДОВАНИЕ'}).click();
    await admin.locator('.research-deleted-result').filter({hasText:sample.company.name}).waitFor();
    await admin.locator('.research-list-item').filter({hasText:sample.company.name}).waitFor({state:'hidden'});
    await saveTheme(admin,'staff','executive-navy');
    await open(staff,'/','.home-page','executive-navy');
    await open(admin,'/','.home-page','executive-dark');
    await staff.locator('.home-theme').getByRole('button',{name:'Dark',exact:true}).click();
    await staff.locator('.content[data-workspace-theme="executive-dark"]').waitFor();
    await open(staff,'/projects','.projects-page','executive-dark');
    await open(admin,'/','.home-page','executive-dark');
    await open(staff,'/','.home-page','executive-dark');
    await staff.locator('.home-theme').getByRole('button',{name:'Corporate',exact:true}).click();
    await staff.locator('.content[data-workspace-theme="corporate-light"]').waitFor();
    await staff.reload();
    await staff.locator('.content[data-workspace-theme="corporate-light"]').waitFor();
    await staff.locator('.home-theme').getByRole('button',{name:'Original',exact:true}).click();
    await staff.locator('.content[data-workspace-theme="original"]').waitFor();
    await open(staff,'/projects','.projects-page','original');
    await open(staff,'/','.home-page','original');
    await staff.reload();
    await staff.locator('.content[data-workspace-theme="original"]').waitFor();
    assert.equal(await staff.locator('.home-theme').getByRole('button',{name:'Original',exact:true}).getAttribute('aria-pressed'),'true');
    await open(admin,'/','.home-page','executive-dark');
    await staff.locator('.home-theme').getByRole('button',{name:'Как у команды'}).click();
    await staff.locator('.content[data-workspace-theme="executive-navy"]').waitFor();
    await admin.locator('.home-theme').getByRole('button',{name:'Corporate',exact:true}).click();
    await admin.locator('.content[data-workspace-theme="corporate-light"]').waitFor();
    await open(staff,'/','.home-page','executive-navy');
    await admin.locator('.home-theme').getByRole('button',{name:'Dark',exact:true}).click();
    await admin.locator('.content[data-workspace-theme="executive-dark"]').waitFor();
    await staff.locator('.home-theme').getByRole('button',{name:'New Year',exact:true}).click();
    await staff.locator('.content[data-workspace-theme="new-year"]').waitFor();
    await staff.locator('.winter-art--animated').waitFor();
    await staff.getByRole('button',{name:'Отключить анимацию'}).click();
    await staff.locator('.winter-snow').waitFor({state:'detached'});
    await staff.reload();
    await staff.locator('.content[data-workspace-theme="new-year"]').waitFor();
    await staff.getByRole('button',{name:'Включить анимацию'}).waitFor();
    assert.equal(await staff.locator('.winter-snow').count(),0);
    await staff.getByRole('button',{name:'Включить анимацию'}).click();
    await staff.locator('.winter-snow').waitFor();
    await staff.emulateMedia({reducedMotion:'reduce'});
    await staff.reload();
    await staff.locator('.content[data-workspace-theme="new-year"]').waitFor();
    await staff.locator('.winter-snow').waitFor({state:'hidden'});
    assert.equal(await staff.locator('.winter-garland circle').first().evaluate(el=>getComputedStyle(el).animationName),'none');
    await staff.emulateMedia({reducedMotion:'no-preference'});
    await open(staff,'/projects','.projects-page','new-year');
    assert.equal(await staff.locator('.winter-art').count(),0);
    await open(admin,'/','.home-page','executive-dark');
    await open(staff,'/','.home-page','new-year');
    await staff.locator('.home-theme').getByRole('button',{name:'Как у команды'}).click();
    await staff.locator('.content[data-workspace-theme="executive-navy"]').waitFor();
    assert.equal(await staff.locator('.winter-art').count(),0);
    console.log('PASS New Year personal choice, animation toggle, reduced motion, reset and isolation');
    await staff.clock.setFixedTime(new Date('2026-12-31T19:59:59Z'));
    await open(staff,'/','.home-page','executive-navy');
    assert.equal(await staff.locator('.home-clock').count(),3);
    assert.equal(await staff.locator('.home-clocks').getByText('Берлин',{exact:false}).count(),0);
    assert.equal(await staff.locator('.countdown-days').innerText(),'0 дн.');
    assert.equal(await staff.locator('.countdown-hms').innerText(),'00:00:01');
    assert.match(await staff.locator('.home-clock--countdown .home-status__meta').innerText(),/01\.01\.2027/);
    await staff.clock.setFixedTime(new Date('2026-12-31T20:00:00Z'));
    await staff.locator('.home-clock--countdown .home-status__meta').filter({hasText:'01.01.2028'}).waitFor();
    assert.equal(await staff.locator('.countdown-days').innerText(),'365 дн.');
    console.log('PASS Ulyanovsk New Year countdown and automatic year rollover');
    console.log('PASS homepage quick theme switch, persistence, reset and isolation');
    const retiredPaths = ['/projects/pushkin-fairytales', '/projects/reading-diary', '/stas'];
    for (const [browserPage, theme] of [[admin,'executive-dark'],[staff,'executive-navy']]) {
        await open(browserPage,'/projects','.projects-page',theme);
        for (const path of retiredPaths) {
            assert.equal(await browserPage.locator('a[href="'+path+'"]').count(),0,'retired link: '+path);
            const response=await browserPage.request.get(base+path);
            assert.equal(response.status(),404,'retired route: '+path);
        }
    }
    console.log('PASS retired personal projects absent from menu, catalog and routes');
    const denied=await staff.goto(base+'/admin/appearance');
    assert.equal(denied.status(),403);
    assert.deepEqual(errors,[],'browser JavaScript errors');
    console.log('PASS viewport cases:',checks,'; personal/staff isolation, preview, validation, repair/import/export/delete, filter toggle, permissions');
} finally {
    await browser.close();
}
