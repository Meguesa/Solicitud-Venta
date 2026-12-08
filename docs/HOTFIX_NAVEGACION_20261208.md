# Incidencia de producción: Nueva solicitud abre en paso 2

La nueva captura debe mostrar únicamente Componentes de la venta como paso 1, sin recuperar un folio previo. La secuencia no puede depender del orden de inserción asíncrona de secciones. Se fija explícitamente el orden lógico y físico, y se preserva la identidad de la sección activa. Las correcciones desde el resumen se dirigen a la sección real, no a un índice obsoleto.

## Barreras de liberación
- Pruebas de entrada real ?nuevo=1, escritorio y móvil, campo obligatorio, cambio de previsión a uso inmediato y regreso.
- Matriz integral existente de firma, documentos, roles, Vo.Bo., financiamiento y PDFs.
- Ejecutar recorridos completos ya existentes mediante certificación de videoinstructivos en la rama hotfix. No publicar producción desde esa rama.
- Se elimina el disparo redundante por push directo del workflow canónico en main: la publicación por cambios relevantes ya lo invoca con alcance completo. Se conserva publicación manual y la QA existente.
- Después de publicar, verificar transferencia y abrir Nueva solicitud en una sesión real. Pruebas automatizadas usan Graph ficticio; no garantizan latencia o recuperación real.
