// From the project root: node tests/product-landing.cjs (Playwright, Chrome and PHP CLI).
// Intercept all requests, including Meta, and render the template with no database driver.
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const products = ['nocturne-chrono','azur-squelette','eclipse-lunaire','carre-heritage'];
const env = {...process.env, LHORLOGER_LOCAL_CONFIG:path.resolve('tests/fixtures/quick-config.php')};
const ext = execFileSync('php', ['-r','echo ini_get("extension_dir");'], {encoding:'utf8'}).trim();
const render = (url) => execFileSync('php', ['-n','-d','extension_dir='+ext,'-d','extension=mbstring','-r',
  'parse_str($argv[1],$_GET); $_SERVER["REQUEST_URI"]="/product.php?".$argv[1]; $_SERVER["HTTP_HOST"]="shop.test"; require "public/product.php";',
  url.search.slice(1)],{env,encoding:'utf8'});
(async()=>{
 const browser = await chromium.launch({channel:'chrome',headless:true});
 try {
 for(const width of [390,320,1280]){
 for(const slug of products){
 const page = await browser.newPage({viewport:{width,height:width===320?640:844}, deviceScaleFactor:width<600?3:1});
 const errors=[];
 page.on('pageerror', err=>errors.push(String(err)));
 await page.route('**/*', route=>{
  const u=new URL(route.request().url());
  if (u.hostname==='connect.facebook.net') return route.fulfill({contentType:'text/javascript',body:'/* offline */'});
  if(u.hostname!=='shop.test') {errors.push(u.hostname);return route.abort()}
  if(u.pathname==='/product.php')return route.fulfill({contentType:'text/html; charset=utf-8',body:render(u)});
  if(u.pathname==='/checkout.php')return route.fulfill({contentType:'text/html',body:'checkout'});
  if(!fs.existsSync('public'+u.pathname)) {errors.push(u.pathname);return route.abort()}
  return route.fulfill({path:'public'+u.pathname});
 });
 await page.goto('https://shop.test/product.php?watch='+slug+'&utm_source=qa&fbclid=offline');
 await page.waitForLoadState('networkidle');
 const metrics=await page.evaluate(()=>({
   images:performance.getEntriesByType('resource').filter(e=>/\.(jpg|png|webp|avif)$/.test(e.name)).map(e=>[e.name.split('/').pop(),e.encodedBodySize]),
   pixel:window.fbq?.queue.map(a=>[a[0],a[1]]), overflow:document.documentElement.scrollWidth-innerWidth,
   cta:document.querySelector('.buy-primary')?.getBoundingClientRect().bottom
 }));
 console.log(slug,width,metrics.images.length,metrics.images.reduce((a,x)=>a+x[1],0),'CTA',metrics.cta, 'overflow',metrics.overflow, errors);
 assert.equal(metrics.pixel,undefined,'no production pixel on shop.test');
 assert.ok(!render(new URL(page.url())).includes('facebook.com/tr?'),'no fallback tracking on shop.test');
 assert.equal(metrics.overflow,0);
 assert.deepEqual(errors,[]);
 assert.ok(metrics.cta <= (width===320?640:844));
 assert.equal(await page.locator('link[rel=preload]').getAttribute('href'),await page.locator('[data-gallery-main]').getAttribute('src'));
 assert.equal(await page.evaluate(()=>performance.getEntriesByType('resource').filter(e=>new URL(e.name).pathname.startsWith('/products/')).length),1);
 await page.evaluate(async()=>{
   const check=(test,label)=>{if(!test)throw Error(label)};
   for(const input of document.querySelectorAll('[data-variant-image]')){
     input.click();
     const sources=JSON.parse(input.dataset.variantGallery);
     const thumbs=[...document.querySelectorAll('[data-gallery-thumb]')];
     check(thumbs.length===sources.length,'gallery count');
     const main=document.querySelector('[data-gallery-main]');
     check(main.getAttribute('src')===sources[0],'cover');
     check(document.querySelector('[data-selected-variant-label]').textContent===input.value,'selection');
     for(const [index,thumb] of thumbs.entries()){
       const img=thumb.querySelector('img');
       check(img.src.includes('/assets/previews/products/'),'thumb src');
       img.loading='eager';
       await img.decode();
       thumb.click();
       await main.decode();
       check(main.getAttribute('src')===sources[index] && main.naturalWidth>300,'original');
     }
     check(document.documentElement.scrollWidth<=innerWidth,'overflow after change');
     check(new URL(location).searchParams.get('fbclid')==='offline','fbclid');
   }
   check(!window.fbq,'pixel unexpectedly enabled');
 });
 const variant=await page.locator('input[name=variant]:checked').inputValue();
 await page.locator('.buy-primary').click();
 await page.waitForURL('**/checkout.php?**',{timeout:4000});
 assert.equal(new URL(page.url()).searchParams.get('variant'),variant);
 await page.goBack();
 assert.equal(await page.locator('input[name=variant]:checked').inputValue(),variant);
 assert.deepEqual(errors,[]);
 await page.close();
 }
 }
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
