"""Verify denial without treating authentication redirects as public file delivery."""
import argparse
import urllib.error
import urllib.parse
import urllib.request

PORTAL = "portal.juanpablo.com.mx"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def verify(url, media=False):
    target = urllib.parse.urlsplit(url)
    if target.scheme != "https" or target.hostname != PORTAL:
        raise RuntimeError("Origen de verificación no autorizado")
    request = urllib.request.Request(url, headers={"User-Agent": "JdJP-Ayuda-Check/1.1", "Cache-Control": "no-cache"})
    opener = urllib.request.build_opener(NoRedirect())
    try:
        response = opener.open(request, timeout=30)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        status = response.code
        body = response.read(65536)
        content_type = response.headers.get("Content-Type", "").lower()
        if (body.startswith(b"<?php") or body[4:8] == b"ftyp" or b"SV_AYUDA_PROBE_NO_PUBLICAR" in body or "video/mp4" in content_type):
            raise RuntimeError(f"Contenido protegido expuesto HTTP {status}")
        if status in (401, 403) or (media and status == 404):
            print(f"PASS acceso denegado HTTP {status}: {target.path}")
            return
        if status in (301,302,303,307,308):
            location = response.headers.get("Location", "")
            dest = urllib.parse.urlsplit(urllib.parse.urljoin(url, location))
            # The portal can rewrite a denied media request to the sign-in or
            # error page. Reject missing locations, cross-site redirects and
            # redirects into the media directory or back to the video endpoint.
            if (not location or dest.scheme!="https" or dest.username or dest.password or
                    dest.hostname not in (PORTAL,"login.microsoftonline.com") or
                    "/ayuda/media/" in urllib.parse.unquote(dest.path).lower() or
                    dest.path.lower().endswith("/ayuda/video.php") or
                    (dest.hostname==PORTAL and dest.path==target.path)):
                raise RuntimeError(f"Redirección no segura o circular HTTP {status}")
            print(f"PASS sin entrega de archivo HTTP {status}: {target.path} -> {dest.hostname}{dest.path}")
            return
        raise RuntimeError(f"Acceso anónimo inesperado HTTP {status}: {target.path}")

if __name__=="__main__":
    p=argparse.ArgumentParser()
    p.add_argument("url")
    p.add_argument("--media",action="store_true")
    args=p.parse_args()
    verify(args.url,args.media)
