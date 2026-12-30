const window={sdv04:{step(){}}};
const assert=require('node:assert/strict');
const s=require('fs').readFileSync(__dirname+'/../../../src/js/extras.js','utf8');
const card={dataset:{documentType:'ID_TITULAR',documentKey:'ID_TITULAR_FRENTE'},querySelector:()=>null};
const document={getElementById:()=>({querySelectorAll:()=>[card]})};
let file={name:'a.jpg',size:100,lastModified:10}, fail=false, borradorActual={folio:'QA'};
const obtenerArchivosCard=()=>[file], validarArchivo=()=>{}, candidatoFoto=()=>false, prepararAdjunto=async f=>f;
const calls=[];
async function subirArchivo(f,t,a,c){calls.push([f,t,c]);if(fail)throw Error('lost')}
const run=eval('(()=>{'+s.slice(s.indexOf('  const selecciones04'),s.indexOf('    if (soloDocumentos) return;'))+'} return subirPendientes})()');
(async()=>{
 await Promise.all([run('QA',false,true),run('QA',false,true)]);
 assert.deepEqual(calls,[['QA','ID_TITULAR','ID_TITULAR_FRENTE']]);
 file={...file};fail=true;
 await assert.rejects(run('QA',false,true),/lost/);
 fail=false;await run('QA',false,true);assert.equal(calls.length,3);
 await run('QA',false,true);assert.equal(calls.length,3);
 card.dataset.documentKey='ID_TITULAR_REVERSO';await run('QA',false,true);
 assert.equal(calls[3][2],'ID_TITULAR_REVERSO');
 borradorActual.folio='nuevo';await assert.rejects(run('QA',false,true),/folio/);
 console.log('OK: simultaneidad, nueva seleccion, reintento, confirmacion, lado, folio');
})().catch(e=>{console.error(e);process.exitCode=1});
