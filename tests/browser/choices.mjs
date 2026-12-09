import { chromium } from 'playwright';
import AxeBuilder from '@axe-core/playwright';
import { readFile, mkdir } from 'node:fs/promises';
import assert from 'node:assert/strict';
const origin = process.env.ACCESSIBILITY_BASE_URL || 'http://127.0.0.1:8091';
assert(['localhost','127.0.0.1','[::1]'].includes(new URL(origin).hostname), 'Local fixture required');
const credentials = JSON.parse(await readFile(process.env.ACCESSIBILITY_CREDENTIALS_FILE, 'utf8'));
const directory = 'test-results/choices'; await mkdir(directory, { recursive:true });
const browser = await chromium.launch({ executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH, args:['--no-sandbox'] });
const errors=[];
try {
 const context=await browser.newContext();
 const page=await context.newPage(); page.on('pageerror', error=>errors.push(error.message));
 await page.goto(origin+'/login');
 await page.locator('#login').fill(credentials.administrator); await page.locator('#password').fill(credentials.password);
 await Promise.all([page.waitForURL('**/c/**'),page.getByRole('button',{name:'Se connecter',exact:true}).click()]);
 for(const width of [1440,390]) {
  await page.setViewportSize({width,height:900});
  await page.goto(origin+'/secretariat/presences');
  const field=page.locator('.choice-field').filter({has:page.locator('#attendance-event')});
  const input=field.getByRole('combobox');
  await input.fill('zzzz-introuvable'); await expectText(field,'Aucun résultat');
  // Exercise a long list including optgroups, accents, disabled options and selections after the 100th result.
  await page.locator('#attendance-event').evaluate(select=>{
   const group=document.createElement('optgroup'); group.label='À venir';
   for(let i=0;i<150;i++){const option=new Option(`Mercredi 09/12/2026 · 19:00 — École catholique de Bassadji — Séance ${i}`,`test-${i}`); option.disabled=i===148;group.appendChild(option);}
   select.appendChild(group);
  });
  await input.fill('ecole 149');
  await field.getByRole('option').filter({hasText:'Séance 149'}).waitFor();
  await input.press('ArrowDown');
  assert(await input.getAttribute('aria-activedescendant'));
  await input.press('Escape'); assert.equal(await input.getAttribute('aria-expanded'),'false');
  await input.click(); await input.fill('ecole');
  await input.press('ArrowUp');
  assert((await input.getAttribute('aria-activedescendant')).endsWith('-99'));
  const popup=field.locator('.choice-popup');
  const box=await popup.boundingBox(); assert(box.x>=0 && box.x+box.width<=width+1 && box.y>=0 && box.y+box.height<=901);
  const audit=await new AxeBuilder({page}).include('.choice-field').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
  assert.deepEqual(audit.violations.map(v=>({id:v.id,description:v.description})),[]);
  await page.screenshot({path:`${directory}/choices-${width}.png`,fullPage:true});
  await input.press('Tab'); assert.equal(await input.getAttribute('aria-expanded'),'false');
  // Change a real short native select and verify the dependent Livewire list refreshes.
  await page.locator('#attendance-type').selectOption('activity');
  await page.waitForFunction(()=>!document.querySelector('#attendance-event option[value="test-149"]'));
  await input.click(); await input.fill('concert');
  const concert=field.getByRole('option').filter({hasText:'Concert de l’Avent'});
  await concert.waitFor(); await concert.click();
  await page.getByRole('heading',{name:/Concert de l’Avent|Choristes attendus/}).first().waitFor();
  assert((await input.inputValue()).includes('Concert'));
  await page.locator('#attendance-event').evaluate(select => {select.required=true; select.value=''; select.reportValidity();});
  await field.getByRole('alert').filter({hasText:'Choisissez une option'}).waitFor();
  await page.goto(origin+'/activites');
  await page.getByRole('button',{name:'Nouvelle activité',exact:true}).click();
  const modal=page.getByRole('dialog');
  const commission=modal.locator('#activities-form-type');
  const modalChoice=modal.locator('.choice-field').filter({has:page.locator('#activities-form-type')});
  const modalInput=modalChoice.getByRole('combobox');
  await modalInput.fill('formation');
  await modalChoice.getByRole('option').first().waitFor();
  const modalBounds=await modalChoice.locator('.choice-popup').boundingBox();
  assert(modalBounds.x>=0 && modalBounds.x+modalBounds.width<=width+1);
  await modalChoice.getByRole('option').first().click();
  assert(await commission.inputValue());
  await page.screenshot({path:`${directory}/modal-${width}.png`,fullPage:true});

 }
 assert.deepEqual(errors,[]);
 console.log('Search, keyboard, viewport bounds, accessibility and Livewire selection passed at 1440px and 390px.');
} finally {await browser.close();}
async function expectText(field,text){await field.getByText(text,{exact:false}).waitFor();}
