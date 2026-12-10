from pathlib import Path
import os, subprocess
root=Path(__file__).resolve().parents[2]
bundle=root/'_deploy'
expected=[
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
]
result=subprocess.run(['bash',str(root/'tools/deploy_solicitud_ftps.sh')],cwd=bundle,
    env={**os.environ,'SOLICITUD_DEPLOY_SCOPE':'seguimiento_correcciones','SOLICITUD_DEPLOY_DRY_RUN':'1'},
    capture_output=True,text=True,check=True)
assert [line[5:] for line in result.stdout.splitlines() if line.startswith('PLAN ')]==expected,result.stdout
assert all((bundle/f).is_file() for f in expected)
assert 'seguimiento_correcciones' in (root/'.github/workflows/publicar-solicitud-cpanel.yml').read_text()
print('PASS alcance de seguimiento: exactamente once archivos, dependencia primero, sin FTP.')
