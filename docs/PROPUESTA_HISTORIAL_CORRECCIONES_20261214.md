# Historial de revisiones y seguimiento de solicitudes

## Alcance de esta rama
- Seguimiento gerencial de solo lectura en Vo.Bo. Comercial, exclusivo de GERENCIA_COMERCIAL y ADMINISTRADOR.
- Una fila por folio; lectura de SharePoint, agrupacion por componente y deteccion de estados discordantes. Fecha de ultima modificacion, no tiempo certificado en etapa.
- No cambia las transiciones, envio de correos, contratos, financiamiento ni aprobaciones.
- Historial documental: diseño pendiente de implementar y provisionar; no confundir con la vista gerencial.

## Historial de correcciones: diseño propuesto
El estado y motivo actuales no son un historial. Antes de cambiar a CORRECCION, guardar evidencia de la version recibida por el revisor, no despues de la reapertura. Crear una biblioteca restringida de SharePoint, separada de Expedientes_Ventas editable. Verificar acceso de minimo privilegio de la aplicacion y grupos de revisores, sin escritura por vendedores ni enlaces publicos; acordar retencion y respaldo. No introducir identificaciones ni documentos de clientes en GitHub.

Cada devolucion debe tener identificador unico, folio, numero de revision, fecha UTC, usuario autenticado, etapa, motivo obligatorio, campos de todos los componentes y copia exacta de los documentos existentes (incluida la corrida y firmas si aplican). Conservar PDF de solicitud correspondiente a esa version, diferenciando PDF generado en el momento de evidencia de cualquier documento originalmente firmado. Registrar nombres, tamaños, hashes SHA-256 e identificadores de version de origen. Mantener los archivos originales de cada devolucion sin sobrescribir; manifest de evidencia publicado al final tras verificar todas las copias. Manejar errores, concurrencia, idempotencia y reintentos: no afirmar que se regreso con evidencia si no se confirmo resguardo. No interrumpir la operacion actual hasta certificar capacidad, permisos y recuperacion.

En revision, mostrar cronologia y boton Ver version anterior; comparar campos de todos los componentes con la version actual (incluidos campos eliminados), y permitir abrir documentos anteriores mediante endpoint autenticado que valida rol y pertenencia al folio/version. No retornar URLs de descarga sin autenticar ni incluir archivo historico en correo final. La consulta tras aprobacion sera solo lectura y no reutilizara endpoints de decision. No permitir editar ni borrar el historial a vendedores. No reconstruir como evidencia original una version que ya no existe; explorar historial nativo de SharePoint para casos anteriores y marcar cualquier faltante.

## Criterios de aceptación
1. Probar dos devoluciones del mismo folio (Comercial y Cobranza), modificando datos y reemplazando comprobante; conservar ambas evidencias y sus hashes.
2. Validar aprobacion final y consulta posterior sin modificar estado.
3. Probar rechazo de acceso de vendedor y usuario sin sesion, acceso cruzado de folio y path traversal.
4. Simular falla de resguardo, doble clic concurrente, expediente de varios componentes, corrida ausente, y limites de archivos.
5. Probar con datos ficticios en QA; no publicar en main hasta aprobar seguridad y operacion.


## Implementación en rama QA
Se agrega resguardo previo de campos por componente, copias de archivos visibles (no JSON internos de sesión), SHA-256 verificado, manifiesto y marcador de devolución confirmada; consulta de solo lectura, comparación y descarga autorizada. Si no se confirma el resguardo, no se inicia el cambio de estado. Los límites iniciales son 50 documentos, 12 MiB por archivo y 64 MiB por devolución. El archivo preliminar se conserva si existe; si no, se indica que no se resguardó un PDF original. La biblioteca se resuelve dentro del sitio configurado: QA debe contar con biblioteca propia; nunca reutilizar producción. No se certifica retención regulatoria, inmutabilidad ante administradores ni acceso real de QA hasta hacer las pruebas. Las versiones incompletas sin manifiesto no se presentan como historial. La confirmación de estatus queda separada para evitar confundir un respaldo con una devolución efectuada.


## Certificación y publicación autorizada
14 de diciembre de 2026: los tres workflows del PR #29 aprobados y el diagnóstico de integración con Graph real en Centro de Control Dirección aprobó las ocho verificaciones y dos retiros. Se confirmó que no quedaron carpetas ficticias visibles en las bibliotecas. No se probó una transición de una solicitud real. Publicación controlada: alcance historial_seguimiento de siete archivos; se instala el helper y autorización antes de VoBo y la interfaz al final. La rama de diagnóstico no se integra a main. El estado de confirmación del respaldo se informa también al revisor si falla el marcador posterior a la devolución. No se reconstruyen devoluciones anteriores a la liberación. La referencia previa de main 12fb08d0c9a4d6dc2b19ef6e585c78618a1c0d36 permite identificar el código anterior para una reversión de estos archivos sin eliminar evidencia histórica.
