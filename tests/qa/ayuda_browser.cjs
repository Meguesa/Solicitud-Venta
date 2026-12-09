const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  for(const width of [320,390,768,1280]){
   const ctx=await browser.newContext({viewport:{width,height:900},extraHTTPHeaders:{'X-Test-Auth':'qa'}});
   await ctx.route('**/*',r=>r.request().url().startsWith('http://127.0.0.1:18745/')?r.continue():r.abort());
   const page=await ctx.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.goto('http://127.0.0.1:18745/solicitud-venta/ayuda/');
   assert.equal(await page.locator('.topic:visible').count(),10);
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'desbordamiento '+width);
   await page.locator('#buscar').fill('autoguardado');
   assert.equal(await page.locator('.topic:visible').count(),1);
   await page.locator('#autoguardado summary').click();
   const video=page.locator('#autoguardado video').first();
   await video.waitFor({state:'visible'});
   await page.waitForFunction(()=>document.querySelector('#autoguardado video').getAttribute('src')?.startsWith('video.php?v=autoguardado-'));
   // The installed Chromium may not support H.264. HTTP Range is validated separately.
   assert.equal(errors.length,0,errors.join('\n'));
   await page.locator('#buscar').fill('financiación-inexistente');
   assert(await page.locator('#sin-resultados').isVisible());
   await page.locator('#buscar').fill('credito');
   assert(await page.locator('#paquete').isVisible());
   await ctx.close();
   console.log('PASS AYUDA RESPONSIVE '+width);
  }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
