'use strict';
const fs = require('node:fs');
const assert = require('node:assert/strict');
const read = p => fs.readFileSync(p,'utf8');
const form=read('index.html'), extras=read('src/js/extras.js'), remote=read('src/js/firma-remota.js'), fin=read('src/js/financiamiento-integracion.js');
for(const id of ['clienteCiudad','laboralCiudad','clienteDomicilioAnterior','clienteAntiguedadDomicilioAnterior']) assert(!form.includes('id="'+id+'"'),id);
for(const id of ['clienteMunicipio','laboralMunicipio']) assert(form.includes('id="'+id+'"'),id);
assert(!extras.includes('prepararFirma("firmaVendedor"'));
assert(!remote.includes('asegurarFirmaVendedor'));
assert(extras.includes('aceptaCondicionesEnganche'));
assert(extras.includes('Autorización electrónica del vendedor'));
assert(fin.includes('Precio de lista') && fin.includes('Valor total con intereses'));
const publicHtml=read('firma/index.html'), publicJs=read('firma/firma.js');
assert(publicHtml.includes('id="aceptaCondicionesEnganche"') && publicJs.includes('condicionesEnganche?.version'));
const e=read('api/solicitud-venta/evidencias-venta.php');
assert(e.includes("El solicitante reconoce que el enganche se aplicará al precio de los bienes y/o servicios solicitados. En servicios funerarios a futuro, podrá rescindir el contrato dentro de los cinco días hábiles siguientes a su firma y recibir la devolución íntegra de lo pagado dentro de los cinco días hábiles siguientes a la notificación escrita de cancelación. Transcurridos los plazos legales aplicables, el enganche podrá ser no reembolsable por cancelación imputable al solicitante, únicamente en la medida permitida por el contrato de adhesión correspondiente y la legislación aplicable. Esta condición no implica renuncia a los derechos del consumidor."));
assert(extras.includes("El solicitante reconoce que el enganche se aplicará al precio de los bienes y/o servicios solicitados. En servicios funerarios a futuro, podrá rescindir el contrato dentro de los cinco días hábiles siguientes a su firma y recibir la devolución íntegra de lo pagado dentro de los cinco días hábiles siguientes a la notificación escrita de cancelación. Transcurridos los plazos legales aplicables, el enganche podrá ser no reembolsable por cancelación imputable al solicitante, únicamente en la medida permitida por el contrato de adhesión correspondiente y la legislación aplicable. Esta condición no implica renuncia a los derechos del consumidor."));
for(const p of ['notificaciones-flujo.php','notificar-cobranza.php','notificar-expediente-final.php']){
 const s=read('api/solicitud-venta/'+p);
 assert(s.includes('Precio de lista') && s.includes('Valor total con intereses') && s.includes('svImportesVentaCorreo'),p);
}
console.log('PASS estructura de seis cambios y texto consistente (no sustituye prueba de navegador)');
