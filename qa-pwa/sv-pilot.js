'use strict';
/* Source: Meguesa/Solicitud-Venta, qa-pwa/sv-pilot.js. Synthetic QA only. */
(function () {
  const VERSION = 1;
  const FIELDS = Object.freeze({
    tipoSolicitud: ['SERVICIO','LOTE','NICHO'],
    tipoOperacion: ['PREVISION','USO INMEDIATO'],
    lugar: ['CHURUBUSCO','AGUA FRIA','PARQUE'],
    formaPago: ['CONTADO','CREDITO']
  });
  const LABELS = {
    tipoSolicitud: {'SERVICIO':'Servicio funerario','LOTE':'Lote','NICHO':'Nicho'},
    tipoOperacion: {'PREVISION':'Previsión','USO INMEDIATO':'Uso inmediato'},
    lugar: {'CHURUBUSCO':'Churubusco','AGUA FRIA':'Agua Fría','PARQUE':'Parque'},
    formaPago: {'CONTADO':'Contado','CREDITO':'Crédito'}
  };
  const names = ['tipoSolicitud','tipoOperacion','lugar','formaPago'];
  const uuidOK = id => typeof id === 'string' && /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(id);
  function newId(provider) {
    if (typeof provider.randomUUID === 'function') return provider.randomUUID();
    const bytes=provider.getRandomValues(new Uint8Array(16));
    bytes[6]=(bytes[6]&15)|64; bytes[8]=(bytes[8]&63)|128;
    const hex=Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');
    return [hex.slice(0,8),hex.slice(8,12),hex.slice(12,16),hex.slice(16,20),hex.slice(20)].join('-');
  }
  function makePayload(id, value) {
    if (!uuidOK(id) || !value || typeof value !== 'object') throw new Error('Datos de ejemplo inválidos');
    const result={schema:VERSION,id};
    for(const name of names) {
      if(!FIELDS[name].includes(value[name])) throw new Error('Selección inválida');
      result[name]=value[name];
    }
    return result;
  }
  function receiptOK(receipt,id) {
    return !!receipt && receipt.id === id && Number.isSafeInteger(receipt.receivedAt) &&
      receipt.receivedAt > 0 && receipt.receivedAt < 4102444800;
  }
  function recordOK(row) {
    try {
      if(!row || row.schema!==VERSION || !['draft','pending','received'].includes(row.state) ||
         !Number.isSafeInteger(row.revision) || row.revision < 1 ||
         !Number.isSafeInteger(row.updatedAt) || row.updatedAt < 1) return false;
      makePayload(row.id,row);
      return row.state==='received' ? receiptOK(row.receipt,row.id) : row.receipt===undefined;
    } catch (_) { return false; }
  }
  function editRecord(old,id,values,now,expectedRevision) {
    if(expectedRevision!==undefined && !old) throw new Error('El borrador ya no existe.');
    if(old && (!recordOK(old)||old.state!=='draft'||old.revision!==expectedRevision)) throw new Error('El borrador cambió. Vuelve a abrirlo.');
    return {...makePayload(id,values),state:'draft',revision:old?old.revision+1:1,updatedAt:now};
  }
  function queueRecord(old,revision,now) {
    if (!recordOK(old)||old.state!=='draft'||old.revision!==revision) throw new Error('El borrador cambió. Actualiza la lista.');
    return {...old,state:'pending',revision:old.revision+1,updatedAt:now};
  }
  function receiveRecord(old,receipt,now) {
    if(!recordOK(old)||!receiptOK(receipt,old.id)) throw new Error('Acuse inválido');
    if(old.state==='received') {
      if(old.receipt.receivedAt!==receipt.receivedAt) throw new Error('Acuse diferente');
      return old;
    }
    if(old.state!=='pending') throw new Error('No hay envío pendiente');
    return {...old,state:'received',revision:old.revision+1,updatedAt:now,receipt:{id:receipt.id,receivedAt:receipt.receivedAt}};
  }
  const core={makePayload,newId,recordOK,editRecord,queueRecord,receiveRecord,receiptOK};
  if(typeof module==='object' && module.exports) module.exports=core;
  if(typeof document==='undefined') return;
  const root=document.getElementById('sv-pilot');
  if (!root) return;
  // All markup is a constant. No free-text or customer fields in this pilot.
  root.innerHTML='<h2>Solicitud de Venta · QA</h2>'+
    '<p>Captura comercial ficticia. Puedes guardar y editar sin conexión, y enviar el ejemplo al servidor de pruebas.</p>'+
    '<form id="sv-form"><div class="sv-grid">'+
    '<label>Tipo de solicitud<select id="sv-tipoSolicitud"></select></label>'+
    '<label>Tipo de operación<select id="sv-tipoOperacion"></select></label>'+
    '<label>Lugar<select id="sv-lugar"></select></label>'+
    '<label>Forma de pago<select id="sv-formaPago"></select></label></div>'+
    '<p class="muted" id="sv-plan"></p>'+
    '<button id="sv-save" type="submit" disabled>Guardar borrador</button>'+
    '<button id="sv-reset" class="secondary" type="button" hidden>Cancelar edición</button></form>'+
    '<p id="sv-feedback" role="status" aria-live="polite">Abriendo almacenamiento de pruebas…</p>'+
    '<div class="sv-summary"><h3>Mis ejemplos en este dispositivo</h3><button id="sv-sync" class="secondary" type="button" disabled>Sincronizar pendientes</button></div>'+
    '<div id="sv-list"></div>'+
    '<p class="muted">Solo datos predefinidos. Los acuses son de QA: no generan folios oficiales, correos, firmas ni registros en SharePoint o ProcaP.</p>';
  const $=id=>document.getElementById('sv-'+id);
  for(const name of names) {
    for(const value of FIELDS[name]) {
      const option=document.createElement('option');
      option.value=value; option.textContent=LABELS[name][value]; $(name).append(option);
    }
  }
  let db=null,editing=null,busy=false,syncing=false,renderSequence=0;
  const feedback=m=>{$('feedback').textContent=m};
  function showPlan() {
    $('plan').textContent='Paquete ficticio: '+LABELS.tipoSolicitud[$('tipoSolicitud').value]+' QA. Sin precio comercial.';
  }
  $('tipoSolicitud').addEventListener('change',showPlan);
  showPlan();
  function openDB() {
    return new Promise((resolve,reject)=>{
      if(!('indexedDB' in window)) { reject(new Error('Almacenamiento no disponible')); return; }
      const req=indexedDB.open('jjp-sv-qa-v1',1);
      req.onupgradeneeded=()=>req.result.createObjectStore('drafts',{keyPath:'id'});
      req.onsuccess=()=>resolve(req.result);
      req.onerror=()=>reject(req.error);
      req.onblocked=()=>reject(new Error('Almacenamiento bloqueado'));
    });
  }
  function transaction(mode,run) {
    return new Promise((resolve,reject)=>{
      if(!db){reject(new Error('Almacenamiento no disponible'));return;}
      const tx=db.transaction('drafts',mode),store=tx.objectStore('drafts');
      let result,problem;
      const done=value=>{result=value};
      const fail=error=>{problem=error;try{tx.abort()}catch(_){}};
      tx.oncomplete=()=>resolve(result);
      tx.onerror=()=>reject(problem||tx.error||new Error('No se confirmó el almacenamiento'));
      tx.onabort=()=>reject(problem||tx.error||new Error('Operación cancelada'));
      try{run(store,done,fail)}catch(error){fail(error)}
    });
  }
  function readAll() {
    return transaction('readonly',(store,done)=>{const req=store.getAll();req.onsuccess=()=>done(req.result)});
  }
  function change(id,fn,create=false) {
    return transaction('readwrite',(store,done,fail)=>{
      const req=store.get(id);
      req.onsuccess=()=>{
        try {
          if(create&&req.result!==undefined) throw new Error('Identificador repetido');
          const next=fn(req.result);
          const write=next===null?store.delete(id):create?store.add(next):store.put(next);
          write.onsuccess=()=>done(next);
        } catch(error) {fail(error)}
      };
    });
  }
  function controls() {
    $('save').disabled=!db||busy;
    $('sync').disabled=!db||syncing||busy||!navigator.onLine;
    for(const el of $('list').querySelectorAll('button')) el.disabled=busy||syncing||!db;
  }
  function button(label,fn) {
    const b=document.createElement('button');
    b.type='button';b.className='secondary';b.textContent=label;b.addEventListener('click',fn);
    return b;
  }
  function resetForm() {
    editing=null;
    $('save').textContent='Guardar borrador';
    $('reset').hidden=true;
    $('form').reset();showPlan();
  }
  $('reset').addEventListener('click',resetForm);
  async function render() {
    const seq=++renderSequence;
    const rows=(await readAll()).filter(recordOK).sort((a,b)=>b.updatedAt-a.updatedAt);
    if(seq!==renderSequence)return;
    $('list').replaceChildren();
    if(!rows.length){const p=document.createElement('p');p.textContent='Aún no hay ejemplos guardados.';$('list').append(p);}
    for(const row of rows){
      const item=document.createElement('article');item.className='sv-record';
      const title=document.createElement('strong');
      title.textContent=LABELS.tipoSolicitud[row.tipoSolicitud]+' · '+LABELS.tipoOperacion[row.tipoOperacion];
      const status=document.createElement('span');status.className='sv-state';status.dataset.state=row.state;
      status.textContent={draft:'Borrador local',pending:'Pendiente de sincronizar',received:'Recibido por QA'}[row.state];
      const info=document.createElement('p');info.textContent=LABELS.lugar[row.lugar]+' · '+LABELS.formaPago[row.formaPago]+' · '+row.id.slice(0,8);
      item.append(title,status,info);
      if(row.state==='received'){
        const receipt=document.createElement('p');receipt.className='muted';
        receipt.textContent='Acuse QA '+row.receipt.id.slice(0,8)+' · '+new Date(row.receipt.receivedAt*1000).toLocaleString('es-MX');
        item.append(receipt);
      }
      const actions=document.createElement('div');actions.className='sv-actions';
      if(row.state==='draft'){
        actions.append(button('Editar',()=>{
          editing={id:row.id,revision:row.revision};
          for(const name of names)$(name).value=row[name];
          showPlan();$('save').textContent='Guardar cambios';$('reset').hidden=false;
          $('form').scrollIntoView({block:'start',behavior:'smooth'});
          feedback('Editando borrador local '+row.id.slice(0,8)+'.');
        }));
        actions.append(button('Poner en cola',()=>mutate(async()=>{
          await change(row.id,old=>queueRecord(old,row.revision,Date.now()));
          if(editing?.id===row.id)resetForm();
          feedback('Solicitud ficticia en cola. Se enviará al verificar conexión y sesión.');
        },true)));
      }
      if(row.state!=='pending'){
        actions.append(button('Eliminar local',()=>{if(!confirm('¿Eliminar este ejemplo de este dispositivo?'))return;
          mutate(async()=>{
            await change(row.id,old=>{
              if(!recordOK(old)||old.revision!==row.revision||old.state==='pending')throw new Error('El registro cambió');
              return null;
            });
            if(editing?.id===row.id)resetForm();
            feedback('Ejemplo eliminado del dispositivo. Un acuse ya recibido permanece en QA.');
          });
        }));
      }
      item.append(actions);$('list').append(item);
    }
    controls();
  }
  async function mutate(fn,auto=false){
    if(!db||busy||syncing)return;
    busy=true;controls();
    try{await fn();await render();}
    catch(_){feedback('No se confirmó la operación. Actualiza la lista y vuelve a intentarlo.');try{await render()}catch(_){}}
    finally{busy=false;controls();}
    if(auto&&navigator.onLine)sync();
  }
  $('form').addEventListener('submit',event=>{
    event.preventDefault();
    const selection=Object.fromEntries(names.map(name=>[name,$(name).value]));
    const current=editing;
    mutate(async()=>{
      const id=current?current.id:newId(crypto);
      await change(id,old=>editRecord(old,id,selection,Date.now(),current?.revision),!current);
      resetForm();feedback('Borrador guardado en este dispositivo.');
    });
  });
  async function fetchJSON(url,options){
    const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),12000);
    try{
      const res=await fetch(url,{credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,...options});
      const data=await res.json();return {res,data};
    } finally {clearTimeout(timeout);}
  }
  async function sync(manual=false) {
    if(!db||busy||syncing||!navigator.onLine)return;
    syncing=true;controls();
    try{
      const pending=(await readAll()).filter(row=>recordOK(row)&&row.state==='pending');
      if(!pending.length){if(manual)feedback('No hay solicitudes ficticias pendientes.');return;}
      const auth=await fetchJSON('./auth.php?action=status');
      if(!auth.res.ok||auth.data.qa_auth_version!=='0.2.0'||auth.data.authenticated!==true||
         typeof auth.data.csrf!=='string'){
        feedback('La cola sigue guardada. Inicia sesión con Microsoft 365 para enviarla.');return;
      }
      let received=0;
      for(const row of pending) {
        if(!navigator.onLine)break;
        const response=await fetchJSON('./auth.php?action=sv-demo-sync',{
          method:'POST',headers:{'Content-Type':'application/json','X-JJP-QA-CSRF':auth.data.csrf},
          body:JSON.stringify(makePayload(row.id,row))
        });
        if(!response.res.ok||response.data.ok!==true||response.data.sv_pilot_version!==VERSION||
          !receiptOK(response.data.receipt,row.id)){
          feedback('Envío pendiente. No se confirmó el acuse; verifica la sesión y reintenta.');return;
        }
        await change(row.id,old=>receiveRecord(old,response.data.receipt,Date.now()));
        received++;
      }
      feedback(received+' ejemplo(s) recibido(s) por QA. Los no confirmados permanecen en cola.');
    }catch(_){feedback('No se confirmó la sincronización. La cola sigue en este dispositivo; vuelve a intentar.');}
    finally{syncing=false;try{await render()}catch(_){}controls();}
  }
  $('sync').addEventListener('click',()=>sync(true));
  window.addEventListener('online',()=>{controls();sync()});
  window.addEventListener('offline',controls);
  window.addEventListener('pageshow',()=>{if(db){render().catch(()=>{});sync()}});
  document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'&&db){render().catch(()=>{});sync()}});
  openDB().then(async connection=>{
    db=connection;
    db.onversionchange=()=>{db.close();db=null;controls();feedback('Reabre la aplicación para continuar.')};
    await render();feedback('Listo para trabajar con datos de prueba.');sync();
  }).catch(()=>{if(db)db.close();db=null;controls();feedback('No hay almacenamiento local disponible. No se guardarán ejemplos.')});
})();
