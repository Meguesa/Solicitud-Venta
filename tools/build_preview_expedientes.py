#!/usr/bin/env python3
"""Private, read-only preview of the actual PR #30 page and renderer.
Only writes files under a new QA subdirectory. No SharePoint changes.
"""
from pathlib import Path
import shutil
import time
root=Path(__file__).resolve().parents[1]
dest=root/"_preview"/"solicitud-venta-qa"/"preview-expedientes-aprobados-20261215"
lib=dest/"lib"
lib.mkdir(parents=True,exist_ok=False)
api=root/"api"/"solicitud-venta"
for name in ("consulta-aprobadas.php","contratos-procap.php","contratos-plantillas-v3.txt","importes-venta.php","contratos-corrida.php","historial-correcciones.php"):
    shutil.copyfile(api/name,lib/name)
(lib/".htaccess").write_text("Require all denied\n",encoding="ascii")
shutil.copyfile(root/"inicio"/"inicio.css",dest/"inicio.css")
page=(root/"inicio"/"expedientes-aprobados.php").read_text(encoding="utf-8")
def replace(old,new):
    global page
    assert page.count(old)==1,old
    page=page.replace(old,new,1)
replace("require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/consulta-aprobadas.php';","require_once __DIR__.'/lib/consulta-aprobadas.php';")
replace("svSolicitudRequireAuthentication();",f"if(time()>{int(time.time())+7*86400}){{http_response_code(410);exit('Vista previa concluida.');}}\nsvSolicitudRequireAuthentication();")
replace("if(!svConsultaAprobadasPermitida(svSolicitudUsuario())){http_response_code(403);exit('Tu cuenta no tiene autorización para consultar expedientes aprobados de otros vendedores.');}",
"""// Administradores pueden revisar la vista previa; producción conserva exclusivamente Ventas US.
$previewAllowed=svConsultaAprobadasPermitida(svSolicitudUsuario());
if(!$previewAllowed){
    $ctx=svSolicitudAuthorizationContext(true);
    $previewAllowed=!empty($ctx['resolved'])&&svSolicitudTieneRol('ADMINISTRADOR',$ctx);
}
if(!$previewAllowed){http_response_code(403);exit('Vista previa exclusiva para Ventas US y administradores.');}""")
replace("$cfg=svConfig();$token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);",
"""$cfg=svConfig();
    if(strcasecmp($cfg['siteId'],'meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10')!==0)throw new RuntimeException('Sitio no autorizado.');
    $token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);""")
replace('<title>Expedientes aprobados | Jardines de Juan Pablo</title>','<title>Vista previa QA · Expedientes aprobados | Jardines de Juan Pablo</title>')
replace('<a class="secondary-link" href="./">Mis solicitudes</a>','<a class="secondary-link" href="/solicitud-venta/inicio/">Mis solicitudes</a>')
replace('<main class="seller-shell seller-main">','<main class="seller-shell seller-main"><aside class="consulta-warning" style="margin-bottom:16px"><strong>VISTA PREVIA QA — no publicada al personal</strong><p style="margin:5px 0 0">Consulta de expedientes reales ya aprobados, en modo de solo lectura. Prueba de interfaz y reimpresión; no cambia solicitudes, archivos ni correos. Acceso temporal para administradores y Ventas US.</p></aside>')
assert "svConsultaAprobadasListarGrupos($token,$cfg)" in page
assert "svConsultaAprobadasContratos($token,$drive,$folio,$grupo,$files,$accion==='prueba')" in page
assert "svConsultaAprobadasLeerGrupo($token,$cfg,$folio,$groups)" in page
(dest/"expedientes-aprobados.php").write_text(page,encoding="utf-8")
print("QA: fuente real del PR #30; nueve archivos en una ruta independiente; permiso de consulta únicamente.")
