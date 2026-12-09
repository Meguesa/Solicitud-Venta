# Biblioteca de Ayuda
Fuente: ejecución certificada 48185097691 (08/12/2026), commit 4c2cd6611e56ae844c7e65efd211de7272f6c8b7. Diez escenarios; publicar únicamente MP4 CERTIFICADO y resultado ok. No publicar logs, grabaciones NO_CERTIFICADO ni rutas a artefactos temporales. Los vídeos se almacenan en cPanel y se sirven con SSO, soporte de rangos y precarga diferida. Captura, Mis solicitudes y Vo.Bo. enlazan a una sola biblioteca. No se modifica el Portal general.
El workflow publicar-ayuda.yml conserva su origen fijo para esta edición; para actualizar, cambiar ID de ejecución, SHA aprobado, fecha en importador y vista, verificando resultados. La publicación ordinaria no elimina archivos y no copia MP4. El despliegue ayuda es acotado y no publica APIs, firma pública ni otras herramientas. Grabaciones simuladas: no certifican entrega real de correos. Los videos carecen de pista de voz; incluyen indicaciones visuales.

## Protección de archivos (09/12/2026)
La primera publicación se detuvo por HTTP 302 durante la comprobación de `.htaccess`. Se conserva `Require all denied` y su lectura de retorno FTPS; cada MP4 se guarda con una cabecera PHP de denegación y se sirve mediante el controlador autenticado, sin modificar los bytes de video. Se comprueba acceso directo sin contenido, redirecciones fuera de la ruta protegida, 206/416 y SHA256. La respuesta HTTP de usuario anónimo no sustituye una prueba con sesión real del portal.

## Reanudación de publicación
cPanel puede responder 550 File exists al repetir mkdir -p. El preflight comprueba primero CWD y crea únicamente si falta acceso, verificando CWD de nuevo; conserva protección y lee de retorno los archivos antes de publicar. Prueba automatizada de carpeta nueva, existente y permisos denegados.
