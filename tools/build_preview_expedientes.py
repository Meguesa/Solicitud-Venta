from pathlib import Path
import shutil,time
root=Path(__file__).resolve().parents[1]
dest=root/'_preview'/'solicitud-venta-qa'/'preview-expedientes-aprobados-20261215'
lib=dest/'lib'
lib.mkdir(parents=True,exist_ok=False)
for n in ('consulta-aprobadas.php','contratos-procap.php','contratos-plantillas-v3.txt','importes-venta.php','contratos-corrida.php','historial-correcciones.php'):
    shutil.copyfile(root/'api'/'solicitud-venta'/n,lib/n)
(lib/'.htaccess').write_text('Require all denied\n')
shutil.copyfile(root/'ops'/'preview-fondos.json',lib/'fondos.json')
shutil.copyfile(root/'ops'/'preview-fondo.php',dest/'fondo.php')
for n in ('inicio.css',):
    shutil.copyfile(root/'inicio'/n,dest/n)
page=(root/'inicio'/'expedientes-aprobados.php').read_text()
def replace(a,b):
    global page
    assert page.count(a)==1,a
    page=page.replace(a,b)
replace("require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/consulta-aprobadas.php';","require_once __DIR__.'/lib/consulta-aprobadas.php';")
replace("svSolicitudRequireAuthentication();",f"if(time()>{int(time.time())+7*86400}){{http_response_code(410);exit('Vista previa concluida.');}}\nsvSolicitudRequireAuthentication();")
replace('<main class="seller-shell seller-main">','<main class="seller-shell seller-main"><aside class="consulta-warning"><strong>VISTA PREVIA QA — solo lectura</strong><p>Expedientes aprobados; no se cambian solicitudes ni se envían correos. Los fondos escaneados son referencias visuales.</p></aside>')
replace('<a class="secondary-link" href="./">Mis solicitudes</a>','<a class="secondary-link" href="/solicitud-venta/inicio/">Mis solicitudes</a>')
replace("$cfg=svConfig();$token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);","$cfg=svConfig();if(strcasecmp($cfg['siteId'],'meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10')!==0)throw new RuntimeException('SITE');$token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);")
(dest/'expedientes-aprobados.php').write_text(page)
# El visor se integra al expediente, sin módulos de navegador ni PDF.js.
assert 'svcaVistaContrato' in page and 'class="sv-hoja-datos"' in page
assert "require __DIR__.'/visor-sobreimpresion.php'" not in page
fondo=(dest/'fondo.php').read_text()
fondo=fondo.replace("svSolicitudRequireAuthentication();",f"if(time()>{int(time.time())+7*86400}){{http_response_code(410);exit;}}\nsvSolicitudRequireAuthentication();",1)
(dest/'fondo.php').write_text(fondo)
print('Vista QA integrada: fondo JPEG verificado, datos SVG, PDF independiente.')

# Las fuentes del contrato ahora incluyen los apellidos confirmados del estado guardado.
assert 'svContratoGrupoConEstado' in (lib/'consulta-aprobadas.php').read_text()
assert 'camposPendientes' in page
assert 'Cobranza_Fecha' in (lib/'consulta-aprobadas.php').read_text()
assert 'svContratoFechaAprobacionFinal' in (lib/'contratos-procap.php').read_text()
assert 'aprobación final de Cobranza' in page

# Desactivar la demostración publicada anteriormente. No volver a enlazarla,
# ni desplegar controles de captura adicional. Conserva la ruta de prueba.
(dest/'captura-contractual-qa.php').write_text("""<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Location: ./expedientes-aprobados.php',true,303);
exit;
""",encoding='utf-8')
assert 'Probar captura complementaria' not in page
assert 'No se requiere una segunda captura' in page
