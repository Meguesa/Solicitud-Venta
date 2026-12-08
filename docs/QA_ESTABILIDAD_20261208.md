# Prueba piloto de estabilidad — 8 diciembre 2026

Publicación manual únicamente desde la rama qa/estabilidad-solicitud-20261208, alcance qa_integral. No realizar merge a main hasta validar. El workflow utiliza el builder y la lista blanca de destinos QA: /solicitud-venta-qa/, /api/solicitud-venta-qa/ y /firma-qa/. No publica el entorno productivo. Acceso restringido a Sistemas y configuración de SharePoint de QA; correos deshabilitados. La calculadora de financiamiento independiente sigue siendo compartida: utilizar exclusivamente datos ficticios para las pruebas y no modificar su producción.

## Prueba piloto
1. Abrir el entorno QA como Sistemas. Capturar datos ficticios; tras 25 segundos sin editar, comprobar el mensaje de guardado, folio y reanudación. Medir latencia. Probar error de red, corregir campos, navegar entre secciones y volver a abrir.
2. Adjuntar frente/reverso y comprobantes; comprobar pendiente antes de carga, confirmación tras carga, error y reintento sin duplicados. Verificar archivos en expediente QA.
3. Probar crédito mensual y anualidades, comparar con solicitud y PDF; alterar precio o enganche tras abrir simulador para verificar rechazo. No enviar datos reales.
4. Verificar aviso de versión al cambiar versión del servidor, sin borrado de sesión ni recarga de un borrador no guardado. Primera instalación exige volver a abrir.
5. Probar firma presencial/remota y Vo.Bo. en entorno autorizado; los correos de QA no se envían. No considerar las simulaciones equivalentes a una prueba de SharePoint real.
