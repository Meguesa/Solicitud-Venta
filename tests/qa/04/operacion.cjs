const fs=require("node:fs"),assert=require("node:assert/strict");
const js=fs.readFileSync(__dirname+'/../../../src/js/extras.js','utf8');
const run=eval('('+js.slice(js.indexOf('  async function subirArchivo('),js.indexOf('  async function enviarSolicitudVoBo('))+')');
let accepted=0, calls=0, mode, op;
const navigator={onLine:true}, setTimeout=f=>f();
const window={sdv04:{step(){}},solicitudVentaAuth:{getBackendAccessToken:async()=>"test"},
 solicitudVentaRevisionParaArchivo:()=>"r1", solicitudVentaAceptarRevisionArchivo:()=>accepted++};
async function fetch(url,{body}) {
 calls++;
 if (calls===1) {
  op=body.get('operacion04');assert.match(op,/^[0-9a-f]{32}$/);assert.ok(body.has('archivo'));
  throw new TypeError('Failed to fetch');
 }
 assert.equal(body.get('operacion04'),op);assert.equal(body.get('consultar04'),'1');assert.ok(!body.has('archivo'));
 if(calls===2)return {ok:false,json:async()=>({error:"QA04_BUSY"})};
 return {ok:true,json:async()=>({ok:true,operacion04:mode==='ok'?op:"otra",estadoCarga:"RECONCILIADO",revision:"r2"})};
}
const go=()=>run("SV-2026-000008","OTRO",new File(["abc"],"test.pdf"),"OTRO");
(async()=>{
 mode="ok";assert.equal((await go()).estadoCarga,"RECONCILIADO");assert.equal(accepted,1);
 calls=0;mode="otra";await assert.rejects(go(),/confirmar/);assert.equal(accepted,1);
 calls=0;navigator.onLine=false;await assert.rejects(go(),/fetch/);assert.equal(calls,1);
 console.log("OK respuesta perdida, consulta sin reenviar, recibo ajeno y desconexión");
})().catch(e=>{console.error(e);process.exitCode=1});
