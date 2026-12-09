import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright';
// Export fixtures with LETTERHEAD_RENDER_DIR while running ReportLetterheadRenderingTest.
const directory = process.env.LETTERHEAD_RENDER_DIR;
assert(directory, 'Set LETTERHEAD_RENDER_DIR to the exported report fixtures.');
const browser=await chromium.launch({executablePath:'/usr/bin/chromium',headless:true,args:['--no-sandbox']});
for(const index of [6,8]){
 const page=await browser.newPage();
 await page.setContent(await readFile(`${directory}/report-${index}.html`, 'utf8'));
 await page.evaluate(()=>{
  const body=document.querySelector('.report-layout>tbody>tr>td');
  for(let i=0;i<110;i++){const p=document.createElement('p');p.textContent=`LIGNE ${i} - Contenu du rapport à conserver au-dessus du pied de page`;p.style.margin='5mm';body.appendChild(p);}
 });
 await page.pdf({path:`${directory}/report-${index}.pdf`,preferCSSPageSize:true,printBackground:true});
 const pdf = `${directory}/report-${index}.pdf`;
 const info = execFileSync('pdfinfo', [pdf], {encoding:'utf8'});
 const pages = Number(info.match(/Pages:\s+(\d+)/)[1]);
 assert(pages > 1, 'The report must span several pages.');
 const images = execFileSync('pdfimages', ['-list', pdf], {encoding:'utf8'}).split('\n');
 for(let number=1;number<=pages;number++){
  assert(images.some(line=>Number(line.trim().split(/\s+/)[0])===number), `Missing footer on page ${number}`);
 }
 const bbox = execFileSync('pdftotext', ['-bbox', pdf, '-'], {encoding:'utf8'});
 for(const match of bbox.matchAll(/<page width="[^"]+" height="([^"]+)">([\s\S]*?)<\/page>/g)){
  const bodyBottom=Number(match[1])-28/25.4*72;
  for(const word of match[2].matchAll(/yMax="([^"]+)"/g)) assert(Number(word[1])<=bodyBottom+1, 'Text overlaps the reserved footer area.');
 }
 console.log(`Report ${index}: ${pages} pages, footer present on every page, no text in the footer area.`);
 await page.close();
}
await browser.close();
