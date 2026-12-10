# Liberación aislada — seguimiento de correcciones 10/12/2026

Origen: main 0fd4c391beb5ec6f7e55321e0fd85d0caf07aefb.
Incidencia: CORRECCION queda fuera de bandeja autorizable y no existe envío al vendedor. Corrección: notificación al vendedor tras guardar estados y seguimiento separado en Comercial y Cobranza, incluidas correcciones reabiertas. No cambia la decisión, roles, permisos ni destinatarios de la notificación final.

Usar únicamente workflow manual "Publicar Solicitud de Venta independiente en cPanel", ref main, alcance seguimiento_correcciones, después de comprobar las pruebas y merge. Cinco archivos de ejecución; no incluye contratos, herramientas de financiamiento, credenciales ni datos de SharePoint. El script instala el helper primero, verifica los bytes de cada archivo remoto y no elimina archivos. El código base es referencia para rollback, no constituye copia del servidor. No reenviar correos históricos automáticamente. Validar bandejas con una cuenta autorizada; probar una corrección en un expediente de prueba, no alterar ventas reales para forzar correos.
