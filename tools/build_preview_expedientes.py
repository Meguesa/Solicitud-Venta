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
for n in ('inicio.css','visor-sobreimpresion.css','visor-sobreimpresion.mjs','visor-sobreimpresion.php'):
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
v=(dest/'visor-sobreimpresion.php').read_text()
assert 'data-pdf="<?=svcaEsc($pdfUrl)?>"' in v
v=v.replace('data-pdf="<?=svcaEsc($pdfUrl)?>"','data-pdf="<?=svcaEsc($pdfUrl)?>" data-fondo="<?=svcaEsc(\'./fondo.php?tipo=\'.rawurlencode($tpl))?>"')
v=v.replace('Contrato original en blanco (PDF)','Cambiar fondo (opcional, PDF)').replace('Selecciona el original del tipo de contrato indicado.','El fondo correspondiente se carga automáticamente. Los números impresos en el escaneo son solo referencias; no corresponden al folio del cliente.')
(dest/'visor-sobreimpresion.php').write_text(v)
j=(dest/'visor-sobreimpresion.mjs').read_text()
old='overlay=await load(await response.arrayBuffer());await render();'
assert j.count(old)==1
j=j.replace(old,'''overlay=await load(await response.arrayBuffer());await render();
        try {
            const u2=new URL(box.dataset.fondo,location.href);if(u2.origin!==location.origin)throw Error('Origen incorrecto.');
            const r=await fetch(u2,{credentials:'same-origin',cache:'no-store'});
            if(!r.ok||!String(r.headers.get('content-type')).startsWith('application/pdf'))throw Error('No se pudo obtener el fondo.');
            const candidate=await load(await r.arrayBuffer());
            if(candidate.numPages!==overlay.numPages){await candidate.destroy();throw Error('Número de páginas incompatible.');}
            for(let i=1;i<=overlay.numPages;i++){
                const a=await overlay.getPage(i),b=await candidate.getPage(i);
                if(!sameSize(a.getViewport({scale:1}),b.getViewport({scale:1}))||a.rotate!==b.rotate){await candidate.destroy();throw Error('Geometría incompatible.');}
            }
            background=candidate;show.checked=true;await render();
        }catch(e){background=null;hasBackground=false;toggle();message('Fondo automático no disponible. Puedes seleccionar el original local. '+(e?.message||''));}''')
(dest/'visor-sobreimpresion.mjs').write_text(j)
