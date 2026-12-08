'use strict';
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),assert=require('node:assert/strict');
const {spawn}=require('node:child_process');
const {chromium}=require('playwright');
const root=fs.mkdtempSync(path.join(os.tmpdir(),'sv-qa-integral-'));
const doc=path.join(root,'web'), db=path.join(root,'fixture.json');
const api=path.join(doc,'api','solicitud-venta-qa');
const folio='SV-'+new Intl.DateTimeFormat('en',{year:'numeric',timeZone:'America/Monterrey'}).format(new Date())+'-000001',base='http://127.0.0.1:18742';
const version='enganche-2026-11-30-v1';
let count=0,server,browser,phpLogs='';
const failures=[];
const pass=x=>{count++;console.log('PASS INTEGRAL | '+x)};
async function runCase(label,fn){
  try {await fn();pass(label);}
  catch(e){failures.push({caso:label,error:String(e?.message||e)});console.error('FAIL INTEGRAL | '+label+' | '+(e.stack||e));console.error('PHP local (últimas líneas): '+phpLogs.split('\n').slice(-16).join('\n'));}
  finally {if(browser)await Promise.all(browser.contexts().map(c=>c.close().catch(()=>{})));}
}
const read=()=>JSON.parse(fs.readFileSync(db,'utf8'));
const save=s=>{const tmp=db+'.tmp';fs.writeFileSync(tmp,JSON.stringify(s));fs.renameSync(tmp,db);};
const file=(s,n)=>JSON.parse(Buffer.from(s.files[folio][n],'base64').toString());
const wait=ms=>new Promise(r=>setTimeout(r,ms));
function fixture(tipo,operacion,pago,opts={}){
  const credito=pago==='CREDITO',enganche=credito?20000:100000;
  const main={Title:folio,field_1:'BORRADOR',field_2:'2026-11-30',Vendedor_Correo:'vendedor@example.invalid',Vendedor_Nombre:'CARLOS MENDOZA RUIZ',Solicitud_Grupo:folio,Componente_Numero:1,Componente_Total:opts.multi?2:1,Es_Principal:true,Tipo_Componente:tipo,Tipo_Solicitud:tipo,field_47:operacion,field_48:tipo+' '+operacion,field_6:'PEGJ880615000',field_8:'PEREZ',field_9:'GONZALEZ',field_10:'JUAN',field_18:'APODACA',field_62:pago,field_63:100000,field_64:enganche,field_65:100000-enganche,field_69:'TRANSFERENCIA',field_76:credito?100000:null,field_82:credito?(opts.anual?102000:96000):null,field_81:opts.anual?2:0,field_78:credito?80000:0,field_66:24,field_67:4000,field_103:'PENDIENTE',field_102:'PENDIENTE',Precio_Base_Componente:opts.multi?60000:100000,Monto_Componente:opts.multi?60000:100000};
  const items={'1':{id:'1',fields:main}};
  if(opts.multi)items['2']={id:'2',fields:{...main,Title:folio+'-02',Componente_Numero:2,Es_Principal:false,Tipo_Componente:'NICHO',Tipo_Solicitud:'NICHO',Precio_Base_Componente:40000,Monto_Componente:40000}};
  save({items,files:{}});
}
async function post(endpoint,body,actor='vendedor'){
  const res=await fetch(base+'/api/solicitud-venta/'+endpoint,{method:'POST',headers:{'Content-Type':'application/json','X-QA-Actor':actor},body:JSON.stringify(body)});
  const raw=await res.text();
  let data;try{data=JSON.parse(raw)}catch{throw Error(endpoint+' HTTP '+res.status+' '+raw.slice(0,500))}
  return {status:res.status,...data};
}
async function ok(endpoint,body,actor){let r=await post(endpoint,body,actor);assert.equal(r.ok,true,endpoint+' '+JSON.stringify(r));return r}
async function no(endpoint,body,code,actor){let r=await post(endpoint,body,actor);assert.equal(r.error,code,endpoint+' '+JSON.stringify(r));assert.equal(r.ok,false);return r}
async function upload(tipo,signature,{acepta=true,versionEnvio=version,actor='vendedor',mime='image/png'}={}) {
  const fd=new FormData();fd.append('folio',folio);fd.append('tipoDocumento',tipo);
  fd.append('aceptaCondicionesEnganche',String(acepta));fd.append('condicionesEngancheVersion',versionEnvio);
  fd.append('archivo',new Blob([Buffer.from(signature.split(',')[1],'base64')],{type:mime}),'firma-qa.png');
  const res=await fetch(base+'/api/solicitud-venta/archivos.php',{method:'POST',headers:{'X-QA-Actor':actor},body:fd});
  const raw=await res.text();let result;try{result=JSON.parse(raw)}catch{throw Error('archivos.php HTTP '+res.status+' '+raw.slice(0,800))}
  return {status:res.status,...result};
}
async function approveWorkflow(){
  checkState('PENDIENTE VOBO');
  await no('vobo.php?etapa=comercial',{accion:'aprobar',folio},'VOBO_FORBIDDEN','vendedor');
  await no('vobo.php?etapa=cobranza',{accion:'aprobar',folio},'COBRANZA_FORBIDDEN','comercial');
  const comercial=await ok('vobo.php?etapa=comercial',{accion:'aprobar',folio},'comercial');
  assert.equal(comercial.estatus,'PENDIENTE COBRANZA');checkState('PENDIENTE COBRANZA');
  await no('vobo.php?etapa=comercial',{accion:'aprobar',folio},'INVALID_STATUS','comercial');
  const cobranza=await ok('vobo.php?etapa=cobranza',{accion:'aprobar',folio},'cobranza');
  assert.equal(cobranza.estatus,'APROBADA');checkState('APROBADA');
  assert.equal(read().items['1'].fields.VoBo_Estatus,'APROBADO');
  assert.equal(read().items['1'].fields.Cobranza_Estatus,'APROBADO');
}
function checkState(status){for(const row of Object.values(read().items))assert.equal(row.fields.field_1,status)}
function authCheck(){const s=read(),a=file(s,'_AUTORIZACION_VENDEDOR.json');assert.equal(a.correo,'vendedor@example.invalid');assert.equal(a.folio,folio);assert.equal(a.usuarioId,'oid-vendedor');assert.match(a.documentoSha256,/^[a-f0-9]{64}$/);assert.equal(s.items['1'].fields.field_103,'FIRMADO');assert(!s.files[folio]['FIRMA_VENDEDOR.png'])}
function tokenOf(r){const u=new URL(r.firmaUrl);assert.equal(u.pathname,'/firma/');return u.searchParams.get('token')}
async function remoteStart(){await ok('preparar-firma-remota.php',{folio});const r=await ok('iniciar-firma-remota.php',{folio,detalleSolicitud:[{titulo:'Cliente',campos:[{etiqueta:'Municipio',valor:'APODACA',tipo:'texto'}]}]});checkState('PENDIENTE FIRMA');authCheck();return tokenOf(r)}
async function signPage(token,opts={}){
 const ctx=await browser.newContext({viewport:opts.mobile?{width:390,height:844}:{width:1280,height:900},isMobile:!!opts.mobile,hasTouch:!!opts.mobile});
 // Bloqueo de red a cualquier destino fuera del servidor local de pruebas.
 await ctx.route('**/*',route=>route.request().url().startsWith(base+'/')?route.continue():route.abort());
 const page=await ctx.newPage();
 const errors=[];page.on('pageerror',e=>errors.push(e.stack||e.message));
 await page.goto(base+'/firma/?token='+encodeURIComponent(token));
 await page.locator('#signatureContent').waitFor({state:'visible',timeout:10000});
 assert.match(await page.locator('#condicionesEngancheTexto').textContent(),/no reembolsable/);
 if(opts.credito){assert.match(await page.locator('#precioLista').textContent(),/100,000/);assert.match(await page.locator('#valorTotalConIntereses').textContent(),opts.anual?/122,000/:/116,000/);}
 else {assert(await page.locator('#precioListaWrap').evaluate(x=>x.hidden));}
 await page.locator('#btnFirmar').click();
 assert.match(await page.locator('#formMessage').textContent(),/Aviso de Privacidad/);
 await page.locator('#consentimiento').check();
 await page.locator('#btnFirmar').click();
 assert.match(await page.locator('#formMessage').textContent(),/condiciones del enganche/);
 await page.locator('#aceptaCondicionesEnganche').check();
 await page.locator('#btnFirmar').click();
 assert.match(await page.locator('#formMessage').textContent(),/Firma dentro/);
 const canvas=page.locator('#firmaCanvas');await canvas.scrollIntoViewIfNeeded();
 const box=await canvas.boundingBox();assert(box&&box.width>50);
 await page.mouse.move(box.x+15,box.y+20);await page.mouse.down();
 for(let i=1;i<=30;i++)await page.mouse.move(box.x+15+i*2,box.y+20+(i%7)*5);
 await page.mouse.up();
 await page.locator('#btnFirmar').click();
 await page.locator('#signedPanel').waitFor({state:'visible',timeout:10000});
 assert.equal(errors.length,0,errors.join('\n'));
 checkState('PENDIENTE VOBO');const s=read(),e=file(s,'_CONDICIONES_ENGANCHE.json');
 assert.equal(e.version,version);assert.equal(e.metodo,'REMOTA');assert.equal(s.items['1'].fields.field_102,'FIRMADO');
 assert.equal(file(s,'_FIRMA_REMOTA.json').firmado,true);
 assert(s.files[folio]['_CONSENTIMIENTO_PRIVACIDAD.json']);
 const sig='data:image/png;base64,'+s.files[folio]['FIRMA_CLIENTE.png'];
 await no('firma-remota-publica.php',{accion:'firmar',token,consentimiento:true,firmaDataUrl:sig,aceptaCondicionesEnganche:true,condicionesEngancheVersion:version},'ALREADY_SIGNED');
 await ctx.close();return sig;
}
async function main(){
 fs.cpSync('_deploy_qa',doc,{recursive:true});
 // Solo modificar una copia temporal, fuera del directorio publicable.
 fs.copyFileSync('tests/qa/graph_tutoriales.php',path.join(api,'_common.php'));
 fs.writeFileSync(path.join(api,'notificaciones-flujo.php'),"<?php function svNotificarEntradaVoboComercial(...$args): array { return ['enviado'=>false,'destinatarios'=>[],'grupo'=>'CORREO_SIMULADO']; }");
 const pl=path.join(api,'pdf-final-lib.php');let pdf=fs.readFileSync(pl,'utf8');
 pdf=pdf.replace(/function svPdfCurlRaw\(string \$url, array \$headers\): array\s*\{/, 'function svPdfCurlRaw(string $url, array $headers): array { return qaPdfCurlRaw($url, $headers);');
 assert(pdf.includes('return qaPdfCurlRaw('));fs.writeFileSync(pl,pdf);
 const fileEndpoint=path.join(api,'archivos.php');
 let uploadCode=fs.readFileSync(fileEndpoint,'utf8');
 const fakeConfig=path.join(root,'fixture-config.php');fs.writeFileSync(fakeConfig,'<?php return [];');
 const originalConfig="$configPath = '/home/juanpab1/portal-config/solicitud-venta-qa.php';";
 assert(uploadCode.includes(originalConfig),'Ruta de configuración de QA no encontrada');
 uploadCode=uploadCode.replace(originalConfig,'$configPath = '+JSON.stringify(fakeConfig)+';');
 const curlHeader=/function ejecutarCurlRaw\(string \$url, string \$method, array \$headers, \?string \$body = null, int \$timeout = 15\): array\s*\{/;
 assert(curlHeader.test(uploadCode),'No se localizó el transporte real de archivos.php');
 uploadCode=uploadCode.replace(curlHeader,m=>m+' return qaArchivosCurlRaw($url,$method,$headers,$body);');
 assert(uploadCode.includes('return qaArchivosCurlRaw('));fs.writeFileSync(fileEndpoint,uploadCode);
 fs.writeFileSync(path.join(api,'autorizacion.php'),"<?php require_once __DIR__.'/_common.php'; function svSolicitudRequireAuthentication(): void {} function svSolicitudUsuario(): array {$a=$_SERVER['HTTP_X_QA_ACTOR']??'vendedor'; return ['id'=>'oid-'.$a,'email'=>$a.'@example.invalid','name'=>($a==='vendedor'?'CARLOS MENDOZA RUIZ':strtoupper($a))];} function svQaAllowedEmail(string $email): bool {return str_ends_with($email,'@example.invalid');} function svSolicitudEstaAutenticado(): bool {return ($_SERVER['HTTP_X_QA_ACTOR']??'vendedor')!=='sin-sesion';} function svSolicitudCanVobo(): bool {return ($_SERVER['HTTP_X_QA_ACTOR']??'vendedor')==='comercial';} function svSolicitudCanCobranzaVobo(): bool {return ($_SERVER['HTTP_X_QA_ACTOR']??'vendedor')==='cobranza';} function svSolicitudVoboRole(): string {return 'COMERCIAL';}");
 // Se conserva el código real de captura, folio, componentes y firmas.
 const bpath=path.join(api,'borrador.php');
 let bcode=fs.readFileSync(bpath,'utf8');
 assert(bcode.includes(originalConfig));bcode=bcode.replace(originalConfig,'$configPath = '+JSON.stringify(fakeConfig)+';');
 const bh=/function ejecutarCurlJson\(string \$url, string \$method, array \$headers, \?string \$body = null\): array\s*\{/;
 assert(bh.test(bcode));bcode=bcode.replace(bh,m=>m+' return qaBorradorCurl($url,$method,$headers,$body);');
 fs.writeFileSync(bpath,bcode);
 // Descarga de firma: usa exactamente los bytes guardados en la biblioteca ficticia.
 const co=path.join(api,'consentimiento.php');let cc=fs.readFileSync(co,'utf8');
 const first=cc.indexOf('        $curl = curl_init($url);'),last=cc.indexOf('        if (is_string($body) && $status',first);
 assert(first>=0&&last>first);cc=cc.slice(0,first)+"        [$status,$body] = qaPdfCurlRaw($url, []);\n"+cc.slice(last);
 fs.writeFileSync(co,cc);
 // Bootstrap ficticio para Mis solicitudes, nunca autenticación real.
 fs.mkdirSync(path.join(doc,'includes'),{recursive:true});
 fs.writeFileSync(path.join(doc,'includes','bootstrap.php'),"<?php function portal_is_authenticated(){return true;} function portal_user(){return ['id'=>'oid-vendedor','email'=>'vendedor@example.invalid','name'=>'CARLOS MENDOZA RUIZ'];} function portal_require_authentication(){}");
 // Calculadora oficial del otro repositorio, copia fijada a un commit. Solo se reemplaza la sesión y las rutas de bibliotecas.
 const fin=path.join(doc,'financiamiento');fs.cpSync('tests/qa/financiamiento-origen',fin,{recursive:true});
 fs.copyFileSync(require.resolve('jspdf/dist/jspdf.umd.min.js'),path.join(fin,'jspdf.umd.min.js'));
 const auto=path.resolve('node_modules/jspdf-autotable/dist/jspdf.plugin.autotable.min.js');fs.copyFileSync(auto,path.join(fin,'jspdf.plugin.autotable.min.js'));
 let fi=fs.readFileSync(path.join(fin,'index.php'),'utf8');
 fi=fi.replace(/<\?php[\s\S]*?\?>/,'').replace(/<\?=\s*\$name\s*\?>/g,'CARLOS MENDOZA RUIZ').replace(/<\?=\s*\$email\s*\?>/g,'vendedor@example.invalid')
 .replace('https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js','./jspdf.umd.min.js').replace('https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js','./jspdf.plugin.autotable.min.js');
 fs.writeFileSync(path.join(fin,'index.php'),fi);
 const logo=path.join(process.cwd(),'tests','qa','tutorial-logo.jpg');
 assert(fs.existsSync(logo),'Falta el logotipo oficial del portal');
 if(fs.existsSync(logo)){
   fs.mkdirSync(path.join(fin,'assets'),{recursive:true});fs.copyFileSync(logo,path.join(fin,'assets','logo.jpg'));fs.mkdirSync(path.join(doc,'solicitud-venta-qa','assets'),{recursive:true});fs.copyFileSync(logo,path.join(doc,'solicitud-venta-qa','assets','logo.jpg'));
   fs.mkdirSync(path.join(doc,'mapa','assets'),{recursive:true});fs.copyFileSync(logo,path.join(doc,'mapa','assets','logo.jpg'));
 }
 fs.mkdirSync(path.join(doc,'assets','css'),{recursive:true});
 fs.copyFileSync(path.join(fin,'account-menu.css'),path.join(doc,'assets','css','account-menu.css'));
 // Only the isolated temporary directory is cosmetically changed. No published package is changed.
 assert(doc.startsWith(root+path.sep) && root.startsWith(os.tmpdir()+path.sep));
 for(const [oldPath,newPath] of [
   ['solicitud-venta-qa','solicitud-venta'],
   ['firma-qa','firma'],
   ['api/solicitud-venta-qa','api/solicitud-venta']
 ])fs.renameSync(path.join(doc,oldPath),path.join(doc,newPath));
 function presentationOnly(dir){
   for(const f of fs.readdirSync(dir,{withFileTypes:true})){
     const p=path.join(dir,f.name);
     if(f.isDirectory()){presentationOnly(p);continue;}
     if(!/\.(?:php|html|js|css)$/i.test(f.name))continue;
     let c=fs.readFileSync(p,'utf8');
     // Remove exactly the banner inserted by build_solicitud_qa.py, not its authorization checks.
     c=c.replace(/<div role=(?:\\"|")status(?:\\"|") style=(?:\\"|")[^>]*>ENTORNO DE PRUEBAS QA - SOLO DATOS FICTICIOS - NO ENVIAR CLIENTES REALES<\/div>/g,'');
     c=c.replaceAll('/api/solicitud-venta-qa/','/api/solicitud-venta/').replaceAll('/solicitud-venta-qa/','/solicitud-venta/').replaceAll('/firma-qa/','/firma/');
     if(/ENTORNO DE PRUEBAS QA/.test(c))throw Error('Cintillo visible no retirado: '+f.name);
     fs.writeFileSync(p,c);
   }
 }
 presentationOnly(doc);
 const localCommon=fs.readFileSync(path.join(doc,'api','solicitud-venta','_common.php'),'utf8');
 assert(localCommon.includes('graph-fixture')&&localCommon.includes('127.0.0.1'),'El transporte local es obligatorio');
 assert(fs.readFileSync(path.join(doc,'api','solicitud-venta','notificar-expediente-final.php'),'utf8').includes('QA_EMAIL_DISABLED'));
 save({items:{},files:{}});
 server=spawn('php',['-d','upload_max_filesize=16M','-d','post_max_size=20M','-S','127.0.0.1:18742','-t',doc],{env:{...process.env,QA_FIXTURE_JSON:db},stdio:['ignore','ignore','pipe']});
 server.stderr.on('data',x=>{phpLogs=(phpLogs+x).slice(-18000)});
 for(let i=0;i<50;i++){try{await fetch(base+'/firma/index.html');break}catch{await wait(100)}}
 browser=await chromium.launch({headless:true});

 const escenario=process.env.SV_ESCENARIO||'servicio';
 const revision='c071bbf32cbbe0e6dbfe626f03a10ef207244f52';
 const out=path.resolve('tutoriales-evidencia',escenario);fs.mkdirSync(out,{recursive:true});
 const ctx=await browser.newContext({viewport:{width:1440,height:900},recordVideo:{dir:path.join(root,'grabaciones'),size:{width:1440,height:900}},serviceWorkers:'block'});
 const paginas=[],errores=[],red=[],instrucciones=[];
 await ctx.addInitScript(()=>{
   const instalar=()=>{
     if(!document.body||document.getElementById('__sv_demo_overlay'))return;
     const label=document.createElement('div');label.id='__sv_demo_overlay';
     label.style.cssText='position:fixed;left:0;right:0;bottom:0;z-index:2147483647;pointer-events:none;padding:10px 24px;background:#142c40ed;color:white;font:600 19px/1.4 system-ui;box-shadow:0 -2px 10px #0002';
     label.textContent='Solicitud de Venta';document.body.append(label);
     label.style.cssText='position:fixed;left:0;right:0;bottom:0;min-height:54px;box-sizing:border-box;z-index:2147483646;pointer-events:none;padding:12px 24px;background:#142c40;color:white;font:600 22px/1.35 system-ui;box-shadow:0 -2px 10px #0002';
     const dot=document.createElement('div');dot.id='__sv_demo_cursor';dot.style.cssText='position:fixed;width:20px;height:28px;z-index:2147483647;pointer-events:none;top:40px;left:40px;filter:drop-shadow(1px 1px 1px #0005)';
     dot.innerHTML='<svg width="20" height="28" viewBox="0 0 20 28"><path d="M1 1 L1 21 L6.5 15.7 L11.3 26 L15 24.2 L10.3 14.2 L18 14.2 Z" fill="#fff" stroke="#111" stroke-width="1.2" stroke-linejoin="round"/></svg>';document.body.append(dot);
     document.addEventListener('mousemove',e=>{dot.style.left=e.clientX+'px';dot.style.top=e.clientY+'px';},true);
     const mark=document.createElement('div');mark.id='__sv_demo_marker';mark.style.cssText='position:fixed;top:0;left:0;width:128px;height:10px;display:flex;z-index:2147483647;pointer-events:none';
     for(let i=0;i<16;i++){const bit=document.createElement('span');bit.style.cssText='width:8px;height:10px;flex:none;background:#000';mark.append(bit);}document.body.append(mark);
     window.__sv_demoMark=(id,phase,caption)=>{
       const code=(21<<11)|(id<<3)|phase;
       for(let i=0;i<16;i++)mark.children[i].style.background=(code&(1<<(15-i)))?'#fff':'#000';
       if(caption!==undefined)label.textContent=caption;
     };
   };
   document.addEventListener('DOMContentLoaded',instalar,{once:true});
 });
 ctx.on('page',p=>{paginas.push(p);p.on('pageerror',e=>errores.push(String(e.stack||e)));p.on('dialog',async d=>{red.push({dialog:d.message()});await d.accept();});p.on('response',async r=>{if(r.url().startsWith(base+'/api/')&&r.status()>=400){let d=await r.json().catch(()=>({}));console.log('API ERROR | '+r.status()+' '+new URL(r.url()).pathname+' '+(d.error||'')+' '+(d.message||''));}});});
 await ctx.route('**/*',async route=>{
   const u=route.request().url();
   if(!u.startsWith(base+'/')){red.push({bloqueada:u.split('?')[0]});return route.abort();}
   return route.continue();
 });
 let page=await ctx.newPage();
 const log=[];let paso=0;const notas=new WeakMap();
 async function marcar(p,phase){
   const n=notas.get(p);if(!n)return;
   await p.evaluate(({id,phase,caption})=>window.__sv_demoMark?.(id,phase,caption),{id:n.id,phase,caption:n.caption});
 }
 async function nota(p,t,ms=500,action=false){
   const line=(++paso)+'. '+t;log.push(line);console.log('PASO | '+line);
   const n={id:paso,caption:line,text:t,page:paginas.indexOf(p)+1,action,readingSeconds:Math.max(3.2,Math.min(24,1.1+t.trim().split(/\s+/).length/2.1))};
   notas.set(p,n);instrucciones.push(n);
   await marcar(p,action?1:3);
   const warning=await p.evaluate(()=>Array.from(document.querySelectorAll('[role="status"]')).some(e=>/ENTORNO DE PRUEBAS QA|SOLO DATOS FICTICIOS/i.test(e.textContent||'')));
   assert(!warning,'Se encontró un aviso visible de entorno de pruebas');
   await p.waitForTimeout(action?150:Math.max(500,Math.min(ms,900)));
 }
 async function pausa(p,phase=3){await marcar(p,phase);await p.waitForTimeout(550);}
 let cursor=new WeakMap();
 async function apuntar(p,l){
   await l.scrollIntoViewIfNeeded({timeout:10000});await p.waitForTimeout(100);
   const b=await l.boundingBox();assert(b,'Control no visible '+l);const x=b.x+b.width/2,y=b.y+Math.min(b.height/2,30);
   const old=cursor.get(p)||{x:40,y:40};await p.mouse.move(old.x,old.y);await p.mouse.move(x,y,{steps:18});cursor.set(p,{x,y});await p.waitForTimeout(130);
 }
 async function click(p,s,label){const l=p.locator(s).first();if(label)await nota(p,label,220,true);await apuntar(p,l);await l.click({timeout:10000});await p.waitForTimeout(250);await pausa(p);}
 async function fill(p,s,value,label){
   const l=p.locator(s).first();assert(await l.isVisible(),'No visible: '+s);
   const tag=await l.evaluate(x=>x.tagName);
   if(tag==='SELECT'){
     const opt=await l.evaluate((el,v)=>Array.from(el.options).find(o=>o.value===v)?.textContent?.trim(),String(value));
     assert(opt!==undefined,'No existe la opción '+value+' en '+s);
     if(label)await nota(p,label+' — Seleccionar: '+opt,120,true);
     await apuntar(p,l);
     await l.click();await p.keyboard.press('Escape');
     // Native select menus are outside headless Chromium's video surface.
     // Mirror only the actual DOM options, without changing the business UI.
     const meta=await l.evaluate((el,val)=>{
       const r=el.getBoundingClientRect(),target=Array.from(el.options).findIndex(o=>o.value===val);
       const panel=document.createElement('div');panel.id='__sv_demo_dropdown';
       const opts=Array.from(el.options);
       const maxWidth=Math.min(1000,innerWidth-28),width=Math.min(maxWidth,Math.max(r.width,330,...opts.map(o=>Math.min(maxWidth,32+(o.textContent||'').trim().length*9))));
       const bottom=innerHeight-82;const height=Math.min(420,Math.max(54,opts.length*34+38));
       const top=r.bottom+height<bottom?r.bottom:Math.max(14,Math.min(r.top-height,bottom-height));
       panel.style.cssText='position:fixed;z-index:2147483645;background:white;border:1px solid #8b9aa8;border-radius:5px;box-shadow:0 7px 22px #0004;overflow:hidden;box-sizing:border-box;color:#19374a;font:17px/1.35 system-ui;width:'+width+'px;left:'+Math.max(12,Math.min(r.left,innerWidth-width-12))+'px;top:'+top+'px';
       const head=document.createElement('div');head.textContent='Opciones del campo ('+opts.length+')';head.style.cssText='font:600 14px system-ui;background:#e8eff5;padding:8px 12px;border-bottom:1px solid #ccd7df';panel.append(head);
       const list=document.createElement('div');list.id='__sv_demo_options';list.style.cssText='max-height:'+Math.min(380,height-35)+'px;overflow:auto;scrollbar-gutter:stable';
       for(const [i,o] of opts.entries()){
         const row=document.createElement('div');row.dataset.index=String(i);row.textContent=(o.textContent||'').trim()||'—';
         row.style.cssText='padding:6px 12px;min-height:34px;box-sizing:border-box;white-space:normal;overflow-wrap:anywhere;border-bottom:1px solid #edf1f4;cursor:default;'+(o.disabled||o.parentElement?.disabled?'color:#969da3;':'')+(o.selected?'background:#e4ebf2;':'');
         row.addEventListener('mouseenter',()=>{row.style.background='#cde0f4';});row.addEventListener('mouseleave',()=>{row.style.background=o.selected?'#e4ebf2':'white';});
         list.append(row);
       }
       panel.append(list);document.body.append(panel);
       const row=list.children[target];const needsScroll=row.offsetTop+row.offsetHeight>list.clientHeight||row.offsetTop<0;
       return {target,count:opts.length,needsScroll};
     },String(value));
     const n=notas.get(p);if(n){n.dropdown={selector:s,count:meta.count,selected:opt};}
     await pausa(p,2);
     const row=p.locator('#__sv_demo_options > div').nth(meta.target);
     if(meta.needsScroll){await row.evaluate(e=>e.scrollIntoView({block:'center',behavior:'instant'}));await pausa(p,4);}
     await apuntar(p,row);await row.click();await p.waitForTimeout(120);
     await p.evaluate(()=>document.getElementById('__sv_demo_dropdown')?.remove());
     await l.selectOption(String(value));assert.equal(await l.inputValue(),String(value));
     await pausa(p);
   }else{
     if(label)await nota(p,label,120,true);
     await apuntar(p,l);await l.click();
     const kind=await l.evaluate(el=>el.type||el.tagName.toLowerCase());
     if(['date','datetime-local','month','time','week'].includes(kind)){
       await l.fill(String(value));
     }else{
       await l.press('Control+a');await l.press('Backspace');
       await l.pressSequentially(String(value),{delay:65});
       const actual=await l.inputValue();
       if(kind==='number')assert.equal(Number(actual),Number(value),'El campo '+s+' no conservó el número escrito');
       else assert.equal(actual.toUpperCase(),String(value).toUpperCase(),'El campo '+s+' no conservó el texto escrito');
       const n=notas.get(p);if(n)n.typing={selector:s,characters:String(value).length,delayMs:65};
     }
     await l.press('Tab').catch(()=>{});await p.waitForTimeout(150);await pausa(p);
   }
 }
 async function title(p){return (await p.locator('#wizardStepTitle').textContent()||'').trim();}
 async function next(p,expectBlocked=false){
   const before=await title(p);await click(p,'#wizardNext','Siguiente: '+before);
   await p.waitForTimeout(500);
   const after=await title(p);
   if(expectBlocked){assert.equal(after,before,'Se permitió continuar indebidamente');return;}
   if(after===before){
      const bad=await p.locator('#solicitudForm > section.wizard-page-active').evaluate(s=>Array.from(s.querySelectorAll('input,select,textarea')).filter(x=>x.required&&!x.disabled&&!x.closest('[hidden]')&&!x.checkValidity()).map(x=>({id:x.id||x.className,m:x.validationMessage,v:x.value})));
      throw Error('BLOQUEO en '+before+' | '+(await p.locator('#formMessage').textContent())+' | '+JSON.stringify(bad));
   }
 }
 async function abrir(){
   await page.goto(base+'/solicitud-venta/inicio/');
   await page.locator('#newRequestLink').waitFor({state:'visible',timeout:15000});await page.waitForTimeout(600);
   await nota(page,'Desde Mis solicitudes, selecciona Nueva solicitud para comenzar la captura.',900);
   await click(page,'#newRequestLink','Haz clic en Nueva solicitud.');
   await page.locator('#wizardHeader').waitFor({state:'visible',timeout:15000});await page.waitForTimeout(1700);
   assert.match(await title(page),/Componentes/);
   await nota(page,'Selecciona los componentes de la venta y el tipo de operación.',900);
 }
 async function componente(i,tipo,op,precio,ui=false){
   const sel=s=>'.component-card:nth-child('+i+') '+s;
   await fill(page,sel('.component-type'),tipo,'Componente '+i+': '+tipo);
   await fill(page,sel('.component-operation'),op,'Operación: '+op);
   if(tipo==='SERVICIO'){
     await fill(page,sel('.component-sucursal'),ui?'AGUA FRIA':'CHURUBUSCO','Sucursal del servicio');
     if(ui){await fill(page,sel('.ui-catalog-select'),'UI-CDURNABAS-2H','Seleccionar paquete del catálogo UI: cremación directa');}
     else{
       await fill(page,sel('.component-service-type'),'VELACION Y CREMACION','Servicio funerario');
       await fill(page,sel('.component-service-ataud'),'ATAUD MADERA BASICO','Ataúd');
       await fill(page,sel('.component-service-urna'),'URNA MARMOL','Urna');
       await fill(page,sel('.component-service-duracion'),'12 HORAS','Duración');
     }
     await fill(page,sel('.component-service-numero'),String(9000+i),'Captura el número de servicio; la clave se genera automáticamente.');
     assert((await page.locator(sel('.component-service-clave')).inputValue()).length>0,'La clave automática de servicio quedó vacía');
   }else{
     await fill(page,sel('.component-property-type'),tipo==='LOTE'?'LOTE JARDIN':'PLN','Subtipo de propiedad');
     await fill(page,sel(tipo==='LOTE'?'.component-property-seccion-select':'.component-property-seccion-input'),tipo==='LOTE'?'ORO':'NORTE','Sección');
     await fill(page,sel('.component-property-manzana'),'A','Manzana');
     await fill(page,sel('.component-property-numero'),'999','Captura el número de propiedad; la clave se genera automáticamente.');
     assert.equal(await page.locator(sel('.component-sucursal')).inputValue(),'PARQUE');
   }
   if(!ui)await fill(page,sel('.component-base'),precio,'Precio base ilustrativo');
 }
 const datos={
  lugar:'SUCURSAL',fechaSolicitud:new Date().toISOString().slice(0,10),origenVenta:'RECOMENDACION',
  clienteRfc:'PEGJ880615000',clienteApellidoPaterno:'PEREZ',clienteApellidoMaterno:'GONZALEZ',clienteNombres:'JUAN',fechaNacimiento:'1988-06-15',
  clienteSexo:'MASCULINO',clienteEstadoCivil:'CASADO(A)',clienteNacionalidad:'MEXICANA',clienteRegimenMatrimonial:'SEPARADOS',clienteVivienda:'PROPIA',clienteEscolaridad:'LICENCIATURA',
  clienteDomicilio:'CALLE JACARANDAS',clienteNumero:'123',clienteColonia:'LOS PINOS',clienteEstado:'NUEVO LEON',clienteCp:'64000',clienteMunicipio:'MONTERREY',
  clienteTelefono:'8100000000',clienteCelular:'8100000001',clienteCorreo:'juan.perez@example.invalid',clienteDependientes:'2',clienteEdadesDependientes:'8, 12',
  clienteConyuge:'MARIA LOPEZ RUIZ',clienteConyugeFechaNacimiento:'1989-04-12',
  laboralOcupacion:'EMPLEADO',laboralEmpresa:'SERVICIOS DEL NORTE',laboralDomicilio:'AVENIDA LAS TORRES',laboralNumero:'100',laboralColonia:'CENTRO',laboralEstado:'NUEVO LEON',laboralCp:'64000',laboralMunicipio:'MONTERREY',laboralTelefono:'8100000002',laboralExtension:'101',laboralActividad:'ADMINISTRACION',laboralSector:'PRIVADO',laboralAntiguedad:'3 ANOS',laboralAntiguedadAnterior:'2 ANOS',
  sustitutoNombre:'ANA PEREZ GONZALEZ',sustitutoDomicilio:'CALLE ROSAS 99',sustitutoEdad:'35',sustitutoTelefono:'8100000003',sustitutoParentesco:'HERMANA',sustitutoId:'000000000001',
  referencia1Nombre:'MIGUEL PEREZ GONZALEZ',referencia1Telefono:'8100000004',referencia1Celular:'8100000005',referencia2Nombre:'ELENA LOPEZ RUIZ',referencia2Telefono:'8100000006',referencia2Celular:'8100000007',
  banco1Nombre:'BANORTE',banco1TipoCuenta:'DEBITO',banco1NumeroCuenta:'0000000000',banco2Nombre:'BBVA',banco2TipoCuenta:'AHORRO',banco2NumeroCuenta:'0000000001',
  paquete:'PLAN FAMILIAR',descripcionVenta:'SERVICIO FUNERARIO CONTRATADO POR EL TITULAR',finadoNombres:'ROBERTO',finadoApellidos:'PEREZ MARTINEZ',finadoSexo:'MASCULINO',finadoEstatura:'1.70',finadoPeso:'75',finadoParentescoTitular:'PADRE',finadoCausaDefuncion:'CAUSAS NATURALES',finadoProcedencia:'HOSPITAL GENERAL',uiCorresponsableNombres:'ANA',uiCorresponsableApellidos:'PEREZ GONZALEZ',uiCorresponsableParentesco:'HIJA',uiCorresponsableCelular:'8100000008',uiObservaciones:'SIN OBSERVACIONES',observacionesSolicitud:'SIN OBSERVACIONES.'
 };
 async function seccionDatos(p,override={}){
   const fields={...datos,...override};const active=p.locator('#solicitudForm > section.wizard-page-active');
   // Solo datos de los controles realmente mostrados. No se fuerza ningún valor oculto o de solo lectura.
   const ids=await active.locator('input[id],select[id],textarea[id]').evaluateAll(nodes=>nodes.map(x=>x.id));
   // La ocupación cambia los campos requeridos.
   if(ids.includes('laboralOcupacion'))await fill(p,'#laboralOcupacion',fields.laboralOcupacion,'Ocupación del titular; el formulario adapta los datos laborales');
   for(const id of ids){
     if(id==='laboralOcupacion'||!(id in fields))continue;
     const l=p.locator('#'+id);
     if(!(await l.isVisible())||!(await l.isEnabled())||await l.evaluate(x=>x.readOnly))continue;
     if((id==='paquete'||id==='descripcionVenta') && (await l.inputValue()).trim())continue;
     const label=await l.evaluate(x=>x.closest('label')?.childNodes[0]?.textContent?.trim()||x.id);
     await fill(p,'#'+id,fields[id],label);
   }
 }
 async function crearDocumento(p,etiqueta){
   return Buffer.from(await p.evaluate(label=>{let c=document.createElement('canvas');c.width=960;c.height=620;let x=c.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,960,620);x.fillStyle='#17354f';x.font='bold 43px sans-serif';x.fillText('JARDINES DE JUAN PABLO',40,80);x.font='32px sans-serif';x.fillText(label,40,180);x.fillStyle='#b12b26';x.font='bold 62px sans-serif';x.fillText('MATERIAL ILUSTRATIVO',40,320);x.font='29px sans-serif';x.fillText('SIN VALIDEZ OFICIAL',40,450);return c.toDataURL('image/png').split(',')[1];},etiqueta),'base64');
 }
 async function adjuntar(p,id){
   const l=p.locator('#'+id+'Archivo');const label=l.locator('..');await nota(p,'Adjunta el archivo correspondiente: '+({docTitularFrente:'identificación del titular, frente',docTitularReverso:'identificación del titular, reverso',docSustitutoFrente:'identificación del sustituto, frente',docSustitutoReverso:'identificación del sustituto, reverso',docDomicilio:'comprobante de domicilio',docPago:'comprobante de pago'}[id]||id)+'.',180,true);
   const nombres={docTitularFrente:'Identificacion_Juan_Perez_frente',docTitularReverso:'Identificacion_Juan_Perez_reverso',docSustitutoFrente:'Identificacion_Ana_Perez_frente',docSustitutoReverso:'Identificacion_Ana_Perez_reverso',docDomicilio:'Comprobante_domicilio',docPago:'Comprobante_pago'};
   const payload={name:(nombres[id]||id)+'.png',mimeType:'image/png',buffer:await crearDocumento(p,(nombres[id]||id).replaceAll('_',' '))};
   await apuntar(p,label);
   const chooser=p.waitForEvent('filechooser',{timeout:5000});await label.click();await (await chooser).setFiles(payload);
   await p.waitForTimeout(220);await pausa(p);
 }
 async function documentos(ui,excepciones=false){
   const ids=['docTitularFrente','docTitularReverso','docDomicilio','docPago'];
   if(!ui)ids.splice(2,0,'docSustitutoFrente','docSustitutoReverso');
   for(const id of ids){
     if(excepciones&&id==='docTitularReverso')continue;
     await adjuntar(page,id);
   }
   if(excepciones){await next(page,true);assert.match(await page.locator('#formMessage').textContent(),/Reverso/i);await nota(page,'El sistema bloquea por identificación incompleta. Cargar el reverso faltante.',1100);await adjuntar(page,'docTitularReverso');}
 }
 async function draw(p,selector){
   const l=p.locator(selector);await apuntar(p,l);const b=await l.boundingBox();assert(b&&b.width>60&&b.height>40);
   const width=Math.min(b.width-30,220);await p.mouse.move(b.x+12,b.y+b.height/2,{steps:8});await p.mouse.down();
   for(let i=0;i<=40;i++)await p.mouse.move(b.x+12+width*i/40,b.y+b.height/2+Math.sin(i/2)*Math.min(b.height/3,28));
   await p.mouse.up();await p.waitForTimeout(280);await pausa(p);
 }
 async function corrida(excepciones=false){
   const popupPromise=page.waitForEvent('popup',{timeout:20000});
   await click(page,'#btnAbrirFinanciamiento','Calcular financiamiento: abrir la herramienta oficial');
   const p=await popupPromise;await p.waitForLoadState('domcontentloaded');await p.locator('#btnCalcular').waitFor({state:'visible',timeout:20000});await p.waitForTimeout(700);
   await nota(p,'Financiamiento: precio y enganche se reciben de la solicitud.',800);
   assert.equal(Number(await p.locator('#total').inputValue()),100000);assert.equal(Number(await p.locator('#engancheMonto').inputValue()),20000);
   await fill(p,'#tasaAnual','12','Tasa ilustrativa, no política comercial');
   await fill(p,'#meses','24','Plazo: 24 mensualidades');
   await fill(p,'#primerPago','2027-01-15','Primer vencimiento de ejemplo');
   if(await p.locator('#pagosAnuales').count()){
     await fill(p,'#pagosAnuales','1','Una anualidad');
     await fill(p,'#importeAnualidad','5000','Importe anualidad ilustrativo');
     await fill(p,'#fechaPrimerAnualidad','2028-01-15','Fecha de la anualidad');
   }
   await click(p,'#btnCalcular','Calcular corrida y revisar resumen');
   await p.locator('#btnAplicarSolicitud').waitFor({state:'visible',timeout:10000});
   await click(p,'#btnAplicarSolicitud','Aplicar a Solicitud de Venta');
   await page.waitForFunction(()=>window.solicitudFinanciamientoIntegracion?.estaVigente(),{},{timeout:30000});
   await p.waitForTimeout(700);await nota(page,'Corrida aplicada. Revisar precio de lista y valor total con intereses.',500);
   const total=await page.locator('#precioTotal').inputValue(),pay=await page.locator('#totalPagar').inputValue(),eng=await page.locator('#enganche').inputValue();
   assert.equal(Number(total),100000);assert(Number(pay)>80000);assert.equal(Number(eng),20000);
   assert.match(await page.locator('#financiamientoIntegracionSummary').textContent(),/Valor total con intereses/);
   await page.bringToFront();await page.locator('#financiamientoIntegracionSummary').scrollIntoViewIfNeeded();await page.waitForTimeout(1000);
   if(excepciones){
     await fill(page,'#enganche','21000','Modificar el enganche después de aplicar la corrida');
     assert.equal(await page.evaluate(()=>window.solicitudFinanciamientoIntegracion.estaVigente()),false);
     await nota(page,'Corrida invalidada. Debe recalcularse antes de enviar. No editar importes calculados.',1500);
   }
 }
 async function aprobarYConsultar(p){
   checkState('PENDIENTE VOBO');await nota(p,'PENDIENTE VOBO: el vendedor ya envió el expediente. Comercial revisará.',1000);
   const r=await ok('vobo.php?etapa=comercial',{accion:'aprobar',folio},'comercial');assert.equal(r.estatus,'PENDIENTE COBRANZA');checkState('PENDIENTE COBRANZA');
   await nota(p,'Cuando Comercial aprueba, la solicitud pasa a revisión de Cobranza.',1000);
   const c=await ok('vobo.php?etapa=cobranza',{accion:'aprobar',folio},'cobranza');assert.equal(c.estatus,'APROBADA');checkState('APROBADA');
   await nota(p,'Cuando Cobranza aprueba, consulta el folio en Mis solicitudes.',1000);
   await p.goto(base+'/solicitud-venta/inicio/');await p.locator('[data-view="aprobadas"]').waitFor({state:'visible',timeout:12000});
   await click(p,'[data-view="aprobadas"]','Solicitudes aprobadas');
   await p.waitForTimeout(1200);assert.match(await p.locator('#requestsList').textContent(),new RegExp(folio));
   await nota(p,'Verifica el folio, los componentes y el estatus APROBADA.',1400);
 }
 async function firmaClienteRemota(){
   const url=await page.locator('#firmaRemotaUrl').inputValue();assert(url.includes('token='));const token=tokenOf({firmaUrl:url});
   const p=await ctx.newPage();await p.goto(base+'/firma/?token='+encodeURIComponent(token));
   await p.locator('#signatureContent').waitFor({state:'visible',timeout:15000});
   await nota(p,'Vista del titular: revisar la solicitud antes de aceptar y firmar.',700);
   await click(p,'#consentimiento','El titular lee y acepta Aviso de Privacidad');
   await click(p,'#aceptaCondicionesEnganche','El titular lee y acepta condiciones del enganche');
   await nota(p,'El titular firma dentro del recuadro.',300);await draw(p,'#firmaCanvas');
   const respuestaFirma=p.waitForResponse(r=>r.url().includes('/firma-remota-publica.php')&&r.request().method()==='POST'&&r.request().postDataJSON()?.accion==='firmar',{timeout:45000});
   await click(p,'#btnFirmar','Enviar firma del cliente');
   const firmado=await (await respuestaFirma).json();assert(firmado.ok,JSON.stringify(firmado));assert.equal(firmado.pdfPreliminar?.generado,true,JSON.stringify(firmado.pdfPreliminar));
   await p.locator('#signedPanel').waitFor({state:'visible',timeout:45000});
   checkState('PENDIENTE VOBO');authCheck();await nota(p,'Firma recibida. Ya pasa a revisión comercial.',1100);await p.close();await page.bringToFront();
 }
 async function recorrido(tipo,options={}){
   const ui=tipo==='ui',pack=tipo==='paquete',nicho=tipo==='nicho',credito=pack||options.credito;
   const price=ui?22480:pack?100000:nicho?35000:60000;
   await abrir();await componente(1,nicho?'NICHO':'SERVICIO',ui?'USO INMEDIATO':'PREVISION',pack?60000:price,ui);
   if(pack){await click(page,'#btnAgregarComponente','Agregar el lote dentro de la misma solicitud');await componente(2,'LOTE','PREVISION',40000);}
   await next(page);
   let visited=[];
   for(let n=0;n<20;n++){
     const step=await title(page);visited.push(step);await nota(page,'Sección: '+step,250);
     if(/Resumen de la solicitud/.test(step))break;
     if(/Importe y Forma/.test(step)){
       await fill(page,'#formaPago',credito?'CREDITO':'CONTADO','Forma de pago');
       await fill(page,'#precioTotal',price,'Precio total autorizado del ejemplo');
       await fill(page,'#enganche',credito?20000:price,credito?'Enganche':'Contado: pago inicial por el total');
       await fill(page,'#metodoPago','TRANSFERENCIA','Método de pago');
       if(credito){await corrida(options.finExcepcion);if(options.finExcepcion)return;await click(page,'#conformidadFinanciamiento','Conformidad de las condiciones de financiamiento');}
       const comp=await page.evaluate(()=>window.solicitudVentaComponentesObtener());assert.equal(comp.length,pack?2:1);assert.equal(comp.reduce((s,c)=>s+Number(c.montoComponente),0),price);
       if(pack)assert.deepEqual(comp.map(c=>Number(c.montoComponente)),[60000,40000]);
     }else if(/Documentación/.test(step)){
       await documentos(ui,options.docExcepcion);
       if(ui){
         // Regla de negocio: uso inmediato no debe pedir identidad de un sustituto inexistente.
         assert.equal(await page.locator('#sustitutoSection').evaluate(s=>s.hidden),true);
         const valida=await page.evaluate(()=>window.solicitudVentaDocumentosDobles.validar());
         if(!valida){await next(page,true);await nota(page,'INCIDENCIA: UI exige identificación de titular sustituto. No adjuntar una identificación inventada. Se detiene la certificación.',2000);throw Error('PRODUCTO: Uso inmediato sin titular sustituto bloqueado por validación de documentos: '+await page.locator('#formMessage').textContent());}
       }
     }else if(/Firmas/.test(step)){
       await fill(page,'#modalidadFirma',pack?'REMOTA':'PRESENCIAL','Modalidad de firma');
       if(!pack){
         await click(page,'#consentimientoPrivacidadPresencial','El cliente acepta Aviso de Privacidad');
         if(options.firmaExcepcion){await nota(page,'Intentar firmar antes de aceptar las condiciones del enganche',200,true);await draw(page,'#firmaCliente');assert.match(await page.locator('#formMessage').textContent(),/enganche/i);await nota(page,'No puede firmar antes de aceptar las condiciones del enganche.',1000);}
         await click(page,'#aceptaCondicionesEnganche','El cliente acepta condiciones del enganche');
         await nota(page,'Firma del cliente; el vendedor autoriza con su sesión, no dibuja su firma.',300);await draw(page,'#firmaCliente');
       }
     }else{
       if(options.idExcepcion&&/Información del cliente/.test(step)){
         await seccionDatos(page,{clienteRfc:''});await next(page,true);
         assert.match(await page.locator('#clienteNumeroId').evaluate(x=>x.validationMessage),/identificador/);
         await nota(page,'Debe proporcionar al menos un ID, RFC o CURP. No se requieren los tres.',1000);
         await fill(page,'#clienteRfc',datos.clienteRfc,'Captura el RFC del titular; basta uno de los identificadores.');
       }else if(options.idExcepcion&&/Información Laboral/i.test(step))await seccionDatos(page,{laboralOcupacion:'HOGAR'});
       else await seccionDatos(page);
     }
     await next(page);
   }
   assert(visited.some(x=>/Resumen de la solicitud/.test(x)),JSON.stringify(visited));
   await nota(page,'Resumen final: confirmar componentes, titular, pago, documentos y firma.',650);
   await page.locator('#wizardSummary').scrollIntoViewIfNeeded();await page.waitForTimeout(600);
   await click(page,'#btnSaveDraft','Guardar borrador y comprobar folio');
   await page.waitForFunction(()=>!window.__solicitudGuardandoExpediente&&!window.__solicitudGuardadoCompletoEnCurso&&!document.getElementById('btnSaveDraft')?.disabled&&document.querySelector('.folio-box strong')?.textContent?.match(/^SV-\d{4}-\d{6}$/)&&window.__solicitudComponentesUltimaSincronizacionOk===true,{},{timeout:30000});
   assert.match(await page.locator('#formMessage').textContent(),/archivos guardados correctamente/);
   const saved=read();assert.equal(Object.keys(saved.items).length,pack?2:1);assert.equal(saved.items['1'].fields.field_63,price);
   assert.equal(await page.evaluate(()=>borradorActual.revision),saved.items['1'].eTag,'La version local debe coincidir tras guardar los archivos');
   assert(saved.files[folio]&&Object.keys(saved.files[folio]).some(k=>k.startsWith('ID_TITULAR_')),'No se cargaron los documentos');
   await nota(page,'Borrador, componentes y documentos guardados; versión de registro comprobada.',700);
   await click(page,'#btnValidate',pack?'Enviar a firma remota':'Validar solicitud y enviar a Vo.Bo.');
   const objetivo=pack?'PENDIENTE FIRMA':'PENDIENTE VOBO';
   try{await page.waitForFunction(x=>document.querySelector('.status-pill')?.textContent?.includes(x),objetivo,{timeout:30000});}
   catch(e){throw Error('No se alcanzo '+objetivo+' | '+await page.locator('#formMessage').textContent()+' | '+e.message);}
   checkState(objetivo);authCheck();
   if(pack)await firmaClienteRemota();
   const preliminar=read().files[folio]?.['SOLICITUD_PRELIMINAR_'+folio+'.pdf'];
   assert(preliminar,'El expediente no contiene PDF preliminar');
   assert.equal(Buffer.from(preliminar,'base64').subarray(0,5).toString(),'%PDF-');
   await nota(page,'PDF preliminar generado y comprobado en el expediente.',600);
   await aprobarYConsultar(page);
 }
 async function excepcionesComponentes(){
   await abrir();await componente(1,'SERVICIO','PREVISION',60000);
   await click(page,'#btnAgregarComponente','Agregar segundo componente');
   await componente(2,'LOTE','PREVISION',40000);
   await fill(page,'#distribucionTipoUI','MANUAL_PROMOCION','Distribución manual de promoción');
   await fill(page,'#promocionNombreUI','PROMOCION FAMILIAR','Nombre de la promoción');
   await fill(page,'.component-card:nth-child(1) .component-amount',60000,'Importe asignado al servicio');
   await fill(page,'.component-card:nth-child(2) .component-amount',40000,'Importe asignado al lote');
   const r=await page.evaluate(()=>window.solicitudVentaComponentesValidar());assert(!r.ok&&/suma/.test(r.message),JSON.stringify(r));
   await nota(page,'Todavía no coincide el total: la suma de asignaciones debe igualar el precio de venta del paso Importe.',1400);
   await fill(page,'#distribucionTipoUI','AUTOMATICA','Regresar a distribución automática');
   await nota(page,'En automático el sistema distribuye los importes al capturar el precio total. La diferencia debe ser cero.',1100);
   await click(page,'.component-card:nth-child(2) .component-remove','Eliminar el componente agregado por error');
   assert.equal(await page.locator('.component-card').count(),1);await nota(page,'Queda un solo componente. Siempre verificar antes de enviar.',1000);
   // Verificar alternativa de servicio UI con opción a cremación.
   await fill(page,'.component-card:nth-child(1) .component-operation','USO INMEDIATO','Caso excepcional: cambiar operación');
   await fill(page,'.component-card:nth-child(1) .ui-catalog-select','UI-VI-ATMETBA-6H','Catálogo: metal básico 6 horas');
   await fill(page,'.component-card:nth-child(1) .component-service-numero','9002','Captura el número de servicio');
   const clave=await page.locator('.component-card:nth-child(1) .component-service-clave').inputValue();
   if(!clave){await nota(page,'INCIDENCIA: el catálogo no genera clave para esta variante. No inventarla.',2000);throw Error('PRODUCTO: clave vacía para paquete UI metal básico');}
 }
 async function excepcionesRemotas(){
   fixture('SERVICIO','PREVISION','CONTADO');
   let token=await remoteStart();const p=page;
   await p.goto(base+'/firma/?token='+encodeURIComponent(token));
   await p.locator('#signatureContent').waitFor({state:'visible',timeout:10000});
   await nota(p,'El cliente abre su enlace de firma. Primero debe aceptar los consentimientos.',500);
   await click(p,'#btnFirmar','Intentar firmar sin aceptar privacidad');assert.match(await p.locator('#formMessage').textContent(),/Aviso de Privacidad/);
   await click(p,'#consentimiento','Aceptar privacidad');await click(p,'#btnFirmar','Intentar sin aceptar enganche');assert.match(await p.locator('#formMessage').textContent(),/condiciones del enganche/);
   await click(p,'#aceptaCondicionesEnganche','Aceptar condiciones del enganche');await click(p,'#btnFirmar','Intentar sin trazo de firma');assert.match(await p.locator('#formMessage').textContent(),/Firma dentro/);
   // Expiración y regeneración reales en el servidor de prueba.
   let s=read(),state=file(s,'_FIRMA_REMOTA.json');state.expiraUtc='2000-01-01T00:00:00Z';s.files[folio]['_FIRMA_REMOTA.json']=Buffer.from(JSON.stringify(state)).toString('base64');save(s);
   await p.reload();await p.waitForTimeout(1000);await no('firma-remota-publica.php',{accion:'cargar',token},'TOKEN_EXPIRED');await nota(p,'Enlace expirado: solicitar al vendedor un nuevo enlace.',1200);
   const regen=await ok('gestionar-firma-remota.php',{accion:'regenerar',folio});
   const nuevo=tokenOf(regen);assert.notEqual(nuevo,token);await no('firma-remota-publica.php',{accion:'cargar',token},'TOKEN_FORBIDDEN');
   await p.goto(base+'/firma/?token='+encodeURIComponent(nuevo));await p.locator('#signatureContent').waitFor({state:'visible'});
   await nota(p,'Enlace regenerado: el anterior queda invalidado.',900);
   await ok('gestionar-firma-remota.php',{accion:'cancelar',folio});
   const cancel=await post('firma-remota-publica.php',{accion:'cargar',token:nuevo});assert.equal(cancel.ok,false);
   await p.reload();await p.waitForTimeout(1000);await nota(p,'Enlace cancelado: no se puede firmar. Conservar la solicitud y generar otro enlace si corresponde.',1400);
 }
 async function excepcionesCorreccion(){
   fixture('SERVICIO','PREVISION','CONTADO');const token=await remoteStart();
   await page.goto(base+'/firma/?token='+encodeURIComponent(token));await page.locator('#signatureContent').waitFor({state:'visible'});
   await click(page,'#consentimiento','Consentimiento del titular');await click(page,'#aceptaCondicionesEnganche','Condiciones de enganche');await draw(page,'#firmaCanvas');await click(page,'#btnFirmar','Firmar');
   await page.locator('#signedPanel').waitFor({state:'visible'});checkState('PENDIENTE VOBO');
   await no('vobo.php?etapa=comercial',{accion:'aprobar',folio},'VOBO_FORBIDDEN','vendedor');
   await no('vobo.php?etapa=comercial',{accion:'correccion',folio,motivo:'no'},'CORRECTION_REASON_REQUIRED','comercial');
   await ok('vobo.php?etapa=comercial',{accion:'correccion',folio,motivo:'Revisar datos de contacto del titular'},'comercial');checkState('CORRECCION');
   await page.goto(base+'/solicitud-venta/inicio/');await page.locator('[data-view="pendientes"]').waitFor({state:'visible'});await page.waitForTimeout(1300);
   await nota(page,'Solicitud devuelta a CORRECCION: atender el motivo, no crear otro folio.',1200);
   await page.locator('.request-card').first().waitFor({state:'visible'});await click(page,'.request-card','Abrir folio para atender corrección');
   await page.waitForTimeout(2000);await nota(page,'Conservar el mismo folio y revisar el aviso de corrección antes de volver a enviar.',1300);
   assert.equal(read().items['1'].fields.Title,folio);
 }
 let result={escenario,commit:revision,ok:false,alcance:'Navegador real, código del portal y endpoints PHP reales; Microsoft Graph, sesión y correo simulados. No es una sesión de producción.'};
 try {
   if(escenario==='servicio'||escenario==='paquete'||escenario==='ui'||escenario==='nicho')await recorrido(escenario);
   else if(escenario==='excepciones-captura')await recorrido('servicio',{idExcepcion:true,docExcepcion:true,firmaExcepcion:true});
   else if(escenario==='excepciones-componentes')await excepcionesComponentes();
   else if(escenario==='excepciones-financiamiento')await recorrido('paquete',{finExcepcion:true});
   else if(escenario==='excepciones-enlace')await excepcionesRemotas();
   else if(escenario==='excepciones-correccion')await excepcionesCorreccion();
   else throw Error('Escenario desconocido');
   assert.equal(errores.length,0,errores.join('\n'));
   result.ok=true;await nota(page,'Fin del recorrido.',1200);
 }catch(e){
   result.error=String(e.stack||e);result.mensajeFormulario=await page.locator('#formMessage').first().textContent({timeout:1000}).catch(()=>null);console.error('FAIL RECORRIDO '+escenario+' '+result.error+' | FORM: '+result.mensajeFormulario);console.error('PHP:',phpLogs.slice(-14000));
   await nota(page,'PRUEBA DETENIDA · '+String(e.message||e).slice(0,250),1800).catch(()=>{});
   try{await page.screenshot({path:path.join(out,'incidencia.png')});}catch{}
 }
 result.pasos=log;result.instrucciones=instrucciones;result.erroresJavascript=errores;result.redExternaBloqueada=red;
 result.estadoFinal=Object.values(read().items||{}).map(x=>({tipo:x.fields.Tipo_Componente,operacion:x.fields.field_47,estatus:x.fields.field_1,importe:x.fields.Monto_Componente,folio:x.fields.Solicitud_Grupo}));
 const videos=paginas.map(p=>p.video()).filter(Boolean);await ctx.close();
 for(let i=0;i<videos.length;i++){
   const source=await videos[i].path();const name=(result.ok?'CERTIFICADO':'NO_CERTIFICADO')+'_'+escenario+'_'+String(i+1).padStart(2,'0')+'.mp4';
   const enc=require('node:child_process').spawnSync(process.env.SV_FFMPEG_BIN || 'ffmpeg',['-hide_banner','-loglevel','error','-y','-i',source,'-an','-c:v','libx264','-preset','veryfast','-crf','21','-pix_fmt','yuv420p','-movflags','+faststart',path.join(out,name)],{encoding:'utf8'});
   if(enc.status!==0){result.ok=false;result.error=(result.error||'')+' FFmpeg: '+enc.stderr;fs.copyFileSync(source,path.join(out,name+'.webm'));}
 }
 fs.writeFileSync(path.join(out,'resultado.json'),JSON.stringify(result,null,2));
 console.log('RESULTADO_RECORRIDO '+JSON.stringify({escenario,ok:result.ok,error:result.error||'',pasos:log.length,estados:result.estadoFinal}));
 if(!result.ok)process.exitCode=1;
}
main().catch(e=>{console.error(e.stack||e);console.error('PHP local logs:',phpLogs);process.exitCode=1}).finally(async()=>{if(browser)await browser.close();if(server)server.kill();fs.rmSync(root,{recursive:true,force:true})});
