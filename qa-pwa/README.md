# Solicitud de Venta · Piloto PWA QA v0.3.0

Este directorio contiene la fuente oficial del módulo de pruebas de JJP App. No forma parte del builder ni de las rutas de producción. La rama qa/jjp-app-v03-offline-20261215 solo ejecuta pruebas automáticas.

## Alcance
Los campos de clasificación retoman los nombres y valores del formulario oficial: tipoSolicitud, tipoOperacion, lugar y formaPago. No se vuelcan los catálogos, precios, datos personales, expedientes o lógica de autorización productiva. Las selecciones son exclusivamente ficticias.

- Guardar y editar borradores en IndexedDB, sin identidad ni credenciales almacenadas.
- Poner en cola una revisión inmutable mediante escritura transaccional; el mismo UUID viaja en todos los reintentos.
- Enviar al volver a la aplicación, al reconectar o de forma manual, tras consultar el estado real de la sesión QA.
- El endpoint QA registra el ejemplo de forma privada y devuelve un acuse. Con el mismo identificador y datos, responde con el mismo acuse; si el contenido difiere, devuelve 409. Nunca generar folios productivos.
- Una respuesta de red ambigua conserva el registro pendiente: la siguiente sincronización recupera el acuse original.
- Eliminar un ejemplo local no elimina su acuse de QA. Se limita el piloto a 500 acuses por cuenta. No hay tareas de sincronización en segundo plano.

## Integración
El despliegue exclusivo de JJP App QA consume una copia exacta de sv-pilot.js, sv-pilot.css y sv-pilot.php desde esta rama, con commit fuente registrado. El portal proporciona shell, sesión QA y ruta POST auth.php?action=sv-demo-sync; el módulo define la lógica de ejemplo. Requiere sesión permitida y CSRF, almacenamiento privado fuera del document root. No acceder a endpoints, secretos o datos de producción.

## Aceptación
1. En Windows y iPhone, capturar un ejemplo y guardarlo sin conexión.
2. Cerrar y reabrir en modo avión, editarlo y guardarlo sin duplicar.
3. Ponerlo en cola offline, comprobar que continúa pendiente.
4. Recuperar conexión y sesión QA, esperar acuse visible.
5. Verificar que el mismo envío repetido no crea otro registro; conservar cola si no se confirma respuesta.
6. Confirmar aislamiento de producción.
Antes de habilitar datos personales, diseñar el cifrado y desbloqueo del almacenamiento local, caducidad, eliminación, conflictos, inventario/catálogos y autorización del módulo real.
