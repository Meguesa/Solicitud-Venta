'use strict';
const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),assert=require('node:assert/strict');
const {spawn}=require('node:child_process');
const {chromium}=require('playwright');
const root=fs.mkdtempSync(path.join(os.tmpdir(),'sv-qa-integral-'));
const doc=path.join(root,'web'), db=path.join(root,'fixture.json');
const api=path.join(doc,'api','solicitud-venta-qa');
const folio='SV-2026-000001',base='http://127.0.0.1:18742';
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
const save=s=>fs.writeFileSync(db,JSON.stringify(s));
const file=(s,n)=>JSON.parse(Buffer.from(s.files[folio][n],'base64').toString());
const wait=ms=>new Promise(r=>setTimeout(r,ms));
function fixture(tipo,operacion,pago,opts={}){
  const credito=pago==='CREDITO',enganche=credito?20000:100000;
  const main={Title:folio,field_1:'BORRADOR',field_2:'2026-11-30',Vendedor_Correo:'vendedor@example.invalid',Vendedor_Nombre:'Vendedor ficticio',Solicitud_Grupo:folio,Componente_Numero:1,Componente_Total:opts.multi?2:1,Es_Principal:true,Tipo_Componente:tipo,Tipo_Solicitud:tipo,field_47:operacion,field_48:tipo+' '+operacion,field_6:'RFC-FICTICIO',field_8:'CLIENTE QA',field_9:'FICTICIO',field_18:'APODACA',field_62:pago,field_63:100000,field_64:enganche,field_65:100000-enganche,field_69:'TRANSFERENCIA',field_76:credito?100000:null,field_82:credito?(opts.anual?102000:96000):null,field_81:opts.anual?2:0,field_78:credito?80000:0,field_66:24,field_67:4000,field_103:'PENDIENTE',field_102:'PENDIENTE',Precio_Base_Componente:opts.multi?60000:100000,Monto_Componente:opts.multi?60000:100000};
  // Reproducir SharePoint: los IDs no guardan relación con el consecutivo anual.
  const items={'73':{id:'73',fields:main}};
  if(opts.multi)items['74']={id:'74',fields:{...main,Title:folio+'-02',Componente_Numero:2,Es_Principal:false,Tipo_Componente:'NICHO',Tipo_Solicitud:'NICHO',Precio_Base_Componente:40000,Monto_Componente:40000}};
  // Metadatos de expedientes anteriores al índice. Se mantienen separados de los archivos generados durante cada caso.
  const docs04 = ['ID_TITULAR','ID_SUSTITUTO'].flatMap(tipo =>
    ['FRENTE','REVERSO'].map(lado => tipo+'_20261201_120000_aabbcc_'+tipo+'_'+lado+'.jpg'));
  docs04.push('COMPROBANTE_DOMICILIO_20261201_120000_aabbcc_doc.jpg','COMPROBANTE_PAGO_20261201_120000_aabbcc_doc.jpg');
  save({items,files:{},docs04});
}
async function post(endpoint,body,actor='vendedor'){
  const res=await fetch(base+'/api/solicitud-venta-qa/'+endpoint,{method:'POST',headers:{'Content-Type':'application/json','X-QA-Actor':actor},body:JSON.stringify(body)});
  const raw=await res.text();
  let data;try{data=JSON.parse(raw)}catch{throw Error(endpoint+' HTTP '+res.status+' '+raw.slice(0,500))}
  return {status:res.status,...data};
}
async function ok(endpoint,body,actor){let r=await post(endpoint,body,actor);assert.equal(r.ok,true,endpoint+' '+JSON.stringify(r));return r}
async function no(endpoint,body,code,actor){let r=await post(endpoint,body,actor);assert.equal(r.error,code,endpoint+' '+JSON.stringify(r));assert.equal(r.ok,false);return r}
async function upload(tipo,signature,{acepta=true,versionEnvio=version,actor='vendedor',mime='image/png',campoDocumento='',revision='',operacion04=''}={}) {
  const fd=new FormData();fd.append('folio',folio);fd.append('tipoDocumento',tipo);
  if(campoDocumento){
   fd.append('campoDocumento',campoDocumento);
   fd.append('revision',revision);
   fd.append('operacion04',operacion04);
 }
 fd.append('aceptaCondicionesEnganche',String(acepta));fd.append('condicionesEngancheVersion',versionEnvio);
  fd.append('archivo',new Blob([Buffer.from(signature.split(',')[1],'base64')],{type:mime}),'firma-qa.png');
  const res=await fetch(base+'/api/solicitud-venta-qa/archivos.php',{method:'POST',headers:{'X-QA-Actor':actor},body:fd});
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
  assert.equal(read().items['73'].fields.VoBo_Estatus,'APROBADO');
  assert.equal(read().items['73'].fields.Cobranza_Estatus,'APROBADO');
}
function checkState(status){for(const row of Object.values(read().items))assert.equal(row.fields.field_1,status)}
function authCheck(){const s=read(),a=file(s,'_AUTORIZACION_VENDEDOR.json');assert.equal(a.correo,'vendedor@example.invalid');assert.equal(a.folio,folio);assert.equal(a.usuarioId,'oid-vendedor');assert.match(a.documentoSha256,/^[a-f0-9]{64}$/);assert.equal(s.items['73'].fields.field_103,'FIRMADO');assert(!s.files[folio]['FIRMA_VENDEDOR.png'])}
function tokenOf(r){const u=new URL(r.firmaUrl);assert.equal(u.pathname,'/firma-qa/');return u.searchParams.get('token')}
async function remoteStart(){await ok('preparar-firma-remota.php',{folio});const r=await ok('iniciar-firma-remota.php',{folio,detalleSolicitud:[{titulo:'Cliente',campos:[{etiqueta:'Municipio',valor:'APODACA',tipo:'texto'}]}]});checkState('PENDIENTE FIRMA');authCheck();return tokenOf(r)}
async function signPage(token,opts={}){
 const ctx=await browser.newContext({viewport:opts.mobile?{width:390,height:844}:{width:1280,height:900},isMobile:!!opts.mobile,hasTouch:!!opts.mobile});
 // Bloqueo de red a cualquier destino fuera del servidor local de pruebas.
 await ctx.route('**/*',route=>route.request().url().startsWith(base+'/')?route.continue():route.abort());
 const page=await ctx.newPage();
 const errors=[];page.on('pageerror',e=>errors.push(e.stack||e.message));
 await page.goto(base+'/firma-qa/?token='+encodeURIComponent(token));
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
 assert.equal(e.version,version);assert.equal(e.metodo,'REMOTA');assert.equal(s.items['73'].fields.field_102,'FIRMADO');
 assert.equal(file(s,'_FIRMA_REMOTA.json').firmado,true);
 assert(s.files[folio]['_CONSENTIMIENTO_PRIVACIDAD.json']);
 const sig='data:image/png;base64,'+s.files[folio]['FIRMA_CLIENTE.png'];
 await no('firma-remota-publica.php',{accion:'firmar',token,consentimiento:true,firmaDataUrl:sig,aceptaCondicionesEnganche:true,condicionesEngancheVersion:version},'ALREADY_SIGNED');
 await ctx.close();return sig;
}
async function main(){
 fs.cpSync('_deploy_qa',doc,{recursive:true});
 // Solo modificar una copia temporal, fuera del directorio publicable.
 fs.copyFileSync('tests/qa/graph_simulado.php',path.join(api,'_common.php'));
 // El transporte documental también debe permanecer dentro de la simulación.
 const docsPath=path.join(api,'_documentos-expediente.php');
 const docsCode=fs.readFileSync(docsPath,'utf8');
 const transport=/function p04Raw\([^)]*\): array\s*\{/;
 assert(transport.test(docsCode),'Transporte documental ausente');
 fs.writeFileSync(docsPath,docsCode.replace(transport,m=>m+
    ' return qaDocumentosRaw($url,$method,$headers,$body);'));
 const hist=path.join(api,'historial-correcciones.php');let histCode=fs.readFileSync(hist,'utf8');
 const histSig='function svHistBytes(string $token,string $drive,string $id,int $max): string {';
 assert(histCode.includes(histSig));histCode=histCode.replace(histSig,histSig+' return qaHistBytes($token,$drive,$id,$max);');fs.writeFileSync(hist,histCode);
 fs.copyFileSync('tests/qa/notificaciones_correccion_simuladas.php',path.join(api,'notificaciones-flujo.php'));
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
 fs.writeFileSync(path.join(api,'autorizacion.php'),"<?php require_once __DIR__.'/_common.php'; function svSolicitudRequireAuthentication(): void {if(str_contains($_SERVER['REQUEST_URI']??'','cierre-operativo.php')&&session_status()!==PHP_SESSION_ACTIVE)session_start();} function svSolicitudUsuario(): array {$a=$_SERVER['HTTP_X_QA_ACTOR']??'vendedor'; return ['id'=>'oid-'.$a,'email'=>['impresion'=>'ventas.us@juanpablo.com.mx','sistemas'=>'sistemas@juanpablo.com.mx','gabriel'=>'gabriel.guerra@juanpablo.com.mx'][$a]??$a.'@example.invalid','name'=>'Usuario ficticio '.$a];} function svQaAllowedEmail(string $email): bool {return str_ends_with($email,'@example.invalid')||in_array($email,['ventas.us@juanpablo.com.mx','sistemas@juanpablo.com.mx','gabriel.guerra@juanpablo.com.mx'],true);} function svSolicitudEstaAutenticado(): bool {return ($_SERVER['HTTP_X_QA_ACTOR']??'vendedor')!=='sin-sesion';} function svSolicitudAuthorizationContext(): array {$a=$_SERVER['HTTP_X_QA_ACTOR']??'vendedor';$m=['comercial'=>['COORDINADOR'],'gerencia'=>['GERENCIA_COMERCIAL'],'cobranza'=>['COBRANZA'],'direccion'=>['DIRECCION'],'admin'=>['ADMINISTRADOR'],'asistente'=>['ASISTENTE_VENTAS'],'vendedor'=>['VENDEDOR']];return ['resolved'=>$a!=='sin-sesion'&&$a!=='sin-grupos','roles'=>$m[$a]??[]];} function svSolicitudCanVobo(): bool {return in_array(($_SERVER['HTTP_X_QA_ACTOR']??'vendedor'),['comercial','gerencia'],true);} function svSolicitudCanSeguimientoGerencial(): bool {return ($_SERVER['HTTP_X_QA_ACTOR']??'vendedor')==='gerencia';} function svSolicitudCanCobranzaVobo(): bool {return ($_SERVER['HTTP_X_QA_ACTOR']??'vendedor')==='cobranza';} function svSolicitudVoboRole(): string {return 'COMERCIAL';}");
 fixture('SERVICIO','PREVISION','CREDITO');
 server=spawn('php',['-S','127.0.0.1:18742','-t',doc],{env:{...process.env,QA_FIXTURE_JSON:db},stdio:['ignore','ignore','pipe']});
 server.stderr.on('data',x=>{phpLogs=(phpLogs+x).slice(-18000)});
 for(let i=0;i<50;i++){try{await fetch(base+'/firma-qa/index.html');break}catch{await wait(100)}}
 browser=await chromium.launch({headless:true});
 // Seguimiento: no concede permisos de decision y conserva folios aun al cambiar de etapa.
 await runCase('Gerencia: seguimiento de todos los estados, sin permisos de escritura adicionales',async()=>{
   const casos=[['BORRADOR','EN CAPTURA'],['PENDIENTE FIRMA','PENDIENTE FIRMA'],['PENDIENTE VOBO','VOBO COMERCIAL'],['PENDIENTE COBRANZA','VOBO COBRANZA'],['CORRECCION','EN CORRECCION'],['APROBADA','APROBADA'],['CANCELADA','CANCELADA']];
   for(const [estado,etapa] of casos){
     fixture('SERVICIO','PREVISION','CONTADO');
     const s=read();Object.assign(s.items['73'].fields,{field_1:estado,field_49:'CHURUBUSCO'});save(s);
     const antes=read(),r=await ok('vobo.php?etapa=comercial',{accion:'seguimiento'},'gerencia');
     assert.equal(r.solicitudes.length,1);assert.equal(r.solicitudes[0].etapa,etapa);assert.equal(r.solicitudes[0].folio,folio);
     assert(!Object.hasOwn(r.solicitudes[0],'cliente'));assert.deepEqual(read(),antes);
     if(estado==='PENDIENTE COBRANZA'){const a=await post('vobo.php?etapa=comercial',{accion:'aprobar',folio},'gerencia');assert.equal(a.ok,false);}
   }
   for(const actor of ['comercial','cobranza','vendedor','sin-sesion']){
     const r=await post('vobo.php?etapa=comercial',{accion:'seguimiento'},actor);assert.equal(r.ok,false);
   }
   fixture('LOTE','PREVISION','CONTADO',{multi:true});
   const s=read();s.items['74'].fields.field_1='APROBADA';save(s);
   const r=await ok('vobo.php?etapa=comercial',{accion:'seguimiento'},'gerencia');assert.equal(r.solicitudes[0].etapa,'REVISAR CONSISTENCIA');
 });
 // Consulta de aprobadas: página real de solo lectura, sin modificar ninguna fila ni archivo.
 await runCase('Ventas US: consultar aprobadas, descargar PDF por tipo y prueba CH aislada',async()=>{
   fixture('SERVICIO','PREVISION','CONTADO',{multi:true});
   const s=read();for(const item of Object.values(s.items))Object.assign(item.fields,{field_1:'APROBADA',VoBo_Estatus:'APROBADO',Cobranza_Estatus:'APROBADO',Cobranza_Fecha:'2026-12-15T02:30:00Z',field_49:'CHURUBUSCO'});
   s.items['74'].fields.Tipo_Componente='LOTE';s.items['74'].fields.Tipo_Solicitud='LOTE';
   s.files[folio]={['SOLICITUD_FINAL_'+folio+'.pdf']:Buffer.from('%PDF-1.4\nficticio').toString('base64'),'_FIRMA_REMOTA.json':Buffer.from('{"token":"ficticio"}').toString('base64'),'FIRMA_CLIENTE.png':Buffer.from('firma ficticia').toString('base64')};save(s);
   const before=read(),url=base+'/solicitud-venta-qa/inicio/expedientes-aprobados.php';
   const get=(query='',actor='impresion')=>fetch(url+query,{headers:{'X-QA-Actor':actor}});
   for(const actor of ['vendedor','asistente','otro','sin-grupos','sin-sesion'])assert([401,403].includes((await get('',actor)).status),'Rechazar '+actor);
   for(const actor of ['comercial','cobranza','gerencia','direccion','admin','sistemas','gabriel','impresion'])assert.equal((await get('',actor)).status,200,'Permitir '+actor);
   const list=await get();assert.equal(list.status,200);const listText=await list.text();assert(listText.includes(folio)&&listText.includes('Consultar')&&listText.includes('Churubusco Previsión'));
   const q='?folio='+folio;const detail=await get(q);assert.equal(detail.status,200);const html=await detail.text();
   assert(html.includes('CHURUBUSCO_PREVISION.pdf')&&html.includes('_02_LOTE.pdf')&&html.includes('Imprimir solo información'));
   assert(html.includes('Descargar prueba de alineación')&&!html.includes('_FIRMA_REMOTA.json')&&!html.includes('FIRMA_CLIENTE.png'));
   const link=q+'&accion=contrato&numero=1&tipo=CH_PREVISION';
   const official=await get(link);assert.equal(official.status,200);assert(official.headers.get('content-disposition').includes('CHURUBUSCO_PREVISION.pdf'));const pdf=await official.text();assert(pdf.startsWith('%PDF-')&&!pdf.includes('/PrintScaling /None'));
   const test=await get(link.replace('accion=contrato','accion=prueba'));assert.equal(test.status,200);assert(test.headers.get('content-disposition').includes('PRUEBA_ALINEACION_'));const testPdf=await test.text();assert(testPdf.startsWith('%PDF-')&&testPdf.includes('/PrintScaling /None')&&testPdf!==pdf);
   assert.equal((await get(link.replace('CH_PREVISION','AF_UI'))).status,404);
   assert.equal((await get(link,'vendedor')).status,403);
   const filePath=q+'&accion=archivo&archivo='+encodeURIComponent(folio+'--SOLICITUD_FINAL_'+folio+'.pdf');
   assert.equal((await get(filePath,'impresion')).status,403);
   const stored=await get(filePath,'cobranza');assert.equal(stored.status,200);assert((await stored.text()).startsWith('%PDF-'));
   assert.equal((await get(q+'&accion=archivo&archivo='+encodeURIComponent(folio+'--_FIRMA_REMOTA.json'),'direccion')).status,404);
   const supervisor=await get(q,'gabriel');assert((await supervisor.text()).includes('Documentos guardados del expediente'));
   assert(!html.includes('Documentos guardados del expediente')&&html.includes('Perfil de impresión'));
   const view=await get(link.replace('accion=contrato','accion=vista'),'impresion');assert.equal(view.status,200);
   const viewHtml=await view.text();assert(viewHtml.includes('class="sv-hoja-datos"')&&viewHtml.includes('Imprimir solo información')&&viewHtml.includes('accion=contrato')&&viewHtml.includes('fondo.php?tipo=CH_PREVISION')&&viewHtml.includes('>DICIEMBRE</text>')&&viewHtml.includes('>14</text>')&&viewHtml.includes('>2026</text>'));
   const calibrated=await get(link.replace('accion=contrato','accion=vista')+'&modo=prueba','comercial');assert.equal(calibrated.status,200);const calHtml=await calibrated.text();assert(calHtml.includes('accion=prueba')&&calHtml.includes('id="vista-CH_PREVISION-1-prueba" open'));
   const fondoUrl=base+'/solicitud-venta-qa/inicio/fondo.php';
   for(const actor of ['vendedor','asistente','sin-sesion'])assert([401,403].includes((await fetch(fondoUrl+'?tipo=CH_PREVISION&pagina=1',{headers:{'X-QA-Actor':actor}})).status));
   assert.equal((await fetch(fondoUrl+'?tipo=NO_EXISTE&pagina=1',{headers:{'X-QA-Actor':'impresion'}})).status,404);
   assert.equal((await fetch(fondoUrl+'?tipo=CH_PREVISION&pagina=99',{headers:{'X-QA-Actor':'impresion'}})).status,404);
   const inicioUrl=base+'/solicitud-venta-qa/inicio/index.php';
   for(const actor of ['vendedor','comercial','cobranza','direccion','gerencia','admin','sistemas','gabriel','impresion']){
     const m=await fetch(inicioUrl,{headers:{'X-QA-Actor':actor}});assert.equal(m.status,200);
     const mh=await m.text();assert(mh.includes('Nueva solicitud')&&mh.includes('Solicitudes pendientes')&&mh.includes('Solicitudes aprobadas'));
     assert.equal(mh.includes('href="./expedientes-aprobados.php"'),actor!=='vendedor');
   }
   assert.equal((await get(link.replace('accion=contrato','accion=vista'),'vendedor')).status,403);
   assert.deepEqual(read(),before);
   const pending=read();pending.items['74'].fields.field_1='PENDIENTE COBRANZA';save(pending);
   assert.equal((await get(link)).status,409);const pendingList=await get();assert(!(await pendingList.text()).includes(folio));
   save(before);const inconsistent=read();inconsistent.items['74'].fields.Cobranza_Estatus='CORRECCION';save(inconsistent);
   assert.equal((await get(link)).status,409);assert.deepEqual(read(),inconsistent);
 });
 // Cierre operativo: UI real, permisos, protección CSRF y persistencia en el principal.
 await runCase('Cierre: impresión y ProcaP por Ventas US/Cobranza, entrega por el vendedor',async()=>{
   fixture('SERVICIO','PREVISION','CONTADO',{multi:true});
   const s=read();for(const item of Object.values(s.items))Object.assign(item.fields,{field_1:'APROBADA',VoBo_Estatus:'APROBADO',Cobranza_Estatus:'APROBADO',Cobranza_Fecha:'2026-12-15T02:30:00Z',field_49:'CHURUBUSCO'});
   save(s);
   const url=base+'/solicitud-venta-qa/inicio/cierre-operativo.php';
   const open=async(actor)=>{
     const ctx=await browser.newContext({extraHTTPHeaders:{'X-QA-Actor':actor}});
     await ctx.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
     const p=await ctx.newPage();assert.equal((await p.goto(url+'?folio='+folio)).status(),200);return p;
   };
   const admin=await open('sistemas');
   await admin.getByRole('button',{name:'Activar almacenamiento de cierre'}).click();
   await admin.getByText('Almacenamiento de cierre activado.',{exact:true}).waitFor();
   assert.equal(read().cierreSchema,true);
   const before=read();
   const vendedor=await open('vendedor');assert.equal(await vendedor.locator('.cierre-card').count(),1);
   assert.equal(await vendedor.locator('.cierre-button').count(),0);
   const ajeno=await open('otro');assert.equal(await ajeno.locator('.cierre-card').count(),0);
   const comercial=await open('comercial');assert.equal(await comercial.locator('.cierre-button').count(),0);
   const ventas=await open('impresion');
   assert.equal(await ventas.locator('.cierre-button').count(),2);
   const csrfTest=await ventas.request.post(url,{form:{accion:'validar',folio,paso:'impreso',csrf:'incorrecto'}});
   assert.equal(csrfTest.status(),403);assert.deepEqual(read(),before);
   await ventas.getByRole('button',{name:'Confirmar impresión'}).click();
   await ventas.getByText('Validación registrada correctamente.',{exact:true}).waitFor();
   assert.equal(await ventas.locator('.cierre-step.done').count(),1);
   const cobranza=await open('cobranza');
   await cobranza.getByRole('button',{name:'Confirmar captura'}).click();
   await cobranza.getByText('Validación registrada correctamente.',{exact:true}).waitFor();
   assert.equal(await cobranza.locator('.cierre-step.done').count(),2);
   await vendedor.reload();await vendedor.getByRole('button',{name:'Confirmar entrega'}).click();
   await vendedor.getByText('CIERRE COMPLETO',{exact:true}).waitFor();
   const after=read(),stored=JSON.parse(after.items['73'].fields.Cierre_Operativo);
   assert.deepEqual(Object.keys(stored.pasos),['impreso','procap','entregado']);
   assert.equal(stored.pasos.impreso.correo,'ventas.us@juanpablo.com.mx');
   assert.equal(stored.pasos.procap.correo,'cobranza@example.invalid');
   assert.equal(stored.pasos.entregado.correo,'vendedor@example.invalid');
   assert.deepEqual(after.items['74'],before.items['74']);
   delete after.items['73'].fields.Cierre_Operativo;delete after.items['73'].eTag;
   assert.deepEqual(after,before);
 });
 // Regresion VoBo: la lectura usa los mismos importes que el PDF, sin editar expedientes.
 await runCase('VoBo Comercial y Cobranza: precio de lista y total real con intereses',async()=>{
   for(const etapa of ['comercial','cobranza']){
     for(const escenario of ['credito','anual','incompleto','contado','sin-enganche','msi','sin-tasa']){
       fixture('SERVICIO','PREVISION',escenario==='contado'?'CONTADO':'CREDITO');
       const s=read(),f=s.items['73'].fields;
       f.field_1=etapa==='comercial'?'PENDIENTE VOBO':'PENDIENTE COBRANZA';
       if(escenario!=='contado') Object.assign(f,{field_70:100000,field_77:0,field_79:12,field_80:'MENSUAL'});
       if(escenario==='anual')Object.assign(f,{field_76:105000,field_77:5000,field_81:2,field_82:101234.57});
       if(escenario==='incompleto')delete f.field_82;
       if(escenario==='msi')Object.assign(f,{field_79:0,field_82:80000});
       if(escenario==='sin-tasa')delete f.field_79;
       if(escenario==='sin-enganche')Object.assign(f,{field_64:0,field_82:116000});
       save(s);
       const antes=read(), endpoint='vobo.php?etapa='+etapa;
       const lista=await ok(endpoint,{accion:'listar'},etapa), detalle=await ok(endpoint,{accion:'detalle',folio},etapa);
       const esperado={credito:116000,anual:121234.57,incompleto:null,contado:100000,'sin-enganche':116000,msi:100000,'sin-tasa':116000}[escenario];
       const listaPrecio=escenario==='anual'?105000:escenario==='contado'?null:100000;
       const fila=lista.solicitudes.find(x=>x.folio===folio);
       assert(fila,'La solicitud de prueba debe aparecer en la bandeja');
       for(const x of [fila,detalle.resumen]){
         assert.equal(x.precioTotal,100000);assert.equal(x.precioLista,listaPrecio);assert.equal(x.valorTotalConIntereses,esperado);
         assert.equal(x.formaPagoPresentacion.includes('24 meses sin intereses'),escenario==='msi');
       }
       const campos=Object.fromEntries(detalle.detalle.map(x=>[x.etiqueta,x.valor]));
       if(escenario!=='contado'){
         assert.equal(campos.FINANCIAMIENTO_VALOR_TOTAL_CON_INTERESES,esperado===null?'No disponible':new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(esperado));
         assert(!Object.hasOwn(campos,'field_70'));
         assert.equal(campos.FINANCIAMIENTO_MODALIDAD.includes('24 meses sin intereses'),escenario==='msi');
         assert.equal(campos.FORMA_PAGO.includes('24 meses sin intereses'),escenario==='msi');
         assert.equal(campos.FINANCIAMIENTO_PRECIO_LISTA,listaPrecio===105000?'$105,000.00':'$100,000.00');
         assert.equal(campos.FINANCIAMIENTO_BONIFICACION,escenario==='anual'?'$5,000.00':'$0.00');
       }else{assert(!Object.hasOwn(campos,'FINANCIAMIENTO_VALOR_TOTAL_CON_INTERESES'));}
       assert.deepEqual(read(),antes,'Las consultas de VoBo no deben modificar los expedientes');
       // DOM del script de produccion con respuestas de la API ficticia, sin red externa.
       if(['credito','incompleto','contado','msi','sin-tasa'].includes(escenario)){
         const ctx=await browser.newContext();
         await ctx.route('**/*',async route=>{
           const req=route.request(),url=req.url();
           if(url===base+'/vobo-fixture')return route.fulfill({contentType:'text/html',body:'<!doctype html><html><body>'+['listPanel','detailPanel','requestsList','emptyState','message','listCount','detailFolio','detailClient','detailStatus','summaryGrid','componentsList','documentsList','detailFields'].map(id=>'<div id="'+id+'"></div>').join('')+'<script>window.SOLICITUD_VOBO_ETAPA='+JSON.stringify(etapa)+'</script></body></html>'});
           if(url===base+'/api/solicitud-venta/vobo.php'){
             const accion=req.postDataJSON().accion;
             return route.fulfill({contentType:'application/json',body:JSON.stringify(accion==='listar'?lista:detalle)});
           }
           return route.abort();
         });
         const page=await ctx.newPage();
         await page.goto(base+'/vobo-fixture');await page.addScriptTag({path:'vobo/vobo.js'});
         const card=page.locator('#requestsList button').first();
         await card.waitFor({state:'visible'});await card.click();
         await page.waitForFunction(f=>document.getElementById('detailFolio').textContent===f,folio);
         const summary=await page.locator('#summaryGrid').innerText();
         const bandeja=await card.textContent();
         for(const t of [summary,bandeja,await page.locator('#detailFields').innerText()])assert.equal(t.includes('24 meses sin intereses'),escenario==='msi');
         if(escenario==='contado'){
           assert(summary.includes('Precio total'));assert(!summary.includes('Valor total con intereses'));
         }else{
           for(const t of [summary,bandeja]){assert(t.includes('Precio de lista'));assert(t.includes('Valor total con intereses'));assert(t.includes(esperado===null?'No disponible':escenario==='msi'?'100,000.00':'116,000.00'));}
           const total=page.locator('#detailFields .detail-field').filter({has:page.getByText('Valor total con intereses',{exact:true})});
           assert.equal(await total.count(),1);
           assert.equal(await total.locator('strong').innerText(),esperado===null?'No disponible':escenario==='msi'?'$100,000.00':'$116,000.00');
         }
         await ctx.close();
       }
     }
   }
 });
 // Render real de la página de captura con sesión ficticia, sin llamadas externas.
 await runCase('Formulario real y corrida mensual/anual en DOM',async()=>{
 const ctx=await browser.newContext({viewport:{width:1280,height:900}});
 await ctx.route('**/*',route=>{
   const url=route.request().url();
   if(!url.startsWith(base+'/'))return route.abort();
   // No acceder a Graph desde el formulario en estas comprobaciones.
   if(url.includes('/api/'))return route.fulfill({status:200,contentType:'application/json',body:'{"ok":true,"items":[],"solicitudes":[]}'});
   return route.continue();
 });
 const page=await ctx.newPage();
 const jsErrors=[];page.on('pageerror',e=>jsErrors.push(e.stack||e.message));
 await page.goto(base+'/solicitud-venta-qa/');
 await page.locator('#firmasSection').waitFor({state:'attached',timeout:10000});
 await page.locator('#financiamientoIntegrado').waitFor({state:'attached',timeout:10000});
 await page.locator('#wizardHeader').waitFor({state:'attached',timeout:10000});
 await page.locator('#wizardNav').waitFor({state:'attached',timeout:10000});
 await page.locator('#modalidadFirma').waitFor({state:'attached',timeout:10000});
 await page.locator('#consentimientoPrivacidadPresencial').waitFor({state:'attached',timeout:10000});
 await page.waitForTimeout(3250);
 assert.equal(jsErrors.length,0,jsErrors.join('\n'));
 assert(await page.locator('#solicitudForm').evaluate(form => ['firmasSection','componentesSection','documentosSection'].every(id=>document.getElementById(id)?.parentElement===form)), 'Las secciones de captura deben seguir perteneciendo directamente al formulario.');
 for(const id of ['clienteCiudad','laboralCiudad','clienteDomicilioAnterior','clienteAntiguedadDomicilioAnterior','firmaVendedor'])assert.equal(await page.locator('#'+id).count(),0,id);
 assert.equal(await page.locator('#clienteMunicipio').count(),1);assert.equal(await page.locator('#laboralMunicipio').count(),1);
 assert.match(await page.locator('#autorizacionVendedorIdentidad').textContent(),/vendedor@example.invalid/);
 assert.equal(await page.locator('#btnVolverMisSolicitudes').count(),1);
 assert.equal(await page.locator('#btnRegresarInicioSolicitud').count(),0,'No duplicar navegación a Mis solicitudes');
 await page.evaluate(()=>{
   const put=(id,v)=>{document.getElementById(id).value=v};
   put('formaPago','CREDITO');put('precioTotal','100000');put('enganche','20000');
   for(const [id,v] of Object.entries({financiamientoIntegrado:'CALCULADO',financiamientoTotalBase:'100000',financiamientoEngancheBase:'20000',financiamientoPdfNombre:'CORRIDA_QA.pdf',financiamientoMesesBase:'24',financiamientoImporteMensualBase:'4000',financiamientoMontoFinanciarBase:'80000',financiamientoPrecioListaBase:'100000',financiamientoTotalPagarBase:'96000',financiamientoFechaBase:'2026-12-01',financiamientoTasaBase:'12',financiamientoPagosAnualesBase:'0'}))put(id,v);
   window.solicitudFinanciamientoIntegracion.actualizarEstado();
 });
 const summary=page.locator('#financiamientoIntegracionSummary');
 assert.match(await summary.textContent(),/Precio de lista/);assert.match(await summary.textContent(),/100,000/);assert.match(await summary.textContent(),/116,000/);
 await page.evaluate(()=>{document.getElementById('financiamientoTotalPagarBase').value='102000';document.getElementById('financiamientoPagosAnualesBase').value='2';document.getElementById('financiamientoImporteAnualidadBase').value='3000';window.solicitudFinanciamientoIntegracion.actualizarEstado()});
 assert.match(await summary.textContent(),/122,000/);assert.match(await summary.textContent(),/Anualidad/);
 assert.equal(jsErrors.length,0,jsErrors.join('\n'));
 });
 await runCase('Estabilidad: versión remota y distinción entre selección y documento confirmado',async()=>{
 const ctx=await browser.newContext({viewport:{width:1280,height:900}});
 await ctx.route('**/*',route=>{
   const url=route.request().url();
   if(!url.startsWith(base+'/'))return route.abort();
   if(url.includes('/api/'))return route.fulfill({status:200,contentType:'application/json',body:'{"ok":true,"items":[],"solicitudes":[]}'});
   return route.continue();
 });
 const page=await ctx.newPage();
 const jsErrors=[];page.on('pageerror',e=>jsErrors.push(e.message));
 await page.goto(base+'/solicitud-venta-qa/');
 await page.locator('#svEstadoCaptura').waitFor({state:'attached',timeout:15000});
 await page.locator('#docTitularFrenteArchivo').waitFor({state:'attached',timeout:10000});
 // Cabecera real autenticada: desktop, tablet y móviles angostos.
 assert.equal(await page.locator('.form-banner #svEstadoCaptura').count(),0,'El estado de guardado no debe ocupar la cabecera');
 assert.equal(await page.locator('#svEstadoCaptura').isVisible(),false,'No mostrar mensajes de autoguardado al iniciar');
 assert.equal(await page.getByText('Autoguardado disponible al completar los datos básicos.',{exact:true}).count(),0);
 const folioOriginal=await page.locator('.form-banner .folio-box strong').textContent();
 await page.locator('.form-banner .folio-box strong').evaluate(n=>n.textContent='SV-2026-000064');
 assert.equal(await page.locator('.form-banner-actions > #btnVolverMisSolicitudes').count(),1);
 assert.equal(await page.locator('.form-banner-actions > .folio-box').count(),1);
 for (const width of [1440,1280,1024,768,720,650,390,320]) {
   await page.setViewportSize({width,height:900});
   const rects=await page.locator('.form-banner').evaluate(el=>{
     const rect=n=>{const r=n.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,width:r.width,height:r.height}};
     const style=getComputedStyle(el),box=rect(el);
     return {box,copy:rect(el.querySelector('.form-banner-copy')),actions:rect(el.querySelector('.form-banner-actions')),back:rect(el.querySelector('#btnVolverMisSolicitudes')),folio:rect(el.querySelector('.folio-box')),right:box.right-parseFloat(style.borderRightWidth)-parseFloat(style.paddingRight)};
   });
   const {box,copy,actions,back,folio,right}=rects;
   assert(box.left>=-1&&box.right<=width+1,'Cabecera fuera del viewport '+width);
   for(const r of [copy,actions,back,folio])assert(r.width>0&&r.left>=box.left-1&&r.right<=box.right+1&&r.top>=box.top-1&&r.bottom<=box.bottom+1,'Elemento desbordado '+width+' '+JSON.stringify(rects));
   assert(Math.abs(folio.right-right)<2,'Folio no alineado a la derecha '+width);
   assert(back.height>=44,'Área táctil insuficiente '+width);
   assert(Math.abs(actions.right-right)<2,'Grupo de acciones no alineado a la derecha '+width);
   const gap=folio.left-back.right;
   assert(gap>=-1&&gap<=9,'Botón separado del folio '+width+' gap='+gap);
   assert(Math.abs((back.top+back.bottom)/2-(folio.top+folio.bottom)/2)<2,'Botón y folio en distintas filas '+width);
   if(width>720){
     assert(copy.right<=actions.left+1,'Texto y acciones superpuestos '+width);
   }else{
     assert(copy.bottom<=actions.top+1,'Grupo móvil superpuesto al texto '+width);
   }
 }
 await page.locator('.form-banner .folio-box strong').evaluate((n,v)=>n.textContent=v,folioOriginal);
 await page.setViewportSize({width:1280,height:900});
 const version=await page.evaluate(()=>window.SOLICITUD_VERSION);
 assert.match(version,/^[0-9a-f]{24}$/);
 const response=await page.evaluate(async()=>{const r=await fetch(location.pathname+'?sv_version=1',{cache:'no-store'});return {status:r.status,cache:r.headers.get('cache-control'),json:await r.json()}});
 assert.equal(response.status,200);
 assert.match(response.cache,/no-store/);
 assert.equal(response.json.version,version);
 const avisoVigente=page.locator('#svAvisoVersionVigente');
 assert.equal(await avisoVigente.getAttribute('data-version'),version);
 assert.equal(await avisoVigente.isVisible(),true,'Aviso a usuarios que abren por primera vez');
 const antesDeEntendido=page.url();
 await page.getByRole('button',{name:'Entendido',exact:true}).click();
 assert.equal(await avisoVigente.isVisible(),false);
 assert.equal(page.url(),antesDeEntendido,'Entendido no recarga la captura');
 const inicio=await ctx.newPage();
 const inicioResponse=await inicio.goto(base+'/solicitud-venta-qa/inicio/');
 assert.match(inicioResponse.headers()['cache-control'],/no-store/);
 assert.equal(await inicio.locator('#svAvisoVersionVigente').getAttribute('data-version'),version);
 assert.equal(await inicio.locator('#svAvisoVersionVigente').isVisible(),false,'Una confirmación por versión y entorno');
 assert.match(await inicio.locator('script[src*="inicio.js"]').getAttribute('src'),/\?v=[a-f0-9]{20}$/);
 await inicio.close();

 const assets=await page.locator('script[src],link[rel="stylesheet"][href]').evaluateAll(nodes=>nodes.map(n=>n.getAttribute('src')||n.getAttribute('href')).filter(s=>/^(?:[a-zA-Z0-9_-]+)\.(js|css)\?/.test(s)));
 assert(assets.length>10,'Faltan recursos versionados');
 assert(assets.every(s=>/\?v=[0-9a-f]{20}$/.test(s)),'Recursos propios sin hash de contenido');
 // Patch 03. Probar con un JPEG real sin alterar los campos del formulario.
 const foto03 = await page.evaluate(async () => {
   const preparar = window.solicitudVentaExtras.prepararAdjunto;
   const canvas = document.createElement('canvas');
   canvas.width = 2560;
   canvas.height = 1440;
   const ctx = canvas.getContext('2d');
   ctx.fillStyle = '#236485';
   ctx.fillRect(0, 0, canvas.width, canvas.height);
   const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.98));
   const foto = new File([blob, new Uint8Array(220000)], 'ID_TITULAR_FRENTE.jpeg', {type:'image/jpeg'});
   const salida = await preparar(foto, 'ID_TITULAR');
   const vista = await createImageBitmap(salida);
   const medidas = [vista.width, vista.height];
   vista.close();
   const pdf = new File([new Uint8Array(220000)], 'prueba.pdf', {type:'application/pdf'});
   const pequena = new File([blob], 'mini.jpg', {type:'image/jpeg'});
   return {
     medidas, nombre: salida.name, tipo: salida.type,
     ahorro: salida.size > 0 && salida.size < foto.size,
     repetida: await preparar(foto, 'ID_TITULAR') === salida,
     pdf: await preparar(pdf, 'COMPROBANTE_PAGO') === pdf,
     firma: await preparar(foto, 'FIRMA_CLIENTE') === foto,
     pequena: pequena.size < 200000 && await preparar(pequena, 'OTRO') === pequena
   };
 });
 assert.deepEqual(foto03, {
   medidas: [1920,1080], nombre:'ID_TITULAR_FRENTE.jpg', tipo:'image/jpeg',
   ahorro:true, repetida:true, pdf:true, firma:true, pequena:true
 });
 await page.locator('#docTitularFrenteArchivo').setInputFiles({name:'ficticio.png',mimeType:'image/png',buffer:Buffer.from('solo prueba; no es una identificación real')});
 const card=page.locator('[data-document-key="ID_TITULAR_FRENTE"]');
 assert.match(await card.locator('.file-status').textContent(),/pendiente de guardar/i);
 assert.equal(await page.evaluate(()=>window.solicitudVentaExtras.capturarEstadoExpediente().documentos.ID_TITULAR_FRENTE),false);
 await card.evaluate(n=>n.dataset.archivoCargado='1');
 assert.equal(await page.evaluate(()=>window.solicitudVentaExtras.capturarEstadoExpediente().documentos.ID_TITULAR_FRENTE),true);
 await page.route('**/*?sv_version=1',route=>route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({version:'f'.repeat(24)})}));
 await page.evaluate(()=>window.dispatchEvent(new Event('focus')));
 await page.getByRole('button',{name:'Actualizar herramienta'}).waitFor({state:'visible',timeout:10000});
 await page.evaluate(()=>{window.solicitudFinanciamientoIntegracion.ventanaAbierta=()=>true;});
 await page.getByRole('button',{name:'Actualizar herramienta'}).click();
 assert.match(await page.getByText('Termina el guardado y cierra Financiamiento antes de actualizar.').textContent(),/cierra Financiamiento/);
 assert.equal(await page.locator('#svEstadoCaptura').count(),1);
 assert.equal(jsErrors.length,0,jsErrors.join('\n'));
 });
 // Reproducir la entrada exacta que utiliza el menú de producción y revisar
 // el paso visible después de que todos los módulos asíncronos se estabilizan.
 for (const mobile of [false,true]) await runCase('Nueva solicitud: paso 1, campos incompletos y cambios de secciones / '+(mobile?'móvil':'escritorio'),async()=>{
 const ctx=await browser.newContext({viewport:mobile?{width:390,height:844}:{width:1280,height:900},isMobile:mobile,hasTouch:mobile});
 await ctx.route('**/*',route=>{
   const url=route.request().url();
   if(!url.startsWith(base+'/'))return route.abort();
   if(url.includes('/api/'))return route.fulfill({status:200,contentType:'application/json',body:'{"ok":true,"items":[],"solicitudes":[]}'});
   return route.continue();
 });
 const page=await ctx.newPage();
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(()=>localStorage.setItem('solicitudVentaQA:borradorActivo:v1:vendedor@example.invalid',JSON.stringify({folio:'SV-2026-000099',itemId:'99'})));
 await page.goto(base+'/solicitud-venta-qa/?nuevo=1');
 await page.locator('#wizardHeader').waitFor({state:'visible',timeout:15000});
 await page.waitForTimeout(3500);
 const comprobarPaso1=async()=>{
   assert.match(await page.locator('#wizardStepLabel').textContent(),/^Paso 1 de /);
   assert.equal((await page.locator('#wizardStepTitle').textContent()).trim(),'Componentes de la venta');
   assert(await page.locator('#componentesSection').isVisible());
   assert(await page.locator('#wizardBack').isDisabled());
   assert.equal(await page.locator('#solicitudForm > section.form-section:visible').count(),1);
   assert.equal(await page.locator('#solicitudForm > section.wizard-page-active').getAttribute('id'),'componentesSection');
   assert(await page.locator('#componentesSection').evaluate(s=>s.previousElementSibling?.id==='wizardHeader'),
     'config.js no debe mover Componentes por encima del encabezado del asistente');
   const headerBox=await page.locator('#wizardHeader').boundingBox();
   const stepBox=await page.locator('#componentesSection').boundingBox();
   assert(headerBox && stepBox && headerBox.y+headerBox.height<=stepBox.y+1,
     'El encabezado del paso debe quedar visualmente encima del contenido');
 };
 await comprobarPaso1();
 assert.equal((await page.locator('.folio-box strong').textContent()).trim(),'PENDIENTE');
 // El usuario no debe saltarse el paso por un intento de avanzar con datos vacíos.
 await page.locator('#wizardNext').click();
 await comprobarPaso1(); // El tipo de componente obligatorio está vacío.
 // Los cambios dinámicos de previsión/uso inmediato no deben cambiar de paso.
 await page.locator('#componentesSection .component-type').first().selectOption('SERVICIO');
 await page.locator('#componentesSection .component-operation').first().selectOption('USO INMEDIATO');
 await page.waitForTimeout(400);
 await comprobarPaso1();
 assert.equal(await page.locator('#sustitutoSection').evaluate(s=>s.hidden),true);
 await page.locator('#componentesSection .component-operation').first().selectOption('PREVISION');
 await page.waitForTimeout(400);
 await comprobarPaso1();
 assert.equal(await page.locator('#sustitutoSection').evaluate(s=>s.hidden),false);
 // Captura válida y navegación real, sin reemplazar el DOM del formulario.
 const component=page.locator('#componentesSection .component-card').first();
 await component.locator('.component-sucursal').selectOption('CHURUBUSCO');
 // La opcion a cremacion debe permitir urna en PREVISION, incluso al cambiar de servicio.
 const servicioTipo=component.locator('.component-service-type');
 const urna=component.locator('.component-service-urna');
 for(const [tipo,bloqueada] of [
   ['VELACION E INHUMACION',true],
   ['VELACION E INHUMACION (CON OPCION A CREMACION)',false],
   ['CREMACION DIRECTA',false],
   ['VELACION Y CREMACION',false],
   ['INHUMACION DIRECTA',true],
   ['VELACION E INHUMACION (CON OPCION A CREMACION)',false]
 ]){
   await servicioTipo.selectOption(tipo);
   assert.equal(await urna.isDisabled(),bloqueada,tipo);
   if(bloqueada)assert.equal(await urna.inputValue(),'NO APLICA',tipo);
   else{
     await urna.selectOption('URNA MARMOL');
     assert.equal(await urna.inputValue(),'URNA MARMOL',tipo);
   }
 }
 await component.locator('.component-service-ataud').selectOption('ATAUD MADERA BASICO');
 for(const valor of ['URNA INFANTIL','URNA ECOLOGICA','URNA MARMOL']){
   await urna.selectOption(valor);
   assert.equal(await page.evaluate(()=>window.solicitudVentaComponentesObtener()[0].servicioUrna),valor);
 }
 await component.locator('.component-service-duracion').selectOption('12 HORAS');
 await component.locator('.component-service-numero').fill('9001');
 await component.locator('.component-service-ataud').selectOption('ATAUD MADERA DE LUJO');
 assert.equal(await component.locator('.component-service-clave').inputValue(),'VI-ATMADLX-9001','Clave correcta de ataud de lujo');
 assert.equal(await page.evaluate(()=>window.solicitudVentaComponentesObtener()[0].servicioClave),'VI-ATMADLX-9001');
 await component.locator('.component-base').fill('60000');
 await page.locator('#wizardNext').click();
 assert.match(await page.locator('#wizardStepLabel').textContent(),/^Paso 2 de /);
 assert.equal((await page.locator('#wizardStepTitle').textContent()).trim(),'General');
 await page.locator('#wizardBack').click();
 await comprobarPaso1();
 assert.equal(await component.locator('.component-service-numero').inputValue(),'9001');
 assert.equal(Number(await component.locator('.component-base').inputValue()),60000);
 assert.equal(await urna.inputValue(),'URNA MARMOL','La urna elegida se conserva al regresar al paso 1');
 assert.equal(errors.length,0,errors.join('\n'));
 await ctx.close();
 });
 // PNG de prueba autónomo: las pruebas presenciales y negativas no dependen de que
 // la firma remota anterior termine. Nunca se utiliza una firma de un cliente real.
 const sigPage=await browser.newPage();
 const firma=await sigPage.evaluate(()=>{const c=document.createElement('canvas');c.width=640;c.height=210;const x=c.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,640,210);x.strokeStyle='#111';x.lineWidth=3;x.beginPath();x.moveTo(25,90);for(let i=1;i<140;i++)x.lineTo(25+i*4,90+Math.sin(i/6)*45+Math.cos(i/3)*12);x.stroke();return c.toDataURL('image/png');});
 await sigPage.close();assert(Buffer.from(firma.split(',')[1],'base64').length>500);
 await runCase('Folio anual 000001 con ID real 73, registro ajeno ID 1 y adjuntos',async()=>{
   fixture('SERVICIO','PREVISION','CONTADO');
   const s=read();s.items['1']={id:'1',fields:{...s.items['73'].fields,Title:'SV-2025-000001',Solicitud_Grupo:'SV-2025-000001',Vendedor_Correo:'otro@example.invalid'}};save(s);
   const original=JSON.stringify(s.items['1']);
   const componente={tipoSolicitud:'SERVICIO',tipoOperacion:'PREVISION',servicioTipo:'VELACION Y CREMACION',servicioAtaud:'ATAUD MADERA BASICO',servicioUrna:'URNA MARMOL',servicioDuracion:'12 HORAS',servicioNumero:'9001',servicioClave:'VC-ATMADBA-9001',precioBaseComponente:100000,montoComponente:100000,sucursal:'CHURUBUSCO'};
   const synced=await ok('componentes.php',{folio,itemId:'1',componentes:[componente],distribucionTipo:'AUTOMATICA'});
   assert.equal(synced.registros[0].itemId,'73');
   await ok('servicios.php',{folio,componentes:[componente],registros:synced.registros});
   await ok('sucursales-componentes.php',{accion:'guardar',folio,componentes:[componente]});
   // Primera carga del frente. El ID del registro se debe resolver por folio.
   const before=read();
   before.docs04=before.docs04.filter(n=>!n.endsWith('ID_TITULAR_FRENTE.jpg'));
   save(before);
   const revision=before.items['73'].eTag ?? 'fixture-revision-73';
   const operacion04=require('node:crypto').randomBytes(16).toString('hex');
   const cargada=await upload('ID_TITULAR',firma,{campoDocumento:'ID_TITULAR_FRENTE',revision,operacion04});
   assert.equal(cargada.ok,true,JSON.stringify(cargada));
   assert.equal(cargada.estadoCarga,'GUARDADO');
   assert.equal(cargada.operacion04,operacion04);
   const after=read();
   assert.equal(after.drive04[cargada.archivo.id].parentReference.id,'folder-fixture');
   assert.equal(after.bytes04[cargada.archivo.id],firma.split(',')[1]);
   assert.equal(cargada.revision,after.items['73'].eTag);
   assert.notEqual(cargada.revision,revision);
   assert.equal(read().items['73'].fields.field_49,'CHURUBUSCO');
   assert.equal(JSON.stringify(read().items['1']),original,'No tocar el item que coincide con el sufijo del folio');
   const ajeno=await post('componentes.php',{folio,componentes:[componente]},'otro');assert.equal(ajeno.ok,false);
   assert.equal(JSON.stringify(read().items['1']),original);
 });
 // Guardado real del componente contra Graph ficticio: nunca convertir la opcion a cremacion a NO APLICA.
 await runCase('Urna: conservar seleccion con opcion a cremacion y normalizar solo inhumacion exclusiva',async()=>{
   for(const operacion of ['PREVISION','USO INMEDIATO']){
     for(const [tipo,urnaEsperada] of [
       ['VELACION E INHUMACION','NO APLICA'],
       ['VELACION E INHUMACION (CON OPCION A CREMACION)','URNA ECOLOGICA'],
       ['VELACION Y CREMACION','URNA ECOLOGICA'],
       ['CREMACION DIRECTA','URNA ECOLOGICA'],
       ['INHUMACION DIRECTA','NO APLICA']
     ]){
       fixture('SERVICIO',operacion,'CONTADO');
       const componente={tipoSolicitud:'SERVICIO',tipoOperacion:operacion,servicioTipo:tipo,servicioAtaud:'ATAUD MADERA BASICO',servicioUrna:'URNA ECOLOGICA',servicioDuracion:'12 HORAS',servicioNumero:'9001',precioBaseComponente:100000,montoComponente:100000,sucursal:'CHURUBUSCO'};
       const synced=await ok('componentes.php',{folio,itemId:'73',componentes:[componente],distribucionTipo:'AUTOMATICA'});
       await ok('servicios.php',{folio,componentes:[componente],registros:synced.registros});
       const fields=read().items['73'].fields;
       assert.equal(fields.field_54,urnaEsperada,operacion+' / '+tipo);
       assert.equal(fields.field_52,tipo);
       if(tipo==='VELACION E INHUMACION (CON OPCION A CREMACION)')assert.equal(fields.field_4,'VI-ATMADBA-9001','La clave de ProcaP no cambia');
     }
   }
 });
 await runCase('Ataud de lujo: clave ATMADLX en ambos endpoints, prevision y UI',async()=>{
   for(const operacion of ['PREVISION','USO INMEDIATO']){
     fixture('SERVICIO',operacion,'CONTADO');
     const componente={tipoSolicitud:'SERVICIO',tipoOperacion:operacion,servicioTipo:'VELACION E INHUMACION (CON OPCION A CREMACION)',servicioAtaud:'ATAUD MADERA DE LUJO',servicioUrna:'URNA MARMOL',servicioDuracion:'24 HORAS',servicioNumero:'9001',precioBaseComponente:100000,montoComponente:100000,sucursal:'CHURUBUSCO'};
     const synced=await ok('componentes.php',{folio,itemId:'73',componentes:[componente],distribucionTipo:'AUTOMATICA'});
     assert.equal(read().items['73'].fields.field_4,'VI-ATMADLX-9001');
     await ok('servicios.php',{folio,componentes:[componente],registros:synced.registros});
     assert.equal(read().items['73'].fields.field_4,'VI-ATMADLX-9001');
   }
 });
 await runCase('04: impedir firma remota si falta reverso del titular',async()=>{
   fixture('SERVICIO','PREVISION','CONTADO');
   const missing=read();
   missing.docs04=missing.docs04.filter(n=>!n.endsWith('ID_TITULAR_REVERSO.jpg'));
   save(missing);
   const result=await no('preparar-firma-remota.php',{folio},'QA04_REQUIRED');
   assert.match(result.message,/ID_TITULAR_REVERSO/);
   assert.deepEqual(read(),missing);
 });
 // 3 tipos x 2 operaciones x 2 pagos: endpoint real de inicio y pantalla real de firma.
 for(const tipo of ['SERVICIO','LOTE','NICHO'])for(const operacion of ['PREVISION','USO INMEDIATO'])for(const pago of ['CONTADO','CREDITO']){
   const credito=pago==='CREDITO',anual=credito&&tipo==='NICHO',multi=tipo==='LOTE';
   await runCase('Firma remota real + API + Graph simulado: '+tipo+' / '+operacion+' / '+pago+(multi?' / múltiple':'')+(anual?' / anualidades':''),async()=>{
     fixture(tipo,operacion,pago,{anual,multi});
     const token=await remoteStart();
     const snap=await ok('firma-remota-publica.php',{accion:'cargar',token});
     assert.equal(snap.snapshot.componentes.length,multi?2:1);assert.equal(snap.snapshot.venta.valorTotalConIntereses,credito?(anual?122000:116000):100000);
     await signPage(token,{credito,anual,mobile:operacion==='USO INMEDIATO'});
     const pdf=read().files[folio]?.['SOLICITUD_PRELIMINAR_'+folio+'.pdf'];
     assert(pdf,'La firma remota no genero el PDF preliminar');
     assert(Buffer.from(pdf,'base64').subarray(0,5).toString()==='%PDF-','PDF preliminar remoto invalido');
     await approveWorkflow();
   });
 }
 // API real: errores de autorización, vínculo, expiración, versión y evidencia.
 await runCase('Rechazar vendedor ajeno y sesión ausente',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');await no('iniciar-firma-remota.php',{folio},'DRAFT_FORBIDDEN','otro');await no('iniciar-firma-remota.php',{folio},'SESSION_REQUIRED','sin-sesion');checkState('BORRADOR');
 });
 await runCase('Rechazar grupo incompleto',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO',{multi:true});let s=read();delete s.items['74'];save(s);await no('iniciar-firma-remota.php',{folio},'COMPONENT_COUNT_MISMATCH');checkState('BORRADOR');
 });
 await runCase('Rechazar token incorrecto',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');await remoteStart();await no('firma-remota-publica.php',{accion:'cargar',token:folio+'.'+'0'.repeat(64)},'TOKEN_FORBIDDEN');
 });
 const signed=(token)=>({accion:'firmar',token,consentimiento:true,firmaDataUrl:firma,aceptaCondicionesEnganche:true,condicionesEngancheVersion:version});
 await runCase('Rechazo backend de cláusula no aceptada o versión anterior',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');const token=await remoteStart();
   await no('firma-remota-publica.php',{...signed(token),aceptaCondicionesEnganche:false},'ENGANCHE_CONSENT_REQUIRED');await no('firma-remota-publica.php',{...signed(token),condicionesEngancheVersion:'anterior'},'ENGANCHE_CONSENT_REQUIRED');checkState('PENDIENTE FIRMA');
 });
 await runCase('Rechazo de evidencia de vendedor ausente',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');const token=await remoteStart();const s=read();delete s.files[folio]['_AUTORIZACION_VENDEDOR.json'];save(s);await no('firma-remota-publica.php',signed(token),'SELLER_SIGNATURE_REQUIRED');checkState('PENDIENTE FIRMA');
 });
 await runCase('Rechazar enlace expirado',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');const token=await remoteStart();const s=read();const state=file(s,'_FIRMA_REMOTA.json');state.expiraUtc='2000-01-01T00:00:00Z';s.files[folio]['_FIRMA_REMOTA.json']=Buffer.from(JSON.stringify(state)).toString('base64');save(s);await no('firma-remota-publica.php',{accion:'cargar',token},'TOKEN_EXPIRED');
 });
 await runCase('Rechazar snapshot alterado',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');const token=await remoteStart();const s=read();const state=file(s,'_FIRMA_REMOTA.json');state.snapshot.venta.precioTotal=1;s.files[folio]['_FIRMA_REMOTA.json']=Buffer.from(JSON.stringify(state)).toString('base64');save(s);await no('firma-remota-publica.php',{accion:'cargar',token},'SNAPSHOT_INVALID');
 });
 // Probar los controles antes de aceptar una firma presencial.
 await runCase('Carga presencial multipart: consentimiento, usuario y formato',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');
   assert.equal((await upload('FIRMA_CLIENTE',firma,{acepta:false})).error,'ENGANCHE_CONSENT_REQUIRED');
   assert.equal((await upload('FIRMA_CLIENTE',firma,{versionEnvio:'antigua'})).error,'ENGANCHE_CONSENT_REQUIRED');
   assert.equal((await upload('FIRMA_VENDEDOR',firma)).error,'SELLER_ELECTRONIC_AUTHORIZATION');
   const ajeno=await upload('FIRMA_CLIENTE',firma,{actor:'otro'});assert.equal(ajeno.ok,false);
   const pdfFalso='data:application/pdf;base64,'+Buffer.from('%PDF-1.4\n'+'0'.repeat(600)+'\n%%EOF').toString('base64');
   assert.equal((await upload('FIRMA_CLIENTE',pdfFalso,{mime:'application/pdf'})).error,'INVALID_SIGNATURE');
   assert.equal(read().items['73'].fields.field_102,'PENDIENTE');assert(!read().files[folio]);checkState('BORRADOR');
 });
 // 02B: Graph conserva una copia independiente de la corrida al guardar el borrador.
 function corridaQA(){
   const s=read(), f=s.items['73'].fields;
   Object.assign(f,{field_68:15,field_75:'2026-12-15',field_77:0,field_79:12,field_80:'MENSUAL'});
   const datos={formaPago:'CREDITO',financiamientoIntegrado:'CALCULADO',
     precioTotal:100000,enganche:20000,mensualidades:24,importeMensual:4000,diaPago:15,
     fechaPrimerVencimiento:'2026-12-15',precioLista:100000,bonificacion:0,montoFinanciar:80000,
     interesFinanciamiento:12,periodoPagos:'MENSUAL',pagosAnuales:0,totalPagar:96000};
   const controles=Object.fromEntries(Object.entries(datos).map(([k,valor])=>[k,{valor}]));
   const doc={version:2,folio,itemId:'73',usuario:'vendedor@example.invalid',estado:{controles}};
   s.files[folio]??={};
   s.files[folio]['_ESTADO_BORRADOR.json']=Buffer.from(JSON.stringify(doc)).toString('base64');
   save(s);
 }
 for(const caso of ['sin copia','enganche distinto','otro expediente','revision pendiente']){
   await runCase('02B: bloquear credito con '+caso,async()=>{
     fixture('SERVICIO','PREVISION','CREDITO');
     if(caso!=='sin copia'){
       corridaQA();
       const s=read(), nombre='_ESTADO_BORRADOR.json', doc=file(s,nombre);
       if(caso==='enganche distinto')s.items['73'].fields.field_64=21000;
       if(caso==='otro expediente')doc.itemId='900';
       if(caso==='revision pendiente')doc.estado.revision2D=true;
       s.files[folio][nombre]=Buffer.from(JSON.stringify(doc)).toString('base64');
       save(s);
     }
     const r=await no('validar.php',{folio},'FINANCE_INTEGRITY_PENDING');
     assert.equal(r.status,409);checkState('BORRADOR');
   });
 }
 await runCase('Rechazar firma marcada sin evidencia o con evidencia alterada',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');let s=read();s.items['73'].fields.field_102='FIRMADO';s.files[folio]={'FIRMA_CLIENTE.png':firma.split(',')[1]};save(s);corridaQA();
   await no('validar.php',{folio},'ENGANCHE_CONSENT_REQUIRED');checkState('BORRADOR');
   const uploadOk=await upload('FIRMA_CLIENTE',firma);assert.equal(uploadOk.ok,true,JSON.stringify(uploadOk));
   s=read();const e=file(s,'_CONDICIONES_ENGANCHE.json');e.texto+=' ALTERADO';s.files[folio]['_CONDICIONES_ENGANCHE.json']=Buffer.from(JSON.stringify(e)).toString('base64');save(s);
   await no('validar.php',{folio},'ENGANCHE_CONSENT_REQUIRED');checkState('BORRADOR');
 });
 // Presencial: probar carga multipart y validar.php reales con firma ficticia.
 for(const tipo of ['SERVICIO','LOTE','NICHO'])for(const operacion of ['PREVISION','USO INMEDIATO'])for(const pago of ['CONTADO','CREDITO']){
   await runCase('Presencial: validación PHP real, autorización y PDF preliminar: '+tipo+' / '+operacion+' / '+pago,async()=>{
   fixture(tipo,operacion,pago,{multi:tipo==='LOTE'});if(pago==='CREDITO')corridaQA();
   const cargada=await upload('FIRMA_CLIENTE',firma);assert.equal(cargada.ok,true,JSON.stringify(cargada));
   const s=read(),e=file(s,'_CONDICIONES_ENGANCHE.json');
   assert.equal(e.version,version);assert.equal(e.metodo,'PRESENCIAL');assert.equal(e.aceptado,true);
   const crypto=require('node:crypto');
   assert.equal(e.firmaClienteSha256,crypto.createHash('sha256').update(Buffer.from(firma.split(',')[1],'base64')).digest('hex'));
   assert.equal(s.items['73'].fields.field_102,'FIRMADO');
   const result=await ok('validar.php',{folio});checkState('PENDIENTE VOBO');authCheck();
   assert.equal(result.pdfPreliminar?.generado,true,JSON.stringify(result));
   assert(read().files[folio]['SOLICITUD_PRELIMINAR_'+folio+'.pdf']);
   await approveWorkflow();
   });
 }
 await runCase('Corrección comercial y rechazo de aprobaciones indebidas',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO',{multi:true});corridaQA();const cargada=await upload('FIRMA_CLIENTE',firma);assert.equal(cargada.ok,true,JSON.stringify(cargada));await ok('validar.php',{folio});
   await no('vobo.php?etapa=comercial',{accion:'correccion',folio,motivo:'no'},'CORRECTION_REASON_REQUIRED','comercial');
   await ok('vobo.php?etapa=comercial',{accion:'correccion',folio,motivo:'Prueba ficticia de corrección'},'comercial');checkState('CORRECCION');
   await no('vobo.php?etapa=comercial',{accion:'aprobar',folio},'INVALID_STATUS','comercial');
 });

 await runCase('Historial: dos devoluciones, documentos originales, permisos, fallo de almacenamiento',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO',{multi:true});
   let s=read();for(const item of Object.values(s.items))item.fields.field_1='PENDIENTE VOBO';
   s.files[folio]={'COMPROBANTE_PAGO_QA.pdf':Buffer.from('comprobante ORIGINAL').toString('base64'),'_FIRMA_REMOTA.json':Buffer.from('{"token":"no archivar"}').toString('base64')};save(s);
   const antes=read();s.historyFail=true;save(s);
   await no('vobo.php?etapa=comercial',{accion:'correccion',folio,motivo:'Comprobante original inválido'},'HISTORY_SAVE_FAILED','comercial');checkState('PENDIENTE VOBO');
   s=read();delete s.historyFail;save(s);
   const primera=await ok('vobo.php?etapa=comercial',{accion:'correccion',folio,motivo:'Comprobante original inválido'},'comercial');
   assert.equal(primera.historialConfirmado,true);checkState('CORRECCION');
   s=read();for(const item of Object.values(s.items)){item.fields.field_1='PENDIENTE COBRANZA';item.fields.field_64=30000;}
   s.files[folio]['COMPROBANTE_PAGO_QA.pdf']=Buffer.from('comprobante CORREGIDO').toString('base64');save(s);
   const segunda=await ok('vobo.php?etapa=cobranza',{accion:'correccion',folio,motivo:'Revisar segundo comprobante'},'cobranza');
   assert.equal(segunda.historialConfirmado,true);assert.notEqual(primera.historialRevision,segunda.historialRevision);
   s=read();for(const item of Object.values(s.items))item.fields.field_1='APROBADA';save(s);
   const h=await ok('vobo.php?etapa=cobranza',{accion:'historial',folio},'cobranza');
   assert.equal(h.historial.length,2);assert(h.historial.every(x=>x.confirmada&&x.documentos.length===1));
   const v1=h.historial.find(x=>x.revision===primera.historialRevision);
   assert.equal(v1.componentes.length,2);
   assert(v1.componentes[0].campos.some(x=>x.campo==='field_64'&&x.antes===20000&&x.actual===30000&&x.cambio));
   const href=base+'/api/solicitud-venta-qa/historial-archivo.php?folio='+folio+'&revision='+primera.historialRevision+'&numero=1';
   const response=await fetch(href,{headers:{'X-QA-Actor':'cobranza'}});assert.equal(response.status,200);assert.equal(await response.text(),'comprobante ORIGINAL');
   assert.equal((await fetch(href,{headers:{'X-QA-Actor':'vendedor'}})).status,403);
   assert.equal((await fetch(href.replace(folio,'SV-2026-999999'),{headers:{'X-QA-Actor':'cobranza'}})).status,404);
   await no('vobo.php?etapa=cobranza',{accion:'historial',folio},'COBRANZA_FORBIDDEN','vendedor');
   const actual=read();assert.equal(actual.files[folio]['COMPROBANTE_PAGO_QA.pdf'],Buffer.from('comprobante CORREGIDO').toString('base64'));
   assert.equal(actual.items['73'].fields.field_1,'APROBADA');
 });
 await runCase('Reapertura completa de Cobranza, no destruir datos y archivos',async()=>{
   fixture('SERVICIO','PREVISION','CREDITO');
   const s=read(),f=s.items['73'].fields;
   Object.assign(f,{field_1:'CORRECCION',VoBo_Estatus:'CORRECCION',Cobranza_Estatus:'CORRECCION',field_3:'SUCURSAL',field_15:'DOMICILIO QA',field_49:'CHURUBUSCO',field_52:'VELACION Y CREMACION',field_53:'ATAUD MADERA BASICO',field_54:'URNA MARMOL',field_55:'12 HORAS',field_4:'VC-ATMADBA-9001',field_48:'SERVICIO PREVISION',field_102:'FIRMADO',field_103:'FIRMADO',Cobranza_Motivo_Correccion:'Actualizar comprobante'});
   const vals={clienteNombres:'CLIENTE QA',clienteApellidoPaterno:'FICTICIO',clienteDomicilio:'DOMICILIO QA',clienteMunicipio:'APODACA',fechaSolicitud:'2026-11-30',lugar:'SUCURSAL',formaPago:'CREDITO',precioTotal:'100000',enganche:'20000',saldo:'80000',precioLista:'100000',totalPagar:'96000',montoFinanciar:'80000',mensualidades:'24',importeMensual:'4000',fechaPrimerVencimiento:'2026-12-01',financiamientoIntegrado:'CALCULADO',financiamientoTotalBase:'100000',financiamientoEngancheBase:'20000',financiamientoPdfNombre:'CORRIDA_FINANCIERA_'+folio+'.pdf',financiamientoMesesBase:'24',financiamientoImporteMensualBase:'4000',financiamientoMontoFinanciarBase:'80000',financiamientoPrecioListaBase:'100000',financiamientoTotalPagarBase:'96000',financiamientoFechaBase:'2026-12-01',financiamientoTasaBase:'12',financiamientoPagosAnualesBase:'0',financiamientoImporteAnualidadBase:'0',financiamientoBonificacionBase:'0'};
   const estado={controles:Object.fromEntries(Object.entries(vals).map(([k,v])=>[k,{tipo:'value',valor:v}])),componentes:[{tipoSolicitud:'SERVICIO'}],distribucion:{tipo:'AUTOMATICA'},expediente:{documentos:{COMPROBANTE_DOMICILIO:true,COMPROBANTE_PAGO:true},firmas:{FIRMA_CLIENTE:true,FIRMA_VENDEDOR:true}}};
   estado.controles.conformidadFinanciamiento={tipo:'checked',valor:true};
   const snapshot={version:2,folio,itemId:'73',usuario:'vendedor@example.invalid',estado};
   const encode=v=>Buffer.from(v).toString('base64');
   s.files[folio]={'_ESTADO_BORRADOR.json':encode(JSON.stringify(snapshot)),'FIRMA_CLIENTE.png':firma.split(',')[1],'_AUTORIZACION_VENDEDOR.json':encode('{}'),['CORRIDA_FINANCIERA_'+folio+'.pdf']:encode('%PDF-fixture'),'COMPROBANTE_DOMICILIO_QA.pdf':encode('original domicilio'),'COMPROBANTE_PAGO_QA.pdf':encode('original pago')};save(s);
   const original=read();
   await no('reabrir-correccion.php',{folio,itemId:'73'},'CORRECTION_NOT_FOUND','otro');
   assert.deepEqual(read(),original);
   const missing=read();delete missing.files[folio]['_ESTADO_BORRADOR.json'];save(missing);
   await no('reabrir-correccion.php',{folio,itemId:'73'},'CORRECTION_SNAPSHOT_UNAVAILABLE');
   assert.deepEqual(read(),missing,'No cambiar estados ni documentos ante respaldo faltante');
   save(original);
   const ctx=await browser.newContext({viewport:{width:1280,height:900}});
   await ctx.route('**/*',route=>{
     const url=route.request().url();
     if(!url.startsWith(base+'/'))return route.abort();
     if(url.includes('/api/')&&!url.includes('/reabrir-correccion.php'))return route.fulfill({status:200,contentType:'application/json',body:'{"ok":true,"items":[],"solicitudes":[]}'});
     return route.continue();
   });
   const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.goto(base+'/solicitud-venta-qa/?folio='+folio+'&itemId=73&correccion=1');
   await page.waitForFunction(()=>window.__svCorreccionLista===true,{},{timeout:20000});
   assert.equal(await page.locator('#clienteNombres').inputValue(),'CLIENTE QA');
   assert.equal(await page.locator('#clienteDomicilio').inputValue(),'DOMICILIO QA');
   assert.equal(await page.locator('#totalPagar').inputValue(),'96000');
   assert.equal(await page.locator('.component-service-numero').inputValue(),'9001');
   assert.equal(await page.locator('.component-sucursal').inputValue(),'CHURUBUSCO');
   assert.equal(await page.evaluate(()=>window.solicitudVentaExtras.capturarEstadoExpediente().documentos.COMPROBANTE_DOMICILIO),true);
   assert.equal(await page.evaluate(()=>window.solicitudVentaExtras.capturarEstadoExpediente().firmas.FIRMA_CLIENTE),true);
   assert.equal(await page.locator('#solicitudForm').evaluate(e=>e.inert),false);
   await page.locator('#clienteDomicilio').evaluate(e=>{e.value='DOMICILIO CORREGIDO';e.dispatchEvent(new Event('input',{bubbles:true}));});
   await page.evaluate(()=>window.dispatchEvent(new Event('focus')));
   await page.waitForTimeout(1000);
   assert.equal(await page.locator('#clienteDomicilio').inputValue(),'DOMICILIO CORREGIDO','No reponer el valor anterior durante edición');
   assert.equal(await page.locator('#clienteNombres').inputValue(),'CLIENTE QA');
   assert.equal(errors.length,0,errors.join('\n'));
   checkState('BORRADOR');
   const after=read();
   assert.deepEqual(after.files,original.files,'Reabrir no escribe ni elimina archivos');
   assert.deepEqual(after.items['73'].fields,{...original.items['73'].fields,field_1:'BORRADOR'});
   await ctx.close();
 });


 await runCase('Borrar borrador: grupo, permiso, confirmación, versiones y conservación',async()=>{
   fixture('SERVICIO','PREVISION','CONTADO',{multi:true});
   const s=read();s.files[folio]={'COMPROBANTE_DOMICILIO_QA.pdf':Buffer.from('original').toString('base64')};save(s);
   const before=read(),body={folio,itemId:'73',revision:'fixture-revision-73',confirmar:true};
   const cancel=async(b,actor='vendedor',confirm=true)=>{
     const res=await fetch(base+'/api/solicitud-venta-qa/cancelar-borrador.php',{method:'POST',headers:{'Content-Type':'application/json','X-QA-Actor':actor,...(confirm?{'X-SV-Confirmar':'borrar-borrador'}:{})},body:JSON.stringify(b)});
     return {status:res.status,...await res.json()};
   };
   assert.equal((await cancel(body,'vendedor',false)).error,'DRAFT_CONFIRMATION_REQUIRED');
   assert.equal((await cancel(body,'otro')).error,'DRAFT_FORBIDDEN');
   assert.equal((await cancel({...body,revision:'otra-version'})).error,'DRAFT_CONFLICT');
   const approved=read();approved.items['74'].fields.field_1='APROBADA';save(approved);
   assert.equal((await cancel(body)).error,'DRAFT_NOT_EDITABLE');assert.deepEqual(read(),approved);save(before);
   const done=await cancel(body);assert.equal(done.ok,true,JSON.stringify(done));checkState('CANCELADA');
   const after=read();assert.deepEqual(after.files,before.files);
   for(const id of ['73','74'])assert.deepEqual(after.items[id].fields,{...before.items[id].fields,field_1:'CANCELADA'});
   await no('validar.php',{folio},'DRAFT_NOT_EDITABLE');
   await no('reabrir-correccion.php',{folio,itemId:'73'},'CORRECTION_NOT_EDITABLE');
   // SharePoint cambia el ETag al cancelar. Un reintento con la versión
   // anterior debe respetar el control de concurrencia, sin modificar nada.
   assert.notEqual(after.items['73'].eTag,body.revision);
   assert.notEqual(after.items['74'].eTag,'fixture-revision-74');
   const stale=await cancel(body);
   assert.equal(stale.status,409,JSON.stringify(stale));
   assert.equal(stale.error,'DRAFT_CONFLICT',JSON.stringify(stale));
   assert.deepEqual(read(),after);
   // Con la versión vigente, repetir la cancelación es idempotente:
   // los dos componentes permanecen CANCELADA y no se toca el expediente.
   const retry=await cancel({...body,revision:after.items['73'].eTag});
   assert.equal(retry.ok,true,JSON.stringify(retry));
   assert.deepEqual(read(),after);
 });

 console.log('RESUMEN_SIMULACION_INTEGRAL '+JSON.stringify({aprobadas:count,fallidas:failures.length,fallos:failures,alcance:'Navegador local, carga multipart, endpoints PHP de firma y dos Vo.Bo., Graph simulado; no prueba SSO real ni entrega de correo'}));
 if(failures.length)process.exitCode=1;
}
main().catch(e=>{console.error(e.stack||e);console.error('PHP local logs:',phpLogs);process.exitCode=1}).finally(async()=>{if(browser)await browser.close();if(server)server.kill();fs.rmSync(root,{recursive:true,force:true})});

