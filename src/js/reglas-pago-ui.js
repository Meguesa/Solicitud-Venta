/* Reglas comerciales del uso inmediato: montos de venta antes de intereses. */
(() => {
  'use strict';
  const norm = v => String(v ?? '').trim().toUpperCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
  const cents = v => v !== '' && v != null && Number.isFinite(Number(v)) && Number(v)>=0 && Number(v)<=1e9 ? Math.round((Number(v)+Number.EPSILON)*100) : null;
  function evaluate(componentes, total, inicial, forma) {
    const parts = (Array.isArray(componentes)?componentes:[]).map((c,i)=>{
      const tipo=norm(c.tipoSolicitud), op=norm(c.tipoOperacion);
      const cap=tipo==='SERVICIO'&&op==='USO INMEDIATO', lote=tipo==='LOTE'&&op==='USO INMEDIATO';
      const monto=cents(c.montoComponente);
      return {numero:i+1,tipo,op,cap,lote,monto,min:monto===null?null:cap?monto:lote?Math.ceil(monto*2/5):0};
    });
    const capillas=parts.some(c=>c.cap), lotes=parts.some(c=>c.lote);
    const active=capillas||lotes;
    const creditAllowed=!(capillas&&parts.every(c=>c.cap));
    const venta=cents(total), pago=cents(inicial);
    const ready=parts.length>0&&parts.every(c=>c.tipo&&c.op&&c.monto!==null)&&venta!==null&&venta>0&&parts.reduce((a,c)=>a+c.monto,0)===venta;
    const minimum=ready?parts.reduce((a,c)=>a+c.min,0):null;
    if(!active)return {ok:true,active,creditAllowed,minimum,ready,capillas,lotes,parts};
    const base={active,creditAllowed,minimum,ready,capillas,lotes,parts};
    if(norm(forma)==='CREDITO'&&!creditAllowed)return {...base,ok:false,code:'UI_CAPILLAS_CREDITO_NO_PERMITIDO',message:'Capillas de uso inmediato debe liquidarse de contado.'};
    if(!ready)return {...base,ok:false,code:'UI_PAGO_DISTRIBUCION_INVALIDA',message:'Captura y distribuye el precio de venta de todos los componentes.'};
    if(!['CONTADO','CREDITO'].includes(norm(forma)))return {...base,ok:false,code:'UI_FORMA_PAGO_REQUERIDA',message:'Selecciona la forma de pago.'};
    if(pago===null||pago<minimum)return {...base,ok:false,code:'UI_PAGO_INICIAL_INSUFICIENTE',message:'El pago inicial mínimo es '+money(minimum)+'. Debe cubrir 100% de Capillas UI y 40% de lotes UI, según corresponda.'};
    if(pago>venta)return {...base,ok:false,code:'UI_PAGO_INICIAL_EXCEDIDO',message:'El pago inicial no puede ser mayor al precio de venta.'};
    return {...base,ok:true};
  }
  const money=c=>new Intl.NumberFormat('es-MX',{style:'currency',currency:'MXN'}).format(c/100);
  if(typeof module!=='undefined'&&module.exports){module.exports={evaluate};return;}
  const d=document;
  let updating=false, creditOption, help;
  const val=id=>d.getElementById(id)?.value??'';
  function result(){
    return evaluate(window.solicitudVentaComponentesObtener?.()||[],val('precioTotal'),val('enganche'),val('formaPago'));
  }
  function update(){
    if(updating)return result();
    const forma=d.getElementById('formaPago'), inicial=d.getElementById('enganche');
    if(!forma||!inicial)return result();
    updating=true;
    try{
      creditOption ||= Array.from(forma.options).find(o=>norm(o.value)==='CREDITO');
      let r=result();
      if(creditOption&&!r.creditAllowed&&r.active){
        const wasCredit=norm(forma.value)==='CREDITO';
        if(creditOption.parentNode===forma)creditOption.remove();
        if(wasCredit){forma.value='CONTADO';forma.dispatchEvent(new Event('change',{bubbles:true}));}
      }else if(creditOption&&creditOption.parentNode!==forma)forma.append(creditOption);
      r=result();
      if(!help){
        help=d.createElement('small');help.id='svReglasPagoUiAviso';help.setAttribute('role','status');
        help.style.cssText='display:block;line-height:1.4;margin-top:4px;color:#234968;font-weight:600';
        inicial.closest('label')?.append(help);
      }
      const rules=[];
      if(r.capillas)rules.push('Capillas UI: liquidación del 100%');
      if(r.lotes)rules.push('Lote UI: mínimo 40% del precio de venta sin intereses');
      const msg=[rules.join(' · '),r.active&&r.ready?'Pago inicial mínimo: '+money(r.minimum):'',r.capillas&&r.creditAllowed?'El crédito solo aplica al saldo de los otros componentes.':''].filter(Boolean).join('. ');
      if(help.textContent!==msg)help.textContent=msg;
      help.hidden=!r.active;
      const error=r.active&&r.ready&&['UI_PAGO_INICIAL_INSUFICIENTE','UI_PAGO_INICIAL_EXCEDIDO'].includes(r.code)?r.message:'';
      inicial.setCustomValidity(error);
      return r;
    }finally{updating=false;}
  }
  window.svReglasPagoUI={actualizar:update,validar:()=>{const r=update();return {ok:r.ok,message:r.message,code:r.code};}};
  const start=()=>{
    const f=d.getElementById('solicitudForm');
    if(!f)return;
    f.addEventListener('input',e=>{if(e.target.matches('#precioTotal,#enganche,.component-base,.component-amount'))update();});
    f.addEventListener('change',e=>{if(e.target.matches('#formaPago,#precioTotal,#enganche,.component-type,.component-operation,#distribucionTipoUI'))update();});
    f.addEventListener('reset',()=>setTimeout(update,0));
    update();
  };
  if(d.readyState==='loading')d.addEventListener('DOMContentLoaded',start);else start();
})();
