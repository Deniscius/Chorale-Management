import { chromium } from 'playwright';
import AxeBuilder from '@axe-core/playwright';
import { readFile, mkdir } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
const origin=process.env.ACCESSIBILITY_BASE_URL || 'http://127.0.0.1:8091';
assert(['localhost','127.0.0.1','[::1]'].includes(new URL(origin).hostname), 'Use the local fixture only');
const directory='storage/framework/testing/accessibility';
const credentials=JSON.parse(await readFile(`${directory}/credentials.json`,'utf8'));
const fixture=JSON.parse(await readFile(`${directory}/commission-review.json`,'utf8'));
const artifacts='test-results/report-sections';await mkdir(artifacts,{recursive:true});
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH,args:['--no-sandbox']});
const errors=[];
try{
 const context=await browser.newContext({locale:'fr-FR'});const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
 await page.goto(origin+'/login');await page.locator('#login').fill(fixture.owner);await page.locator('#password').fill(credentials.password);
 await Promise.all([page.waitForURL('**/c/**'),page.getByRole('button',{name:'Se connecter',exact:true}).click()]);
 const generate=()=>page.getByRole('link',{name:'Générer le rapport de cette période',exact:true});
 async function save(){await page.getByRole('button',{name:'Enregistrer les rubriques et la mise en page',exact:true}).click();await page.waitForFunction(()=>document.querySelector('a[href*="/rapports/commissions/"]')?.getAttribute('aria-disabled')===null);}
 async function pdf(path){const popup=page.waitForEvent('popup');await generate().click();const report=await popup;await report.waitForLoadState('networkidle');await report.pdf({path,preferCSSPageSize:true,printBackground:true});await report.close();}
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  await page.goto(`${origin}/commissions/${fixture.commission}/activites-realisees`,{waitUntil:'networkidle'});
  const year=width===1440?'2024':'2023';
  await page.locator('#journal-from').fill(`${year}-01-01`);await page.locator('#journal-to').fill(`${year}-12-31`);
  await page.getByRole('button',{name:'Afficher la période',exact:true}).click();
  await page.waitForFunction(year=>document.querySelector('a[href*="/rapports/commissions/"]')?.href.includes(`to=${year}-12-31`),year);
  while(await page.getByRole('button',{name:/^Retirer la rubrique/}).count()){
   const count=await page.getByRole('button',{name:/^Retirer la rubrique/}).count();await page.getByRole('button',{name:/^Retirer la rubrique/}).first().click();
   await page.waitForFunction(count=>document.querySelectorAll('button[aria-label^="Retirer la rubrique"]').length<count,count);
  }
  await page.getByRole('button',{name:'Ajouter une rubrique',exact:true}).click();
  await page.locator('#section-title-0').fill('Actions menées par la commission');await page.locator('#section-content-0').fill('Préparation des chants et deux séances de formation.\nAccompagnement des nouveaux choristes.');await page.locator('#section-lines-0').fill('3');
  await page.getByRole('button',{name:'Ajouter une rubrique',exact:true}).click();
  await page.locator('#section-title-1').fill('Difficultés et perspectives');await page.locator('#section-content-1').fill('Prévoir une nouvelle rencontre de coordination et compléter les observations à la main.');
  await page.getByLabel('Commencer cette rubrique sur une nouvelle page',{exact:true}).nth(1).check();
  await page.locator('#writing-pages').fill('0');await page.locator('#writing-title').fill('Observations manuscrites');
  const tabs=context.pages().length;await generate().click({force:true});assert.equal(context.pages().length,tabs);assert.equal(await page.locator('button[x-ref="rubricsSave"]').evaluate(e=>e===document.activeElement),true);
  await save();await page.reload({waitUntil:'networkidle'});assert.equal(await page.locator('#section-content-0').inputValue(),'Préparation des chants et deux séances de formation.\nAccompagnement des nouveaux choristes.');
  await pdf(`${artifacts}/base-${width}.pdf`);
  const baseInfo=execFileSync('pdfinfo',[`${artifacts}/base-${width}.pdf`],{encoding:'utf8'});const basePages=Number(baseInfo.match(/Pages:\s+(\d+)/)[1]);
  const textPages=execFileSync('pdftotext',['-layout',`${artifacts}/base-${width}.pdf`,'-'],{encoding:'utf8'}).split('\f');
  const first=textPages.findIndex(text=>text.includes('Actions menées par la commission'));const second=textPages.findIndex(text=>text.includes('Difficultés et perspectives'));
  assert(first>=0 && second>first,'A rubric marked new page must actually begin on a later PDF page.');
  await page.locator('#writing-pages').fill('2');await save();await pdf(`${artifacts}/with-writing-${width}.pdf`);
  const info=execFileSync('pdfinfo',[`${artifacts}/with-writing-${width}.pdf`],{encoding:'utf8'});const pages=Number(info.match(/Pages:\s+(\d+)/)[1]);assert.equal(pages,basePages+2,'Exactly two writing pages must be appended.');
  const images=execFileSync('pdfimages',['-list',`${artifacts}/with-writing-${width}.pdf`],{encoding:'utf8'}).split('\n');
  for(let number=1;number<=pages;number++) assert(images.filter(line=>Number(line.trim().split(/\s+/)[0])===number).length>=2,`Official header/footer missing on PDF page ${number}`);
  const tail=execFileSync('pdftotext',['-f',String(pages-1),'-layout',`${artifacts}/with-writing-${width}.pdf`,'-'],{encoding:'utf8'});assert.equal((tail.match(/Observations manuscrites/g)||[]).length,2);assert(tail.includes('Feuille 1 / 2') && tail.includes('Feuille 2 / 2'));
  execFileSync('pdftoppm',['-f',String(pages-1),'-l',String(pages-1),'-png','-singlefile','-scale-to','1200',`${artifacts}/with-writing-${width}.pdf`,`${artifacts}/writing-page-${width}`]);
  const audit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();assert.deepEqual(audit.violations.map(v=>v.id),[]);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
  await page.screenshot({path:`${artifacts}/editor-${width}.png`,fullPage:true});
  await page.locator('#section-content-0').fill('Texte non enregistré à conserver');await page.locator('#journal-from').fill('2022-01-01');
  page.once('dialog',dialog=>dialog.dismiss());await page.getByRole('button',{name:'Afficher la période',exact:true}).click();assert.equal(await page.locator('#section-content-0').inputValue(),'Texte non enregistré à conserver');assert((await generate().getAttribute('href')).includes(`from=${year}-01-01`));
  await save();
  console.log(`${width}px: rubrics persist, new-page layout works, ${basePages}+2 PDF pages, no lost edits or accessibility violations.`);
 }
 assert.deepEqual(errors,[]);
}finally{await browser.close();}
