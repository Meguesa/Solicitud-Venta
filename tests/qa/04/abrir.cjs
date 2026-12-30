const fs=require('node:fs'),assert=require('node:assert/strict');
const s=fs.readFileSync(__dirname+'/../../../src/js/persistencia.js','utf8');
let restaurando=false,ok=true,log=[],form={inert:false};
const document={getElementById:()=>form}, referenciaSolicitada=()=>({folio:'SV-2026-000008',itemId:'8'}),
 obtenerFolioActual=()=>'',aplicarControles=()=>{},restaurarComponentesUI=async()=>{log.push('componentes')},
 guardarBorradorActivoLocal=()=>{},recalcularDespuesDeRestaurar=()=>{},protegerFinanzas=()=>log.push('reintento');
const window={sdv04:{start:()=>log.push('inicio'),step:()=>{},end:(t,f)=>log.push(f?'error':'fin')},
 solicitudVentaAuth:{getBackendAccessToken:async()=>"token"},
 solicitudVentaExtras:{restaurarEstadoExpediente:async()=>{await Promise.resolve();log.push('documentos')}}};
async function fetch(){log.push('consulta');return {ok,status:ok?200:503,json:async()=>({ok,estado:{},integridadFinanciera:{estado:'NO_APLICA'}})}}
const run=eval('('+s.slice(s.indexOf('  async function restaurarBorradorActivo('),s.indexOf('  function referenciaSolicitada('))+')');
(async()=>{
 await run();assert.deepEqual(log,['inicio','consulta','componentes','documentos','fin']);assert.equal(form.inert,false);
 ok=false;log=[];const err=console.error;try{console.error=()=>{};await run()}finally{console.error=err}
 assert.deepEqual(log,['inicio','consulta','error','reintento']);console.log('OK carga, documentos, cierre y reintento');
})().catch(e=>{console.error(e);process.exitCode=1})
