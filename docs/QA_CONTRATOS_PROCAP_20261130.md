# Contratos ProcaP — prototipo QA (30/11/2026)

- Solo tres libros fuente; no se versionan los XLS históricos ni sus datos de clientes.
- Churubusco: INMEDIATOS / PREVISION. Agua Fría: USO INMEDIATO; frente/reverso como candidato para previsión. Lote: TS-PLN-14BX. Nicho queda sin formato físico confirmado.
- Se usa field_49 por componente, no la sucursal de captura. Un PDF por componente aprobado; Monto_Componente debe sumar field_63.
- Para crédito individual se usa enganche + pagos financiados. Para paquetes a crédito no se inventa desglose. Subtotal/IVA y fechas y referencias contractuales no disponibles permanecen pendientes.
- Los PDF incluyen ficha de captura, mapas de ubicación de celdas del área de impresión y leyenda QA. Coordenadas estimadas a partir de tamaños, áreas de impresión y formato de XLS, no comprobadas sobre papel preimpreso. No autorizados para impresión contractual.
- Se conserva el grupo de destinatarios final y se agrega ventas.us@juanpablo.com.mx una sola vez. No enviar correo desde QA: el builder mantiene el bloqueo existente.
- Antes de producción: comparar PDF con impresión real de cada hoja, confirmar formatos de previsión Agua Fría y nichos/anexos, validar reglas fiscales y reparto de crédito, resolver datos pendientes, ejecutar suite y comprobar que se adjuntan los formatos definitivos. PR en borrador; no fusionar aún.
