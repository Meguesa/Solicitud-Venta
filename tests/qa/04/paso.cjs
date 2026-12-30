const fs=require('node:fs'),assert=require('node:assert/strict');
const p=fs.readFileSync(__dirname+'/../../../src/js/persistencia.js','utf8');
let delay=0; const setTimeout=(_,ms)=>delay=ms,clearTimeout=()=>{},autoguardar=()=>{},estadoCaptura=()=>{},editable=()=>true;
const register=eval('(()=>{let cambios=0,confirmado=0,temporizador,restaurando=false;'+p.slice(p.indexOf('  const esperaAutoguardado'),p.indexOf('  function editable'))+p.slice(p.indexOf('  function programarGuardado'),p.indexOf('  async function autoguardar'))+'return registrarCambio})()');
register({isTrusted:true,target:{type:'text'}});assert.equal(delay,5000);
register({isTrusted:true,target:{type:'file',closest:q=>q==='#documentosSection'}});assert.equal(delay,250);
register({isTrusted:true,target:{type:'text'}});assert.equal(delay,250);
console.log("OK temporizador de autoguardado");

