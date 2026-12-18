from pathlib import Path
import os, subprocess
root=Path(__file__).resolve().parents[2]
bundle=root/'_deploy'
expected=[
    'api/solicitud-venta/_borrador-cancelacion.php',
    'api/solicitud-venta/correcciones-seguimiento.php',
    'api/solicitud-venta/correccion-estado.php',
    'api/solicitud-venta/reabrir-correccion.php',
    'api/solicitud-venta/vobo.php',
    'solicitud-venta/vobo/vobo.js',
    'solicitud-venta/vobo/index.php',
    'solicitud-venta/app.js',
    'solicitud-venta/persistencia.js',
    'solicitud-venta/sucursales-componentes.js',
    'solicitud-venta/correccion-validacion.js',
    'solicitud-venta/correccion.js',
    'api/solicitud-venta/componentes.php',
    'api/solicitud-venta/validar.php',
    'api/solicitud-venta/iniciar-firma-remota.php',
    'api/solicitud-venta/cancelar-borrador.php',
    'api/solicitud-venta/mis-solicitudes.php',
    'solicitud-venta/inicio/inicio.css',
    'solicitud-venta/inicio/inicio.js',
    'solicitud-venta/inicio/index.php',
    'api/solicitud-venta/contratos-plantillas-v3.txt',
    'api/solicitud-venta/contratos-corrida.php',
    'api/solicitud-venta/contratos-procap.php',
    'api/solicitud-venta/notificar-expediente-final.php',
]
result=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'seguimiento_correcciones','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in result.stdout.splitlines() if line.startswith('PLAN ')]==expected,result.stdout
assert all((bundle/f).is_file() for f in expected)
assert 'seguimiento_correcciones' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance de seguimiento: exactamente veinticuatro archivos, dependencia primero, sin FTP.')

expected_vobo=['api/solicitud-venta/vobo.php','solicitud-venta/vobo/vobo.js','solicitud-venta/vobo/index.php']
vobo=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'vobo_importes','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in vobo.stdout.splitlines() if line.startswith('PLAN ')]==expected_vobo,vobo.stdout
print('PASS alcance VoBo importes: tres archivos, sin FTP.')

expected_modalidad=["api/solicitud-venta/importes-venta.php","api/solicitud-venta/vobo.php","api/solicitud-venta/pdf-final-layout-v3.php","api/solicitud-venta/notificaciones-flujo.php","api/solicitud-venta/notificar-cobranza.php","api/solicitud-venta/notificar-expediente-final.php","solicitud-venta/vobo/vobo.js","solicitud-venta/vobo/index.php","solicitud-venta/financiamiento-integracion.js"]
modalidad=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'modalidad_pago','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in modalidad.stdout.splitlines() if line.startswith('PLAN ')]==expected_modalidad,modalidad.stdout
print('PASS alcance modalidad: nueve archivos, sin FTP.')


expected_urna=['api/solicitud-venta/componentes.php','solicitud-venta/config.js']
urna=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'urna_cremacion','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in urna.stdout.splitlines() if line.startswith('PLAN ')]==expected_urna,urna.stdout
print('PASS alcance urna: dos archivos, sin FTP.')


expected_referencias=["api/solicitud-venta/componentes.php","api/solicitud-venta/servicios.php","api/solicitud-venta/contratos-procap.php","solicitud-venta/config.js"]
referencias=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'referencias_contrato','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in referencias.stdout.splitlines() if line.startswith('PLAN ')]==expected_referencias,referencias.stdout
print('PASS alcance referencias: cuatro archivos, sin FTP.')

# Certificar la lista exacta y el orden de publicación del nuevo alcance.
expected_historial=["api/solicitud-venta/historial-correcciones.php","api/solicitud-venta/autorizacion.php","api/solicitud-venta/historial-archivo.php","api/solicitud-venta/vobo.php","solicitud-venta/vobo/vobo.css","solicitud-venta/vobo/vobo.js","solicitud-venta/vobo/index.php"]
historial=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'historial_seguimiento','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in historial.stdout.splitlines() if line.startswith('PLAN ')]==expected_historial,historial.stdout
assert all((bundle/f).is_file() for f in expected_historial)
assert 'historial_seguimiento' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance historial y seguimiento: exactamente siete archivos, dependencias primero, interfaz al final, sin FTP.')

