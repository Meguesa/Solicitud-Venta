(() => {
  'use strict';
  function idLocal() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)),
      x => x.toString(16).padStart(2, '0')).join('');
  }

  if (window.__solicitudFinanciamientoIntegracionActiva) return;
  window.__solicitudFinanciamientoIntegracionActiva = true;

  if (!window.location.pathname.startsWith('/solicitud-venta/')) return;
  const ORIGIN = window.location.origin;
  const MSG_APPLY = 'JDJP_FINANCIAMIENTO_APPLY';
  const MSG_ACK = 'JDJP_FINANCIAMIENTO_ACK';
  const MSG_PROGRESS = 'JDJP_FINANCIAMIENTO_PROGRESS';
  let medicionActiva = null;

  function notificarProgreso(ctx, datos) {
    try {
      const destino = ctx.target;
      if (!destino || destino.closed || !destino.location.pathname.startsWith('/financiamiento/')) return;
      destino.postMessage({ type: MSG_PROGRESS, operationId: ctx.operationId, ...datos }, ORIGIN);
    } catch { console.warn('[SdV] No se pudo comunicar el progreso.'); }
  }

  async function medirEtapa(etapa, mensaje, operacion) {
    const ctx = medicionActiva;
    if (!ctx) return operacion();
    notificarProgreso(ctx, { message: mensaje });
    const inicio = performance.now();
    try {
      return await operacion();
    } finally {
      notificarProgreso(ctx, { etapa, ms: performance.now() - inicio });
    }
  }
  window.solicitudFinanciamientoMedir = medirEtapa;

  let ventanaFinanciamiento = null;
  let aplicando = false;
  let contextoEnviado = null;
  const nombreVentana = 'jdjpFinanciamientoSolicitud-' + Date.now() + '-' + Math.random().toString(36).slice(2);
  const coincideMoneda = (a,b) => a != null && b != null && Number.isFinite(Number(a)) && Number.isFinite(Number(b)) && Math.round(Number(a)*100) === Math.round(Number(b)*100);
  // El vínculo solo se recupera desde la pestaña que abrió SdV.
  const PING = 'JDJP_FINANCIAMIENTO_PING';
  const PONG = 'JDJP_FINANCIAMIENTO_PONG';
  const CLAVE = 'JDJP_FINANCIAMIENTO_CONEXION';
  const VIGENCIA = 8 * 60 * 60 * 1000;

  function vincular(ctx, popup) {
    const usuario = window.solicitudVentaAuth?.getUser?.()?.homeAccountId;
    const itemId = String(borradorActual?.itemId || '');
    if (!usuario || !itemId || window.__sdvEstadoRestauracion !== 'LISTO')
      throw new Error('Espera a que termine de cargarse el borrador.');
    const ref = {
      id: idLocal(), usuario, itemId, folio: ctx.folio,
      total: ctx.total, enganche: ctx.enganche, ventana: nombreVentana,
      creada: Date.now()
    };
    // La ventana aún es about:blank y pertenece al mismo origen.
    popup.sessionStorage.setItem(CLAVE + ':hija', ref.id);
    sessionStorage.setItem(CLAVE, JSON.stringify(ref));
  }

  function comprobar(event) {
    try {
      const m = event.data, w = event.source;
      if (!w || w.closed || w.opener !== window || w.location.origin !== ORIGIN ||
          !w.location.pathname.startsWith('/financiamiento/')) return 'rechazada';
      const ref = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
      if (!ref?.id || m.connectionId !== ref.id || m.folio !== ref.folio ||
          w.name !== ref.ventana || Date.now() - ref.creada >= VIGENCIA ||
          Date.now() < ref.creada || (ventanaAbierta() && w !== ventanaFinanciamiento))
        return 'rechazada';
      const fase = window.__sdvEstadoRestauracion;
      if (fase === 'RECUPERACION_PENDIENTE') {
        const r = window.__sdvReferenciaProtegida;
        return r?.folio === ref.folio && r.itemId === ref.itemId &&
          ref.usuario === window.solicitudVentaAuth?.getUser?.()?.homeAccountId ?
          'recuperacion_pendiente' : 'rechazada';
      }
      if (fase === 'ERROR') return 'rechazada';
      if (fase !== 'LISTO') return 'espera';
      if (ref.usuario !== window.solicitudVentaAuth?.getUser?.()?.homeAccountId ||
          ref.folio !== folioActual() || ref.itemId !== String(borradorActual?.itemId || '') ||
          valor('formaPago') !== 'CREDITO' || !coincideMoneda(ref.total, m.baseTotal) || !coincideMoneda(ref.enganche, m.baseEnganche))
        return 'rechazada';
      const precio = !coincideMoneda(ref.total, numero('precioTotal'));
      const inicial = !coincideMoneda(ref.enganche, numero('enganche'));
      if (precio || inicial) return 'comercial';
      return 'ok';
    } catch { return 'rechazada'; }
  }

  function contestarPing(event) {
    const m = event.data;
    if (typeof m.probe !== 'string' || !m.probe) return;
    let resultado = comprobar(event);
    if (resultado === 'ok' && !ventanaAbierta()) {
      if (aplicando || window.__solicitudGuardadoCompletoEnCurso) resultado = 'espera';
      else {
        contextoEnviado = construirContexto(folioActual());
        ventanaFinanciamiento = event.source;
      }
    }
    try {
      event.source.postMessage({ type: PONG, probe: m.probe, folio: m.folio,
        connectionId: m.connectionId, resultado,
        ...(resultado==='ok' && window.__revision2D?.folio===m.folio ?
            {condiciones2D:window.__revision2D.datos}:{}),
        ...(resultado === 'comercial' ? {
          totalActual: numero('precioTotal'), engancheActual: numero('enganche')
        } : {}) }, ORIGIN);
    } catch { /* La otra ventana ya no está disponible. */ }
  }
  document.getElementById('btnReset')?.addEventListener('click', () => {
    try { sessionStorage.removeItem(CLAVE); } catch {}
  });

  // Solo los datos comerciales de la venta pueden invalidar una corrida.
  // Las condiciones financieras de la parte inferior son salida de Financiamiento,
  // nunca entrada manual de Solicitud de Venta.
  const idsQueInvalidan = ['precioTotal', 'enganche'];
  const camposSoloFinanciamiento = [
    'mensualidades',
    'importeMensual',
    'diaPago',
    'fechaPrimerVencimiento',
    'precioLista',
    'bonificacion',
    'montoFinanciar',
    'interesFinanciamiento',
    'periodoPagos',
    'pagosAnuales',
    'importeAnualidad',
    'totalPagar'
  ];
  const camposExactos = {
    mensualidades: 'financiamientoMesesBase',
    importeMensual: 'financiamientoImporteMensualBase',
    diaPago: 'financiamientoDiaPagoBase',
    fechaPrimerVencimiento: 'financiamientoFechaBase',
    precioLista: 'financiamientoPrecioListaBase',
    bonificacion: 'financiamientoBonificacionBase',
    montoFinanciar: 'financiamientoMontoFinanciarBase',
    interesFinanciamiento: 'financiamientoTasaBase',
    periodoPagos: 'financiamientoPeriodoPagosBase',
    pagosAnuales: 'financiamientoPagosAnualesBase',
    importeAnualidad: 'financiamientoImporteAnualidadBase',
    totalPagar: 'financiamientoTotalPagarBase'
  };

  function iniciar() {
    const form = document.getElementById('solicitudForm');
    const contenedor = document.getElementById('financiamientoFields');
    if (!form || !contenedor) {
      window.setTimeout(iniciar, 120);
      return;
    }

    asegurarCamposAnualidad(contenedor);
    asegurarOcultos(form);
    instalarEstilos();
    instalarTarjeta(contenedor);
    bloquearCamposFinanciamiento();

    document.getElementById('btnAbrirFinanciamiento')?.addEventListener('click', abrirFinanciamiento);
    document.getElementById('formaPago')?.addEventListener('change', () => {
      if (valor('formaPago') !== 'CREDITO') {
        invalidar('La forma de pago cambió.');
      } else if (estadoMarcador() !== 'CALCULADO') {
        limpiarCamposFinanciamiento();
      }
      actualizarEstadoUI();
    });

    let baseInvalidada = null;
    idsQueInvalidan.forEach((id) => {
      const control = document.getElementById(id);
      if (!control) return;
      const evento = control.tagName === 'SELECT' ? 'change' : 'input';
      control.addEventListener(evento, (ev) => {
        if (!ev.isTrusted) return;
        if (estadoMarcador() === 'CALCULADO') {
          baseInvalidada = [numero('financiamientoTotalBase'),numero('financiamientoEngancheBase')];
          invalidar((id === 'enganche' ? 'El enganche' : 'El precio total') + ' cambió en Solicitud de Venta. Vuelve a calcular la corrida financiera.');
        } else if (valor('formaPago') === 'CREDITO') {
          limpiarCamposFinanciamiento();
          if (baseInvalidada && coincideMoneda(baseInvalidada[0],numero('precioTotal')) &&
              coincideMoneda(baseInvalidada[1],numero('enganche'))) {
            actualizarEstadoUI('Los importes se restablecieron. Aplica una corrida vigente desde Financiamiento.');
            baseInvalidada = null;
          } else actualizarEstadoUI();
        }
      });
    });

    form.addEventListener('submit', (event) => {
      if (valor('formaPago') !== 'CREDITO' || estaVigente()) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      mostrarMensajeLocal('Debes calcular y aplicar una corrida financiera antes de continuar con una venta a CREDITO.', 'error');
      document.getElementById('financiamientoIntegracionCard')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, true);

    window.addEventListener('message', recibirMensaje);

    [0, 300, 800, 1600, 3000].forEach((delay) => window.setTimeout(() => {
      asegurarCamposAnualidad(contenedor);
      bloquearCamposFinanciamiento();
      if (valor('formaPago') === 'CREDITO' && estadoMarcador() !== 'CALCULADO') {
        limpiarCamposFinanciamiento();
      } else {
        restaurarValoresExactos();
      }
      actualizarEstadoUI();
    }, delay));
  }

  function asegurarCamposAnualidad(contenedor) {
    const pagos = document.getElementById('pagosAnuales');
    if (pagos instanceof HTMLInputElement) {
      pagos.min = '0';
      pagos.step = '1';
      pagos.placeholder = 'Ej. 3';
      if (estadoMarcador() !== 'CALCULADO' && pagos.value === '12') pagos.value = '';
      const label = pagos.closest('label');
      if (label?.firstChild?.nodeType === Node.TEXT_NODE) label.firstChild.textContent = 'Pagos anuales';
    }

    if (document.getElementById('importeAnualidad')) return;

    const gridExistente = document.getElementById('financiamientoDetalleExtra');
    const grid = gridExistente || (() => {
      const nuevo = document.createElement('div');
      nuevo.id = 'financiamientoAnualidadExtra';
      nuevo.className = 'form-grid grid-4';
      contenedor.insertBefore(nuevo, contenedor.lastElementChild);
      return nuevo;
    })();

    const label = document.createElement('label');
    label.innerHTML = 'Importe de los pagos (anualidad)<input id="importeAnualidad" type="number" min="0" step="0.01" inputmode="decimal" placeholder="Ej. 10000">';

    const pagosLabel = document.getElementById('pagosAnuales')?.closest('label');
    if (pagosLabel?.parentElement === grid) pagosLabel.insertAdjacentElement('afterend', label);
    else grid.appendChild(label);
  }

  function asegurarOcultos(form) {
    [
      ['financiamientoIntegrado', ''],
      ['financiamientoTotalBase', ''],
      ['financiamientoEngancheBase', ''],
      ['financiamientoPdfNombre', ''],
      ['financiamientoAplicadoUtc', ''],
      ['financiamientoImporteMensualBase', ''],
      ['financiamientoMontoFinanciarBase', ''],
      ['financiamientoTotalPagarBase', ''],
      ['financiamientoTasaBase', ''],
      ['financiamientoMesesBase', ''],
      ['financiamientoFechaBase', ''],
      ['financiamientoDiaPagoBase', ''],
      ['financiamientoPrecioListaBase', ''],
      ['financiamientoBonificacionBase', ''],
      ['financiamientoPeriodoPagosBase', ''],
      ['financiamientoPagosAnualesBase', ''],
      ['financiamientoImporteAnualidadBase', '']
    ].forEach(([id, value]) => {
      if (document.getElementById(id)) return;
      const input = document.createElement('input');
      input.type = 'hidden';
      input.id = id;
      input.value = value;
      form.appendChild(input);
    });
  }

  function instalarEstilos() {
    if (document.getElementById('solicitudFinanciamientoIntegracionStyle')) return;
    const style = document.createElement('style');
    style.id = 'solicitudFinanciamientoIntegracionStyle';
    style.textContent = `
      .fin-integracion-card{margin:0 0 18px;padding:18px;border:1px solid #cfe0ef;border-left:4px solid #225b8a;border-radius:14px;background:#f6fbff;display:grid;gap:12px}
      .fin-integracion-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
      .fin-integracion-head h4{margin:0 0 4px;font-size:17px;color:#163f63}
      .fin-integracion-head p{margin:0;color:#5c6b78;font-size:13px;line-height:1.45}
      .fin-integracion-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
      .fin-integracion-btn{border:0;border-radius:10px;background:#225b8a;color:#fff;font-weight:800;padding:11px 16px;cursor:pointer}
      .fin-integracion-btn:disabled{opacity:.55;cursor:not-allowed}
      .fin-integracion-status{padding:10px 12px;border-radius:10px;background:#fff;border:1px solid #dce6ee;font-size:13px;color:#46535f}
      .fin-integracion-status.ok{background:#edf9f1;border-color:#b9dfc5;color:#176b38}
      .fin-integracion-status.warn{background:#fff8e7;border-color:#ead49a;color:#805c00}
      .fin-integracion-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
      .fin-integracion-summary div{background:#fff;border:1px solid #e1e8ee;border-radius:10px;padding:10px}
      .fin-integracion-summary span{display:block;font-size:11px;color:#687683;margin-bottom:3px}
      .fin-integracion-summary strong{font-size:14px;color:#1d2a34}
      #financiamientoFields .fin-source-field{background:#f7f7f5!important;color:#303030!important;cursor:not-allowed}
      @media(max-width:850px){.fin-integracion-summary{grid-template-columns:repeat(2,minmax(0,1fr))}}
    `;
    document.head.appendChild(style);
  }

  function instalarTarjeta(contenedor) {
    if (document.getElementById('financiamientoIntegracionCard')) return;
    const card = document.createElement('div');
    card.id = 'financiamientoIntegracionCard';
    card.className = 'fin-integracion-card';
    card.innerHTML = `
      <div class="fin-integracion-head">
        <div>
          <h4>Corrida financiera</h4>
          <p>Las condiciones de crédito se capturan únicamente en Financiamiento. Al aplicar la corrida, esta sección se llena automáticamente con los mismos datos y el PDF se guarda en el expediente.</p>
        </div>
        <div class="fin-integracion-actions"><button id="btnAbrirFinanciamiento" type="button" class="fin-integracion-btn">Calcular financiamiento →</button></div>
      </div>
      <div id="financiamientoIntegracionStatus" class="fin-integracion-status">Aún no hay una corrida financiera aplicada.</div>
      <div id="financiamientoIntegracionSummary" class="fin-integracion-summary" hidden></div>
    `;
    contenedor.insertBefore(card, contenedor.firstChild);
  }

  function bloquearCamposFinanciamiento() {
    camposSoloFinanciamiento.forEach((id) => {
      const control = document.getElementById(id);
      if (!control) return;
      control.classList.add('fin-source-field');
      control.setAttribute('aria-readonly', 'true');
      control.title = 'Este dato proviene de la corrida de Financiamiento.';
      if (control instanceof HTMLSelectElement) {
        control.disabled = true;
      } else if (control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement) {
        control.readOnly = true;
      }
    });
  }

  function limpiarCamposFinanciamiento() {
    if (estadoMarcador() === 'CALCULADO') return;
    camposSoloFinanciamiento.forEach((id) => setValor(id, ''));
    Object.values(camposExactos).forEach((id) => setValor(id, ''));
    const conformidad = document.getElementById('conformidadFinanciamiento');
    if (conformidad instanceof HTMLInputElement) conformidad.checked = false;
  }

  function construirContexto(folio) {
    // Solicitud de Venta solo entrega a Financiamiento los datos comerciales base.
    // Tasa, plazo, fecha, mensualidad y demas condiciones se capturan y calculan alla.
    return {
      folio,
      cliente: nombreCliente(),
      producto: productoSolicitud(),
      total: Math.max(0, numero('precioTotal')),
      enganche: Math.max(0, numero('enganche'))
    };
  }

  function construirUrlFinanciamiento(data) {
    const params = new URLSearchParams();
    params.set('integracion', 'solicitud');
    params.set('folio', data.folio);
    params.set('total', String(data.total));
    params.set('enganche', String(data.enganche));
    if (data.cliente) params.set('cliente', data.cliente);
    if (data.producto) params.set('producto', data.producto);
    return `${ORIGIN}/financiamiento/?${params.toString()}`;
  }

  function ventanaAbierta() {
    try { return Boolean(ventanaFinanciamiento && !ventanaFinanciamiento.closed); }
    catch (_) { return true; }
  }

  async function abrirFinanciamiento() {
    if (window.__sdvRecuperacionPendiente) return;
    if (valor('formaPago') !== 'CREDITO') {
      mostrarMensajeLocal('Selecciona CREDITO como forma de pago antes de calcular financiamiento.', 'error');
      return;
    }

    const regla = window.svReglasPagoUI?.validar();
    if (regla && !regla.ok) { mostrarMensajeLocal(regla.message, 'error'); return; }
    const total = numero('precioTotal');
    if (!(total > 0)) {
      mostrarMensajeLocal('Captura primero el Precio total de la venta.', 'error');
      document.getElementById('precioTotal')?.focus();
      return;
    }

    const boton = document.getElementById('btnAbrirFinanciamiento');
    if (window.__solicitudGuardandoExpediente || window.__solicitudGuardadoCompletoEnCurso || aplicando) {
      mostrarMensajeLocal('Hay un guardado en curso. Reintenta al terminar.', 'error'); return;
    }
    if (ventanaAbierta()) {
      try { ventanaFinanciamiento.focus(); } catch (_) {}
      mostrarMensajeLocal('Ya existe una corrida abierta. Termina o cierra esa ventana antes de iniciar otra.', 'warn');
      return;
    }
    const popup = window.open('about:blank', nombreVentana);
    if (!popup) {
      mostrarMensajeLocal('El navegador bloqueó la ventana de Financiamiento. Permite ventanas emergentes para este portal e inténtalo nuevamente.', 'error');
      return;
    }

    try {
      ventanaFinanciamiento = popup;
      window.__solicitudFinanciamientoEnCurso = true;
      if (boton) boton.disabled = true;
      estadoTexto('Preparando el folio para la corrida financiera...', 'warn');

      let folio = folioActual();
      if (!folio) {
        if (typeof window.guardarBorrador !== 'function') throw new Error('La función de guardado del borrador no está disponible.');
        const guardado = await window.guardarBorrador();
        if (guardado !== true) {
          throw new Error('El borrador no pudo guardarse completamente. Corrige el error antes de abrir Financiamiento.');
        }
        folio = await esperarFolioGuardado();
      }
      if (!folio) {
        const mensajeFormulario = String(document.getElementById('formMessage')?.textContent || '').trim();
        throw new Error(
          mensajeFormulario && /no fue posible|error|faltan/i.test(mensajeFormulario)
            ? mensajeFormulario
            : 'No fue posible crear o recuperar el folio de la solicitud. Guarda el borrador e inténtalo nuevamente.'
        );
      }

      const contexto = construirContexto(folio);
      const url = construirUrlFinanciamiento(contexto);
      ventanaFinanciamiento = popup;
      contextoEnviado = contexto;
      vincular(contexto, popup);
      popup.location.replace(url);
      estadoTexto(`Abriendo Financiamiento para ${folio}. Captura ahí las condiciones de crédito y anualidades.`, 'warn');
    } catch (error) {
      try { popup.close(); } catch (_) {}
      mostrarMensajeLocal(`No fue posible abrir Financiamiento: ${error.message || error}`, 'error');
      estadoTexto('No fue posible preparar la corrida financiera.', 'warn');
    } finally {
      window.__solicitudFinanciamientoEnCurso = false;
      if (boton) boton.disabled = false;
    }
  }

  function recibirMensaje(event) {
    if (event.origin !== ORIGIN || !event.data || typeof event.data !== 'object') return;
    if (event.data.type === PING) { contestarPing(event); return; }
    if (!ventanaFinanciamiento || event.source !== ventanaFinanciamiento) return;

    try {
      if (!event.source.location.pathname.startsWith('/financiamiento/')) return;
    } catch { return; }
    if (event.data.type === MSG_APPLY) {
      if (comprobar(event) !== 'ok') {
        responderAck(event.source, event.data.operationId, false,
          'No se pudo validar el enlace. Revisa la solicitud y vuelve a abrir Financiamiento.');
        return;
      }
      aplicarDesdeFinanciamiento(event).catch((error) => {
        console.error('[Solicitud Venta] Error al aplicar financiamiento:', error);
        const parcial = error.codigo === 'GUARDADO_PARCIAL' || !!window.__revision2D?.pdf;
        if (parcial) window.qaProtegerFinanzas?.({folio:folioActual(),itemId:borradorActual.itemId});
        const mensaje = String(error.message || error);
        mostrarMensajeLocal(mensaje, 'error');
        estadoTexto(parcial ? mensaje : 'La corrida no quedó aplicada. Revisa los datos antes de continuar.', 'warn');
        responderAck(event.source, event.data.operationId, false, mensaje, parcial);
      });
    }
  }

  function crearErrorGuardadoParcial() {
    const error = new Error(
      'El PDF de la corrida fue recibido, pero no se pudo confirmar el guardado completo de la solicitud. ' +
      'Conserva esta ventana abierta y evita repetir la operación.'
    );
    error.codigo = 'GUARDADO_PARCIAL';
    return error;
  }

  async function aplicarDesdeFinanciamiento(event) {
    if (aplicando) return;
    if (window.__solicitudGuardandoExpediente || window.__solicitudGuardadoCompletoEnCurso) {
      responderAck(event.source, event.data.operationId, false, 'Hay un guardado en curso. Reintenta al terminar.'); return;
    }
    aplicando = true;
    window.__solicitudFinanciamientoEnCurso = true;
    const boton = document.getElementById('btnAbrirFinanciamiento');
    if (boton) boton.disabled = true;
    const form = document.getElementById('solicitudForm');
    const inertAnterior = form?.inert;
    if (form) form.inert = true;

    try {
      const msg = event.data || {};
      const data = msg.result || {};
      const folio = folioActual();
      const folioMensaje = String(msg.folio || '').trim().toUpperCase();

      if (!folio || folioMensaje !== folio) throw new Error('La corrida recibida no corresponde al folio abierto.');
      if (valor('formaPago') !== 'CREDITO' || !contextoEnviado || contextoEnviado.folio !== folio ||
          !coincideMoneda(contextoEnviado.total, numero('precioTotal')) ||
          !coincideMoneda(contextoEnviado.enganche, numero('enganche')) ||
          !coincideMoneda(contextoEnviado.total, data.total) ||
          !coincideMoneda(contextoEnviado.enganche, data.enganche)) {
        throw new Error('El precio o el enganche no coinciden con la solicitud actual. Vuelve a calcular desde Solicitud de Venta.');
      }
      if (!(Number(data.total) > 0) || !(Number(data.meses) > 0) || !(Number(data.mensualidad) > 0)) throw new Error('La herramienta de Financiamiento no devolvió una corrida válida.');
      if (!(msg.pdfBuffer instanceof ArrayBuffer) || msg.pdfBuffer.byteLength < 100) throw new Error('La corrida no incluyó un PDF válido.');

      medicionActiva = { target: event.source, operationId: msg.operationId };
      estadoTexto('Aplicando condiciones y guardando la corrida en SharePoint...', 'warn');
      const nombrePdf = `CORRIDA_FINANCIERA_${folio}.pdf`;
      await medirEtapa('Subida del PDF', 'Guardando PDF en el expediente...',
        () => subirPdfCorrida(folio, msg.pdfBuffer, nombrePdf));
      aplicarCampos(data);
      setValor('financiamientoPdfNombre', nombrePdf);
      setValor('financiamientoAplicadoUtc', new Date().toISOString());
      setValor('financiamientoIntegrado', 'CALCULADO');

      if (typeof window.guardarBorrador !== 'function') throw new Error('No fue posible guardar los datos financieros en el borrador.');
      let guardadoFinal = false;
      try { guardadoFinal = await window.guardarBorrador(); }
      catch (error) {
        console.error('[Financiamiento] Error durante el guardado:', error);
        setValor('financiamientoIntegrado', 'PENDIENTE');
        throw crearErrorGuardadoParcial();
      }
      if (guardadoFinal !== true || window.__solicitudComponentesUltimaSincronizacionOk !== true) {
        setValor('financiamientoIntegrado', 'PENDIENTE');
        throw crearErrorGuardadoParcial();
      }
      restaurarValoresExactos();
      bloquearCamposFinanciamiento();

      if (!estaVigente()) throw new Error('Los datos se guardaron, pero la corrida no quedó marcada como vigente.');

      const revisionResuelta=!!window.__revision2D;
      if (revisionResuelta) {
        try {
          const token=await window.solicitudVentaAuth.getBackendAccessToken();
          const resp=await fetch('/api/solicitud-venta/estado-borrador.php',{
            method:'POST',headers:{Authorization:'Bearer '+token,'Content-Type':'application/json'},
            body:JSON.stringify({accion:'cargar',folio,itemId:borradorActual.itemId})
          });
          const ver=await resp.json();
          if (!resp.ok || !ver.ok || ver.folio!==folio || String(ver.itemId)!==String(borradorActual.itemId) ||
              ver.integridadFinanciera?.estado!=='COINCIDE' ||
              ver.estado?.controles?.financiamientoAplicadoUtc?.valor!==valor('financiamientoAplicadoUtc'))
            throw crearErrorGuardadoParcial();
        } catch {throw crearErrorGuardadoParcial();}
        window.__revision2D=null;
        const forma=document.getElementById('formaPago');
        forma.disabled=false; delete forma.dataset.revision2D;
      }
      actualizarEstadoUI();
      mostrarMensajeLocal(revisionResuelta ? 'Financiamiento actualizado y verificado. Puedes continuar.' : `Corrida financiera aplicada y guardada en el expediente ${folio}.`, 'ok');
      responderAck(event.source, msg.operationId, true, 'Corrida aplicada correctamente. Ya puedes regresar a Solicitud de Venta.');
    } finally {
      medicionActiva = null;
      aplicando = false;
      window.__solicitudFinanciamientoEnCurso = false;
      if (form) form.inert = !!window.__sdvRecuperacionPendiente || Boolean(inertAnterior);
      if (boton) boton.disabled = false;
    }
  }

  function aplicarCampos(data) {
    const total = Number(data.total || 0);
    const enganche = Number(data.enganche || 0);
    const meses = Math.max(1, Math.trunc(Number(data.meses || 0)));
    const tasa = Number(data.tasaAnualPct || 0);
    const primerPago = String(data.primerPago || '').slice(0, 10);
    const diaRecibido = Math.trunc(Number(data.diaPago || 0));
    const diaFecha = primerPago ? Number(primerPago.split('-')[2]) : 0;
    const dia = diaRecibido >= 1 && diaRecibido <= 31 ? diaRecibido : diaFecha;
    const precioLista = Number(data.precioLista ?? total);
    const bonificacion = Number(data.bonificacion ?? 0);
    const periodoPagos = String(data.periodoPagos || 'MENSUAL').trim().toUpperCase();
    const pagosAnuales = Math.max(0, Math.trunc(Number(data.pagosAnuales || 0)));
    const importeAnualidad = Math.max(0, Number(data.importeAnualidad || 0));

    const valores = {
      precioTotal: total.toFixed(2),
      enganche: enganche.toFixed(2),
      saldo: Math.max(0, total - enganche).toFixed(2),
      mensualidades: String(meses),
      importeMensual: Number(data.mensualidad || 0).toFixed(2),
      diaPago: dia >= 1 && dia <= 31 ? String(dia) : '',
      fechaPrimerVencimiento: primerPago,
      precioLista: Number.isFinite(precioLista) ? precioLista.toFixed(2) : total.toFixed(2),
      bonificacion: Number.isFinite(bonificacion) ? bonificacion.toFixed(2) : '0.00',
      montoFinanciar: Number(data.montoFinanciar || 0).toFixed(2),
      interesFinanciamiento: tasa.toFixed(2),
      periodoPagos: periodoPagos || 'MENSUAL',
      pagosAnuales: String(pagosAnuales),
      importeAnualidad: importeAnualidad.toFixed(2),
      totalPagar: Number(data.totalPagos || 0).toFixed(2)
    };

    Object.entries(valores).forEach(([id, value]) => setValor(id, value));

    setValor('financiamientoTotalBase', valores.precioTotal);
    setValor('financiamientoEngancheBase', valores.enganche);
    setValor('financiamientoMesesBase', valores.mensualidades);
    setValor('financiamientoImporteMensualBase', valores.importeMensual);
    setValor('financiamientoDiaPagoBase', valores.diaPago);
    setValor('financiamientoFechaBase', valores.fechaPrimerVencimiento);
    setValor('financiamientoPrecioListaBase', valores.precioLista);
    setValor('financiamientoBonificacionBase', valores.bonificacion);
    setValor('financiamientoMontoFinanciarBase', valores.montoFinanciar);
    setValor('financiamientoTasaBase', valores.interesFinanciamiento);
    setValor('financiamientoPeriodoPagosBase', valores.periodoPagos);
    setValor('financiamientoPagosAnualesBase', valores.pagosAnuales);
    setValor('financiamientoImporteAnualidadBase', valores.importeAnualidad);
    setValor('financiamientoTotalPagarBase', valores.totalPagar);

    // Una corrida nueva requiere que el cliente vuelva a manifestar conformidad.
    const conformidad = document.getElementById('conformidadFinanciamiento');
    if (conformidad instanceof HTMLInputElement) conformidad.checked = false;
  }

  function restaurarValoresExactos() {
    if (estadoMarcador() !== 'CALCULADO') return;
    Object.entries(camposExactos).forEach(([destino, base]) => {
      const guardado = valor(base);
      if (guardado !== '') setValor(destino, guardado);
    });
  }

  async function subirPdfCorrida(folio, buffer, nombrePdf) {
    const token = await window.solicitudVentaAuth?.getBackendAccessToken?.();
    if (!token) throw new Error('No fue posible obtener autorización para guardar el PDF.');

    const formData = new FormData();
    formData.append('folio', folio);
    formData.append('itemId', typeof borradorActual !== 'undefined' ? String(borradorActual.itemId || '') : '');
    formData.append('tipoDocumento', 'CORRIDA_FINANCIERA');
    formData.append('archivo', new Blob([buffer], { type: 'application/pdf' }), nombrePdf);
    const revision = window.solicitudVentaRevisionParaArchivo(folio);
    formData.append('revision', revision);
    if (window.__revision2D) formData.append('revision2D',window.__revision2D.permiso);

    const response = await fetch('/api/solicitud-venta/archivos.php', {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}` },
      body: formData
    });

    const data = await response.json().catch(() => null);
    if (data?.error === 'FINANCE_INTEGRITY_PENDING') window.qaProtegerFinanzas?.({folio,itemId:borradorActual.itemId});
    if (!response.ok || !data?.ok) throw new Error(data?.message || data?.error || `HTTP ${response.status}`);
    window.solicitudVentaAceptarRevisionArchivo(folio, revision, data);
    if (window.__revision2D) {
      if (!data.pdf2D) throw crearErrorGuardadoParcial();
      window.__revision2D.pdf=data.pdf2D;
    }
    return data;
  }

  function responderAck(target, operationId, ok, message, parcial=false) {
    try {
      if (!target || target.closed || !target.location.pathname.startsWith('/financiamiento/')) return;
      target.postMessage({ type: MSG_ACK, operationId, parcial, ok: Boolean(ok), message: String(message || '') }, ORIGIN);
    } catch (_) {}
  }

  function invalidar(motivo) {
    if (estadoMarcador() === '' && valor('financiamientoPdfNombre') === '') {
      if (valor('formaPago') === 'CREDITO') limpiarCamposFinanciamiento();
      return;
    }
    setValor('financiamientoIntegrado', 'PENDIENTE');
    setValor('financiamientoPdfNombre', '');
    setValor('financiamientoAplicadoUtc', '');
    setValor('financiamientoTotalBase', '');
    setValor('financiamientoEngancheBase', '');
    Object.values(camposExactos).forEach((id) => setValor(id, ''));
    limpiarCamposFinanciamiento();
    actualizarEstadoUI(motivo);
  }

  function actualizarEstadoUI(motivo = '') {
    bloquearCamposFinanciamiento();
    restaurarValoresExactos();
    const status = document.getElementById('financiamientoIntegracionStatus');
    const summary = document.getElementById('financiamientoIntegracionSummary');
    if (!status || !summary) return;
    const abrir=document.getElementById('btnAbrirFinanciamiento');
    if (abrir) abrir.textContent=window.__revision2D?'Revisar financiamiento →':'Calcular financiamiento →';
    if (window.__revision2D) {
      status.className='fin-integracion-status warn';
      const d=window.__revision2D.datos;
      status.textContent='Financiamiento pendiente de revisión. SharePoint registra '+d.mensualidades+
        ' meses, tasa de '+d.interesFinanciamiento+'% y '+d.pagosAnuales+
        ' anualidades. Revisa los importes y aplica nuevamente la corrida antes de enviar.';
      summary.hidden=true;
      return;
    }

    if (valor('formaPago') !== 'CREDITO') {
      status.className = 'fin-integracion-status';
      status.textContent = 'La integración se activa cuando la Forma de pago es CREDITO.';
      summary.hidden = true;
      return;
    }

    if (estaVigente()) {
      status.className = 'fin-integracion-status ok';
      status.textContent = '✓ Corrida financiera calculada, aplicada y guardada en el expediente. Los campos inferiores provienen de Financiamiento.';
      const anualidades = Math.max(0, Math.trunc(numero('pagosAnuales')));
      const anualidadHtml = anualidades > 0
        ? `<div><span>Anualidad</span><strong>${anualidades} × ${formatoMoneda(numero('importeAnualidad'))}</strong></div>`
        : '';
      const tasa = valor('interesFinanciamiento');
      const plazo = Math.trunc(numero('mensualidades'));
      const modalidad = tasa !== '' && Number.isFinite(Number(tasa)) && Number(tasa) === 0
        ? plazo + (plazo === 1 ? ' mes sin intereses (0%)' : ' meses sin intereses (0%)')
        : tasa !== '' && Number.isFinite(Number(tasa)) && Number(tasa) > 0
          ? 'Con intereses' : 'Tasa no disponible';
      summary.innerHTML = `<div><span>Modalidad de financiamiento</span><strong>${modalidad}</strong></div><div><span>Precio de lista</span><strong>${formatoMoneda(numero('precioLista'))}</strong></div><div><span>Valor total con intereses (incluye enganche)</span><strong>${formatoMoneda(Math.round((numero('enganche') + numero('totalPagar')) * 100) / 100)}</strong></div><div><span>Monto financiado</span><strong>${formatoMoneda(numero('montoFinanciar'))}</strong></div><div><span>Plazo</span><strong>${Math.trunc(numero('mensualidades'))} meses</strong></div><div><span>Tasa anual</span><strong>${numero('interesFinanciamiento').toFixed(2)}%</strong></div><div><span>Mensualidad</span><strong>${formatoMoneda(numero('importeMensual'))}</strong></div>${anualidadHtml}`;
      summary.hidden = false;
      return;
    }

    status.className = 'fin-integracion-status warn';
    status.textContent = motivo || 'La venta es a crédito. Captura las condiciones únicamente en Financiamiento y aplica la corrida para llenar esta sección.';
    summary.hidden = true;
  }

  function estaVigente() {
    if (valor('formaPago') !== 'CREDITO') return true;
    if (estadoMarcador() !== 'CALCULADO') return false;

    const totalBase = Number(valor('financiamientoTotalBase') || NaN);
    const engancheBase = Number(valor('financiamientoEngancheBase') || NaN);
    if (!Number.isFinite(totalBase) || !Number.isFinite(engancheBase)) return false;
    if (Math.abs(totalBase - numero('precioTotal')) > 0.01 || Math.abs(engancheBase - numero('enganche')) > 0.01) return false;
    if (!(numero('mensualidades') > 0) || !(numero('importeMensual') > 0) || !(numero('montoFinanciar') >= 0)) return false;

    return Boolean(valor('fechaPrimerVencimiento') && valor('financiamientoPdfNombre'));
  }

  function estadoMarcador() {
    return valor('financiamientoIntegrado').toUpperCase();
  }

  async function esperarFolioGuardado(timeoutMs = 5000) {
    const inicio = Date.now();
    while (Date.now() - inicio < timeoutMs) {
      const folio = folioActual();
      if (folio) return folio;
      await new Promise((resolve) => window.setTimeout(resolve, 120));
    }
    return '';
  }

  function folioActual() {
    try {
      if (typeof borradorActual !== 'undefined' && borradorActual?.folio) {
        return String(borradorActual.folio).trim().toUpperCase();
      }
    } catch (_) {}

    return String(document.querySelector('.folio-box strong')?.textContent || '')
      .trim()
      .toUpperCase()
      .match(/^SV-\d{4}-\d+$/)?.[0] || '';
  }

  function nombreCliente() {
    return [valor('clienteNombres'), valor('clienteApellidoPaterno'), valor('clienteApellidoMaterno')]
      .filter(Boolean)
      .join(' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function productoSolicitud() {
    const partes = [];
    const paquete = valor('paquete');
    const procap = valor('tipoVentaProcap');
    if (paquete) partes.push(paquete);
    if (procap) partes.push(procap);

    if (!partes.length) {
      const principal = document.querySelector('#componentesContainer .component-card');
      const tipo = String(principal?.querySelector('.component-type')?.value || '').trim();
      const operacion = String(principal?.querySelector('.component-operation')?.value || '').trim();
      const servicio = String(principal?.querySelector('.component-service-type')?.value || '').trim();
      const propiedad = String(principal?.querySelector('.component-property-type')?.value || '').trim();
      [tipo, operacion, servicio || propiedad].filter(Boolean).forEach((parte) => partes.push(parte));
    }

    return partes.join(' · ');
  }

  function valor(id) {
    return String(document.getElementById(id)?.value ?? '').trim();
  }

  function numero(id) {
    const n = Number(valor(id) || 0);
    return Number.isFinite(n) ? n : 0;
  }

  function setValor(id, value) {
    const control = document.getElementById(id);
    if (control) control.value = value == null ? '' : String(value);
  }

  function formatoMoneda(value) {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);
  }

  function estadoTexto(texto, tipo = '') {
    const status = document.getElementById('financiamientoIntegracionStatus');
    if (status) {
      status.className = `fin-integracion-status ${tipo}`.trim();
      status.textContent = texto;
    }
  }

  function mostrarMensajeLocal(texto, tipo = '') {
    if (typeof window.mostrarMensaje === 'function') window.mostrarMensaje(texto, tipo);
    else estadoTexto(texto, tipo === 'ok' ? 'ok' : 'warn');
  }

  window.solicitudFinanciamientoIntegracion = {
    estaVigente,
    actualizarEstado: actualizarEstadoUI,
    abrir: abrirFinanciamiento,
    ventanaAbierta,
    restaurarValoresExactos
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar, { once: true });
  } else {
    iniciar();
  }
})();
