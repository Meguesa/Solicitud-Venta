"""Genera una sonda efímera con las funciones exactas del candidato de QA.
La única sustitución es el transporte de filas: fixture en memoria, nunca
lectura o escritura de la lista de solicitudes reales.
"""
from pathlib import Path
import os
import re
import sys
import time

root=Path(__file__).resolve().parents[1]
source=(root/"api/solicitud-venta/historial-correcciones.php").read_text(encoding="utf-8")
template=(root/"ops/probar-historial-real.php").read_text(encoding="utf-8")
prefix="<?php\ndeclare(strict_types=1);\n"
assert source.startswith(prefix)
source=source[len(prefix):]
start=source.index("function svHistAssertUnchanged(")
end=source.index("/** Se guarda el manifiesto",start)
fixture="""function svHistAssertUnchanged(string $token,array $cfg,array $snapshot): void {
    if(strcasecmp($cfg['siteId'],SVHP_SITE)!==0||
        !isset($GLOBALS['probeGroup'],$GLOBALS['probeLabels'])||
        svHistSnapshotFields($GLOBALS['probeGroup'],$GLOBALS['probeLabels'])!==$snapshot)
        throw new RuntimeException('HISTORY_SOURCE_CHANGED');
}
"""
source=source[:start]+fixture+source[end:]
digest=os.environ["SV_PROBE_HASH"]
assert re.fullmatch("[a-f0-9]{64}",digest)
assert template.count("/*__HELPER__*/")==1 and template.count("__PROBE_HASH__")==1 and template.count("__PROBE_UNTIL__")==1
out=template.replace("/*__HELPER__*/",source).replace("__PROBE_HASH__",digest).replace("__PROBE_UNTIL__",str(int(time.time())+600))
dest=Path(sys.argv[1])
assert re.fullmatch(r"diagnostico-historial-ci-[0-9]+-[0-9]+-[a-f0-9]{16}\.php",dest.name)
dest.write_text(out,encoding="utf-8")
