# Liberación controlada — 30 de noviembre de 2026

- Versión base en producción: cc9fa228b72145c7bbefb348a2842ef86823095b (respaldo: backup/produccion-solicitud-venta-20261130).
- Fuente certificada: 9948ffbb861471d180b39ed3ed42388c5da0885a.
- Ejecución de certificación: https://github.com/Meguesa/Solicitud-Venta/actions/runs/46490481133 (35/35 integrales; 60/60 PDF/correos; matriz 31/31; permisos 20/20).
- Promoción como un solo commit sobre main, preservando exactamente los archivos de ejecución certificados y sus pruebas, sin fusionar los 82 commits de desarrollo. Se incluyen correcciones conexas certificadas de identificación, control de revisión de borradores y notificaciones con reintentos controlados para no romper la combinación validada.
- Los scripts QA y fixtures se mantienen exclusivamente en el repositorio y no se incluyen en el paquete de producción. No cambiar esquema ni registros de SharePoint.
- La publicación exige nueva certificación exitosa del commit main antes de acceder a FTPS. No enviar correos ni crear ventas para certificar.
- Alcance: navegador/servidor PHP local y Graph simulado, PDF generado, plantillas verificadas. No prueba el SSO real ni la recepción efectiva de correo. Cláusula condicional conforme NOM-036-SCFI-2016; retención solo si es aplicable conforme al contrato y la ley. No se ha cotejado el contrato registrado específico.
