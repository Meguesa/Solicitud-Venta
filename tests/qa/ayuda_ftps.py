"""Exercise preflight with an FTP mock that reproduces cPanel's 550."""
from pathlib import Path
import os
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[2]
SCRIPT=ROOT/"tools/preparar_ayuda_ftps.sh"
MOCK=r'''#!/usr/bin/env python3
import os,sys,shlex,shutil
from pathlib import Path
root=Path(os.environ["FAKE_FTP_ROOT"])
log=Path(os.environ["FAKE_FTP_LOG"])
for line in sys.stdin:
    a=shlex.split(line)
    if not a: continue
    if a[0]=="set": continue
    with log.open("a") as f: f.write(a[0]+"\n")
    if a[0]=="bye": break
    if a[0]=="cd":
        if os.environ.get("DENY_CWD")=="1" or not (root/a[1]).is_dir():
            print("550 CWD denied",file=sys.stderr); sys.exit(1)
    elif a[0]=="mkdir":
        target=root/a[-1]
        if target.exists():
            print("550 Can't create directory: File exists",file=sys.stderr);sys.exit(1)
        target.mkdir(parents=True)
    elif a[0]=="get":
        source=root/a[1]
        if not source.is_file(): sys.exit(1)
        shutil.copyfile(source,a[3])
    elif a[0]=="put":
        shutil.copyfile(a[1],root/a[3])
    else: sys.exit(2)
'''
def main():
    with tempfile.TemporaryDirectory() as t:
        p=Path(t);binpath=p/"bin";binpath.mkdir()
        stub=binpath/"lftp";stub.write_text(MOCK);stub.chmod(0o755)
        server=p/"server";server.mkdir()
        work=p/"work";folder=work/"solicitud-venta/ayuda/media";folder.mkdir(parents=True)
        (folder/".htaccess").write_text("Require all denied\n")
        log=p/"calls";log.touch()
        env={**os.environ,"PATH":str(binpath)+os.pathsep+os.environ["PATH"],
             "FTP_SERVER":"fixture.invalid","FTP_USERNAME":"fixture","FTP_PASSWORD":"fixture",
             "FAKE_FTP_ROOT":str(server),"FAKE_FTP_LOG":str(log)}
        def run(extra=None):
            return subprocess.run(["bash",str(SCRIPT)],cwd=work,env={**env,**(extra or {})},
                                  text=True,capture_output=True,timeout=45)
        first=run()
        assert first.returncode==0,first.stdout+first.stderr
        assert "PREFLIGHT_AYUDA_OK" in first.stdout
        assert "mkdir" in log.read_text().splitlines()
        remote=server/"solicitud-venta/ayuda/media"
        assert (remote/".htaccess").read_bytes()==(folder/".htaccess").read_bytes()
        assert (remote/"probe.php").read_bytes().startswith(b"<?php http_response_code(403); exit; __halt_compiler();")
        log.write_text("")
        second=run()
        assert second.returncode==0,second.stdout+second.stderr
        commands=log.read_text().splitlines()
        assert "mkdir" not in commands and "put" not in commands,commands
        log.write_text("")
        denied=run({"DENY_CWD":"1"})
        assert denied.returncode!=0,denied.stdout+denied.stderr
        assert "put" not in log.read_text().splitlines()
        assert "PREFLIGHT_AYUDA_OK" not in denied.stdout
    print("PASS AYUDA FTPS: carpeta nueva, carpeta existente, lectura de retorno y fallo seguro de permisos")
if __name__=="__main__":main()
