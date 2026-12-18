/* Prototipo exclusivamente QA: registros ficticios con la forma de Eventos Capillas/Parque.
   No llama a SharePoint, no escribe registros ni cambia el contrato del API existente. */
(() => {
  'use strict';
  const fixtures = [
    { area:'capillas', numeroReferencia:'QA-CAP-001', prevision:'Uso Inmediato',
      servicio:'Cremación', codigoServicio:'VC', numeroServicio:'90001', ubicacion:'Churubusco',
      tiempoCapillas:'12 Horas', tipoAtaud:'Ataud Metalico Basico', titular:'TITULAR PRUEBA CAPILLAS',
      fallecido:'PERSONA PRUEBA CAPILLAS', sexo:'Masculino', motivo:'DATO FICTICIO DE PRUEBA',
      fechaNacimiento:'1950-01-01', fechaDefuncion:'2026-12-01',
      qaComponent:'SERVICIO', qaFinado:['PERSONA','PRUEBA CAPILLAS'], qaTitular:['TITULAR','PRUEBA','CAPILLAS'] },
    { area:'parque', id:'QA-PAR-001', previsionUsoInmediato:'Uso Inmediato',
      tipoServicio:'Inhumación', servicio:'Total Service', seccion:'ORO', manzana:'1', numLoteNicho:'99',
      titular:'TITULAR PRUEBA PARQUE', fallecido:'PERSONA PRUEBA PARQUE', parentescoTitular:'PADRE',
      fechaNacimiento:'1951-01-01', fechaDefuncion:'2026-12-02',
      qaComponent:'LOTE', qaFinado:['PERSONA','PRUEBA PARQUE'], qaTitular:['TITULAR','PRUEBA','PARQUE'] },
    { area:'parque', id:'QA-PAR-002', previsionUsoInmediato:'Uso Inmediato',
      tipoServicio:'Depósito de cenizas', servicio:'Total Service', seccion:'SPN', manzana:'1', numLoteNicho:'98',
      titular:'TITULAR PRUEBA NICHO', fallecido:'PERSONA PRUEBA NICHO', parentescoTitular:'MADRE',
      fechaNacimiento:'1952-01-01', fechaDefuncion:'2026-12-03',
      qaComponent:'NICHO', qaFinado:['PERSONA','PRUEBA NICHO'], qaTitular:['TITULAR','PRUEBA','NICHO'] }
  ];
  const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').trim().toUpperCase().replace(/\s+/g,' ');
  const reference = record => record.area === 'capillas' ? record.numeroReferencia : record.id;
  function lookup(area, key) {
    const matches = fixtures.filter(record => record.area === area && normalize(reference(record)) === normalize(key) &&
      normalize(record.prevision || record.previsionUsoInmediato) === 'USO INMEDIATO');
    return matches.length === 1 ? matches[0] : null;
  }
  function componentEntries(record, type) {
    if (record.qaComponent !== type) return [];
    return record.area === 'capillas' ? [
      ['.component-service-type', record.codigoServicio === 'VC' ? 'VELACION Y CREMACION' : ''],
      ['.component-service-ataud', normalize(record.tipoAtaud)],
      ['.component-service-duracion', normalize(record.tiempoCapillas)],
      ['.component-sucursal', normalize(record.ubicacion)],
      ['.component-service-numero', record.numeroServicio]
    ] : [
      [type === 'LOTE' ? '.component-property-seccion-select' : '.component-property-seccion-input', normalize(record.seccion)],
      ['.component-property-manzana', record.manzana],
      ['.component-property-numero', record.numLoteNicho]
    ];
  }
  function personalEntries(record, finado, titular) {
    const entries = [
      ['#finadoNombres', finado[0]], ['#finadoApellidos', finado[1]],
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
    module.exports = { lookup, componentEntries, personalEntries, normalize, fill };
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
    const description = el('p','Busca por referencia exacta. Los ejemplos son ficticios: no se consultan ni se modifican registros reales.');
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
    let activeRecord=null;
    const reset = () => { activeRecord=null; preview.hidden=true; preview.replaceChildren(); status.textContent=''; };
    const update = () => {
      const source = type.value === 'SERVICIO' ? 'Capillas' : ['LOTE','NICHO'].includes(type.value) ? 'Parque' : '';
      box.hidden = operation.value !== 'USO INMEDIATO' || !source;
      if (source !== area.value) { area.value=source; ref.value=''; reset(); }
      const hint = type.value === 'SERVICIO' ? 'QA-CAP-001' : type.value === 'LOTE' ? 'QA-PAR-001' : 'QA-PAR-002';
      example.textContent = 'Referencia de prueba: ' + hint;
    };
    type.addEventListener('change', () => { reset(); update(); });
    operation.addEventListener('change', () => { reset(); update(); });
    ref.addEventListener('input', reset);
    ref.addEventListener('change', () => { if (!box.hidden && ref.value.trim()) find.click(); });
    ref.addEventListener('keydown', event => { if (event.key==='Enter') { event.preventDefault(); find.click(); } });
    find.addEventListener('click', () => {
      reset();
      if (box.hidden) return;
      const record = lookup(type.value==='SERVICIO'?'capillas':'parque', ref.value);
      if (!record) { status.textContent='No se encontró un registro de prueba con esa referencia. Revisa el origen y el número.'; return; }
      if (record.qaComponent !== type.value) { status.textContent='La referencia corresponde a otro tipo de componente. No se importaron datos.'; return; }
      activeRecord=record;
      status.textContent='Registro encontrado. Revisa los datos antes de incorporarlos.';
      const header = el('strong','Vista previa · datos ficticios');
      const details = el('dl');
      for (const [key,value] of [
        ['Referencia',reference(record)], ['Operación',record.prevision || record.previsionUsoInmediato],
        ['Servicio',record.area==='capillas'?record.servicio:record.tipoServicio],
        ['Ubicación',record.area==='capillas'?record.ubicacion:[record.seccion,record.manzana,record.numLoteNicho].join(' / ')],
        ['Fallecido',record.fallecido], ['Titular o responsable en el registro',record.titular],
        ['Sexo',record.sexo], ['Motivo de fallecimiento',record.motivo], ['Parentesco con titular',record.parentescoTitular],
        ['Tiempo de capilla',record.tiempoCapillas], ['Tipo de ataúd',record.tipoAtaud], ['Número de servicio',record.numeroServicio],
        ['Nacimiento del fallecido',record.fechaNacimiento], ['Defunción',record.fechaDefuncion]
      ]) {
        if (!value) continue;
        const row=el('div'); row.style.cssText='display:flex;flex-wrap:wrap;gap:6px;padding:3px 0';
        const dt=el('dt',key+':'); dt.style.fontWeight='600'; row.append(dt,el('dd',value)); details.append(row);
      }
      const finadoGrid=el('div',null,'form-grid grid-2');
      const names=input(record.qaFinado[0]), last=input(record.qaFinado[1]);
      finadoGrid.append(label('Nombres del finado (confirma)',names),label('Apellidos del finado (confirma)',last));
      const check=el('input'); check.type='checkbox';
      const checkLabel=el('label',null,'check-line'); checkLabel.append(check,doc.createTextNode(' Confirmo que el titular o responsable del registro es el titular del contrato.'));
      const holderGrid=el('div',null,'form-grid grid-3');
      const holder=record.qaTitular.map(input);
      holderGrid.append(label('Nombres titular',holder[0]),label('Apellido paterno',holder[1]),label('Apellido materno',holder[2]));
      holderGrid.hidden=true;
      check.addEventListener('change',()=>{holderGrid.hidden=!check.checked;});
      const disclaimer=el('p','Solo se completan campos compatibles que estén vacíos. No se importan importes, pagos, documentos, identificación ni datos de titular sin tu confirmación. Verifica que la ubicación corresponda a la propiedad vendida.');
      const apply=button('Incorporar datos a la solicitud');
      apply.addEventListener('click', () => {
        if (activeRecord !== record || box.hidden || operation.value !== 'USO INMEDIATO' || record.qaComponent !== type.value ||
            lookup(record.area,ref.value) !== record) return;
        const finado=[names.value.trim(),last.value.trim()];
        if (finado.some(v=>!v) || normalize(finado.join(' '))!==normalize(record.fallecido)) {
          status.textContent='Confirma los nombres y apellidos completos del fallecido tal y como están en el registro.'; return;
        }
        const existingNames=['#finadoNombres','#finadoApellidos'].map(s=>doc.querySelector(s)?.value||'');
        if (existingNames.some((v,i)=>String(v).trim() && normalize(v)!==normalize(finado[i]))) {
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
        const component=componentEntries(record,type.value);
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
