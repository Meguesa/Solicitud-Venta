const fs=require('node:fs'),assert=require('node:assert/strict');
const s=fs.readFileSync(__dirname+'/../../../src/js/extras.js','utf8');
let accept=false, calls=0, revisions=0;
const window={solicitudVentaAuth:{getBackendAccessToken:async()=>'qa'},
  solicitudVentaRevisionParaArchivo:()=> '1',solicitudVentaAceptarRevisionArchivo:()=>revisions++, confirm:()=>accept};
async function fetch(url,{body}) {
  calls++; assert.equal(url,'/api/solicitud-venta/archivos.php');
  assert.equal(body.get('campoDocumento'),'COMPROBANTE_PAGO');
  return body.get('confirmar04')==='QA'
    ? {ok:true,status:201,json:async()=>({ok:true,estadoCarga:'SUSTITUIDO'})}
    : {ok:false,status:409,json:async()=>({error:'QA04_CONFIRM',confirmar04:'QA'})};
}
const run=eval('('+s.slice(s.indexOf('  async function subirArchivo('),s.indexOf('  async function enviarSolicitudVoBo('))+')');
const args=['SV-2026-000008','COMPROBANTE_PAGO',new File(['abc'],'qa.pdf'),'COMPROBANTE_PAGO'];
(async()=>{
 await assert.rejects(run(...args),e=>e.cancelada04===true);
 assert.equal(calls,1); assert.equal(revisions,0);
 accept=true; assert.equal((await run(...args)).estadoCarga,'SUSTITUIDO');
 assert.equal(calls,3);assert.equal(revisions,1);
 console.log('OK: cancelar sin escritura, confirmar y aceptar revision solo al terminar');
})().catch(e=>{console.error(e);process.exitCode=1});
