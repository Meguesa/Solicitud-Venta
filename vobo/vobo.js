(() => {
  const API = '/api/solicitud-venta/vobo.php';
  const NOTIFICACION_COBRANZA_API = '/api/solicitud-venta/notificar-cobranza.php';
  const EXPEDIENTE_FINAL_API = '/api/solicitud-venta/notificar-expediente-final.php';
  const listPanel = document.getElementById('listPanel');
  const detailPanel = document.getElementById('detailPanel');
  const requestsList = document.getElementById('requestsList');
  const emptyState = document.getElementById('emptyState');
  const message = document.getElementById('message');

  const FIELD_META = {
    FECHA_SOLICITUD: ['General', 'Fecha'],
    LUGAR: ['General', 'Lugar'],
    ORIGEN_VENTA: ['General', 'Origen de venta'],
    VENDEDOR_NOMBRE: ['General', 'Vendedor'],

    CLIENTE_TIPO_ID: ['Información del cliente', 'Tipo de ID'],
    CLIENTE_NUMERO_ID: ['Información del cliente', 'Número de ID'],
    CLIENTE_RFC: ['Información del cliente', 'R.F.C.'],
    CLIENTE_CURP: ['Información del cliente', 'C.U.R.P.'],
    CLIENTE_NOMBRES: ['Información del cliente', 'Nombre'],
    CLIENTE_NOMBRE: ['Información del cliente', 'Nombre'],
    CLIENTE_APELLIDOS: ['Información del cliente', 'Apellidos'],
    CLIENTE_APELLIDO_PATERNO: ['Información del cliente', 'Apellido paterno'],
    CLIENTE_APELLIDO_MATERNO: ['Información del cliente', 'Apellido materno'],
    CLIENTE_FECHA_NACIMIENTO: ['Información del cliente', 'Fecha de nacimiento'],
    CLIENTE_EDAD: ['Información del cliente', 'Edad'],
    CLIENTE_SEXO: ['Información del cliente', 'Sexo'],
    CLIENTE_ESTADO_CIVIL: ['Información del cliente', 'Estado civil'],
    CLIENTE_NACIONALIDAD: ['Información del cliente', 'Nacionalidad'],
    CLIENTE_REGIMEN_MATRIMONIAL: ['Información del cliente', 'Régimen matrimonial'],
    CLIENTE_TIPO_VIVIENDA: ['Información del cliente', 'Vivienda'],
    CLIENTE_VIVIENDA: ['Información del cliente', 'Vivienda'],
    CLIENTE_ESCOLARIDAD: ['Información del cliente', 'Escolaridad'],
    CLIENTE_DOMICILIO: ['Información del cliente', 'Domicilio actual'],
    CLIENTE_NUMERO: ['Información del cliente', 'Número'],
    CLIENTE_COLONIA: ['Información del cliente', 'Colonia'],
    CLIENTE_ESTADO: ['Información del cliente', 'Provincia / Estado'],
    CLIENTE_CP: ['Información del cliente', 'C.P.'],
    CLIENTE_CIUDAD: ['Información del cliente', 'Ciudad'],
    CLIENTE_MUNICIPIO: ['Información del cliente', 'Municipio'],
    CLIENTE_TELEFONO: ['Información del cliente', 'Teléfono'],
    CLIENTE_CELULAR: ['Información del cliente', 'Celular'],
    CLIENTE_CORREO: ['Información del cliente', 'Correo electrónico'],
    CLIENTE_DOMICILIO_ANTERIOR: ['Información del cliente', 'Domicilio anterior'],
    CLIENTE_ANTIGUEDAD_DOMICILIO_ANTERIOR: ['Información del cliente', 'Antigüedad en domicilio anterior'],
    CLIENTE_NUM_DEPENDIENTES: ['Información del cliente', 'Número de dependientes'],
    CLIENTE_DEPENDIENTES: ['Información del cliente', 'Número de dependientes'],
    CLIENTE_EDADES_DEPENDIENTES: ['Información del cliente', 'Edades de dependientes'],
    CLIENTE_CONYUGE: ['Información del cliente', 'Cónyuge'],
    CONYUGE_FECHA_NACIMIENTO: ['Información del cliente', 'Fecha nacimiento cónyuge'],
    CLIENTE_CONYUGE_FECHA_NACIMIENTO: ['Información del cliente', 'Fecha nacimiento cónyuge'],
    CONYUGE_EDAD: ['Información del cliente', 'Edad cónyuge'],
    CLIENTE_CONYUGE_EDAD: ['Información del cliente', 'Edad cónyuge'],

    LABORAL_EMPRESA: ['Información Laboral', 'Empresa actual'],
    LABORAL_OCUPACION: ['Información Laboral', 'Ocupación'],
    LABORAL_DOMICILIO: ['Información Laboral', 'Domicilio laboral'],
    LABORAL_NUMERO: ['Información Laboral', 'Número'],
    LABORAL_COLONIA: ['Información Laboral', 'Colonia'],
    LABORAL_ESTADO: ['Información Laboral', 'Provincia / Estado'],
    LABORAL_CP: ['Información Laboral', 'C.P.'],
    LABORAL_CIUDAD: ['Información Laboral', 'Ciudad'],
    LABORAL_MUNICIPIO: ['Información Laboral', 'Municipio'],
    LABORAL_TELEFONO: ['Información Laboral', 'Teléfono'],
    LABORAL_EXTENSION: ['Información Laboral', 'Ext.'],
    LABORAL_ACTIVIDAD: ['Información Laboral', 'Actividad en la empresa'],
    LABORAL_SECTOR: ['Información Laboral', 'Sector'],
    LABORAL_ANTIGUEDAD: ['Información Laboral', 'Antigüedad en su empleo actual'],
    LABORAL_ANTIGUEDAD_ANTERIOR: ['Información Laboral', 'Antigüedad en su empleo anterior'],

    SUSTITUTO_NOMBRE: ['Datos Titular Substituto', 'Nombre'],
    SUSTITUTO_DOMICILIO: ['Datos Titular Substituto', 'Domicilio'],
    SUSTITUTO_EDAD: ['Datos Titular Substituto', 'Edad'],
    SUSTITUTO_TELEFONO: ['Datos Titular Substituto', 'Teléfono'],
    SUSTITUTO_PARENTESCO: ['Datos Titular Substituto', 'Parentesco'],
    SUSTITUTO_IDENTIFICACION: ['Datos Titular Substituto', 'I.D.'],
    SUSTITUTO_ID: ['Datos Titular Substituto', 'I.D.'],

    REFERENCIA1_NOMBRE: ['Referencias Familiares', 'Referencia 1 · Nombre'],
    REFERENCIA_1_NOMBRE: ['Referencias Familiares', 'Referencia 1 · Nombre'],
    REFERENCIA1_TELEFONO: ['Referencias Familiares', 'Referencia 1 · Teléfono'],
    REFERENCIA_1_TELEFONO: ['Referencias Familiares', 'Referencia 1 · Teléfono'],
    REFERENCIA1_CELULAR: ['Referencias Familiares', 'Referencia 1 · Celular'],
    REFERENCIA_1_CELULAR: ['Referencias Familiares', 'Referencia 1 · Celular'],
    REFERENCIA2_NOMBRE: ['Referencias Familiares', 'Referencia 2 · Nombre'],
    REFERENCIA_2_NOMBRE: ['Referencias Familiares', 'Referencia 2 · Nombre'],
    REFERENCIA2_TELEFONO: ['Referencias Familiares', 'Referencia 2 · Teléfono'],
    REFERENCIA_2_TELEFONO: ['Referencias Familiares', 'Referencia 2 · Teléfono'],
    REFERENCIA2_CELULAR: ['Referencias Familiares', 'Referencia 2 · Celular'],
    REFERENCIA_2_CELULAR: ['Referencias Familiares', 'Referencia 2 · Celular'],

    BANCO1_NOMBRE: ['Información Financiera y de Crédito', 'Banco 1 · Nombre'],
    BANCO_1_NOMBRE: ['Información Financiera y de Crédito', 'Banco 1 · Nombre'],
    BANCO1_TIPO_CUENTA: ['Información Financiera y de Crédito', 'Banco 1 · Tipo de cuenta'],
    BANCO_1_TIPO_CUENTA: ['Información Financiera y de Crédito', 'Banco 1 · Tipo de cuenta'],
    BANCO1_NUMERO_CUENTA: ['Información Financiera y de Crédito', 'Banco 1 · Número de cuenta'],
    BANCO_1_NUMERO_CUENTA: ['Información Financiera y de Crédito', 'Banco 1 · Número de cuenta'],
    BANCO2_NOMBRE: ['Información Financiera y de Crédito', 'Banco 2 · Nombre'],
    BANCO_2_NOMBRE: ['Información Financiera y de Crédito', 'Banco 2 · Nombre'],
    BANCO2_TIPO_CUENTA: ['Información Financiera y de Crédito', 'Banco 2 · Tipo de cuenta'],
    BANCO_2_TIPO_CUENTA: ['Información Financiera y de Crédito', 'Banco 2 · Tipo de cuenta'],
    BANCO2_NUMERO_CUENTA: ['Información Financiera y de Crédito', 'Banco 2 · Número de cuenta'],
    BANCO_2_NUMERO_CUENTA: ['Información Financiera y de Crédito', 'Banco 2 · Número de cuenta'],

    PAQUETE: ['Información de la Venta', 'Paquete / Plan'],
    DESCRIPCION_VENTA: ['Información de la Venta', 'Descripción de la venta'],

    FORMA_PAGO: ['Importe y Forma de Pago', 'Forma de pago'],
    PRECIO_TOTAL: ['Importe y Forma de Pago', 'Precio total'],
    PRECIO_TOTAL_SIN_INTERESES: ['Importe y Forma de Pago', 'Precio de venta (sin intereses)'],
    ENGANCHE: ['Importe y Forma de Pago', 'Enganche'],
    SALDO: ['Importe y Forma de Pago', 'Saldo'],
    NUMERO_MENSUALIDADES: ['Importe y Forma de Pago', 'Número de mensualidades'],
    IMPORTE_MENSUALIDAD: ['Importe y Forma de Pago', 'Importe de mensualidad'],
    DIA_PAGO: ['Importe y Forma de Pago', 'Día de pago'],
    METODO_PAGO: ['Importe y Forma de Pago', 'Método de pago'],

    FINANCIAMIENTO_MODALIDAD: ['Información Financiera y de Crédito', 'Modalidad de financiamiento'],
    FINANCIAMIENTO_VALOR_TOTAL_CON_INTERESES: ['Información Financiera y de Crédito', 'Valor total con intereses'],
    FINANCIAMIENTO_INICIAL: ['Información Financiera y de Crédito', 'Inicial'],
    FINANCIAMIENTO_SALDO: ['Información Financiera y de Crédito', 'Saldo'],
    FINANCIAMIENTO_MENSUALIDADES: ['Información Financiera y de Crédito', 'Mensualidades'],
    FINANCIAMIENTO_IMPORTE_MENSUAL: ['Información Financiera y de Crédito', 'Importe mensual'],
    FINANCIAMIENTO_FECHA_INICIO: ['Información Financiera y de Crédito', 'Fecha de inicio'],
    FINANCIAMIENTO_PERIODO_PAGOS: ['Información Financiera y de Crédito', 'Periodo de pagos'],
    FINANCIAMIENTO_PAGOS_ANUALES: ['Información Financiera y de Crédito', 'Pagos anuales'],
    FINANCIAMIENTO_PRECIO_LISTA: ['Información Financiera y de Crédito', 'Precio de lista'],
    FINANCIAMIENTO_BONIFICACION: ['Información Financiera y de Crédito', 'Bonificación'],
    FINANCIAMIENTO_MONTO_FINANCIAR: ['Información Financiera y de Crédito', 'Monto a financiar'],
    FINANCIAMIENTO_INTERES: ['Información Financiera y de Crédito', 'Interés (%)'],
    FINANCIAMIENTO_TOTAL_PAGAR: ['Información Financiera y de Crédito', 'Pagos financiados (sin enganche)'],
    FINANCIAMIENTO_CONFORMIDAD: ['Información Financiera y de Crédito', 'Conformidad del financiamiento'],

    OBSERVACIONES_SOLICITUD: ['Observaciones', 'Observaciones de la solicitud'],

    FINADO_NOMBRE: ['Uso inmediato', 'Nombre del finado'],
    FINADO_FECHA_NACIMIENTO: ['Uso inmediato', 'Fecha de nacimiento del finado'],
    FINADO_FECHA_DEFUNCION: ['Uso inmediato', 'Fecha de defunción'],
    FINADO_EDAD: ['Uso inmediato', 'Edad del finado'],
    FINADO_SEXO: ['Uso inmediato', 'Sexo del finado'],
    FINADO_ESTADO_CIVIL: ['Uso inmediato', 'Estado civil del finado'],
    FINADO_LUGAR_DEFUNCION: ['Uso inmediato', 'Lugar de defunción'],
    FINADO_CAUSA_DEFUNCION: ['Uso inmediato', 'Causa de defunción']
  };

  const SYSTEM_KEYS = new Set([
    'TITLE', 'ID', 'MODIFICADO', 'MODIFIED', 'CREADO', 'CREATED',
    'AUTHORLOOKUPID', 'EDITORLOOKUPID', 'APPAUTHORLOOKUPID', 'APPEDITORLOOKUPID',
    'DATOS_ADJUNTOS', 'ATTACHMENTS', 'CONTENTTYPE',
    'COBRANZA_ESTATUS', 'COBRANZA_PAGO_INICIAL_VALIDADO', 'COBRANZA_INFORMACION_VALIDADA',
    'CONTRATO_ESTATUS', 'FIRMA_DIRECCION_ESTATUS', 'FIRMA_CLIENTE_FINAL_ESTATUS',
    'VOBO_ESTATUS', 'VOBO_POR', 'VOBO_FECHA',
    'PROCAP_NUMERO', 'PROCAP_ESTATUS', 'PROCAP_FECHA', 'PROCAP_CAPTURADO_POR'
  ]);

  const btnAprobar = document.getElementById('btnAprobarVobo');
  const btnSolicitarCorreccion = document.getElementById('btnSolicitarCorreccion');
  const correctionPanel = document.getElementById('correctionPanel');
  const correctionReason = document.getElementById('correctionReason');
  const btnCancelCorrection = document.getElementById('btnCancelCorrection');
  const btnConfirmCorrection = document.getElementById('btnConfirmCorrection');
  const etapa = String(window.SOLICITUD_VOBO_ETAPA || 'comercial').toLowerCase();
  const esCobranza = etapa === 'cobranza';

  document.getElementById('btnRecargar')?.addEventListener('click', cargarBandeja);
  document.getElementById('btnBack')?.addEventListener('click', mostrarBandeja);
  btnAprobar?.addEventListener('click', aprobarVobo);
  btnSolicitarCorreccion?.addEventListener('click', mostrarCorreccion);
  btnCancelCorrection?.addEventListener('click', ocultarCorreccion);
  btnConfirmCorrection?.addEventListener('click', enviarCorreccion);
  document.getElementById('btnReintentarNotificacion')?.addEventListener('click', reintentarNotificacionComercial);

  iniciarSeguimientoGerencial();
  iniciarHistorial();
  cargarBandeja();

  function iniciarHistorial() {
    const input=document.getElementById('historialFolio');
    document.getElementById('historialBuscar')?.addEventListener('click',()=>consultarHistorial(String(input?.value||'').trim().toUpperCase(),document.getElementById('historialResultado')));
    document.getElementById('historialDetalleBtn')?.addEventListener('click',()=>consultarHistorial(obtenerFolioActual(),document.getElementById('historialDetalleResultado')));
  }
  async function consultarHistorial(folio,contenedor) {
    if(!contenedor)return;
    const consulta=String(Number(contenedor.dataset.consulta||0)+1);contenedor.dataset.consulta=consulta;
    contenedor.textContent='';
    if(!/^SV-\d{4}-\d{6,}$/.test(folio)){contenedor.textContent='Captura un folio válido.';return;}
    contenedor.textContent='Consultando evidencia de '+folio+'…';
    try {
      const data=await llamarApi({accion:'historial',folio});
      if(contenedor.dataset.consulta!==consulta)return;
      contenedor.textContent='';
      if(!(data.historial||[]).length){contenedor.textContent='No hay versiones resguardadas por esta funcionalidad. Las correcciones anteriores a su implementación pueden no tener evidencia histórica.';return;}
      const aviso=document.createElement('p');aviso.className='muted';aviso.textContent='Comparación contra los datos actuales de '+folio+'. No se modifica la solicitud.';contenedor.appendChild(aviso);
      const texto=(v,existe)=>!existe?'No existía':v===null?'Sin valor':v===''?'Vacío':typeof v==='boolean'?(v?'Sí':'No'):String(v);
      for(const h of data.historial){
        const version=document.createElement('details');version.className='component-item';
        const summary=document.createElement('summary');
        summary.textContent=(h.etapa==='cobranza'?'Cobranza':'Comercial')+' · '+new Date(h.fecha).toLocaleString('es-MX',{timeZone:'America/Monterrey'})+' · '+(h.confirmada?'Devolución confirmada':'Respaldo sin confirmación de devolución');
        version.appendChild(summary);
        for(const [label,value] of [['Revisor',h.revisor],['Motivo de corrección',h.motivo],['PDF original',h.pdfOriginalResguardado?'Resguardado':'No se encontró un PDF preliminar guardado; consultar los campos y documentos conservados.']]){
          const p=document.createElement('p');const b=document.createElement('strong');b.textContent=label+': ';p.append(b,document.createTextNode(String(value||'—')));version.appendChild(p);
        }
        for(const c of h.componentes||[]){
          const t=document.createElement('h4');t.textContent='Componente '+c.numero;version.appendChild(t);
          const solo=document.createElement('input');solo.type='checkbox';solo.checked=true;
          const label=document.createElement('label');label.append(solo,document.createTextNode(' Mostrar únicamente campos modificados'));version.appendChild(label);
          const wrap=document.createElement('div');wrap.className='seguimiento-tabla-wrap';const table=document.createElement('table');table.className='seguimiento-tabla';
          const head=document.createElement('thead'),tr=document.createElement('tr');
          ['Campo','Versión anterior','Versión actual'].forEach(v=>{const th=document.createElement('th');th.textContent=v;tr.appendChild(th);});head.appendChild(tr);table.appendChild(head);
          const tbody=document.createElement('tbody');table.appendChild(tbody);wrap.appendChild(table);version.appendChild(wrap);
          function render(){tbody.textContent='';for(const campo of c.campos||[]){if(solo.checked&&!campo.cambio)continue;const row=document.createElement('tr');[campo.etiqueta,texto(campo.antes,campo.existeAntes),texto(campo.actual,campo.existeActual)].forEach(v=>{const td=document.createElement('td');td.textContent=v;row.appendChild(td);});tbody.appendChild(row);}if(!tbody.children.length){const row=document.createElement('tr');const td=document.createElement('td');td.colSpan=3;td.textContent='Sin diferencias en los campos comparados.';row.appendChild(td);tbody.appendChild(row);}}
          solo.addEventListener('change',render);render();
        }
        const title=document.createElement('h4');title.textContent='Documentos de esta versión';version.appendChild(title);
        if(!(h.documentos||[]).length){const p=document.createElement('p');p.textContent='No había archivos visibles para resguardar.';version.appendChild(p);}
        for(const d of h.documentos||[]){
          const p=document.createElement('p');const a=document.createElement('a');
          a.href='/api/solicitud-venta/historial-archivo.php?folio='+encodeURIComponent(folio)+'&revision='+encodeURIComponent(h.revision)+'&numero='+encodeURIComponent(d.numero);
          a.textContent=d.nombre+' · Descargar copia original';p.appendChild(a);version.appendChild(p);
        }
        contenedor.appendChild(version);
      }
    } catch(e){if(contenedor.dataset.consulta===consulta)contenedor.textContent='Historial no disponible: '+e.message;}
  }

  function iniciarSeguimientoGerencial() {
    const panel = document.getElementById('seguimientoGerencial');
    if (!panel) return;
    let datos = [], limite = 100, cargado = false, cargando = false;
    const el = id => document.getElementById(id);
    const estados = ['EN CAPTURA','PENDIENTE FIRMA','VOBO COMERCIAL','VOBO COBRANZA','EN CORRECCION','APROBADA','CANCELADA','REVISAR CONSISTENCIA','ESTATUS NO CLASIFICADO'];
    const nombres = {'EN CAPTURA':'En captura','PENDIENTE FIRMA':'Pendiente de firma','VOBO COMERCIAL':'Vo.Bo. Comercial','VOBO COBRANZA':'Vo.Bo. Cobranza','EN CORRECCION':'En corrección','APROBADA':'Aprobada','CANCELADA':'Cancelada','REVISAR CONSISTENCIA':'Revisar consistencia','ESTATUS NO CLASIFICADO':'Estatus no clasificado'};
    const tramite = r => !['APROBADA','CANCELADA'].includes(r.etapa);
    estados.forEach(e=>el('sgEtapa').add(new Option(nombres[e],e)));
    function opciones(id,valores) {
      const select=el(id), previo=select.value;
      while(select.options.length>1)select.remove(1);
      [...new Set(valores.filter(Boolean))].sort((a,b)=>a.localeCompare(b,'es')).forEach(v=>select.add(new Option(v,v)));
      select.value=Array.from(select.options).some(o=>o.value===previo)?previo:'';
    }
    function render() {
      const filtro=el('sgEtapa').value, busca=el('sgBuscar').value.trim().toLowerCase();
      const asesor=el('sgAsesor').value, suc=el('sgSucursal').value, desde=el('sgDesde').value, hasta=el('sgHasta').value;
      const base=datos.filter(r=>{
        const fecha=String(r.fecha||'').slice(0,10);
        return (!busca || (r.folio+' '+r.vendedor).toLowerCase().includes(busca))
          && (!asesor || r.vendedor===asesor)
          && (!suc || String(r.sucursales||'').split(' / ').includes(suc))
          && (!desde || (fecha && fecha>=desde)) && (!hasta || (fecha && fecha<=hasta));
      });
      const filas=base.filter(r=>filtro==='TODAS'||(filtro==='TRAMITE'?tramite(r):r.etapa===filtro));
      const resumen=el('sgResumen'); resumen.textContent='';
      [['En trámite',base.filter(tramite).length],['En corrección',base.filter(r=>r.etapa==='EN CORRECCION').length],['Aprobadas',base.filter(r=>r.etapa==='APROBADA').length],['Revisar datos',base.filter(r=>['REVISAR CONSISTENCIA','ESTATUS NO CLASIFICADO'].includes(r.etapa)).length]].forEach(([k,v])=>resumen.appendChild(summaryItem(k,String(v))));
      const tbody=el('sgFilas'); tbody.textContent='';
      filas.slice(0,limite).forEach(r=>{
        const tr=document.createElement('tr');
        [r.folio+' · '+(formatearFecha(r.fecha)||'—'),r.vendedor||'—',r.sucursales||'—',(nombres[r.etapa]||r.etapa)+(r.origenCorreccion?' · '+r.origenCorreccion:''),r.ultimaModificacion?new Date(r.ultimaModificacion).toLocaleString('es-MX',{timeZone:'America/Monterrey'}):'No disponible'].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.appendChild(td);});
        tbody.appendChild(tr);
      });
      el('sgEstado').textContent=filas.length+' solicitud(es) · '+Math.min(limite,filas.length)+' visibles';
      el('sgMas').hidden=filas.length<=limite;
    }
    async function cargar() {
      if(cargando)return;cargando=true;el('sgRecargar').disabled=true;el('sgEstado').textContent='Consultando SharePoint…';
      try {
        const r=await llamarApi({accion:'seguimiento'});datos=Array.isArray(r.solicitudes)?r.solicitudes:[];cargado=true;limite=100;
        opciones('sgAsesor',datos.map(x=>x.vendedor));opciones('sgSucursal',datos.flatMap(x=>String(x.sucursales||'').split(' / ')));render();
      }catch(e){datos=[];cargado=false;el('sgFilas').textContent='';el('sgResumen').textContent='';el('sgMas').hidden=true;el('sgEstado').textContent='No se pudo consultar el seguimiento: '+e.message;}
      finally{cargando=false;el('sgRecargar').disabled=false;}
    }
    panel.addEventListener('toggle',()=>{if(panel.open&&!cargado)cargar();});
    el('sgRecargar').addEventListener('click',cargar);
    el('sgMas').addEventListener('click',()=>{limite+=100;render();});
    ['sgBuscar','sgEtapa','sgAsesor','sgSucursal','sgDesde','sgHasta'].forEach(id=>el(id).addEventListener(id==='sgBuscar'?'input':'change',()=>{limite=100;if(cargado)render();}));
  }

  async function cargarBandeja() {
    mostrarMensaje('Consultando solicitudes pendientes...');
    try {
      const data = await llamarApi({ accion: 'listar' });
      renderBandeja(data.solicitudes || []);
      renderCorrecciones(Array.isArray(data.correcciones) ? data.correcciones : []);
      mostrarMensaje('');
    } catch (error) {
      mostrarMensaje(error.message || String(error), 'error');
    }
  }

  function renderBandeja(items) {
    requestsList.textContent = '';
    document.getElementById('listCount').textContent = `${items.length} solicitud(es) pendiente(s)`;
    emptyState.hidden = items.length !== 0;

    items.forEach((item) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'request-card';
      button.innerHTML = `
        ${requestCell('Folio', escapeHtml(item.folio || ''))}
        ${requestCell('Cliente', escapeHtml(item.cliente || ''))}
        ${requestCell('Vendedor', escapeHtml(item.vendedor || ''))}
        ${requestCell('Componentes', String(item.componentes || 1))}
        <div class="request-cell request-price">${[...(item.formaPagoPresentacion ? [['Forma de pago', item.formaPagoPresentacion]] : []), ...resumenImportes(item)].map(([label, value]) => `<span>${escapeHtml(label)}</span><strong>${escapeHtml(value)}</strong>`).join('')}</div>
      `;
      button.addEventListener('click', () => cargarDetalle(item.folio));
      requestsList.appendChild(button);
    });
  }

  function renderCorrecciones(items) {
    const lista = document.getElementById('correccionesList');
    if (!lista) return;
    lista.textContent = '';
    document.getElementById('correccionesCount').textContent = items.length + ' solicitud(es) en corrección — seguimiento, sin autorización.';
    items.forEach(item => {
      const card = document.createElement('article');
      card.className = 'request-card';
      card.innerHTML = requestCell('Folio',escapeHtml(item.folio||'')) +
        requestCell('Vendedor',escapeHtml(item.vendedor||'')) +
        requestCell('Origen',escapeHtml(item.origen||'')) +
        requestCell('Estado',escapeHtml(item.estatus==='BORRADOR'?'BORRADOR · CORRECCIÓN EN CURSO':item.estatus||'CORRECCION')) +
        requestCell('Motivo',escapeHtml(item.motivo||'Sin motivo disponible'));
      lista.appendChild(card);
    });
  }

  async function cargarDetalle(folio) {
    mostrarMensaje(`Cargando ${folio}...`);
    try {
      const data = await llamarApi({ accion: 'detalle', folio });
      renderDetalle(data);
      if (!esCobranza) {
        cargarEstadoNotificacionComercial(folio).catch((error) => {
          const estado = document.getElementById('notificacionComercialEstado');
          if (estado) estado.textContent = 'No fue posible consultar la evidencia de notificación: ' + (error.message || error);
        });
      }
      listPanel.hidden = true;
      detailPanel.hidden = false;
      detailPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      mostrarMensaje('');
    } catch (error) {
      mostrarMensaje(error.message || String(error), 'error');
    }
  }

  function renderDetalle(data) {
    const historialContenedor=document.getElementById('historialDetalleResultado');
    if(historialContenedor){historialContenedor.dataset.consulta=String(Number(historialContenedor.dataset.consulta||0)+1);historialContenedor.textContent='';}
    const resumen = data.resumen || {};
    document.getElementById('detailFolio').textContent = data.folio || 'Solicitud';
    document.getElementById('detailClient').textContent = resumen.cliente || '';
    document.getElementById('detailStatus').textContent = resumen.estatus || '';

    const summaryGrid = document.getElementById('summaryGrid');
    summaryGrid.textContent = '';
    [
      ['Fecha', formatearFecha(resumen.fecha)],
      ['Vendedor', resumen.vendedor || '—'],
      ['Tipo de venta', resumen.tipoVenta || '—'],
      ['Lugar', resumen.lugar || '—'],
      ['Forma de pago', resumen.formaPagoPresentacion || resumen.formaPago || '—'],
      ['Método de pago', resumen.metodoPago || '—'],
      ...resumenImportes(resumen),
      ['Estatus', resumen.estatus || '—']
    ].forEach(([label, value]) => summaryGrid.appendChild(summaryItem(label, value)));

    const componentsList = document.getElementById('componentsList');
    componentsList.textContent = '';
    (data.componentes || []).forEach((item) => componentsList.appendChild(componentItem(item)));

    const documentsList = document.getElementById('documentsList');
    documentsList.textContent = '';
    (data.documentos || []).forEach((item) => {
      const div = document.createElement('div');
      const recibido = ['RECIBIDO', 'FIRMADO', 'NO APLICA'].includes(String(item.estado || '').toUpperCase());
      div.className = `document-item ${recibido ? 'received' : 'pending'}`;
      div.innerHTML = `<span>${escapeHtml(item.nombre || '')}</span><strong>${escapeHtml(item.estado || 'PENDIENTE')}</strong>`;
      documentsList.appendChild(div);
    });

    renderInformacionCapturada(data.detalle || []);
  }

  function renderInformacionCapturada(items) {
    const detailFields = document.getElementById('detailFields');
    detailFields.textContent = '';

    const grupos = new Map();
    items.forEach((item) => {
      const etiquetaOrigen = String(item.etiqueta || '').trim();
      const key = normalizarClave(etiquetaOrigen);
      if (!key || SYSTEM_KEYS.has(key) || key.endsWith('LOOKUPID')) return;

      const meta = obtenerMetaCampo(key, etiquetaOrigen);
      if (!meta) return;
      const valor = formatearValor(item.valor);
      if (!valor || valor === '—') return;

      if (!grupos.has(meta.seccion)) grupos.set(meta.seccion, []);
      grupos.get(meta.seccion).push({ etiqueta: meta.etiqueta, valor });
    });

    grupos.forEach((campos, seccion) => {
      const heading = document.createElement('h4');
      heading.className = 'detail-section-heading';
      heading.textContent = seccion;
      detailFields.appendChild(heading);

      campos.forEach((item) => {
        const div = document.createElement('div');
        div.className = 'detail-field';
        div.innerHTML = `<span>${escapeHtml(item.etiqueta)}</span><strong>${escapeHtml(item.valor)}</strong>`;
        detailFields.appendChild(div);
      });
    });

    if (!detailFields.children.length) {
      const empty = document.createElement('p');
      empty.className = 'muted detail-empty';
      empty.textContent = 'No hay información adicional capturada para mostrar.';
      detailFields.appendChild(empty);
    }
  }

  function obtenerMetaCampo(key, etiquetaOrigen) {
    const exacta = FIELD_META[key];
    if (exacta) return { seccion: exacta[0], etiqueta: exacta[1] };

    if (key.startsWith('CLIENTE_')) return { seccion: 'Información del cliente', etiqueta: humanizarEtiqueta(key.slice(8)) };
    if (key.startsWith('LABORAL_')) return { seccion: 'Información Laboral', etiqueta: humanizarEtiqueta(key.slice(8)) };
    if (key.startsWith('SUSTITUTO_')) return { seccion: 'Datos Titular Substituto', etiqueta: humanizarEtiqueta(key.slice(10)) };
    if (key.startsWith('REFERENCIA1_') || key.startsWith('REFERENCIA_1_')) return { seccion: 'Referencias Familiares', etiqueta: `Referencia 1 · ${humanizarEtiqueta(key.replace(/^REFERENCIA_?1_/, ''))}` };
    if (key.startsWith('REFERENCIA2_') || key.startsWith('REFERENCIA_2_')) return { seccion: 'Referencias Familiares', etiqueta: `Referencia 2 · ${humanizarEtiqueta(key.replace(/^REFERENCIA_?2_/, ''))}` };
    if (key.startsWith('BANCO1_') || key.startsWith('BANCO_1_')) return { seccion: 'Información Financiera y de Crédito', etiqueta: `Banco 1 · ${humanizarEtiqueta(key.replace(/^BANCO_?1_/, ''))}` };
    if (key.startsWith('BANCO2_') || key.startsWith('BANCO_2_')) return { seccion: 'Información Financiera y de Crédito', etiqueta: `Banco 2 · ${humanizarEtiqueta(key.replace(/^BANCO_?2_/, ''))}` };
    if (key.startsWith('FINANCIAMIENTO_')) return { seccion: 'Información Financiera y de Crédito', etiqueta: humanizarEtiqueta(key.slice(15)) };
    if (key.startsWith('FINADO_')) return { seccion: 'Uso inmediato', etiqueta: humanizarEtiqueta(key.slice(7)) };
    if (key.startsWith('UI_')) return { seccion: 'Uso inmediato', etiqueta: humanizarEtiqueta(key.slice(3)) };

    const permitidas = new Set(['PAQUETE', 'DESCRIPCION_VENTA', 'FORMA_PAGO', 'PRECIO_TOTAL', 'ENGANCHE', 'SALDO', 'NUMERO_MENSUALIDADES', 'IMPORTE_MENSUALIDAD', 'DIA_PAGO', 'METODO_PAGO', 'OBSERVACIONES_SOLICITUD', 'ORIGEN_VENTA', 'LUGAR', 'FECHA_SOLICITUD', 'VENDEDOR_NOMBRE']);
    if (!permitidas.has(key)) return null;
    return { seccion: 'Información capturada', etiqueta: humanizarEtiqueta(etiquetaOrigen) };
  }

  function componentItem(item) {
    const article = document.createElement('article');
    article.className = 'component-item';
    const tipo = String(item.tipo || '').toUpperCase();
    const fields = [
      ['Operación', item.operacion],
      ['Tipo de venta ProcaP', item.tipoVentaProcap],
      ['Sucursal', item.sucursal],
      ['Referencia / Clave', item.referencia],
      ['Precio base', moneda(item.precioBase)],
      ['Monto asignado', moneda(item.monto)]
    ];

    if (tipo === 'SERVICIO') {
      fields.push(
        ['Servicio', item.servicioTipo],
        ['Ataúd', item.servicioAtaud],
        ['Urna', item.servicioUrna],
        ['Duración', item.servicioDuracion]
      );
    } else {
      fields.push(
        ['Subtipo', item.propiedadTipo],
        ['Sección', item.propiedadSeccion],
        ['Manzana', item.propiedadManzana],
        ['Número', item.propiedadNumero],
        ['Clave de propiedad', item.propiedadClave]
      );
    }

    article.innerHTML = `
      <div class="component-title">
        <strong>Componente ${Number(item.numero || 0)} · ${escapeHtml(tipo || 'SIN TIPO')}</strong>
        <strong>${moneda(item.monto)}</strong>
      </div>
      <div class="component-grid">
        ${fields.filter(([, value]) => value !== null && value !== undefined && String(value) !== '').map(([label, value]) => `
          <div class="component-field"><span>${escapeHtml(label)}</span><strong>${escapeHtml(String(value))}</strong></div>
        `).join('')}
      </div>
    `;
    return article;
  }

  function summaryItem(label, value) {
    const div = document.createElement('div');
    div.className = 'summary-item';
    div.innerHTML = `<span>${escapeHtml(label)}</span><strong>${escapeHtml(String(value))}</strong>`;
    return div;
  }

  function requestCell(label, value) {
    return `<div class="request-cell"><span>${escapeHtml(label)}</span><strong>${value}</strong></div>`;
  }

  function mostrarBandeja() {
    detailPanel.hidden = true;
    listPanel.hidden = false;
    listPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function obtenerFolioActual() {
    const folio = String(document.getElementById('detailFolio')?.textContent || '').trim().toUpperCase();
    return /^SV-\d{4}-\d{6,}$/.test(folio) ? folio : '';
  }

  function bloquearDecision(value) {
    [btnAprobar, btnSolicitarCorreccion, btnCancelCorrection, btnConfirmCorrection].forEach((button) => {
      if (button) button.disabled = Boolean(value);
    });
    if (correctionReason) correctionReason.disabled = Boolean(value);
  }

  async function aprobarVobo() {
    const folio = obtenerFolioActual();
    if (!folio) {
      mostrarMensaje('No se pudo identificar el folio de la solicitud.', 'error');
      return;
    }

    const destino = esCobranza
      ? 'La solicitud quedará APROBADA.'
      : 'La solicitud pasará a Vo.Bo. de Cobranza.';
    const titulo = esCobranza ? 'Vo.Bo. de Cobranza' : 'Vo.Bo. Comercial';
    if (!window.confirm(`¿Aprobar ${titulo} de ${folio}?\n\n${destino}`)) return;

    bloquearDecision(true);
    mostrarMensaje(`Aprobando ${folio}...`);
    try {
      const data = await llamarApi({ accion: 'aprobar', folio });
      let avisoNotificacion = '';

      if (!esCobranza) {
        try {
          const notificacion = await notificarCobranza(folio);
          avisoNotificacion = ` ${notificacion.message || 'Se notificó al área de Cobranza.'}`;
        } catch (notificationError) {
          console.error('La solicitud avanzó a Cobranza pero falló la notificación:', notificationError);
          avisoNotificacion = ' La solicitud sí pasó a Cobranza, pero no fue posible enviar la notificación automática.';
        }
      } else {
        try {
          mostrarMensaje(`Solicitud ${folio} aprobada. Generando PDF y enviando expediente final...`);
          const envioFinal = await notificarExpedienteFinal(folio);
          avisoNotificacion = ` ${envioFinal.message || 'El expediente final fue enviado por correo.'}`;
        } catch (notificationError) {
          console.error('La solicitud fue aprobada pero falló el envío del expediente final:', notificationError);
          avisoNotificacion = ' La solicitud sí quedó APROBADA, pero no fue posible enviar automáticamente el expediente final.';
        }
      }

      document.getElementById('detailStatus').textContent = data.estatus || (esCobranza ? 'APROBADA' : 'PENDIENTE COBRANZA');
      mostrarMensaje((data.message || `${folio} aprobado correctamente.`) + avisoNotificacion, 'ok');
      window.setTimeout(() => window.location.reload(), esCobranza ? 3000 : 1500);
    } catch (error) {
      mostrarMensaje(error.message || String(error), 'error');
      bloquearDecision(false);
    }
  }

  function mostrarCorreccion() {
    if (!correctionPanel) return;
    correctionPanel.hidden = false;
    correctionReason?.focus();
    correctionPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function ocultarCorreccion() {
    if (correctionPanel) correctionPanel.hidden = true;
    if (correctionReason) correctionReason.value = '';
  }

  async function enviarCorreccion() {
    const folio = obtenerFolioActual();
    const motivo = String(correctionReason?.value || '').trim();
    if (!folio) {
      mostrarMensaje('No se pudo identificar el folio de la solicitud.', 'error');
      return;
    }
    if (motivo.length < 5) {
      correctionReason?.focus();
      mostrarMensaje('Escribe un motivo de corrección claro antes de continuar.', 'error');
      return;
    }

    const origen = esCobranza ? 'Cobranza' : 'Vo.Bo. Comercial';
    if (!window.confirm(`¿Enviar ${folio} a CORRECCION desde ${origen}?\n\nEl motivo quedará registrado para el vendedor.`)) return;

    bloquearDecision(true);
    mostrarMensaje(`Enviando ${folio} a corrección...`);
    try {
      const data = await llamarApi({ accion: 'correccion', folio, motivo });
      document.getElementById('detailStatus').textContent = data.estatus || 'CORRECCION';
      const n = data.notificacionCorreccion || {};
      if (n.estado === 'ACEPTADO_POR_GRAPH') {
        mostrarMensaje((data.message || 'Corrección registrada.') + ' Correo aceptado por Microsoft 365.' + (n.evidencia ? '' : ' No se pudo guardar la evidencia del correo.'), n.evidencia?'ok':'error');
      } else {
        mostrarMensaje((data.message || 'Corrección registrada.') + ' No hay confirmación del correo (' + (n.estado || 'SIN_CONFIRMACION') + '). La corrección está guardada; avisa al vendedor desde Mis solicitudes. No repitas el rechazo.', 'error');
      }
      if (data.historialAdvertencia) mostrarMensaje(String(data.historialAdvertencia) + ' ' + (data.message || 'Corrección registrada.'), 'error');
      ocultarCorreccion();
      mostrarBandeja();
      try {
        const actualizado=await llamarApi({accion:'listar'});
        renderBandeja(actualizado.solicitudes||[]);
        renderCorrecciones(actualizado.correcciones||[]);
      } catch (_) { /* Conservar el resultado de la decisión y permitir actualización manual. */ }
      bloquearDecision(false);
    } catch (error) {
      mostrarMensaje(error.message || String(error), 'error');
      bloquearDecision(false);
    }
  }

  async function notificarCobranza(folio) {
    const response = await fetch(NOTIFICACION_COBRANZA_API, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ folio })
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.ok) throw new Error(data?.message || data?.error || `HTTP ${response.status}`);
    return data;
  }

  async function notificarExpedienteFinal(folio) {
    const response = await fetch(EXPEDIENTE_FINAL_API, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ folio })
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.ok) throw new Error(data?.message || data?.error || `HTTP ${response.status}`);
    return data;
  }

  async function llamarApi(payload) {
    const response = await fetch(API, {
      method: 'POST',
      cache: 'no-store',
      headers: {
        'Content-Type': 'application/json',
        ...(payload?.accion === 'notificacion_reintentar'
          ? { 'X-SV-Notification-Retry': String(window.SOLICITUD_RETRY_TOKEN || '') }
          : {})
      },
      body: JSON.stringify(payload)
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.ok) throw new Error(data?.message || data?.error || `HTTP ${response.status}`);
    return data;
  }

  async function cargarEstadoNotificacionComercial(folio) {
    const aviso = document.getElementById('notificacionComercialEstado');
    const boton = document.getElementById('btnReintentarNotificacion');
    if (!aviso || !boton) return;
    boton.hidden = true;
    aviso.textContent = 'Consultando el estado del correo...';
    const data = await llamarApi({ accion: 'notificacion_estado', folio });
    if (obtenerFolioActual() !== folio) return;
    const nombres = {
      ACEPTADO_POR_GRAPH: 'Aceptado por Microsoft Graph',
      NO_ENVIADO: 'Envío rechazado',
      SIN_CONFIRMACION: 'Sin confirmación',
      SIN_REGISTRO: 'Sin evidencia de envío',
      REINTENTO_EN_PROCESO: 'Reintento en revisión'
    };
    aviso.textContent = `${nombres[data.estado] || data.estado}: ${data.message || ''}`;
    boton.hidden = !data.reintentoPermitido;
    boton.disabled = false;
  }

  async function reintentarNotificacionComercial() {
    const folio = obtenerFolioActual();
    const boton = document.getElementById('btnReintentarNotificacion');
    if (!folio || !boton) return;
    if (!window.confirm(
      `¿Reintentar el aviso a Gerencia Comercial de ${folio}?\n\nSolo procede con rechazo confirmado. La solicitud no se duplicará.`
    )) return;
    boton.disabled = true;
    try {
      const data = await llamarApi({ accion: 'notificacion_reintentar', folio });
      mostrarMensaje(data.message || 'Solicitud de reenvío procesada.', 'ok');
    } catch (error) {
      mostrarMensaje('No fue posible confirmar el reenvío: ' + (error.message || error), 'error');
    } finally {
      await cargarEstadoNotificacionComercial(folio).catch(() => { boton.hidden = true; });
    }
  }

  function mostrarMensaje(text, type = '') {
    message.textContent = text || '';
    message.className = `message ${type}`.trim();
  }

  function monedaImporte(value) {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) return 'No disponible';
    return moneda(value);
  }

  function resumenImportes(item) {
    const credito = item.credito === true || normalizarClave(item.formaPago) === 'CREDITO';
    if (!credito) return [['Precio total', monedaImporte(item.precioTotal)]];
    const campos = [['Precio de lista', monedaImporte(item.precioLista)]];
    if (item.precioTotal !== item.precioLista) campos.push(['Precio de venta (sin intereses)', monedaImporte(item.precioTotal)]);
    campos.push(['Valor total con intereses', monedaImporte(item.valorTotalConIntereses)]);
    return campos;
  }

  function moneda(value) {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value || 0));
  }

  function formatearFecha(value) {
    const text = textoPlano(value);
    const match = text.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return match ? `${match[3]}/${match[2]}/${match[1]}` : (text || '—');
  }

  function formatearValor(value) {
    const text = textoPlano(value);
    const match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:T.*)?$/);
    if (match) return `${match[3]}/${match[2]}/${match[1]}`;
    return text || '—';
  }

  function textoPlano(value) {
    const source = String(value ?? '').trim();
    if (!source) return '';
    if (!/[<&]/.test(source)) return source;
    try {
      const doc = new DOMParser().parseFromString(source, 'text/html');
      return String(doc.body?.textContent || '')
        .replace(/\u00a0/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    } catch (_) {
      return source.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    }
  }

  function normalizarClave(value) {
    return String(value ?? '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toUpperCase()
      .replace(/[^A-Z0-9]+/g, '_')
      .replace(/^_+|_+$/g, '');
  }

  function humanizarEtiqueta(value) {
    const key = normalizarClave(value);
    const palabras = key.split('_').filter(Boolean).map((token) => {
      const especiales = {
        ID: 'ID', RFC: 'R.F.C.', CURP: 'C.U.R.P.', CP: 'C.P.', NUM: 'Número', NUMERO: 'Número',
        TELEFONO: 'Teléfono', METODO: 'Método', DESCRIPCION: 'Descripción', INFORMACION: 'Información',
        ANTIGUEDAD: 'Antigüedad', CONYUGE: 'Cónyuge', REGIMEN: 'Régimen', DIA: 'Día', INTERES: 'Interés'
      };
      return especiales[token] || token.toLowerCase();
    });
    if (!palabras.length) return String(value || '');
    const texto = palabras.join(' ');
    return texto.charAt(0).toUpperCase() + texto.slice(1);
  }

  function escapeHtml(value) {
    return String(value ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }
})();
