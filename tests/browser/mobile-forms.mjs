import assert from 'node:assert/strict';
import { readFile, mkdir } from 'node:fs/promises';
import { chromium } from 'playwright';
import AxeBuilder from '@axe-core/playwright';

const origin = process.env.ACCESSIBILITY_BASE_URL || 'http://127.0.0.1:8091';
assert.ok(['localhost', '127.0.0.1', '[::1]'].includes(new URL(origin).hostname), 'Local fixture required');
const file = process.env.ACCESSIBILITY_CREDENTIALS_FILE;
assert.ok(file, 'ACCESSIBILITY_CREDENTIALS_FILE is required');
const credentials = JSON.parse(await readFile(file, 'utf8'));
const directory = process.env.MOBILE_ARTIFACTS || 'test-results/mobile-forms';
await mkdir(directory, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined, args: ['--no-sandbox'] });
const errors = [];

try {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on('pageerror', error => errors.push(error.message));
    const button = name => page.getByRole('button', { name, exact: true });
    const shot = name => page.screenshot({ path: `${directory}/${name}.png` });
    const audit = async (name) => {
        // Audit the settled page, after Livewire's transient navigation indicator.
        await page.locator('#nprogress').waitFor({ state: 'detached' });
        const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa']).analyze();
        assert.deepEqual(violations.map(v => [v.id, v.nodes.map(n => n.target)]), [], name);
    };
    await page.goto(origin + '/login');
    await page.locator('#login').fill(credentials.administrator);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForURL('**/c/**'), button('Se connecter').click()]);

    // The form fits on one screen; the rest waits in a fold, which opens when the server refuses something in it.
    await page.goto(origin + '/membres');
    const taken = (await page.locator('a[href^="mailto:"]').first().getAttribute('href')).slice(7);
    await button('Nouveau choriste').click();
    const dialog = page.getByRole('dialog').filter({ has: page.locator('form.form-compact') });
    await dialog.waitFor();
    assert.equal(await dialog.getByRole('button', { name: 'Enregistrer' }).isVisible(), true);
    assert.equal(await page.locator('#members-form-birth_date').isVisible(), false);
    await shot('member-essentials');
    await audit('member essentials');
    await page.locator('#members-form-first_name').fill('Test');
    await page.locator('#members-form-last_name').fill('Parcours');
    await page.locator('#members-form-email').fill(taken);
    await dialog.locator('button[type=submit]').click();
    await page.locator('#members-form-email[aria-invalid="true"]').waitFor();
    assert.equal(await page.locator('#members-form-birth_date').isVisible(), false);
    await dialog.getByText('Ajouter des précisions').click();
    await page.locator('#members-form-birth_date').fill('2090-01-01');
    await dialog.getByText('Ajouter des précisions').click();
    await dialog.locator('button[type=submit]').click();
    await page.locator('#members-form-birth_date[aria-invalid="true"]').waitFor({ state: 'visible' });
    await shot('member-error');

    await page.setViewportSize({ width: 1280, height: 900 });
    assert.equal(await dialog.locator('button[type=submit]').isVisible(), true);
    await shot('member-desktop');
    await page.setViewportSize({ width: 390, height: 844 });

    // Unsaved entries are never lost without a warning.
    await button('Fermer la fenêtre').click();
    await button('Continuer la saisie').click();
    assert.equal(await page.locator('#members-form-first_name').inputValue(), 'Test');
    await button('Fermer la fenêtre').click();
    await button('Abandonner les modifications').click();
    await dialog.waitFor({ state: 'detached' });

    for (const [url, open] of [['oeuvres', /Nouvelle œuvre|Ajouter/], ['courriers', /Nouveau courrier/], ['activites', /Nouvelle activité/], ['transactions', /Nouvelle opération/], ['cotisations', /Nouvelle cotisation/], ['celebrations', /Nouve/], ['dons', /./]]) {
        await page.goto(`${origin}/${url}`);
        await page.locator('.page-actions .btn-primary').filter({ hasText: open }).click();
        const form = page.locator('form.form-steps, form.form-compact');
        await form.waitFor();
        if (await form.evaluate(e => e.classList.contains('form-steps'))) {
            await page.getByText(/^Étape 1 sur \d$/).waitFor();
            assert.equal(await form.locator('.form-step:visible').count(), 1, url);
        } else {
            const fields = await form.locator(':is(input, select, textarea):visible').count();
            assert.ok(fields <= 8 || url === 'celebrations', `${url}: ${fields} fields before the optional ones`);
        }
        assert.equal(await form.evaluate(e => e.scrollWidth > e.clientWidth + 1), false, url + ': form overflow');
        await shot(`form-${url}`);
    }

    // Attendance: one tap per chorister, and the progress follows.
    await page.goto(origin + '/secretariat/presences');
    await page.locator('#attendance-period').selectOption('all');
    await page.waitForFunction(() => [...document.querySelector('#attendance-event').options].some(option => option.value));
    const event = page.locator('#attendance-event');
    await event.evaluate(select => {
        select.value = [...select.options].find(option => option.value).value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await page.getByText(/\d+ sur \d+ renseignés/).waitFor();
    const clear = page.getByRole('button', { name: /^Effacer la présence/ });
    for (let left = await clear.count(); left > 0; left--) {
        await clear.first().click();
        await page.getByText(new RegExp(`^\\s*${left - 1} sur \\d+ renseignés`)).waitFor();
    }
    await page.getByText(/^\s*0 sur \d+ renseignés/).waitFor();
    const first = page.locator('.status-choice').first();
    await first.getByRole('radio', { name: 'Présent' }).check();
    await page.getByText(/1 sur \d+ renseignés/).waitFor();
    assert.equal(await first.getByRole('radio', { name: 'Présent' }).isChecked(), true);
    const box = await first.locator('span').first().boundingBox();
    assert.ok(box.height >= 44 && box.width >= 44, 'Touch target');
    await page.locator('.status-choice').nth(1).getByRole('radio', { name: /retard/i }).check();
    await page.getByLabel(/^Minutes de retard de/).fill('12');
    assert.equal(await button('Enregistrer le brouillon').evaluate(e => e.getBoundingClientRect().bottom <= innerHeight), true, 'Save stays reachable');
    await page.locator('.status-choice').first().scrollIntoViewIfNeeded();
    await shot('attendance');
    await audit('attendance');
    await button('Enregistrer le brouillon').click();
    await page.getByText(/brouillon.*enregistr/i).first().waitFor();
    await page.getByRole('button', { name: /^Effacer la présence/ }).first().click();
    await page.getByText(/1 sur \d+ renseignés/).waitFor();

    const covered = await page.evaluate(() => document.querySelector('.sheet-actions').getBoundingClientRect().bottom > document.querySelector('.bottom-bar').getBoundingClientRect().top + 1);
    assert.equal(covered, false, 'The shortcuts bar never covers the save button');

    // The shortcuts bar leads to the daily pages and to a song.
    const bar = page.getByRole('navigation', { name: 'Raccourcis' });
    await bar.getByRole('link', { name: 'Accueil' }).click();
    await page.getByRole('heading', { name: /^Bonjour/ }).waitFor();
    await shot('home');
    await audit('home');
    await bar.getByRole('link', { name: 'Chants' }).click();
    await page.waitForURL('**/oeuvres');
    assert.equal(await bar.getByRole('link', { name: 'Chants' }).getAttribute('aria-current'), 'page');
    await page.locator('table.table-cards a[href*="/oeuvres/"]').first().click();
    await page.getByRole('heading', { name: 'Prochaines dates' }).waitFor();
    await shot('song');
    await audit('song');

    // A heavy picture is reduced on the phone before it is sent.
    await page.goto(origin + '/parametres/chorale');
    const heavy = Buffer.from(await page.evaluate(() => {
        const canvas = Object.assign(document.createElement('canvas'), { width: 2400, height: 1200 });
        const context = canvas.getContext('2d');
        // Fine detail, as in a real photograph: a flat drawing would already be light.
        const pixels = context.createImageData(2400, 1200);
        for (let i = 0; i < pixels.data.length; i++) pixels.data[i] = i % 4 === 3 ? 255 : 100 + ((i * 2654435761) >>> 26);
        context.putImageData(pixels, 0, 0);
        return canvas.toDataURL('image/png').split(',')[1];
    }), 'base64');
    await page.locator('#cover').setInputFiles({ name: 'choeur.png', mimeType: 'image/png', buffer: heavy });
    await page.getByAltText('Aperçu de la photo du chœur').waitFor();
    const sent = await page.locator('#cover').evaluate(input => ({ type: input.files[0].type, name: input.files[0].name }));
    assert.deepEqual(sent, { type: 'image/jpeg', name: 'choeur.jpg' });
    await page.waitForFunction(() => document.querySelector('img[alt^="Aperçu de la photo"]')?.naturalWidth > 0);
    assert.equal(await page.getByAltText('Aperçu de la photo du chœur').evaluate(image => image.naturalWidth), 1400);
    await page.getByRole('button', { name: /^Enregistrer/ }).click();
    await page.getByAltText('Photo du chœur', { exact: true }).waitFor();
    await audit('choir settings');
    await page.goto(origin + '/dashboard');
    assert.equal(await page.locator('.home-cover').evaluate(image => image.complete && image.naturalWidth), 1400);
    await shot('home-with-picture');

    // No table or page scrolls sideways on a phone.
    for (const url of ['membres', 'secretariat/presences', 'comptabilite/choristes', 'comptabilite/presences', 'comptabilite/avances', 'choristes/accueil-et-suivi', 'instruments/articles', 'repetitions/rythmes', 'cotisations/reinitialisation', 'parametres/annees', 'parametres/contributions', 'parametres/emails', 'commissions', 'rapports']) {
        const response = await page.goto(`${origin}/${url}`);
        assert.equal(response.status(), 200, url);
        const wide = await page.evaluate(() => [document.documentElement, ...document.querySelectorAll('.overflow-x-auto')].filter(e => e.scrollWidth > e.clientWidth + 1).length);
        assert.equal(wide, 0, url + ': sideways scroll');
        await page.screenshot({ path: `${directory}/page-${url.replaceAll('/', '-')}.png`, fullPage: true });
        console.log(url, await page.evaluate(() => document.documentElement.scrollHeight));
    }
    assert.deepEqual(errors, []);
    console.log('Mobile forms, attendance and card tables verified.');
} finally {
    await browser.close();
}
