/* Consulta de registros reales, exclusivamente QA. Escrituras de Operaciones prohibidas. */
(() => {
  'use strict';
  const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').trim().toUpperCase().replace(/\s+/g,' ');
  const reference = record => record.area === 'capillas' ? record.numeroReferencia : record.id;
  function referenceKey(area, key) {
    const value = String(key || '').trim();
    if (area === 'parque') return /^(?:PARQUE-)?[1-9][0-9]{0,9}$/i.test(value) ? value.replace(/^PARQUE-/i,'') : '';
    return area === 'capillas' && /^[a-z0-9][a-z0-9 ._\/-]{0,63}$/i.test(value) ? value.toUpperCase() : '';
  }
  function matchesReference(record, area, key) {
    return record && record.area===area && referenceKey(area,key) !== '' &&
      referenceKey(area,reference(record))===referenceKey(area,key) &&
      normalize(record.prevision || record.previsionUsoInmediato)==='USO INMEDIATO';
  }
  const serviceTypes = {
    VI:'VELACION E INHUMACION', VC:'VELACION Y CREMACION', CD:'CREMACION DIRECTA',
    ID:'INHUMACION DIRECTA', RC:'RENTA DE CAPILLA'
  };
  const ataudTypes = {
    ATMETBA:'ATAUD METALICO BASICO', ATMETEX:'ATAUD METALICO EXCLUSIVO', ATMADBA:'ATAUD MADERA BASICO',
    ATMADEX:'ATAUD MADERA EXCLUSIVO', ATMADLX:'ATAUD MADERA DE LUJO'
  };
  const normalizeDuration = value => {
    const m=normalize(value).match(/^(2|6|12|24)(?:\s*H(?:ORAS?)?)?$/);
    return m ? m[1]+' HORAS' : '';
  };
  function componentEntries(record, type) {
    if (record.qaComponent !== type) return [];
    const code = normalize(record.codigoServicio);
    const product = normalize(record.codigoAtaud);
    const location = normalize(record.ubicacion);
    const section = normalize(record.seccion);
    const ataud = ataudTypes[product] || (Object.values(ataudTypes).includes(normalize(record.tipoAtaud)) ? normalize(record.tipoAtaud) : '');
    const urn = ['URNABAS','CDURNABAS'].includes(product) || normalize(record.tipoAtaud)==='URNA MARMOL' ? 'URNA MARMOL' :
      ['URNA INFANTIL','URNA ECOLOGICA'].includes(normalize(record.tipoAtaud)) ? normalize(record.tipoAtaud) : '';
    return record.area === 'capillas' ? [
      ['.component-service-type', serviceTypes[code] || ''],
      ['.component-service-ataud', code==='CD' ? '' : ataud],
      ['.component-service-urna', urn],
      ['.component-service-duracion', normalizeDuration(record.tiempoCapillas)],
      ['.component-sucursal', location==='APODACA' ? 'AGUA FRIA' : ['AGUA FRIA','CHURUBUSCO'].includes(location) ? location : ''],
      ['.component-service-numero', record.numeroServicio]
    ] : [
      [type === 'LOTE' ? '.component-property-seccion-select' : '.component-property-seccion-input', section],
      ['.component-property-type', type==='NICHO' ? section : ''],
      ['.component-property-manzana', record.manzana],
      ['.component-property-numero', record.numLoteNicho]
    ];
  }
  function personalEntries(record, finado, titular) {
    const entries = [
      ['#finadoNombres', finado?.[0]], ['#finadoApellidos', finado?.[1]],
      ['#finadoSexo', normalize(record.sexo)], ['#finadoCausaDefuncion', record.motivo],
      ['#finadoParentescoTitular', record.parentescoTitular]
    ];
    if (titular) entries.push(['#clienteNombres', titular[0]], ['#clienteApellidoPaterno', titular[1]], ['#clienteApellidoMaterno', titular[2]]);
    return entries;
  }
  function fill(get, entries, emit) {
    const result = { filled:0, kept:0, unavailable:0 };
    for (const [selector, supplied] of entries) {
      const value = String(supplied || '').trim();
      if (!value) continue;
      const control = get(selector);
      if (control && normalize(control.value)===normalize(value)) continue;
      if (!control || control.disabled || control.readOnly || (control.options && !Array.from(control.options).some(o => o.value === value))) {
        result.unavailable++; continue;
      }
      if (String(control.value || '').trim()) {
        if (normalize(control.value) !== normalize(value)) result.kept++;
        continue;
      }
      control.value = value;
      emit(control);
      result.filled++;
    }
    return result;
  }
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { referenceKey, matchesReference, componentEntries, personalEntries, normalize, fill };
    return;
  }
  if (location.pathname !== '/solicitud-venta-qa/' && !location.pathname.startsWith('/solicitud-venta-qa/')) return;
  const doc = document;
  const el = (tag, value, cls) => {
    const node = doc.createElement(tag);
    if (value) node.textContent = value;
    if (cls) node.className = cls;
    return node;
  };
  const label = (title, control) => { const node = el('label', title); node.append(control); return node; };
  const input = (value='') => { const n=el('input'); n.type='text'; n.value=value; n.autocomplete='off'; return n; };
  const button = (title) => { const n=el('button',title,'secondary-button'); n.type='button'; return n; };
  const emit = control => {
    control.dispatchEvent(new Event('input', {bubbles:true}));
    control.dispatchEvent(new Event('change', {bubbles:true}));
  };
  function install(card) {
    if (card.querySelector('.qa-registro-ui')) return;
    const type = card.querySelector('.component-type');
    const operation = card.querySelector('.component-operation');
    const anchor = card.querySelector('.component-money-grid');
    if (!type || !operation || !anchor) return;
    const box = el('div',null,'qa-registro-ui');
    box.style.cssText = 'margin:16px 0;padding:16px;border:1px solid #c4d6e5;border-radius:10px;background:#f4f8fb;color:#17324a';
    const title = el('strong','Recuperar registro de servicio (QA)');
    const description = el('p','Busca el registro real de Operaciones por referencia exacta. Consulta de solo lectura; no enviar solicitudes reales desde QA.');
    const grid = el('div',null,'form-grid grid-2');
    const area = el('input'); area.type='text'; area.readOnly=true;
    const ref = input(); ref.maxLength=64; ref.placeholder='Referencia del registro';
    grid.append(label('Origen del registro',area),label('Referencia del registro de servicio',ref));
    const find = button('Buscar registro');
    const example = el('small');
    const status = el('p'); status.setAttribute('role','status'); status.setAttribute('aria-live','polite');
    const preview = el('div'); preview.hidden=true;
    box.append(title,description,grid,example,el('p'),find,status,preview);
    anchor.before(box);
    let activeRecord=null, pendingKey='', requestVersion=0, requestController=null;
    const reset = () => {
      ++requestVersion; requestController?.abort(); requestController=null; pendingKey='';
      activeRecord=null; preview.hidden=true; preview.replaceChildren(); status.textContent=''; find.disabled=false;
    };
    const update = () => {
      const source = type.value === 'SERVICIO' ? 'Capillas' : ['LOTE','NICHO'].includes(type.value) ? 'Parque' : '';
      box.hidden = operation.value !== 'USO INMEDIATO' || !source;
      if (source !== area.value) { area.value=source; ref.value=''; reset(); }
      example.textContent = type.value === 'SERVICIO'
        ? 'Captura el Número de Referencia de Eventos Capillas (incluye ceros iniciales).'
        : 'Captura el ID de Eventos Parque (no el número de lote ni de contrato).';
    };
    type.addEventListener('change', () => { reset(); update(); });
    operation.addEventListener('change', () => { reset(); update(); });
    ref.addEventListener('input', reset);
    ref.addEventListener('change', () => { if (!box.hidden && ref.value.trim()) find.click(); });
    ref.addEventListener('keydown', event => { if (event.key==='Enter') { event.preventDefault(); find.click(); } });
    find.addEventListener('click', async () => {
      if (box.hidden) return;
      const selectedArea=type.value==='SERVICIO'?'capillas':'parque';
      const key=referenceKey(selectedArea,ref.value);
      const selectedType=type.value;
      if (key && (pendingKey===selectedArea+'|'+key || matchesReference(activeRecord,selectedArea,key))) return;
      reset();
      if (!key) { status.textContent='Ingresa una referencia válida para el origen seleccionado.'; return; }
      const version=requestVersion;
      pendingKey=selectedArea+'|'+key;
      requestController=new AbortController();
      find.disabled=true;
      status.textContent='Consultando registro de SharePoint…';
      let record;
      try {
        const response=await fetch('/api/solicitud-venta-qa/registro-ui-consulta.php',{
          method:'POST', credentials:'same-origin', cache:'no-store', signal:requestController.signal,
          headers:{'Content-Type':'application/json'}, body:JSON.stringify({area:selectedArea,referencia:ref.value.trim()})
        });
        const data=await response.json();
        if (requestVersion!==version) return;
        if (!response.ok || !data.ok) {
          status.textContent=data.message || 'No fue posible consultar SharePoint.';
          return;
        }
        record=data.record;
      } catch(error) {
        if (requestVersion===version) status.textContent='No fue posible consultar el registro. Revisa la conexión y la sesión del portal.';
        return;
      } finally {
        if (requestVersion===version) {pendingKey='';find.disabled=false;requestController=null;}
      }
      if (requestVersion!==version || box.hidden || type.value!==selectedType || !matchesReference(record,selectedArea,ref.value)) return;
      if (!record.qaComponent) { status.textContent='No se identificó con certeza el tipo de propiedad. Revisa el registro de Parque; no se importaron datos.'; return; }
      if (record.qaComponent !== type.value) { status.textContent='La referencia corresponde a otro tipo de componente. No se importaron datos.'; return; }
      activeRecord=record;
      status.textContent='Registro real encontrado. Revisa los datos antes de incorporarlos.';
      const header = el('strong','Vista previa · SharePoint (solo lectura)');
      const details = el('dl');
      for (const [key,value] of [
        ['Referencia',reference(record)], ['Operación',record.prevision || record.previsionUsoInmediato],
        ['Servicio',record.area==='capillas'?record.servicio:record.tipoServicio],
        ['Modalidad operativa',record.area==='parque'?record.servicio:''],
        ['Ubicación',record.area==='capillas'?record.ubicacion:[record.seccion,record.manzana,record.numLoteNicho].join(' / ')],
        ['Fallecido',record.fallecido], ['Titular o responsable en el registro',record.titular],
        ['Sexo',record.sexo], ['Motivo de fallecimiento',record.motivo], ['Parentesco con titular',record.parentescoTitular],
        ['Tiempo de capilla',record.tiempoCapillas], ['Tipo de ataúd o urna',record.tipoAtaud], ['Número de servicio',record.numeroServicio],
        ['Nacimiento del fallecido',record.fechaNacimiento], ['Defunción',record.fechaDefuncion]
      ]) {
        if (!value) continue;
        const row=el('div'); row.style.cssText='display:flex;flex-wrap:wrap;gap:6px;padding:3px 0';
        const dt=el('dt',key+':'); dt.style.fontWeight='600'; row.append(dt,el('dd',value)); details.append(row);
      }
      const finadoGrid=el('div',null,'form-grid grid-2');
      const names=input(), last=input();
      // SharePoint guarda el nombre completo; no inferir la separacion contractual.
      const prior=[doc.querySelector('#finadoNombres')?.value||'',doc.querySelector('#finadoApellidos')?.value||''];
      if (normalize(prior.join(' '))===normalize(record.fallecido)) {names.value=prior[0];last.value=prior[1];}
      names.placeholder='Nombres según el registro'; last.placeholder='Apellidos según el registro';
      finadoGrid.hidden=!record.fallecido;
      finadoGrid.append(label('Nombres del finado (confirma)',names),label('Apellidos del finado (confirma)',last));
      const check=el('input'); check.type='checkbox';
      const checkLabel=el('label',null,'check-line'); checkLabel.append(check,doc.createTextNode(' Confirmo que el titular o responsable del registro es el titular del contrato.'));
      const holderGrid=el('div',null,'form-grid grid-3');
      const holder=[input(),input(),input()];
      const priorHolder=['#clienteNombres','#clienteApellidoPaterno','#clienteApellidoMaterno'].map(s=>doc.querySelector(s)?.value||'');
      if (normalize(priorHolder.join(' '))===normalize(record.titular)) holder.forEach((n,i)=>n.value=priorHolder[i]);
      check.disabled=!record.titular;
      holderGrid.append(label('Nombres titular',holder[0]),label('Apellido paterno',holder[1]),label('Apellido materno',holder[2]));
      holderGrid.hidden=true;
      check.addEventListener('change',()=>{holderGrid.hidden=!check.checked;});
      const disclaimer=el('p','SharePoint guarda el nombre completo: separa y confirma nombres y apellidos. Solo se completan campos compatibles y vacíos. No se importan importes, pagos, documentos, identificación ni datos de titular sin confirmación. Verifica que la propiedad corresponda a la venta; no envíes solicitudes reales desde QA.');
      const apply=button('Incorporar datos a la solicitud');
      apply.addEventListener('click', () => {
        if (activeRecord !== record || box.hidden || operation.value !== 'USO INMEDIATO' || record.qaComponent !== type.value ||
            !matchesReference(record,record.area,ref.value)) return;
        const finado=record.fallecido?[names.value.trim(),last.value.trim()]:null;
        if (finado && (finado.some(v=>!v) || normalize(finado.join(' '))!==normalize(record.fallecido))) {
          status.textContent='Confirma los nombres y apellidos completos del fallecido tal y como están en el registro.'; return;
        }
        const existingNames=['#finadoNombres','#finadoApellidos'].map(s=>doc.querySelector(s)?.value||'');
        if (finado && existingNames.some((v,i)=>String(v).trim() && normalize(v)!==normalize(finado[i]))) {
          status.textContent='Los datos del finado ya capturados no coinciden. Revisa la solicitud antes de importar otro registro.'; return;
        }
        const holderNames=check.checked?holder.map(n=>n.value.trim()):null;
        if (holderNames && (!holderNames[0] || !holderNames[1] || normalize(holderNames.join(' '))!==normalize(record.titular))) {
          status.textContent='Confirma los nombres y apellidos del titular coincidentes con el registro.'; return;
        }
        const existingHolder=['#clienteNombres','#clienteApellidoPaterno','#clienteApellidoMaterno'].map(s=>doc.querySelector(s)?.value||'');
        if (holderNames && existingHolder.some((v,i)=>String(v).trim() && normalize(v)!==normalize(holderNames[i]))) {
          status.textContent='El titular capturado no coincide con el registro. No se importaron datos.'; return;
        }
        const component=componentEntries(record,type.value).map(([selector,value])=>{
          // VI operativo no declara la opcion a cremacion; si el usuario ya
          // eligio el paquete VI del catalogo, conservar ese dato compatible.
          if (selector==='.component-service-type' && value==='VELACION E INHUMACION' &&
              card.querySelector(selector)?.value==='VELACION E INHUMACION (CON OPCION A CREMACION)') {
            return [selector,'VELACION E INHUMACION (CON OPCION A CREMACION)'];
          }
          return [selector,value];
        });
        if (component.some(([selector,value])=>{
          const existing=card.querySelector(selector)?.value || '';
          return String(value||'').trim() && String(existing).trim() && normalize(existing)!==normalize(value);
        })) {
          status.textContent='Hay datos del componente que no coinciden con el registro. Revisa los campos y la referencia; no se importaron datos.'; return;
        }
        const result=fill(s=>card.querySelector(s),component,emit);
        const person=fill(s=>doc.querySelector(s),personalEntries(record,finado,holderNames),emit);
        status.textContent='Datos incorporados: '+(result.filled+person.filled)+
          '. Valores existentes distintos conservados: '+(result.kept+person.kept)+
          '. Campos no disponibles o incompatibles: '+(result.unavailable+person.unavailable)+
          '. Continúa revisando la solicitud; no se ha enviado.';
        apply.disabled=true;
      });
      preview.append(header,details,finadoGrid,checkLabel,holderGrid,disclaimer,apply);
      preview.hidden=false;
    });
    update();
  }
  function start() {
    const container=doc.getElementById('componentesContainer');
    if (!container) return false;
    const scan=()=>container.querySelectorAll('.component-card').forEach(install);
    scan();
    new MutationObserver(scan).observe(container,{childList:true,subtree:true});
    return true;
  }
  function ready() { if (!start()) { let tries=0; const timer=setInterval(()=>{if(start()||++tries>=80)clearInterval(timer);},100); } }
  if (doc.readyState==='loading') doc.addEventListener('DOMContentLoaded',ready); else ready();
})();
