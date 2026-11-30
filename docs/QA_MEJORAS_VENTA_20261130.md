# QA — Solicitud de Venta, 30/11/2026
No mezclar esta rama de QA con main. Probar primero la copia /solicitud-venta-qa/, con datos ficticios, biblioteca y lista QA. El correo real permanece bloqueado. Verificar los HTML de las tres notificaciones por separado.
- Importes: precio de lista, pagos financiados sin enganche, total con intereses (enganche + suma de pagos); no cambiar field_82 ni corridas históricas.
- Domicilio: se retiran ciudad y domicilio anterior; municipio se conserva. No borrar columnas ni valores históricos de SharePoint.
- Vendedor: sin trazo; evidencia interna del usuario autenticado y hash del registro consultado al enviar, no e.firma avanzada; marcar field_103 tras guardar evidencia.
- Cliente: cláusula de enganche versionada, aceptación explícita, vinculada al hash de firma; enlaces anteriores no se alteran. Validar jurídicamente texto con contrato de adhesión antes de producción (NOM-036-SCFI-2016 6.2.8.5 y 7.1.6).
- Regresión: uso inmediato no requiere titular sustituto.
- Pruebas pendientes de navegador autenticado: contado/crédito/anualidades, previsión/UI (servicio/lote/nicho), multicomponente, presencial/remota, guardar/reanudar, corrección, dos Vo.Bo., PDF preliminar/final, permisos/expiración y acceso tablet/móvil. No aprobar producción con pruebas faltantes.

- Certificación adicional: probar la carga multipart real de firmas presenciales, verificar hash y aceptación en servidor, y simular ambos Vo.Bo. mediante sus endpoints PHP; conservar solicitudes antiguas con ambas firmas previas. El doble consentimiento no se valida mediante datos inventados en producción. Las credenciales y Graph son ficticios exclusivamente en la copia temporal de pruebas.