# El nuevo modulo solo publica sus cinco archivos.
expected_expedientes=["api/solicitud-venta/consulta-aprobadas.php","solicitud-venta/inicio/fondo.php","solicitud-venta/inicio/expedientes-aprobados.php","api/solicitud-venta/contratos-procap.php","solicitud-venta/inicio/index.php"]
expedientes=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'expedientes_aprobados','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in expedientes.stdout.splitlines() if line.startswith('PLAN ')]==expected_expedientes,expedientes.stdout
assert all((bundle/f).is_file() for f in expected_expedientes)
assert 'expedientes_aprobados' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance expedientes aprobados: cinco archivos exactos, menu al final, sin FTP.')

# Alineación del fondo: solo cambia el visor, queda intacto el PDF.
expected_fondo=["solicitud-venta/inicio/expedientes-aprobados.php"]
fondo=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'fondo_apodaca','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in fondo.stdout.splitlines() if line.startswith('PLAN ')]==expected_fondo,fondo.stdout
assert all((bundle/f).is_file() for f in expected_fondo)
assert 'fondo_apodaca' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance fondo Apodaca: exactamente un archivo de vista, sin FTP.')

# Calibración y separación de importes: solo motor, mapa y visor.
expected_contratos=["api/solicitud-venta/contratos-plantillas-v3.txt","api/solicitud-venta/contratos-procap.php","solicitud-venta/inicio/expedientes-aprobados.php"]
contratos=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'contratos_calibrados','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in contratos.stdout.splitlines() if line.startswith('PLAN ')]==expected_contratos,contratos.stdout
assert all((bundle/f).is_file() for f in expected_contratos)
assert 'contratos_calibrados' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance contratos calibrados: tres archivos exactos, sin FTP.')


# Aviso de versión y caché: solo helper y tres pantallas de entrada.
expected_version = [
    'api/solicitud-venta/version-herramienta.php',
    'solicitud-venta/inicio/index.php',
    'solicitud-venta/vobo/index.php',
    'solicitud-venta/index.php',
]
version = subprocess.run(['bash', str(root/'tools/deploy_solicitud_ftps.sh')], cwd=bundle,
    env={**os.environ, 'SOLICITUD_DEPLOY_SCOPE':'actualizacion_version', 'SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True, text=True, check=True)
assert [line[5:] for line in version.stdout.splitlines() if line.startswith('PLAN ')] == expected_version, version.stdout
assert 'actualizacion_version' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance actualización de versión: cuatro archivos, dependencia primero, sin FTP.')


# Homologación: exactamente las tres pantallas PHP, no API, videos ni otros recursos.
expected_submenus=["solicitud-venta/inicio/expedientes-aprobados.php","solicitud-venta/inicio/cierre-operativo.php","solicitud-venta/ayuda/index.php"]
submenus=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'submenus','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in submenus.stdout.splitlines() if line.startswith('PLAN ')]==expected_submenus,submenus.stdout
assert all((bundle/f).is_file() for f in expected_submenus)
assert 'submenus' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance submenús: exactamente tres vistas PHP, sin FTP.')

# Estatus del cierre: dependencia de lectura primero, vista al final. No escrituras a SharePoint.
expected_estatus_cierre=["api/solicitud-venta/cierre-operativo.php","solicitud-venta/inicio/expedientes-aprobados.php"]
estatus_cierre=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'estatus_cierre','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in estatus_cierre.stdout.splitlines() if line.startswith('PLAN ')]==expected_estatus_cierre,estatus_cierre.stdout
assert all((bundle/f).is_file() for f in expected_estatus_cierre)
assert 'estatus_cierre' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance estatus cierre: dependencia PHP y vista; exactamente dos archivos, sin FTP.')
