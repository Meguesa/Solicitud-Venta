(() => {
  const MAX_FILE_BYTES = 12 * 1024 * 1024;
  const ALLOWED_TYPES = new Set(["image/jpeg", "image/png", "image/webp", "application/pdf"]);
  const STORAGE_PREFIX = "solicitudVenta:borradorActivo:v1:";
  const firmas = {};
  let inicializado = false;

  function iniciarCuandoEsteListo() {
    if (inicializado) return;
    if (!document.getElementById("solicitudForm") || typeof window.guardarBorrador !== "function") {
      setTimeout(iniciarCuandoEsteListo, 50);
      return;
    }

    inicializado = true;
    configurarDocumentos();
    configurarFirmas();
    configurarReinicioFlujo();
    interceptarGuardado();
    interceptarValidacion();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => setTimeout(iniciarCuandoEsteListo, 0));
  } else {
    setTimeout(iniciarCuandoEsteListo, 0);
  }

  function configurarDocumentos() {
    const form = document.getElementById("solicitudForm");
    const actions = form?.querySelector(".form-actions");
    let section = document.getElementById("documentosSection");
    if (!form || !actions || !section) return;

    section.innerHTML = `
      <div class="section-title">
        <span>D</span>
        <div>
          <h3>Documentación</h3>
          <p>Carga fotografías o archivos del expediente. En celular puedes tomar la foto directamente con la cámara.</p>
        </div>
      </div>
      <div class="upload-grid">
        ${crearCeldaDocumento("Identificación oficial del titular", "docTitular", "ID_TITULAR", false)}
        ${crearCeldaDocumento("Identificación del titular substituto", "docSustituto", "ID_SUSTITUTO", false)}
        ${crearCeldaDocumento("Comprobante de domicilio", "docDomicilio", "COMPROBANTE_DOMICILIO", false)}
        ${crearCeldaDocumento("Comprobante de pago", "docPago", "COMPROBANTE_PAGO", false)}
        ${crearCeldaDocumento("Otros documentos", "docOtros", "OTRO", true)}
      </div>
      <label class="document-description">Descripción de otros documentos
        <textarea id="documentoOtros" rows="2" placeholder="Ej. ACTA / DOCUMENTO ADICIONAL / NO APLICA"></textarea>
      </label>
      <p class="upload-help">Formatos permitidos: JPG, PNG, WEBP y PDF. Máximo 12 MB por archivo.</p>
    `;

    let actionsAnchor = actions;
    while (actionsAnchor && actionsAnchor.parentElement !== form) actionsAnchor = actionsAnchor.parentElement;
    form.insertBefore(section, actionsAnchor || null);
    section.querySelectorAll("input[type=file]").forEach((input) => {
      input.addEventListener("change", () => actualizarArchivoSeleccionado(input));
    });
  }

  function crearCeldaDocumento(titulo, baseId, tipo, multiple) {
    const multipleAttr = multiple ? " multiple" : "";
    return `
      <div class="upload-card" data-document-type="${tipo}" data-base-id="${baseId}" data-archivo-cargado="0">
        <strong>${titulo}</strong>
        <div class="upload-actions">
          <label class="file-button">
            <span>Elegir foto / archivo</span>
            <input id="${baseId}Archivo" type="file" accept="image/jpeg,image/png,image/webp,application/pdf"${multipleAttr}>
          </label>
          <label class="file-button camera-button">
            <span>Tomar foto</span>
            <input id="${baseId}Camara" type="file" accept="image/*" capture="environment">
          </label>
        </div>
        <small class="file-status" id="${baseId}Estado">Sin archivo seleccionado</small>
      </div>`;
  }

  function actualizarArchivoSeleccionado(input) {
    const card = input.closest(".upload-card");
    if (!card) return;

    const baseId = card.dataset.baseId;
    const otroId = input.id.endsWith("Archivo") ? `${baseId}Camara` : `${baseId}Archivo`;
    const otro = document.getElementById(otroId);
    if (input.files?.length && otro && !input.multiple) otro.value = "";

    const archivos = obtenerArchivosCard(card);
    const estado = card.querySelector(".file-status");
    // Conservar claves de archivos confirmados hasta limpiar el folio.

    if (!archivos.length) {
      if (card.dataset.archivoCargado === "1") {
        if (estado) estado.textContent = "Documento ya cargado en el expediente";
      } else if (estado) {
        estado.textContent = "Sin archivo seleccionado";
      }
      return;
    }

    if (estado) estado.textContent = "Seleccionado(s), pendiente de guardar: " + archivos.map((file) => file.name).join(", ");
  }

  function obtenerArchivosCard(card) {
    const archivos = [];
    card.querySelectorAll("input[type=file]").forEach((input) => {
      if (input.files) archivos.push(...Array.from(input.files));
    });
    return archivos;
  }

  const CONDICIONES_ENGANCHE_VERSION = "enganche-2026-11-30-v1";
  const CONDICIONES_ENGANCHE_TEXTO = "El solicitante reconoce que el enganche se aplicará al precio de los bienes y/o servicios solicitados. En servicios funerarios a futuro, podrá rescindir el contrato dentro de los cinco días hábiles siguientes a su firma y recibir la devolución íntegra de lo pagado dentro de los cinco días hábiles siguientes a la notificación escrita de cancelación. Transcurridos los plazos legales aplicables, el enganche podrá ser no reembolsable por cancelación imputable al solicitante, únicamente en la medida permitida por el contrato de adhesión correspondiente y la legislación aplicable. Esta condición no implica renuncia a los derechos del consumidor.";

  function configurarFirmas() {
    const form = document.getElementById("solicitudForm");
    const actions = form?.querySelector(".form-actions");
    if (!form || !actions || document.getElementById("firmasSection")) return;

    const section = document.createElement("section");
    section.id = "firmasSection";
    section.className = "form-section";
    section.innerHTML = `
      <div class="section-title">
        <span>F</span>
        <div>
          <h3>Firmas</h3>
          <p>El cliente firma la solicitud. La autorización electrónica del vendedor se registra al enviarla desde su sesión autenticada.</p>
        </div>
      </div>
      <div class="signature-grid">
        ${crearCeldaFirma("Firma del cliente", "firmaCliente", "FIRMA_CLIENTE")}
        <div class="signature-card" data-signature-type="FIRMA_VENDEDOR">
          <div class="signature-header"><strong>Autorización electrónica del vendedor</strong></div>
          <p id="autorizacionVendedorIdentidad"></p>
          <p>Al enviar la solicitud, confirmo que revisé y autorizo la información capturada. El sistema registrará mi usuario, folio, fecha y evidencia.</p>
          <small data-signature-status="FIRMA_VENDEDOR">Se registrará automáticamente al enviar.</small>
        </div>
      </div>`;

    const condiciones = document.createElement("div");
    condiciones.id = "condicionesEnganchePresencial";
    condiciones.className = "privacy-consent-box";
    condiciones.innerHTML = `<strong>Condiciones de cancelación y devolución del enganche</strong><p>${CONDICIONES_ENGANCHE_TEXTO}</p><label class="privacy-consent-line"><input id="aceptaCondicionesEnganche" type="checkbox"> El cliente declara que leyó y acepta estas condiciones.</label><small>Versión: ${CONDICIONES_ENGANCHE_VERSION}</small>`;
    const signatureGrid = section.querySelector(".signature-grid");
    if (signatureGrid && signatureGrid.parentElement) signatureGrid.before(condiciones);
    else section.appendChild(condiciones);
    let actionsAnchor = actions;
    while (actionsAnchor && actionsAnchor.parentElement !== form) actionsAnchor = actionsAnchor.parentElement;
    form.insertBefore(section, actionsAnchor || null);
    const identidad = section.querySelector("#autorizacionVendedorIdentidad");
    const actualizarIdentidad = () => {
      const u = window.solicitudVentaAuth?.getUser?.();
      if (identidad) identidad.textContent = u ? [u.name, u.username].filter(Boolean).join(" · ") : "Sesión del Portal";
    };
    actualizarIdentidad();
    setTimeout(actualizarIdentidad, 350);
    const sincronizar = () => { condiciones.hidden = document.getElementById("modalidadFirma")?.value === "REMOTA"; };
    document.addEventListener("change", event => { if (event.target?.id === "modalidadFirma") sincronizar(); });
    setTimeout(sincronizar, 300);
    prepararFirma("firmaCliente", "FIRMA_CLIENTE");
  }

  function crearCeldaFirma(titulo, id, tipo) {
    return `
      <div class="signature-card" data-signature-type="${tipo}">
        <div class="signature-header">
          <strong>${titulo}</strong>
          <button type="button" class="signature-clear" data-clear-signature="${id}">Limpiar firma</button>
        </div>
        <canvas id="${id}" class="signature-canvas" aria-label="${titulo}"></canvas>
        <small data-signature-status="${tipo}">Firma dentro del recuadro usando dedo, mouse o lápiz digital.</small>
      </div>`;
  }

  function prepararFirma(id, tipo) {
    const canvas = document.getElementById(id);
    if (!canvas) return;

    const ctx = canvas.getContext("2d");
    const state = {
      canvas,
      ctx,
      tipo,
      dibujando: false,
      tieneFirma: false,
      yaCargada: false,
      version: 0,
      uploadedVersion: -1
    };
    firmas[id] = state;

    ajustarCanvas(state);

    const punto = (event) => {
      const rect = canvas.getBoundingClientRect();
      const scaleX = canvas.width / rect.width;
      const scaleY = canvas.height / rect.height;
      return {
        x: (event.clientX - rect.left) * scaleX,
        y: (event.clientY - rect.top) * scaleY
      };
    };

    canvas.addEventListener("pointerdown", (event) => {
      event.preventDefault();
      if (tipo === "FIRMA_CLIENTE" && !document.getElementById("aceptaCondicionesEnganche")?.checked) {
        mostrarMensajeExtra("El cliente debe leer y aceptar las condiciones del enganche antes de firmar.", "error");
        document.getElementById("aceptaCondicionesEnganche")?.focus();
        return;
      }
      canvas.setPointerCapture(event.pointerId);
      const p = punto(event);
      state.dibujando = true;
      state.yaCargada = false;
      actualizarEstadoFirmaVisual(state, "Firma modificada; se actualizará al guardar.");
      ctx.beginPath();
      ctx.moveTo(p.x, p.y);
    });

    canvas.addEventListener("pointermove", (event) => {
      if (!state.dibujando) return;
      event.preventDefault();
      const p = punto(event);
      ctx.lineTo(p.x, p.y);
      ctx.stroke();
      state.tieneFirma = true;
      state.version += 1;
    });

    const terminar = () => {
      if (!state.dibujando) return;
      state.dibujando = false;
      ctx.closePath();
    };
    canvas.addEventListener("pointerup", terminar);
    canvas.addEventListener("pointercancel", terminar);
    canvas.addEventListener("pointerleave", terminar);

    document.querySelector(`[data-clear-signature="${id}"]`)?.addEventListener("click", () => limpiarFirma(state));
  }

  function ajustarCanvas(state) {
    const rect = state.canvas.getBoundingClientRect();
    const ratio = Math.max(1, window.devicePixelRatio || 1);
    state.canvas.width = Math.max(600, Math.round((rect.width || 520) * ratio));
    state.canvas.height = Math.round(180 * ratio);
    state.ctx.lineCap = "round";
    state.ctx.lineJoin = "round";
    state.ctx.lineWidth = 2.2 * ratio;
    state.ctx.strokeStyle = "#1d1d1d";
    state.ctx.fillStyle = "#ffffff";
    state.ctx.fillRect(0, 0, state.canvas.width, state.canvas.height);
  }

  function limpiarFirma(state) {
    state.ctx.clearRect(0, 0, state.canvas.width, state.canvas.height);
    state.ctx.fillStyle = "#ffffff";
    state.ctx.fillRect(0, 0, state.canvas.width, state.canvas.height);
    state.tieneFirma = false;
    state.yaCargada = false;
    state.version += 1;
    state.uploadedVersion = -1;
    actualizarEstadoFirmaVisual(state, "Firma eliminada. Debe firmarse nuevamente antes de validar.");
  }

  function firmaDisponible(state) {
    return Boolean(state?.tieneFirma || state?.yaCargada);
  }

  function actualizarEstadoFirmaVisual(state, texto = "") {
    const status = document.querySelector(`[data-signature-status="${state.tipo}"]`);
    if (!status) return;
    if (texto) {
      status.textContent = texto;
    } else if (state.yaCargada) {
      status.textContent = "Firma ya guardada en el expediente. No es necesario volver a firmar.";
    } else {
      status.textContent = "Firma dentro del recuadro usando dedo, mouse o lápiz digital.";
    }
  }

  function configurarReinicioFlujo() {
    document.getElementById("btnReset")?.addEventListener("click", () => {
      const guardar = document.getElementById("btnSaveDraft");
      const validar = document.getElementById("btnValidate");
      if (guardar) guardar.disabled = false;
      if (validar) validar.disabled = false;
      const pill = document.querySelector(".status-pill");
      if (pill) pill.textContent = "Borrador";
    });
  }

  function interceptarGuardado() {
    const button = document.getElementById("btnSaveDraft");
    if (!button || button.dataset.extrasIntercepted === "1") return;
    button.dataset.extrasIntercepted = "1";

    button.addEventListener("click", async (event) => {
      event.preventDefault();
      event.stopImmediatePropagation();

      await guardarConArchivos();
    }, true);
    window.solicitudVentaGuardarConArchivos = guardarConArchivos;
  }

  async function guardarConArchivos({ automatico = false } = {}) {
    if (window.__solicitudGuardandoExpediente || window.__solicitudGuardadoCompletoEnCurso) return false;
    window.__solicitudGuardandoExpediente = true;
    const edicion = window.solicitudVentaPersistencia?.versionEdicion?.();
    const guardar = document.getElementById("btnSaveDraft");
    const validar = document.getElementById("btnValidate");
    const validarAntes = validar?.disabled;
    if (guardar) guardar.disabled = true;
    if (validar) validar.disabled = true;
    try {
      const ok = await window.guardarBorrador();
      if (ok !== true || window.__solicitudComponentesUltimaSincronizacionOk !== true) return false;
      const folio = obtenerFolioActual();
      if (!folio) throw new Error("No se obtuvo el folio.");
      if (guardar) guardar.disabled = true;
      await subirPendientes(folio, false, automatico);
      await refrescarEstadoPersistente();
      window.solicitudVentaPersistencia?.confirmarGuardado?.(edicion, automatico);
      mostrarMensajeExtra(`Borrador ${folio} y archivos guardados correctamente.`, "ok");
      return true;
    } catch (error) {
      console.error("Error al guardar archivos del expediente:", error);
      mostrarMensajeExtra(`No fue posible completar el guardado: ${error.message || error}`, "error");
      return false;
    } finally {
      window.__solicitudGuardandoExpediente = false;
      if (guardar) guardar.disabled = false;
      if (validar) validar.disabled = Boolean(validarAntes);
    }
  }

  function interceptarValidacion() {
    const form = document.getElementById("solicitudForm");
    if (!form || form.dataset.extrasSubmitIntercepted === "1") return;
    form.dataset.extrasSubmitIntercepted = "1";

    let envioEnCurso = false;
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      event.stopImmediatePropagation();
      if (envioEnCurso || window.__solicitudGuardandoExpediente || window.__solicitudGuardadoCompletoEnCurso) return;

      if (typeof window.actualizarRequiredVisibles === "function") window.actualizarRequiredVisibles();
      if (typeof window.validarIdentificacionCliente === "function") window.validarIdentificacionCliente();
      if (typeof window.actualizarInformacionLaboral === "function") window.actualizarInformacionLaboral();

      const validacionComponentes = typeof window.solicitudVentaComponentesValidar === "function"
        ? window.solicitudVentaComponentesValidar()
        : { ok: true };
      if (!validacionComponentes?.ok) {
        mostrarMensajeExtra(validacionComponentes?.message || "Revisa los componentes de la venta.", "error");
        document.getElementById("componentesSection")?.scrollIntoView({ behavior: "smooth", block: "start" });
        return;
      }

      if (!form.checkValidity()) {
        form.reportValidity();
        mostrarMensajeExtra("Faltan campos obligatorios por completar.", "error");
        return;
      }

      if (document.getElementById("formaPago")?.value === "CREDITO" && !document.getElementById("conformidadFinanciamiento")?.checked) {
        mostrarMensajeExtra("Debes confirmar la conformidad del financiamiento.", "error");
        return;
      }

      if (!firmaDisponible(firmas.firmaCliente)) {
        mostrarMensajeExtra("La firma del cliente es obligatoria antes de validar la solicitud.", "error");
        document.getElementById("firmasSection")?.scrollIntoView({ behavior: "smooth", block: "center" });
        return;
      }

      envioEnCurso = true;
      const validarButton = document.getElementById("btnValidate");
      if (validarButton) validarButton.disabled = true;
      let enviado = false;

      try {
        // Siempre persistir los datos y TODOS los componentes de la captura
        // inmediatamente antes del Vo.Bo. No confiar en el último borrador:
        // el vendedor pudo haber agregado/eliminado componentes después.
        mostrarMensajeExtra("Guardando y verificando todos los componentes...");
        const guardadoOk = await window.guardarBorrador();
        if (guardadoOk !== true || window.__solicitudComponentesUltimaSincronizacionOk !== true) {
          throw new Error(
            "No se pudieron sincronizar todos los componentes con SharePoint. " +
            "Revisa el mensaje de guardado y vuelve a intentarlo antes de enviar."
          );
        }

        const folio = obtenerFolioActual();
        if (!folio) {
          throw new Error("No fue posible recuperar el folio del borrador guardado.");
        }

        mostrarMensajeExtra("Guardando documentación y firmas...");
        await subirPendientes(folio, true);
        await refrescarEstadoPersistente();

        mostrarMensajeExtra("Enviando solicitud al flujo de Vo.Bo...");
        const resultado = await enviarSolicitudVoBo(folio);
        finalizarEnvioVoBo(resultado);
        enviado = true;
      } catch (error) {
        console.error("Error al preparar la solicitud:", error);
        mostrarMensajeExtra(`No fue posible completar la validación: ${error.message || error}`, "error");
      } finally {
        envioEnCurso = false;
        if (validarButton && !enviado) validarButton.disabled = false;
      }
    }, true);
  }

  function obtenerFolioActual() {
    const folio = document.querySelector(".folio-box strong")?.textContent?.trim() || "";
    if (!/^SV-\d{4}-\d+$/.test(folio)) return "";
    return folio;
  }

  async function subirPendientes(folio, incluirFirmas, soloDocumentos = false) {
    const section = document.getElementById("documentosSection");
    const cards = section ? Array.from(section.querySelectorAll(".upload-card:not([hidden])")) : [];

    for (const card of cards) {
      const tipo = card.dataset.documentType;
      const archivos = obtenerArchivosCard(card);
      const uploaded = new Set((card.dataset.uploadedKeys || "").split("|").filter(Boolean));

      for (const file of archivos) {
        if (!candidatoFoto(file,tipo)) validarArchivo(file);
        const key = `${file.name}:${file.size}:${file.lastModified}`;
        if (uploaded.has(key)) continue;
        const estado = card.querySelector(".file-status");
        if (estado) estado.textContent = "Cargando " + file.name + "…";
        try {
          const adjunto = await prepararAdjunto(file,tipo);
          await subirArchivo(folio, tipo, adjunto);
          uploaded.add(key);
          card.dataset.uploadedKeys = Array.from(uploaded).join("|");
          card.dataset.archivoCargado = "1";
        } catch (error) {
          if (estado) estado.textContent = "No se pudo guardar " + file.name + ". Sigue seleccionado; reintenta Guardar borrador.";
          throw error;
        }
      }

      card.dataset.uploadedKeys = Array.from(uploaded).join("|");
      if (archivos.length && uploaded.size) {
        const estado = card.querySelector(".file-status");
        if (estado) estado.textContent = `${archivos.length} archivo(s) cargado(s) en el expediente`;
      } else if (card.dataset.archivoCargado === "1") {
        const estado = card.querySelector(".file-status");
        if (estado) estado.textContent = "Documento ya cargado en el expediente";
      }
    }

    if (soloDocumentos) return;
    if (!incluirFirmas) {
      for (const state of Object.values(firmas)) {
        if (state.tieneFirma && state.uploadedVersion !== state.version) {
          await subirFirma(folio, state);
        }
      }
      return;
    }

    for (const state of Object.values(firmas)) {
      if (!firmaDisponible(state)) throw new Error("Falta una firma obligatoria.");
      if (state.tieneFirma && state.uploadedVersion !== state.version) await subirFirma(folio, state);
    }
  }

  // Patch 03. Solo se transforma la copia que se envía.
  const preparados = new WeakMap();
  const tiposFoto = new Set(["image/jpeg", "image/png", "image/webp"]);
  const destinosFoto = new Set(["ID_TITULAR", "ID_SUSTITUTO", "COMPROBANTE_PAGO", "COMPROBANTE_DOMICILIO", "OTRO"]);

  function candidatoFoto(file, tipo) {
    return destinosFoto.has(tipo) && tiposFoto.has(file.type) &&
      file.size >= 200000 && file.size <= 25 * 1024 * 1024;
  }

  // Inspección acotada antes de asignar memoria para decodificar.
  function dimensionesFoto(d, tipo) {
    const byte = i => d.getUint8(i);
    const tag = i => String.fromCharCode(byte(i), byte(i+1), byte(i+2), byte(i+3));
    if (tipo === "image/jpeg" && d.getUint16(0) === 0xffd8) {
      let i = 2;
      while (i < d.byteLength && byte(i++) === 255) {
        while (byte(i) === 255) i++;
        const marker = byte(i++);
        const len = d.getUint16(i);
        if (len < 2 || i + len > d.byteLength) return null;
        if ([192,193,194].includes(marker) && len >= 8) return [d.getUint16(i+5), d.getUint16(i+3)];
        if (marker === 218 || marker === 217) return null;
        i += len;
      }
    }
    if (tipo === "image/png" && d.getUint32(0) === 0x89504e47 && d.getUint32(4) === 0x0d0a1a0a && tag(12) === "IHDR") {
      if (![0,2,3,4,6].includes(byte(25))) return null;
      for (let i=33; i+8 <= d.byteLength; i+=12+d.getUint32(i)) {
        const t = tag(i+4);
        if (t === "acTL" || t === "tRNS") return null;
        if (t === "IDAT") return [d.getUint32(16),d.getUint32(20)];
      }
    }
    if (tipo === "image/webp" && tag(0) === "RIFF" && tag(8) === "WEBP") {
      const t = tag(12);
      if (t === "VP8X" && !(byte(20) & 2)) {
        const size = i => 1 + d.getUint16(i,true) + 65536 * byte(i+2);
        return [size(24),size(27)];
      }
      if (t === "VP8 ") return [d.getUint16(26,true)&16383,d.getUint16(28,true)&16383];
      if (t === "VP8L" && byte(20) === 47) {
        const bits = d.getUint32(21,true);
        return [(bits&16383)+1, ((bits>>>14)&16383)+1];
      }
    }
    return null;
  }

  async function comprimirFoto(file) {
    const header = new DataView(await file.slice(0,524288).arrayBuffer());
    const dim = dimensionesFoto(header,file.type);
    if (!dim || !dim[0] || !dim[1] || dim[0]*dim[1] > 48000000) return file;
    const img = new Image();
    const canvas = document.createElement("canvas");
    const url = URL.createObjectURL(file);
    try {
      img.src = url;
      await img.decode();
      const w = img.naturalWidth, h = img.naturalHeight;
      if (w*h !== dim[0]*dim[1]) return file;
      const ctx = canvas.getContext("2d", {willReadFrequently:file.type !== "image/jpeg"});
      if (!ctx) return file;
      if (file.type !== "image/jpeg") {
        canvas.width = w;
        canvas.height = Math.min(128,h);
        for (let y=0; y<h; y+=128) {
          const rows = Math.min(128,h-y);
          ctx.clearRect(0,0,w,rows);
          ctx.drawImage(img,0,y,w,rows,0,0,w,rows);
          const data = ctx.getImageData(0,0,w,rows).data;
          for (let i=3; i<data.length; i+=4) if (data[i] !== 255) return file;
        }
      }
      const ratio = Math.min(1,1920/Math.max(w,h));
      canvas.width = Math.max(1,Math.round(w*ratio));
      canvas.height = Math.max(1,Math.round(h*ratio));
      ctx.imageSmoothingQuality = "high";
      ctx.drawImage(img,0,0,canvas.width,canvas.height);
      const result = await new Promise(resolve => canvas.toBlob(resolve,"image/jpeg",0.75));
      if (!result || result.type !== "image/jpeg" || !result.size || result.size >= file.size) return file;
      return new File([result],file.name.replace(/\.[^.]+$/,"")+".jpg",
        {type:result.type,lastModified:file.lastModified});
    } finally {
      URL.revokeObjectURL(url);
      canvas.width = 0;
      img.removeAttribute("src");
    }
  }

  async function prepararAdjunto(file,tipo) {
    if (candidatoFoto(file,tipo)) {
      if (!preparados.has(file)) preparados.set(file,comprimirFoto(file).catch(() => file));
      file = await preparados.get(file);
    }
    validarArchivo(file);
    return file;
  }

  function validarArchivo(file) {
    if (file.size > MAX_FILE_BYTES) throw new Error(`${file.name} supera el límite de 12 MB.`);
    if (file.type && !ALLOWED_TYPES.has(file.type) && !file.type.startsWith("image/")) {
      throw new Error(`${file.name} no tiene un formato permitido.`);
    }
  }

  async function subirFirma(folio, state) {
    if (state.tipo === "FIRMA_CLIENTE" && !document.getElementById("aceptaCondicionesEnganche")?.checked) {
      throw new Error("El cliente debe aceptar las condiciones del enganche antes de guardar su firma.");
    }
    const blob = await new Promise((resolve, reject) => {
      state.canvas.toBlob((value) => value ? resolve(value) : reject(new Error("No fue posible generar la imagen de la firma.")), "image/png", 0.95);
    });
    const file = new File([blob], `${state.tipo}.png`, { type: "image/png", lastModified: Date.now() });
    await subirArchivo(folio, state.tipo, file);
    state.uploadedVersion = state.version;
    state.yaCargada = true;
    actualizarEstadoFirmaVisual(state);
  }

  async function subirArchivo(folio, tipoDocumento, file) {
    const token = await window.solicitudVentaAuth.getBackendAccessToken();
    if (!token) throw new Error("No fue posible obtener autorización para cargar el archivo.");

    const formData = new FormData();
    formData.append("folio", folio);
    formData.append("itemId", typeof borradorActual !== 'undefined' ? String(borradorActual.itemId || '') : '');
    formData.append("tipoDocumento", tipoDocumento);
    formData.append("archivo", file, file.name);
    const revision = window.solicitudVentaRevisionParaArchivo(folio);
    formData.append("revision", revision);
    if (tipoDocumento === "FIRMA_CLIENTE") {
      formData.append("aceptaCondicionesEnganche", document.getElementById("aceptaCondicionesEnganche")?.checked ? "true" : "false");
      formData.append("condicionesEngancheVersion", CONDICIONES_ENGANCHE_VERSION);
    }

    const response = await fetch("/api/solicitud-venta/archivos.php", {
      method: "POST",
      headers: { "Authorization": `Bearer ${token}` },
      body: formData
    });

    const resultado = await response.json().catch(() => null);
    if (!response.ok || !resultado?.ok) {
      throw new Error(resultado?.message || resultado?.error || `HTTP ${response.status}`);
    }
    window.solicitudVentaAceptarRevisionArchivo(folio, revision, resultado);
    return resultado;
  }

  async function enviarSolicitudVoBo(folio) {
    const token = await window.solicitudVentaAuth.getBackendAccessToken();
    if (!token) throw new Error("No fue posible obtener autorización para enviar la solicitud a Vo.Bo.");

    const intentarEnvio = async () => {
      const response = await fetch("/api/solicitud-venta/validar.php", {
        method: "POST",
        cache: "no-store",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/json",
          "Authorization": `Bearer ${token}`
        },
        body: JSON.stringify({ folio, itemId: typeof borradorActual !== 'undefined' ? String(borradorActual.itemId || '') : '' })
      });

      const resultado = await response.json().catch(() => null);
      if (!response.ok || !resultado?.ok) {
        throw new Error(resultado?.message || resultado?.error || `HTTP ${response.status}`);
      }
      return resultado;
    };

    try {
      return await intentarEnvio();
    } catch (error) {
      const mensaje = String(error?.message || error || "");
      if (!/failed to fetch|networkerror|load failed/i.test(mensaje)) throw error;

      // Si el navegador perdió la respuesta, primero verificamos si el servidor
      // alcanzó a completar la transición antes de intentar nuevamente.
      await new Promise((resolve) => window.setTimeout(resolve, 900));
      const estado = await consultarEstadoSolicitud(folio, token).catch(() => null);
      if (estado?.estatus === "PENDIENTE VOBO") {
        return {
          ok: true,
          folio,
          estatus: "PENDIENTE VOBO",
          componentesActualizados: 0,
          recuperadoTrasFalloRed: true
        };
      }

      // Si sigue en BORRADOR, hacemos un único reintento seguro.
      if (!estado || estado.estatus === "BORRADOR") {
        return await intentarEnvio();
      }

      throw error;
    }
  }

  async function consultarEstadoSolicitud(folio, token) {
    const response = await fetch("/api/solicitud-venta/estado-solicitud.php", {
      method: "POST",
      cache: "no-store",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "Authorization": `Bearer ${token}`
      },
      body: JSON.stringify({ accion: "cargar", folio })
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.ok) return null;
    return data;
  }

  function finalizarEnvioVoBo(resultado) {
    const folio = resultado?.folio || obtenerFolioActual();
    const total = Number(resultado?.componentesActualizados || 0);
    const estatus = resultado?.estatus || "PENDIENTE VOBO";

    limpiarBorradorActivoLocal();
    window.solicitudVentaPersistencia?.confirmarEnvio?.();

    const pill = document.querySelector(".status-pill");
    if (pill) pill.textContent = estatus;

    const guardar = document.getElementById("btnSaveDraft");
    const validar = document.getElementById("btnValidate");
    if (guardar) guardar.disabled = true;
    if (validar) validar.disabled = true;

    const avisoComercial = resultado?.notificacionComercial;
    const avisoPendiente = avisoComercial && avisoComercial.enviado !== true;
    mostrarMensajeExtra(
      `Solicitud ${folio} enviada a Vo.Bo. correctamente${total ? ` con ${total} componente(s)` : ""}. Estatus: ${estatus}.`
      + (avisoPendiente
        ? " Atención: no se confirmó el aviso por correo a Gerencia Comercial. Comunícate con el área para revisar la bandeja y el estado de notificación."
        : ""),
      avisoPendiente ? "error" : "ok"
    );
  }

  function limpiarBorradorActivoLocal() {
    const usuario = window.solicitudVentaAuth?.getUser?.();
    const correo = String(usuario?.username || document.getElementById("userEmail")?.textContent || "").trim().toLowerCase();
    if (!correo) return;
    try {
      localStorage.removeItem(`${STORAGE_PREFIX}${correo}`);
    } catch (error) {
      console.warn("No fue posible limpiar el apuntador local del borrador validado:", error);
    }
  }

  function capturarEstadoExpediente() {
    const documentos = {};
    document.querySelectorAll("#documentosSection .upload-card").forEach((card) => {
      const tipo = card.dataset.documentType || "";
      if (!tipo) return;
      const tieneCarga = card.dataset.archivoCargado === "1" || Boolean((card.dataset.uploadedKeys || "").trim());
      documentos[tipo] = tieneCarga;
    });

    const firmasEstado = {};
    const vendedor = document.querySelector('[data-signature-status="FIRMA_VENDEDOR"]');
    firmasEstado.FIRMA_VENDEDOR = vendedor?.dataset.registrada === "1" || /firma ya guardada en el expediente/i.test(vendedor?.textContent || "");
    Object.values(firmas).forEach((state) => {
      firmasEstado[state.tipo] = Boolean(state.yaCargada);
    });

    return {
      version: 1,
      documentos,
      firmas: firmasEstado
    };
  }

  function restaurarEstadoExpediente(estado = {}) {
    const documentos = estado?.documentos && typeof estado.documentos === "object" ? estado.documentos : {};
    document.querySelectorAll("#documentosSection .upload-card").forEach((card) => {
      const tipo = card.dataset.documentType || "";
      const cargado = Boolean(documentos[tipo]);
      card.dataset.archivoCargado = cargado ? "1" : "0";
      card.dataset.uploadedKeys = "";
      const status = card.querySelector(".file-status");
      if (status) status.textContent = cargado ? "Documento ya cargado en el expediente" : "Sin archivo seleccionado";
    });

    const firmasGuardadas = estado?.firmas && typeof estado.firmas === "object" ? estado.firmas : {};
    const vendedor = document.querySelector('[data-signature-status="FIRMA_VENDEDOR"]');
    if (vendedor) {
      vendedor.dataset.registrada = firmasGuardadas.FIRMA_VENDEDOR ? "1" : "0";
      vendedor.textContent = firmasGuardadas.FIRMA_VENDEDOR ? "Autorización / firma registrada en expediente." : "Se registrará automáticamente al enviar.";
    }
    Object.values(firmas).forEach((state) => {
      const cargada = Boolean(firmasGuardadas[state.tipo]);
      state.yaCargada = cargada;
      state.tieneFirma = false;
      state.uploadedVersion = cargada ? state.version : -1;
      ajustarCanvas(state);
      actualizarEstadoFirmaVisual(state);
    });
  }

  async function refrescarEstadoPersistente() {
    const api = window.solicitudVentaPersistencia;
    if (!api || typeof api.guardarEstadoActual !== "function") return;
    if (await api.guardarEstadoActual() !== true) throw new Error("No se confirmó el estado reanudable del expediente.");
  }

  function mostrarMensajeExtra(texto, tipo = "") {
    if (typeof window.mostrarMensaje === "function") {
      window.mostrarMensaje(texto, tipo);
      return;
    }
    const mensaje = document.getElementById("formMessage");
    if (!mensaje) return;
    mensaje.textContent = texto;
    mensaje.className = `form-message ${tipo}`.trim();
  }

  window.solicitudVentaExtras = {
    capturarEstadoExpediente,
    restaurarEstadoExpediente,
    prepararAdjunto
  };
})();