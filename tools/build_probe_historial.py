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
assert template.count("/*__HELPER__*/")==1 and template.count("__PROBE_UNTIL__")==1
# Página temporal restringida a sesión y rol de administrador.
# El vencimiento lo determina el despliegue, no el usuario ni la petición.
out=template.replace("/*__HELPER__*/",source).replace("__PROBE_UNTIL__",str(int(time.time())+2*86400))
dest=Path(sys.argv[1])
assert dest.name=="diagnostico-historial-integral.php"
assert "SV_PROBE_HASH" not in out and "__HELPER__" not in out
assert "svSolicitudAuthorizationContext(true)" in out and "hash_equals($expected,$provided)" in out
dest.write_text(out,encoding="utf-8")
