const assert=require("node:assert/strict");
const src=require('fs').readFileSync(__dirname+'/../../../src/js/extras.js','utf8');
const window={addEventListener(){}}, node={}, button={},bar={},label={};
const card={dataset:{documentKey:"ID_TITULAR_REVERSO",archivoCargado:"1"},querySelector:()=>node};
const other={dataset:{documentKey:"ID_TITULAR_FRENTE",archivoCargado:"1"}};
const copyNode={}, copy={dataset:{documentType:"COMPROBANTE_DOMICILIO"},querySelector:()=>copyNode};
const document={addEventListener(){},querySelectorAll:s=>s.includes(".wizard-summary-section .upload-card")?[card,other,copy]:[card,other],body:{append(){}},createElement:()=>({
 style:{},setAttribute(){},querySelector:k=>({span:label,button,progress:bar}[k])})};
eval(src.slice(0,src.indexOf('})();')+5));
const ui=window.sdv04;
ui.start("Guardando"); assert.equal(ui.busy,true);assert.equal(label.textContent,"Guardando");
ui.step("Verificando");assert.equal(label.textContent,"Verificando");
const e=ui.error({error:'QA04_REQUIRED',message:'Verifica: ID_TITULAR_REVERSO'},422);
assert.match(e.message,/reverso/);assert.equal(card.dataset.archivoCargado,"0");assert.equal(other.dataset.archivoCargado,"1");
ui.end(e.message,true);assert.equal(ui.busy,false);assert.equal(bar.hidden,true);
ui.start("Auto",true);ui.end("ok");assert.equal(label.textContent,e.message);
assert.match(ui.error({error:'QA04_REVIEW',message:'modificado fuera del portal'},409).message,/Sistemas/);
ui.start("Reintento");assert.equal(label.textContent,"Reintento");ui.end("error",true);
console.log("OK avisos, prioridad, bloqueo y campo faltante");

ui.error({error:'QA04_REQUIRED',message:'Verifica: COMPROBANTE_DOMICILIO'},422);
assert.match(copyNode.textContent,/pendiente/);
assert.match(ui.friendly("No fue posible guardar el borrador: Failed to fetch"),/conexión/);
assert.equal(ui.friendly("Conflicto"),"Conflicto");
assert.match(ui.error({error:"QA04_REVIEW",message:"Documento ambiguo."},409).message,/Sistemas/);
