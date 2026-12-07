# Certificación videoinstructivos 07/12/2026

Código base de Solicitud de Venta: eaa170a56f465dfc5cc61a5c8e1be5408dc8ad5e. Financiamiento: 9e6f399eb913f43099413e0330f672851d7781d0.

Sólo rama QA; no despliegues, no secretos, no clientes reales. Se ejecuta navegador con fuente real, PHP de negocio, Graph simulado y sesión ficticia. Se graban recorridos y errores. Las grabaciones NO_CERTIFICADO son evidencias de fallos, no capacitación. Las grabaciones CERTIFICADO sólo certifican el escenario simulado; no certificar entrega de correo o SSO real. Verificar las variantes UI de catálogo y documentos de sustituto. No promover ningún cambio funcional en este trabajo.

## Correcciones candidatas, solo QA
- Identificación: el wizard considera validez de controles opcionales y ejecuta la regla antes de avanzar.
- Documentación UI: no exige ni carga identificación de sustituto si operación principal es uso inmediato (regla vigente de formulario).
- Clave de velación e inhumación con opción a cremación: mismo prefijo VI que el backend.
No desplegar sin completar las pruebas. La combinación de previsión y uso inmediato en un grupo no se incluye en la regla de negocio certificada.

## Corrección de ejecución 47926045469
- Causa común: archivos.php modifica los indicadores del expediente y cambia ETag. El navegador conservaba la versión anterior. Se conserva If-Match y se transmite la revisión desde cada carga al siguiente guardado. Parámetro opcional para clientes anteriores; los tres cargadores nuevos lo requieren.
- Guardado completo serializado; no cargar archivos cuando el guardado base falla; esperar a que termine toda la cadena antes de validar. El fixture JSON se publica atómicamente.
- Diagnóstico adicional: mensaje del formulario y código de API al fallar, ETag local comparado con ETag del fixture.
- No certificar aún sin resultados verdes. Sin despliegue.

## Ejecución #3 (47932062382): 8/10 bloques aprobados
- Servicio a previsión, UI, nicho y captura completaron aprobación de Cobranza; componentes, enlaces, corrección y regresión también aprobados. Paquete completó firma remota y pasó ambos componentes a PENDIENTE VOBO, pero no existía el PDF preliminar. La excepción de financiamiento fue cancelada: la instalación de FFmpeg por apt consumió aproximadamente 19 minutos del límite de 20.
- Corrección candidata: generar y almacenar el mismo PDF preliminar V3 en firma-remota-publica.php tras persistir la firma y las transiciones, antes de notificar Comercial. Reportar resultado sin invalidar una firma ya efectuada. La regresión exige el PDF remoto en los 12 casos de firma remota y el recorrido de paquete exige respuesta y bytes PDF reales.
- Infraestructura de prueba: Ubuntu 24.04 fijado, FFmpeg de sistema si soporta H.264 o binario npm empaquetado, verificación real del encoder, instalación de dependencias del navegador solo si el navegador no arranca, límites separados para instalación/recorrido. No se omiten pruebas ni se alteran resultados previos. No publicar hasta certificar.
