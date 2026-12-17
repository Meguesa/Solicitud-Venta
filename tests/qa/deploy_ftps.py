#!/usr/bin/env python3
"""Local regression of the real production deploy script, with a fake lftp only."""
import os
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "tools/deploy_solicitud_ftps.sh"
subprocess.run(["bash", "-n", str(SCRIPT)], check=True)
with tempfile.TemporaryDirectory(prefix="sv-ftps-") as directory:
    tmp = Path(directory)
    bundle, remote, bin_dir = (tmp / n for n in ("bundle", "remote", "bin"))
    for path in (bundle, remote, bin_dir):
        path.mkdir()
    paths = [
        "api/solicitud-venta/evidencias-venta.php",
        "api/solicitud-venta/importes-venta.php",
        "api/solicitud-venta/_common.php",
        "api/solicitud-venta/pdf-final-lib.php",
        "api/solicitud-venta/notificaciones-flujo.php",
        "api/solicitud-venta/reabrir-correccion.php",
        "api/solicitud-venta/validar.php",
        "firma/index.html",
        "solicitud-venta/index.html",
        "solicitud-venta/correccion-validacion.js",
        "solicitud-venta/correccion.js",
    ]
    for i, name in enumerate(paths):
        local, dst = bundle / name, remote / name
        local.parent.mkdir(parents=True, exist_ok=True)
        dst.parent.mkdir(parents=True, exist_ok=True)
        local.write_text(f"fixture-{i}-certified")
        # An already published UI and one helper: must not be rewritten.
        dst.write_text(local.read_text() if i in (0, 8) else "old-version")
    mock = bin_dir / "lftp"
    mock.write_text("""#!/usr/bin/env python3
import os, shlex, sys
from pathlib import Path
root = Path(os.environ["MOCK_REMOTE"])
log = Path(os.environ["MOCK_LOG"])
for line in sys.stdin:
    args = shlex.split(line)
    if not args or args[0] in ("set", "bye"): continue
    assert len(args) == 4 and args[2] == "-o", args
    op, source, _, target = args
    if op == "get":
        p = root / source
        if not p.is_file(): sys.exit(1)
        Path(target).write_bytes(p.read_bytes())
    elif op == "put":
        assert not target.startswith("/") and ".." not in target
        assert source == target or (os.environ.get("SOLICITUD_DEPLOY_SCOPE") == "contratos_calibrados"
            and Path(source).is_absolute() and Path(source).name == Path(target).name), (source,target)
        with log.open("a") as f: f.write(target + "\\n")
        if target == "api/solicitud-venta/importes-venta.php" and log.read_text().count(target) == 1:
            sys.exit(124)
        p = root / target
        if os.environ.get("MOCK_CORRUPT") == target or (os.environ.get("MOCK_CORRUPT_ONCE") == target and log.read_text().splitlines().count(target) == 1):
            p.write_bytes(b"corrupt")
        else:
            p.write_bytes(Path(source).read_bytes())
    else:
        raise RuntimeError("Remote command not allowed: " + op)
""")
    mock.chmod(0o700)
    sleep = bin_dir / "sleep"
    sleep.write_text("#!/bin/sh\nexit 0\n")
    sleep.chmod(0o700)
    log = tmp / "puts.log"
    log.touch()
    env = dict(os.environ, PATH=str(bin_dir) + os.pathsep + os.environ["PATH"],
               FTP_SERVER="example.invalid", FTP_USERNAME="fixture",
               FTP_PASSWORD="fixture", MOCK_REMOTE=str(remote), MOCK_LOG=str(log),
               SOLICITUD_DEPLOY_SCOPE="completo", SOLICITUD_DEPLOY_DRY_RUN="0")
    def run(**extra):
        return subprocess.run(["bash", str(SCRIPT)], cwd=bundle,
                              env={**env, **extra}, capture_output=True, text=True, timeout=40)
    dry = run(SOLICITUD_DEPLOY_DRY_RUN="1")
    assert dry.returncode == 0, dry.stderr
    plan = [line[5:] for line in dry.stdout.splitlines() if line.startswith("PLAN ")]
    assert len(plan) == len(paths) and set(plan) == set(paths)
    assert plan[:5] == paths[:5] and plan.index("firma/index.html") < plan.index("solicitud-venta/index.html")
    assert not log.read_text()
    print("PASS FTPS: plan seguro, dependencias primero, sin conexion en dry run")
    for scope, allowed in (("sesion", ("api/solicitud-venta/",)), ("interfaz", ("solicitud-venta/",))):
        result = run(SOLICITUD_DEPLOY_SCOPE=scope, SOLICITUD_DEPLOY_DRY_RUN="1")
        assert result.returncode == 0, result.stderr
        assert all(x[5:].startswith(allowed) for x in result.stdout.splitlines() if x.startswith("PLAN "))
    print("PASS FTPS: alcances limitados")
    result = run()
    assert result.returncode == 0, result.stdout + result.stderr
    assert "PUBLICACION_VERIFICADA total=11 verificados=11" in result.stdout, result.stdout
    puts = log.read_text().splitlines()
    assert puts.count(paths[1]) == 2, puts
    assert paths[0] not in puts and paths[8] not in puts
    assert all((remote / name).read_bytes() == (bundle / name).read_bytes() for name in paths)
    print("PASS FTPS: recuperacion de timeout, omitir iguales y verificar contenido")
    log.write_text("")
    result = run()
    assert result.returncode == 0 and not log.read_text(), result.stdout + result.stderr
    print("PASS FTPS: reejecucion idempotente")
    (remote / paths[2]).write_text("old")
    log.write_text("")
    result = run(MOCK_CORRUPT=paths[2])
    assert result.returncode != 0 and "PUBLICACION INCOMPLETA" in result.stderr
    assert log.read_text().splitlines() == [paths[2]] * 3, log.read_text()
    assert "PUBLICACION_VERIFICADA" not in result.stdout
    print("PASS FTPS: bloquear exito y archivos posteriores si verificacion falla")
    invalid = bundle / "api/solicitud-venta/unsafe..php"
    invalid.write_text("fixture")
    log.write_text("")
    result = run()
    assert result.returncode != 0 and not log.read_text(), result.stdout + result.stderr
    print("PASS FTPS: rechazar ruta insegura antes de cualquier transferencia")

    # Tres archivos productivos: versión candidata ya instalada también se
    # acepta, pero jamás se sobrescribe una versión remota desconocida.
    invalid.unlink()
    contratos = ["api/solicitud-venta/contratos-plantillas-v3.txt", "api/solicitud-venta/contratos-procap.php", "solicitud-venta/inicio/expedientes-aprobados.php"]
    deps = ["api/solicitud-venta/importes-venta.php", "api/solicitud-venta/contratos-corrida.php", "api/solicitud-venta/consulta-aprobadas.php", "api/solicitud-venta/notificar-expediente-final.php", "solicitud-venta/inicio/fondo.php"]
    for name in contratos+deps:
        for root in (bundle,remote):
            path=root/name
            path.parent.mkdir(parents=True,exist_ok=True)
            path.write_text("candidate:"+name)
    log.write_text("")
    result=run(SOLICITUD_DEPLOY_SCOPE="contratos_calibrados", SOLICITUD_DEPLOY_DRY_RUN="1")
    assert result.returncode==0 and [line[5:] for line in result.stdout.splitlines() if line.startswith("PLAN ")]==contratos
    assert not log.read_text()
    result=run(SOLICITUD_DEPLOY_SCOPE="contratos_calibrados")
    assert result.returncode==0 and "PUBLICACION_VERIFICADA total=3 verificados=3" in result.stdout, result.stdout+result.stderr
    assert log.read_text().splitlines()==contratos
    log.write_text("")
    (remote/contratos[0]).write_text("unknown")
    result=run(SOLICITUD_DEPLOY_SCOPE="contratos_calibrados")
    assert result.returncode!=0 and "PREVUELO BLOQUEADO" in result.stderr and not log.read_text(), result.stdout+result.stderr
    (remote/contratos[0]).write_bytes((bundle/contratos[0]).read_bytes())
    (remote/deps[0]).write_text("unknown")
    result=run(SOLICITUD_DEPLOY_SCOPE="contratos_calibrados")
    assert result.returncode!=0 and "PREVUELO BLOQUEADO" in result.stderr and not log.read_text(), result.stdout+result.stderr
    (remote/deps[0]).write_bytes((bundle/deps[0]).read_bytes())
    result=run(SOLICITUD_DEPLOY_SCOPE="contratos_calibrados",MOCK_CORRUPT_ONCE=contratos[1])
    assert result.returncode!=0 and "REVERSIÓN VERIFICADA" in result.stderr and "PUBLICACION_VERIFICADA" not in result.stdout, result.stdout+result.stderr
    assert all((remote/name).read_bytes()==(bundle/name).read_bytes() for name in contratos+deps)
    assert log.read_text().splitlines()==contratos+contratos
    print("PASS FTPS contratos: alcance de tres archivos, preflight dependencias/versiones, reversión verificada")
