"""Copy only certified MP4s from the explicitly approved Actions run."""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

SCENARIOS = ("servicio","paquete","ui","nicho","autoguardado","excepciones-captura",
             "excepciones-componentes","excepciones-financiamiento","excepciones-enlace","excepciones-correccion")
CERTIFIED_SHA = "4c2cd6611e56ae844c7e65efd211de7272f6c8b7"
RUN_ID = 48185097691
MEDIA_HEADER = b"<?php http_response_code(403); exit; __halt_compiler();"

def main():
    p=argparse.ArgumentParser()
    p.add_argument("--artifacts",type=Path,required=True)
    p.add_argument("--out",type=Path,required=True)
    a=p.parse_args()
    a.out.mkdir(parents=True,exist_ok=True)
    entries=[]
    for scenario in SCENARIOS:
        directory=a.artifacts/f"tutorial-{scenario}"
        reports=list(directory.rglob("resultado.json"))
        if len(reports)!=1: raise RuntimeError(f"Reporte faltante/duplicado: {scenario}")
        report=json.loads(reports[0].read_text(encoding="utf-8"))
        if report.get("ok") is not True or report.get("commit")!=CERTIFIED_SHA or report.get("escenario")!=scenario or report.get("erroresJavascript"):
            raise RuntimeError(f"Escenario no certificado: {scenario}")
        files=sorted(reports[0].parent.glob("*.mp4"))
        if not files or any(not re.fullmatch(r"CERTIFICADO_"+re.escape(scenario)+r"_[0-9]{2}\.mp4",x.name) for x in files):
            raise RuntimeError(f"Vídeos faltantes/no certificados: {scenario}")
        for part,source in enumerate(files,1):
            if source.name!=f"CERTIFICADO_{scenario}_{part:02d}.mp4" or source.is_symlink():
                raise RuntimeError("Partes no consecutivas o enlace simbólico")
            data=source.read_bytes()
            if len(data)<1024 or len(data)>50*1024*1024 or data[4:8]!=b"ftyp":
                raise RuntimeError(f"MP4 inválido: {source.name}")
            info=json.loads(subprocess.check_output(["ffprobe","-v","error","-show_entries","stream=codec_name,codec_type:format=duration","-of","json",str(source)]))
            if not any(x.get("codec_name")=="h264" and x.get("codec_type")=="video" for x in info.get("streams",[])):
                raise RuntimeError(f"Codec no compatible: {source.name}")
            seconds=float(info["format"]["duration"])
            if not 0<seconds<3600: raise RuntimeError(f"Duración inválida: {source.name}")
            ident=f"{scenario}-{part:02d}"
            # Store original MP4 bytes behind a PHP deny guard. No transcoding.
            # The authenticated controller streams only the bytes after the guard.
            (a.out/(ident+".php")).write_bytes(MEDIA_HEADER+data)
            entries.append(dict(id=ident,escenario=scenario,parte=part,bytes=len(data),segundos=round(seconds),sha256=hashlib.sha256(data).hexdigest()))
    (a.out/"catalogo.json").write_text(json.dumps(dict(run=RUN_ID,commit=CERTIFIED_SHA,fecha="2026-12-08",videos=entries),ensure_ascii=False,indent=2)+"\n",encoding="utf-8")
    print(f"VIDEOS_CERTIFICADOS escenarios={len(SCENARIOS)} partes={len(entries)} bytes={sum(v['bytes'] for v in entries)}")
if __name__=="__main__": main()
