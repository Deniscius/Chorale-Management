import { chromium } from 'playwright';
import AxeBuilder from '@axe-core/playwright';
import { readFile, mkdir } from 'node:fs/promises';
import assert from 'node:assert/strict';
const origin=process.env.ACCESSIBILITY_BASE_URL || 'http://127.0.0.1:8091';
assert(['localhost','127.0.0.1','[::1]'].includes(new URL(origin).hostname), 'Use the local fixture only');
const directory='storage/framework/testing/accessibility';
const credentials=JSON.parse(await readFile(`${directory}/credentials.json`,'utf8'));
const fixture=JSON.parse(await readFile(`${directory}/commission-review.json`,'utf8'));
await mkdir('test-results/commission-reviews',{recursive:true});
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH,args:['--no-sandbox']});
const errors=[];
try{
 const context=await browser.newContext({locale:'fr-FR'});const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
 await page.goto(origin+'/login');await page.locator('#login').fill(credentials.administrator);await page.locator('#password').fill(credentials.password);
 await Promise.all([page.waitForURL('**/c/**'),page.getByRole('button',{name:'Se connecter',exact:true}).click()]);
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  const response=await page.goto(`${origin}/commissions/${fixture.commission}/activites-realisees`,{waitUntil:'networkidle'});assert.equal(response.status(),200);
  await page.getByRole('button',{name:'Ajouter une activité réalisée',exact:true}).click();
  const title=`Entretien des instruments ${width} · ${Date.now()}`;
  await page.locator('#review-title').fill(title);await page.locator('#review-description').fill('Vérification et entretien des instruments de la commission.');
  await page.locator('#review-outcomes').fill('Deux instruments remis en service. Suivi prévu lors de la prochaine rencontre.');
  await page.locator('#review-participants').fill('Cinq choristes et deux intervenants.');await page.locator('#review-budget').fill('20000');
  await page.getByRole('button',{name:'Ajouter une dépense',exact:true}).click();
  await page.locator('#review-label-0').fill('Achat de pièces');await page.locator('#review-amount-0').fill('12500.50');await page.locator('#review-reference-0').fill('FACT-100');
  await page.getByRole('button',{name:'Ajouter une recette',exact:true}).click();
  await page.locator('#review-label-1').fill('Participation des membres');await page.locator('#review-amount-1').fill('4000.25');
  await page.screenshot({path:`test-results/commission-reviews/form-${width}.png`,fullPage:true});
  const formAudit=await new AxeBuilder({page}).include('[role=dialog][aria-modal=true]').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();assert.deepEqual(formAudit.violations.map(v=>v.id),[]);
  await page.getByRole('button',{name:'Enregistrer le bilan',exact:true}).click();
  await page.getByRole('dialog',{name:'Activité réalisée',exact:true}).waitFor({state:'detached'});await page.getByRole('heading',{name:title,exact:true}).waitFor();
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
  const card=page.locator('article').filter({has:page.getByRole('heading',{name:title,exact:true})});
  await card.getByText('12 500,50 FCFA',{exact:true}).waitFor();
  await page.screenshot({path:`test-results/commission-reviews/journal-${width}.png`,fullPage:true});
  const audit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();assert.deepEqual(audit.violations.map(v=>v.id),[]);
  const popupPromise=page.waitForEvent('popup');await page.getByRole('link',{name:'Générer le rapport de cette période',exact:true}).click();const report=await popupPromise;await report.waitForLoadState('networkidle');
  await report.getByRole('heading',{name:title,exact:false}).waitFor();await report.getByText('FACT-100',{exact:true}).first().waitFor();
  await report.pdf({path:`test-results/commission-reviews/report-${width}.pdf`,preferCSSPageSize:true,printBackground:true});await report.close();
 }
 assert.deepEqual(errors,[]);console.log('Commission journal: save, costs, receipts, report/PDF and accessibility passed on desktop and mobile.');
}finally{await browser.close();}
