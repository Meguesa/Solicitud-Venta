# Incidencia de producción: Nueva solicitud abre en paso 2

La nueva captura debe mostrar únicamente Componentes de la venta como paso 1, sin recuperar un folio previo. La secuencia no puede depender del orden de inserción asíncrona de secciones. Se fija explícitamente el orden lógico y físico, y se preserva la identidad de la sección activa. Las correcciones desde el resumen se dirigen a la sección real, no a un índice obsoleto.

## Barreras de liberación
- Pruebas de entrada real ?nuevo=1, escritorio y móvil, campo obligatorio, cambio de previsión a uso inmediato y regreso.
- Matriz integral existente de firma, documentos, roles, Vo.Bo., financiamiento y PDFs.
- Ejecutar recorridos completos ya existentes mediante certificación de videoinstructivos en la rama hotfix. No publicar producción desde esa rama.
- Se elimina el disparo redundante por push directo del workflow canónico en main: la publicación por cambios relevantes ya lo invoca con alcance completo. Se conserva publicación manual y la QA existente.
- Después de publicar, verificar transferencia y abrir Nueva solicitud en una sesión real. Pruebas automatizadas usan Graph ficticio; no garantizan latencia o recuperación real.

## Corrección tras regresión detectada
Los runs 48180510969 y 48180520930 reportaron la misma falla: config.js ejecutaba un reordenamiento diferido y volvía a colocar Componentes antes de wizardHeader. Se elimina la doble autoridad: config.js solo aplica su colocación de respaldo antes de la existencia del asistente; wizard.js fija el orden definitivo. Se conserva la comprobación de adyacencia y se verifica también la posición visual, la navegación válida al paso 2 y el retorno al paso 1 con número y precio capturados intactos en ambos tamaños de pantalla.

## Incidencia de autoguardado 404
Confirmado en la lista QA: folio SV-2026-000001 existe en item ID 2. No borrar ni recrear. El consecutivo anual no es el ID de Graph. Se incorpora resolución por título principal exacto, ID real opcional verificado, autorización existente y rechazo de referencias equivocadas. La matriz de pruebas usa ID 73 y folio 000001, incluidos documentos, sucursales, firmas y Vo.Bo. Nuevo recorrido del temporizador real, validación mínima, actualización y recuperación sin duplicados. Producción queda intacta hasta certificar.
