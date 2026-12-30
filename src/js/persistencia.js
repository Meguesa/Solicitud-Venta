(() => {
  const STORAGE_PREFIX = 'solicitudVenta:borradorActivo:v1:';
  let inicializado = false;
  let restaurando = false;
  window.__sdvEstadoRestauracion = 'INICIALIZANDO';
  let estadoOriginalCorreccion = null;
  const esCorreccion = () => new URLSearchParams(location.search).get('correccion') === '1';
  let cambios = 0, confirmado = 0, firmaPendiente = false, temporizador;
  const esperaAutoguardado = 5000;
  const esperaArchivos04 = 250;
  let seleccion04 = 0;

  function editable() {
    if (window.__sdvRecuperacionPendiente) return false;
    const params = new URLSearchParams(location.search);
    const estatus = String(document.body.dataset.solicitudEstatus || document.querySelector('.status-pill')?.textContent || 'BORRADOR').trim().toUpperCase();
    return !params.has('resumen') && (!esCorreccion() || window.__svCorreccionLista === true) && estatus === 'BORRADOR';
  }
  function ocupado() {
    return restaurando || window.sdv04?.busy || window.__solicitudGuardandoExpediente || window.__solicitudGuardadoCompletoEnCurso ||
      window.__solicitudFinanciamientoEnCurso || document.getElementById('btnSaveDraft')?.disabled;
  }
  function pendiente() { return cambios !== confirmado || firmaPendiente; }
  function corridaAbierta() { return Boolean(window.solicitudFinanciamientoIntegracion?.ventanaAbierta?.()); }
  function estadoCaptura(texto) {
    const nodo = document.getElementById('svEstadoCaptura');
    if (nodo) {
      nodo.textContent = texto;
      nodo.hidden = !texto;
    }
  }
  function programarGuardado(ms = seleccion04 > confirmado ? esperaArchivos04 : esperaAutoguardado) {
    clearTimeout(temporizador);
    temporizador = setTimeout(autoguardar, ms);
  }
  function registrarCambio(event) {
    if (restaurando || !editable() || !event.isTrusted || event.target.closest?.('#wizardSummary')) return;
    cambios++;
    if (event.target.type === 'file' && event.target.closest?.('#documentosSection')) seleccion04 = cambios;
    if (event.type === 'pointerdown' || event.target.closest?.('[data-clear-signature]')) firmaPendiente = true;
    estadoCaptura('Cambios sin guardar.');
    programarGuardado();
  }
  async function autoguardar() {
    if (!editable() || cambios === confirmado) return;
    if (ocupado() || corridaAbierta()) { programarGuardado(seleccion04 > confirmado ? 450 : 5000); return; }
    const componentes = window.solicitudVentaComponentesObtener?.() || [];
    const faltanComponentes = !componentes.length || componentes.some(c =>
      !c.tipoSolicitud || !c.tipoOperacion || !c.tipoVentaProcap ||
      (c.tipoSolicitud === 'SERVICIO' ? !c.servicioNumero || !c.servicioClave || !c.sucursal : !c.propiedadClave));
    if (faltanComponentes || !document.getElementById('fechaSolicitud')?.value ||
        typeof window.solicitudVentaGuardarConArchivos !== 'function' ||
        window.__solicitudSucursalesGuardadoEnvuelto !== true) {
      estadoCaptura('Autoguardado pendiente: completa los datos básicos de cada componente.');
      return;
    }
    estadoCaptura('Guardando borrador y documentos en SharePoint…');
    try {
      if (await window.solicitudVentaGuardarConArchivos({ automatico: true }) !== true)
        estadoCaptura('No se confirmó el autoguardado. Usa Guardar borrador para reintentar.');
    } catch (_) { estadoCaptura('No se confirmó el autoguardado. Usa Guardar borrador para reintentar.'); }
  }
  function confirmarGuardado(edicion, automatico = false) {
    if (Number.isInteger(edicion)) confirmado = Math.max(confirmado, edicion);
    if (!automatico && cambios === confirmado) firmaPendiente = false;
    estadoCaptura(pendiente() ? 'Hay cambios o firmas pendientes de guardar.' : 'Borrador y documentos guardados en SharePoint.');
    if (cambios !== confirmado && editable()) programarGuardado();
  }
  function confirmarEnvio() {
    clearTimeout(temporizador);
    confirmado = cambios;
    firmaPendiente = false;
  }
  function instalarProteccion(form) {
    const aviso = document.createElement('div');
    aviso.id = 'svEstadoCaptura';
    aviso.setAttribute('role', 'status');
    aviso.className = 'sv-capture-status';
    aviso.hidden = true;
    // No ocupar espacio en la cabecera ni perder avisos de guardado/error.
    const banner = form.querySelector('.form-banner');
    if (banner) banner.before(aviso);
    else form.prepend(aviso);
    form.addEventListener('input', registrarCambio);
    form.addEventListener('change', registrarCambio);
    form.addEventListener('pointerdown', event => {
      if (event.target instanceof HTMLCanvasElement && event.target.closest('#firmasSection')) registrarCambio(event);
    });
    form.addEventListener('click', event => {
      if (event.target.closest?.('#btnAgregarComponente, .component-remove, [data-clear-signature]')) registrarCambio(event);
    });
    document.addEventListener('click', event => {
      if (!event.target.closest?.('#btnReset')) return;
      if (esCorreccion()) { event.preventDefault(); event.stopImmediatePropagation(); return; }
      if (!editable()) return;
      if (ocupado() || corridaAbierta() || (pendiente() && !window.confirm('¿Limpiar esta captura? Se perderán los cambios aún no guardados.'))) {
        event.preventDefault(); event.stopImmediatePropagation(); return;
      }
      confirmarEnvio();
      estadoCaptura('');
    }, true);
    window.addEventListener('beforeunload', event => {
      if ((window.__sdvRecuperacionPendiente && !pendiente()) || (!pendiente() && !ocupado() && !corridaAbierta())) return;
      event.preventDefault(); event.returnValue = '';
    });
  }
  function instalarActualizacion(form) {
    const actual = window.SOLICITUD_VERSION;
    if (!actual) return;
    const banner = document.createElement('div');
    banner.hidden = true;
    banner.setAttribute('role', 'status');
    banner.style.cssText = 'padding:12px;margin:8px 0;background:#fff8e7;border:1px solid #ead49a;border-radius:8px';
    const texto = document.createElement('span');
    texto.textContent = 'Nueva versión disponible. Guarda tus cambios antes de actualizar. ';
    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'secondary-button';
    boton.textContent = 'Actualizar herramienta';
    banner.append(texto, boton);
    form.prepend(banner);
    boton.addEventListener('click', async () => {
      if (ocupado() || corridaAbierta()) { texto.textContent = 'Termina el guardado y cierra Financiamiento antes de actualizar. '; return; }
      if (pendiente()) {
        if (!editable() || !window.solicitudVentaGuardarConArchivos) return;
        boton.disabled = true;
        try {
          if (await window.solicitudVentaGuardarConArchivos() !== true || pendiente()) {
            texto.textContent = 'No se confirmó el guardado. Conserva esta pantalla y reintenta. '; return;
          }
        } catch (_) { texto.textContent = 'No se confirmó el guardado. Reintenta. '; return; }
        finally { boton.disabled = false; }
      }
      if (!pendiente() && !ocupado() && !corridaAbierta()) location.reload();
    });
    let consultando = false;
    async function consultar() {
      if (consultando) return;
      consultando = true;
      try {
        const url = new URL(location.pathname, location.origin);
        url.searchParams.set('sv_version', '1');
        const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
        if (!response.ok) return;
        const data = await response.json();
        if (typeof data.version === 'string' && data.version !== actual) banner.hidden = false;
      } catch (_) {} finally { consultando = false; }
    }
    setInterval(consultar, 180000 + Math.floor(Math.random() * 60000));
    window.addEventListener('focus', consultar);
  }

  function iniciar() {
    if (inicializado) return;

    const form = document.getElementById('solicitudForm');
    const auth = window.solicitudVentaAuth;
    const usuario = auth?.getUser?.();
    const componentesListos = typeof window.solicitudVentaComponentesObtener === 'function';
    const guardadoComponentesListo = window.__solicitudComponentesGuardadoEnvuelto === true;

    if (!form || !auth || !usuario || !componentesListos || !guardadoComponentesListo || typeof window.guardarBorrador !== 'function') {
      setTimeout(iniciar, 120);
      return;
    }

    inicializado = true;
    envolverGuardado();

    document.getElementById('componentesContainer')?.addEventListener('change', () => {
      setTimeout(actualizarSeccionesPorComponentes, 0);
    });

    document.getElementById('btnReset')?.addEventListener('click', () => {
      limpiarBorradorActivoLocal();
      setTimeout(async () => {
        await restaurarComponentesUI([], { tipo: 'AUTOMATICA', promocionNombre: '' });
        window.solicitudVentaExtras?.restaurarEstadoExpediente?.({ documentos: {}, firmas: {} });
        actualizarSeccionesPorComponentes();
      }, 0);
    });

    actualizarSeccionesPorComponentes();
    instalarProteccion(form);
    instalarActualizacion(form);
    const ruta = new URLSearchParams(location.search);
    if (ruta.has('resumen')) window.__sdvEstadoRestauracion = 'ERROR';
    else if (!esCorreccion()) restaurarBorradorActivo();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => setTimeout(iniciar, 0));
  } else {
    setTimeout(iniciar, 0);
  }

  function envolverGuardado() {
    if (window.__solicitudPersistenciaGuardadoEnvuelto) return;
    const guardarAnterior = window.guardarBorrador;

    window.guardarBorrador = async function (...args) {
      if (esCorreccion() && window.__svCorreccionLista !== true) return false;
      if (window.__sdvRecuperacionPendiente || restaurando) return false;
      const resultado = await guardarAnterior.apply(this, args);
      if (restaurando) return resultado;

      const folio = obtenerFolioActual();
      const itemId = obtenerItemIdActual();
      const mensaje = document.getElementById('formMessage');
      const textoMensaje = mensaje?.textContent || '';
      const principalGuardado = Boolean(
        folio &&
        itemId &&
        (mensaje?.classList.contains('ok') || textoMensaje.includes('borrador principal se guardó'))
      );

      if (principalGuardado) guardarBorradorActivoLocal(folio, itemId);
      // Un guardado principal parcial conserva su referencia, pero nunca
      // se anuncia como guardado integral ni escribe un estado confirmado.
      const aplicandoFinanciamiento = window.__solicitudFinanciamientoEnCurso === true;
      if (resultado !== true || !principalGuardado) {
        return aplicandoFinanciamiento ? false : resultado;
      }

      try {
        const medir = window.solicitudFinanciamientoMedir ?? ((etapa, mensaje, operacion) => operacion());
        await medir('Estado recuperable JSON', 'Guardando información de recuperación...',
          () => guardarEstadoServidor(folio, itemId));
        guardarBorradorActivoLocal(folio, itemId);
      } catch (error) {
        console.error('No fue posible preparar la reanudación del borrador:', error);
        if (typeof window.mostrarMensaje === 'function') {
          window.mostrarMensaje(
            `El borrador ${folio} quedó guardado parcialmente. No se pudo confirmar su recuperación automática.`,
            'error'
          );
        }
        return false;
      }

      return resultado;
    };

    window.__solicitudPersistenciaGuardadoEnvuelto = true;
  }

  async function guardarEstadoServidor(folio, itemId) {
    if (window.__sdvRecuperacionPendiente) throw new Error('Verificación financiera pendiente.');
    const paseFin = borradorActual.paseFin;
    delete borradorActual.paseFin;
    const token = await window.solicitudVentaAuth.getBackendAccessToken();
    if (!token) throw new Error('No fue posible obtener autorización para guardar el estado del borrador.');

    const response = await fetch('/api/solicitud-venta/estado-borrador.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Authorization': `Bearer ${token}`
      },
      body: JSON.stringify({
        accion: 'guardar', paseFin,
        revision2D:window.__revision2D?.permiso,
        resolver2D:!!window.__revision2D?.pdf,
        folio,
        itemId,
        estado: capturarEstado()
      })
    });

    const data = await response.json().catch(() => null);
    if (data?.error === 'FINANCE_INTEGRITY_PENDING') protegerFinanzas({folio,itemId});
    if (data?.ok && window.__revision2D && !window.__revision2D.pdf) {
      if (!data.permiso2D) throw new Error('No se confirmó la revisión pendiente.');
      window.__revision2D.permiso=data.permiso2D;
    }
    if (!response.ok || !data?.ok) {
      throw new Error(data?.message || data?.error || `HTTP ${response.status}`);
    }
  }

  async function guardarEstadoActual() {
    if (restaurando) return false;
    const folio = obtenerFolioActual();
    const itemId = obtenerItemIdActual();
    if (!folio || !itemId) return false;
    await guardarEstadoServidor(folio, itemId);
    guardarBorradorActivoLocal(folio, itemId);
    return true;
  }

  function capturarEstado() {
    const form = document.getElementById('solicitudForm');
    // Keep values of historical controls no longer displayed by the form.
    const controles = { ...(estadoOriginalCorreccion?.controles || {}) };

    form?.querySelectorAll('[id]').forEach((control) => {
      if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)) return;
      if (control instanceof HTMLInputElement && ['file', 'button', 'submit', 'reset'].includes(control.type)) return;
      if (control.id === 'distribucionTipoUI' || control.id === 'promocionNombreUI') return;

      if (control instanceof HTMLInputElement && (control.type === 'checkbox' || control.type === 'radio')) {
        controles[control.id] = { tipo: 'checked', valor: Boolean(control.checked) };
      } else {
        controles[control.id] = { tipo: 'value', valor: String(control.value ?? '') };
      }
    });

    return {
      controles,
      componentes: typeof window.solicitudVentaComponentesObtener === 'function'
        ? window.solicitudVentaComponentesObtener()
        : [],
      distribucion: {
        tipo: document.getElementById('distribucionTipoUI')?.value || 'AUTOMATICA',
        promocionNombre: document.getElementById('promocionNombreUI')?.value?.trim() || ''
      },
      expediente: window.solicitudVentaExtras?.capturarEstadoExpediente?.() || {
        version: 1,
        documentos: {},
        firmas: {}
      }
    };
  }

  function protegerFinanzas(ref, diagnostico, continuar, falloCarga=false) {
    clearTimeout(temporizador);
    window.__sdvRecuperacionPendiente = true;
    window.__sdvEstadoRestauracion = 'RECUPERACION_PENDIENTE';
    window.__sdvReferenciaProtegida = {folio:ref.folio, itemId:String(ref.itemId || '')};
    const form = document.getElementById('solicitudForm');
    if (form) form.inert = true;
    if (document.getElementById('qaIntegridad')) return;
    const panel = document.createElement('dialog');
    panel.id = 'qaIntegridad';
    panel.setAttribute('aria-labelledby','qaTitulo');
    panel.style.cssText = 'border:1px solid #e8bb79;border-top:5px solid #c06511;border-radius:14px;padding:22px;width:min(90vw,570px);max-height:85vh;overflow:auto;box-sizing:border-box;color:#38251e;background:white;box-shadow:0 12px 48px #0003';
    function crear(padre, etiqueta, texto) {
      const el = document.createElement(etiqueta);
      if (texto != null) el.textContent = texto;
      padre.append(el);
      return el;
    }
    const diferencias=[];
    const vistos=new Set();
    for (const d of diagnostico?.diferencias || []) {
      const campo=d.campo.replaceAll(' (base)','').replaceAll(' (copia)','');
      const key=JSON.stringify([campo,d.borrador,d.lista]);
      if (vistos.has(key)) continue;
      vistos.add(key);
      const formato=v=>{
        if (v==null || v==='') return 'Sin dato';
        if (campo==='Primer pago') return String(v).split('-').reverse().join('/');
        if (!Number.isFinite(Number(v))) return v;
        if (campo.startsWith('Tasa')) return Number(v).toFixed(2)+'%';
        if (/Precio|Enganche|Mensualidad|Bonificación|Monto|Total/.test(campo))
          return Number(v).toLocaleString('es-MX',{style:'currency',currency:'MXN'});
        return v;
      };
      diferencias.push({campo,borrador:formato(d.borrador),lista:formato(d.lista)});
    }
    const titulo = crear(panel,'h2',falloCarga?'No se pudo abrir el borrador':continuar ? 'Financiamiento pendiente de revisión' : diferencias.length ? 'Diferencias en el guardado financiero' : 'Verificación financiera pendiente');
    titulo.id = 'qaTitulo';
    titulo.style.cssText = 'margin:0 0 10px;font-size:20px';
    crear(panel,'strong',ref.folio);
    crear(panel,'p',falloCarga?'Verifica tu conexión y pulsa Verificar nuevamente. Si el problema persiste, contacta a Sistemas.':diferencias.length ?
      'Los datos del borrador y de la lista de SharePoint no coinciden.' :
      'No se pudo confirmar el estado del borrador. No repitas la operación.');
    if (diferencias.length) {
      const tabla = crear(panel,'table');
      tabla.style.cssText = 'width:100%;font-size:14px;border-collapse:collapse;overflow-wrap:anywhere';
      const fila = (valores,etiqueta) => {
        const tr = crear(tabla,'tr');
        for (const v of valores) crear(tr,etiqueta,v == null || v === '' ? 'Sin dato' : String(v)).style.cssText = 'padding:7px 4px;border-bottom:1px solid #e3ddd7;text-align:left';
      };
      fila(['Concepto','Borrador','SharePoint'],'th');
      for (const d of diferencias) fila([d.campo,d.borrador,d.lista],'td');
    }
    if (continuar) {
      crear(panel,'p','Puedes editar y guardar el borrador. Antes de enviarlo, revisa y aplica de nuevo el financiamiento.');
      const seguir=crear(panel,'button','Continuar con la solicitud');
      seguir.type='button';
      seguir.style.cssText='background:#225b8a;color:white;padding:11px 16px;border:0;border-radius:7px;display:block;cursor:pointer;margin-bottom:8px';
      seguir.onclick=()=>{ seguir.disabled=true; panel.close?.();panel.remove();continuar(); };
    } else crear(panel,'p','Guardado y envío bloqueados. Si el problema persiste, comparte el folio con Sistemas.');
    const revisar = crear(panel,'button','Verificar nuevamente');
    revisar.type='button';
    if (!continuar) revisar.style.cssText='background:#225b8a;color:white;border:0;padding:10px 14px;border-radius:7px;margin:5px 16px 5px 0;cursor:pointer';
    if (continuar) revisar.style.cssText='margin-right:16px;padding:8px';
    revisar.onclick=()=>{
      if (pendiente() && !window.confirm('Volver a consultar recargará la página y descartará los cambios locales sin guardar. ¿Continuar?')) return;
      const url = new URL(location.href);
      url.searchParams.set('folio',ref.folio);
      if (ref.itemId) url.searchParams.set('itemId',ref.itemId);
      location.replace(url.href);
    };
    const volver=crear(panel,'a','Volver a Mis solicitudes');
    volver.href='/solicitud-venta/inicio/';
    volver.onclick=()=>limpiarBorradorActivoLocal();
    document.body.append(panel);
    panel.addEventListener('cancel',e=>e.preventDefault());
    if (panel.showModal) panel.showModal();
    else {panel.setAttribute('open','');panel.style.cssText+=';position:fixed;inset:0;z-index:2147483647;margin:auto;height:fit-content';}
  }
  window.qaProtegerFinanzas = protegerFinanzas;
  document.addEventListener('submit',e=>{
    if ((window.__sdvRecuperacionPendiente || window.__revision2D) && e.target.id==='solicitudForm') {
      window.mostrarMensaje?.('Revisa y aplica el financiamiento antes de enviar.','error');
      e.preventDefault();e.stopImmediatePropagation();
    }
  },true);

  async function restaurarBorradorActivo() {
    if (restaurando) return;

    const referencia = referenciaSolicitada();
    if (!referencia?.folio) { window.__sdvEstadoRestauracion = 'LISTO'; return; }

    // Si ya existe un borrador distinto cargado en memoria no lo sobreescribimos.
    const folioMemoria = obtenerFolioActual();
    if (folioMemoria && folioMemoria !== referencia.folio) { window.__sdvEstadoRestauracion = 'ERROR'; return; }

    restaurando = true;
    const inicio04=()=>window.sdv04?.start('Cargando borrador '+referencia.folio+'…');
    inicio04();
    window.__sdvEstadoRestauracion = 'RESTAURANDO';
    const form = document.getElementById('solicitudForm');
    const inertAntes = form?.inert;
    if (form) form.inert = true;
    try {
      if (typeof window.mostrarMensaje === 'function') {
        window.mostrarMensaje(`Recuperando borrador ${referencia.folio} desde SharePoint...`);
      }

      const token = await window.solicitudVentaAuth.getBackendAccessToken();
      if (!token) throw new Error('Vuelve a iniciar sesión.');
      window.sdv04?.step('Recuperando datos y documentos de SharePoint…');

      const response = await fetch('/api/solicitud-venta/estado-borrador.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': `Bearer ${token}`
        },
        body: JSON.stringify({
          accion: 'cargar',
          folio: referencia.folio,
          itemId: referencia.itemId
        })
      });

      const data = await response.json().catch(() => null);
      if (!response.ok || !data?.ok) {
        if ([403, 404, 409].includes(response.status)) limpiarBorradorActivoLocal();
        throw new Error(data?.message || data?.error || `HTTP ${response.status}`);
      }

      const d = data.integridadFinanciera;
      if (d?.estado==='INCONSISTENTE' && d.permiso && d.condiciones && data.estado?.controles && data.revision) {
        window.sdv04?.end('');
        await new Promise(resolve=>protegerFinanzas({folio:data.folio,itemId:data.itemId},d,resolve));
        inicio04();
        window.__sdvRecuperacionPendiente=false;
        window.__sdvEstadoRestauracion='RESTAURANDO';
        window.__revision2D={folio:data.folio,permiso:d.permiso,datos:d.condiciones};
      } else if (!['NO_APLICA','COINCIDE'].includes(d?.estado)) {
        protegerFinanzas({folio:data.folio,itemId:data.itemId},d);
        return;
      }
      window.sdv04?.step('Restaurando la solicitud…');
      const estado = data.estado || {};
      aplicarControles(estado.controles || {});
      await restaurarComponentesUI(estado.componentes || [], estado.distribucion || {});
      await window.solicitudVentaExtras?.restaurarEstadoExpediente?.(estado.expediente || { documentos: {}, firmas: {} });

      if (typeof borradorActual !== 'undefined') {
        borradorActual.itemId = String(data.itemId || referencia.itemId || '');
        borradorActual.folio = String(data.folio || referencia.folio || '');
        borradorActual.revision = String(data.revision || '');
      }
      if (typeof window.actualizarFolio === 'function') window.actualizarFolio(data.folio || referencia.folio);

      guardarBorradorActivoLocal(data.folio || referencia.folio, data.itemId || referencia.itemId);
      recalcularDespuesDeRestaurar();
      if (window.__revision2D) {
        const forma=document.getElementById('formaPago');
        forma.value='CREDITO'; forma.disabled=true; forma.dataset.revision2D='1';
        for (const k of ['precioTotal','enganche']) document.getElementById(k).value=estado.controles[k].valor;
        document.getElementById('financiamientoIntegrado').value='PENDIENTE';
        if (typeof recalcularImportes==='function') recalcularImportes();
      }
      window.solicitudFinanciamientoIntegracion?.actualizarEstado?.();
      window.__sdvEstadoRestauracion = 'LISTO';
      if (window.__revision2D) {
        window.mostrarMensaje?.('Revisión pendiente. Puedes guardar tus cambios. Aplica una corrida para confirmar los importes.','warn');
        return;
      }
      if (typeof window.mostrarMensaje === 'function') {
        const advertencia = data.warning ? ` ${data.warning}` : '';
        window.mostrarMensaje(
          `Borrador ${data.folio || referencia.folio} recuperado. Puedes continuar capturando y volver a guardarlo sin crear otro folio.${advertencia}`,
          'ok'
        );
      }
    } catch (error) {
      window.__sdvEstadoRestauracion = 'ERROR';
      console.error('No fue posible recuperar el borrador activo:', error);
      if (typeof window.mostrarMensaje === 'function') {
        window.mostrarMensaje(`No fue posible recuperar el borrador anterior: ${window.sdv04?.friendly(error) || error.message || error}`, 'error');
      }
    } finally {
      restaurando = false;
      if (window.__sdvEstadoRestauracion === 'RESTAURANDO') window.__sdvEstadoRestauracion = 'ERROR';
      const fallo04=window.__sdvEstadoRestauracion==='ERROR';
      window.sdv04?.end(fallo04?'No se pudo abrir el borrador. Verifica nuevamente.':'',fallo04);
      if (fallo04) protegerFinanzas(referencia,null,null,true);
      if (form) form.inert = !!window.__sdvRecuperacionPendiente || Boolean(inertAntes);
    }
  }

  function referenciaSolicitada() {
    try {
      const params = new URLSearchParams(window.location.search);
      const folio = String(params.get('folio') || '').trim().toUpperCase();
      const itemId = String(params.get('itemId') || '').trim();
      if (/^SV-\d{4}-\d+$/.test(folio)) {
        if (/^\d+$/.test(itemId) && Number(itemId) > 0) {
          return { folio, itemId, origen: 'query' };
        }
        return { folio, itemId: '', origen: 'query-folio' };
      }
    } catch (_) {}
    return leerBorradorActivoLocal();
  }

  function aplicarControles(controles, conservarCatalogo = false) {
    Object.entries(controles).forEach(([id, estado]) => {
      if (!estado || typeof estado !== 'object') return;
      const control = document.getElementById(id);
      if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)) return;
      if (control instanceof HTMLInputElement && control.type === 'file') return;

      if (estado.tipo === 'checked' && control instanceof HTMLInputElement) {
        control.checked = Boolean(estado.valor);
      } else if ('valor' in estado) {
        const value = estado.valor == null ? '' : String(estado.valor);
        if (conservarCatalogo && control instanceof HTMLSelectElement && value && !Array.from(control.options).some(o=>o.value===value)) {
          const option=document.createElement('option'); option.value=value; option.textContent=value; control.appendChild(option);
        }
        control.value = value;
      }
    });
  }

  async function restaurarComponentesUI(datosComponentes, distribucion) {
    const container = await esperarElemento('componentesContainer');
    const botonAgregar = document.getElementById('btnAgregarComponente');
    if (!container || !botonAgregar) return;

    const componentes = Array.isArray(datosComponentes) && datosComponentes.length
      ? datosComponentes
      : [{ tipoSolicitud: '', tipoOperacion: 'PREVISION' }];

    const distribucionSelect = document.getElementById('distribucionTipoUI');
    if (distribucionSelect) {
      distribucionSelect.value = distribucion?.tipo === 'MANUAL_PROMOCION' ? 'MANUAL_PROMOCION' : 'AUTOMATICA';
      disparar(distribucionSelect, 'change');
    }
    const promocion = document.getElementById('promocionNombreUI');
    if (promocion) promocion.value = distribucion?.promocionNombre || '';

    let cards = Array.from(container.querySelectorAll('.component-card'));
    while (cards.length < componentes.length) {
      botonAgregar.click();
      cards = Array.from(container.querySelectorAll('.component-card'));
    }
    while (cards.length > componentes.length && cards.length > 1) {
      cards[cards.length - 1].querySelector('.component-remove')?.click();
      cards = Array.from(container.querySelectorAll('.component-card'));
    }

    cards = Array.from(container.querySelectorAll('.component-card'));

    componentes.forEach((datos, index) => {
      const card = cards[index];
      if (!card) return;
      asignarSelect(card.querySelector('.component-type'), datos.tipoSolicitud || '', true);
      asignarSelect(card.querySelector('.component-operation'), datos.tipoOperacion || 'PREVISION', true);
    });

    await esperarCamposNumeroServicio(cards, componentes);

    componentes.forEach((datos, index) => {
      const card = cards[index];
      if (!card) return;

      asignarSelect(card.querySelector('.component-service-type'), datos.servicioTipo || '', true);
      asignarSelect(card.querySelector('.component-service-ataud'), datos.servicioAtaud || '', true);
      asignarSelect(card.querySelector('.component-service-urna'), datos.servicioUrna || '', false);
      asignarSelect(card.querySelector('.component-service-duracion'), datos.servicioDuracion || '', false);

      asignarSelect(card.querySelector('.component-property-type'), datos.propiedadTipo || '', false);
      const seccionSelect = card.querySelector('.component-property-seccion-select');
      const seccionInput = card.querySelector('.component-property-seccion-input');
      if (seccionSelect && !seccionSelect.hidden) asignarSelect(seccionSelect, datos.propiedadSeccion || '', true);
      if (seccionInput && !seccionInput.hidden) {
        seccionInput.value = datos.propiedadSeccion || '';
        disparar(seccionInput, 'input');
      }

      asignarInput(card.querySelector('.component-property-manzana'), datos.propiedadManzana || '', 'input');
      asignarInput(card.querySelector('.component-property-numero'), datos.propiedadNumero || '', 'input');
      asignarInput(card.querySelector('.component-base'), numeroTexto(datos.precioBaseComponente), 'input');

      const numeroServicio = card.querySelector('.component-service-numero');
      if (numeroServicio) {
        numeroServicio.value = datos.servicioNumero || extraerNumeroServicio(datos.servicioClave || '');
        disparar(numeroServicio, 'input');
      }
    });

    if (distribucionSelect?.value === 'MANUAL_PROMOCION') {
      componentes.forEach((datos, index) => {
        const monto = cards[index]?.querySelector('.component-amount');
        if (!monto) return;
        monto.value = numeroTexto(datos.montoComponente, true);
        disparar(monto, 'input');
      });
    }

    if (typeof window.solicitudVentaComponentesRecalcular === 'function') {
      window.solicitudVentaComponentesRecalcular();
    }
    actualizarSeccionesPorComponentes();
  }

  function actualizarSeccionesPorComponentes() {
    const cards = Array.from(document.querySelectorAll('#componentesContainer .component-card'));
    const hayPropiedad = cards.some((card) => ['LOTE', 'NICHO'].includes(card.querySelector('.component-type')?.value || ''));
    const hayUsoInmediato = cards.some((card) => card.querySelector('.component-operation')?.value === 'USO INMEDIATO');

    if (typeof window.mostrarGrupo === 'function') {
      window.mostrarGrupo('referenciasSection', hayPropiedad);
      window.mostrarGrupo('financieraSection', hayPropiedad);
      window.mostrarGrupo('usoInmediatoSection', hayUsoInmediato);
    }

    const sustituto = document.getElementById('sustitutoSection');
    if (sustituto) {
      sustituto.hidden = hayUsoInmediato;
      sustituto.querySelectorAll('input, select, textarea').forEach((control) => {
        control.required = !hayUsoInmediato;
        if (hayUsoInmediato && typeof control.setCustomValidity === 'function') control.setCustomValidity('');
      });
    }

    const documentoSustituto = document.getElementById('documentoIdSustituto');
    const documentoSustitutoLabel = documentoSustituto?.closest('label');
    if (documentoSustitutoLabel) documentoSustitutoLabel.hidden = hayUsoInmediato;
    if (hayUsoInmediato && documentoSustituto) documentoSustituto.checked = false;

    const tipoAnterior = document.getElementById('tipoSolicitud')?.closest('.form-section');
    if (tipoAnterior) tipoAnterior.hidden = true;
    const servicioAnterior = document.getElementById('servicioFields');
    const propiedadAnterior = document.getElementById('propiedadFields');
    if (servicioAnterior) servicioAnterior.hidden = true;
    if (propiedadAnterior) propiedadAnterior.hidden = true;

    if (typeof window.actualizarRequiredVisibles === 'function') window.actualizarRequiredVisibles();
  }

  function recalcularDespuesDeRestaurar() {
    if (typeof window.actualizarFinanciamiento === 'function') window.actualizarFinanciamiento();
    if (typeof window.actualizarInformacionLaboral === 'function') window.actualizarInformacionLaboral();
    if (typeof window.recalcularImportes === 'function') window.recalcularImportes();
    if (typeof window.copiarUsuarioEnVendedor === 'function') window.copiarUsuarioEnVendedor();
    actualizarSeccionesPorComponentes();
  }

  function asignarSelect(control, value, emitirCambio) {
    if (!(control instanceof HTMLSelectElement)) return;
    const buscado = String(value || '').trim().toUpperCase();
    const opcion = Array.from(control.options).find((item) =>
      item.value.trim().toUpperCase() === buscado || item.textContent.trim().toUpperCase() === buscado
    );
    control.value = opcion ? opcion.value : '';
    if (emitirCambio) disparar(control, 'change');
  }

  function asignarInput(control, value, evento) {
    if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement)) return;
    control.value = value == null ? '' : String(value);
    if (evento) disparar(control, evento);
  }

  function disparar(control, tipo) {
    control?.dispatchEvent(new Event(tipo, { bubbles: true }));
  }

  function numeroTexto(value, moneda = false) {
    if (value === null || value === undefined || value === '') return moneda ? '0.00' : '';
    const numero = Number(value);
    if (!Number.isFinite(numero)) return moneda ? '0.00' : '';
    return moneda ? numero.toFixed(2) : String(numero);
  }

  function extraerNumeroServicio(clave) {
    const partes = String(clave || '').trim().split('-');
    return partes.length ? partes[partes.length - 1] : '';
  }

  async function esperarCamposNumeroServicio(cards, componentes) {
    const necesitaNumero = componentes.some((item) => item?.tipoSolicitud === 'SERVICIO');
    if (!necesitaNumero) return;

    for (let intento = 0; intento < 40; intento += 1) {
      const completos = componentes.every((item, index) =>
        item?.tipoSolicitud !== 'SERVICIO' || Boolean(cards[index]?.querySelector('.component-service-numero'))
      );
      if (completos) return;
      await espera(50);
    }
  }

  async function esperarElemento(id) {
    for (let intento = 0; intento < 60; intento += 1) {
      const elemento = document.getElementById(id);
      if (elemento) return elemento;
      await espera(50);
    }
    return null;
  }

  function espera(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
  }

  function obtenerFolioActual() {
    if (typeof borradorActual !== 'undefined' && /^SV-\d{4}-\d+$/.test(String(borradorActual.folio || ''))) {
      return String(borradorActual.folio);
    }
    try {
      const folioUrl = String(new URLSearchParams(window.location.search).get('folio') || '').trim().toUpperCase();
      if (/^SV-\d{4}-\d+$/.test(folioUrl)) return folioUrl;
    } catch (_) {}
    const folio = document.querySelector('.folio-box strong')?.textContent?.trim() || '';
    return /^SV-\d{4}-\d+$/.test(folio) ? folio : '';
  }

  function obtenerItemIdActual() {
    if (typeof borradorActual !== 'undefined' && /^\d+$/.test(String(borradorActual.itemId || ''))) {
      return String(borradorActual.itemId);
    }
    try {
      const itemIdUrl = String(new URLSearchParams(window.location.search).get('itemId') || '').trim();
      if (/^\d+$/.test(itemIdUrl) && Number(itemIdUrl) > 0) return itemIdUrl;
    } catch (_) {}
    return '';
  }

  function claveStorage() {
    const usuario = window.solicitudVentaAuth?.getUser?.();
    const correo = String(usuario?.username || document.getElementById('userEmail')?.textContent || '').trim().toLowerCase();
    return correo ? `${STORAGE_PREFIX}${correo}` : '';
  }

  function guardarBorradorActivoLocal(folio, itemId) {
    const key = claveStorage();
    if (!key) return;
    try {
      localStorage.setItem(key, JSON.stringify({ folio, itemId, actualizado: new Date().toISOString() }));
    } catch (error) {
      console.warn('No fue posible guardar el apuntador local del borrador:', error);
    }
  }

  function leerBorradorActivoLocal() {
    const key = claveStorage();
    if (!key) return null;
    try {
      const raw = localStorage.getItem(key);
      if (!raw) return null;
      const data = JSON.parse(raw);
      if (!/^SV-\d{4}-\d+$/.test(String(data?.folio || '')) || !/^\d+$/.test(String(data?.itemId || ''))) {
        localStorage.removeItem(key);
        return null;
      }
      return data;
    } catch (error) {
      console.warn('No fue posible leer el apuntador local del borrador:', error);
      return null;
    }
  }

  function limpiarBorradorActivoLocal() {
    const key = claveStorage();
    if (!key) return;
    try {
      localStorage.removeItem(key);
    } catch (error) {
      console.warn('No fue posible limpiar el apuntador local del borrador:', error);
    }
  }

  async function restaurarCorreccion(data, restaurarComponentes) {
    if (!esCorreccion() || !inicializado || restaurando || !data?.estadoOriginal || !data.revision ||
        typeof restaurarComponentes!=='function') throw new Error('No se confirmó el contexto de recuperación.');
    const estado=data.estadoOriginal;
    if (!estado.controles || !estado.expediente || !Array.isArray(estado.componentes) || !estado.componentes.length) throw new Error('Respaldo incompleto.');
    restaurando=true;
    window.__sdvEstadoRestauracion = 'RESTAURANDO';
    try {
      aplicarControles(estado.controles,true);
      await restaurarComponentes();
      // Component events may recalculate provisional figures. The authorized
      // snapshot must be applied again AFTER component construction.
      aplicarControles(estado.controles,true);
      recalcularDespuesDeRestaurar();
      window.solicitudFinanciamientoIntegracion?.actualizarEstado?.();
      if (estado.controles.formaPago?.valor==='CREDITO' && !window.solicitudFinanciamientoIntegracion?.estaVigente?.())
        throw new Error('La corrida financiera original no pudo recuperarse íntegramente.');
      if (!window.solicitudVentaExtras?.restaurarEstadoExpediente) throw new Error('No se encontró el módulo de documentos.');
      window.solicitudVentaExtras.restaurarEstadoExpediente(estado.expediente);
      const actual=window.solicitudVentaExtras.capturarEstadoExpediente();
      for (const [tipo,cargado] of Object.entries(estado.expediente.documentos||{}))
        if (cargado && !actual.documentos?.[tipo]) throw new Error('No se recuperó un indicador de documento: '+tipo);
      for (const [tipo,cargado] of Object.entries(estado.expediente.firmas||{}))
        if (cargado && !actual.firmas?.[tipo]) throw new Error('No se recuperó una firma registrada.');
      for (const id of ['clienteNombres','clienteDomicilio','clienteMunicipio','formaPago','precioTotal','enganche','totalPagar']) {
        const original=estado.controles[id]?.valor;
        const actual=document.getElementById(id)?.value;
        if (original!=null && String(original)!=='' && String(actual)!==String(original) &&
          !(['precioTotal','enganche','totalPagar'].includes(id)&&actual!==''&&Number(actual)===Number(original)))
          throw new Error('No se recuperó un dato original: '+id);
      }
      if(typeof borradorActual==='undefined')throw new Error('No se encontró el identificador original.');
      borradorActual.itemId=String(data.itemId);
      borradorActual.folio=String(data.folio);
      borradorActual.revision=String(data.revision);
      estadoOriginalCorreccion=estado;
      window.actualizarFolio?.(data.folio);
      guardarBorradorActivoLocal(data.folio,data.itemId);
      document.body.dataset.solicitudEstatus='BORRADOR';
      window.__sdvEstadoRestauracion = 'LISTO';
      return true;
    } finally {
      restaurando=false;
      if (window.__sdvEstadoRestauracion === 'RESTAURANDO') window.__sdvEstadoRestauracion = 'ERROR';
    }
  }

  window.solicitudVentaPersistencia = {
    restaurarCorreccion,
    lista: () => inicializado,
    guardarEstadoActual,
    versionEdicion: () => cambios,
    confirmarGuardado,
    confirmarEnvio,
    tieneCambios: pendiente
  };
})();
