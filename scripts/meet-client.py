"""Cliente local del detector. La clave no se imprime ni se transmite."""
import hashlib
import hmac
import json
import os
import pathlib
import sys
import time
import urllib.request

def send(payload):
    key_path = pathlib.Path(os.environ["TMI_MEET_KEY"])
    if key_path.is_symlink() or key_path.stat().st_mode & 0o077:
        raise ValueError("Se requiere una clave local privada")
    key = key_path.read_bytes().strip()
    body = json.dumps(payload, ensure_ascii=False).encode()
    timestamp = str(int(time.time()))
    signature = hmac.new(key, timestamp.encode() + b"\n" + body, hashlib.sha256).hexdigest()
    request = urllib.request.Request("https://tumagointerior.es/gestion/meet/bridge.php", data=body,
        headers={"Content-Type": "application/json", "X-TMI-Time": timestamp, "X-TMI-Signature": signature})
    # Never forward a signed request or transcript to a redirect destination.
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *args):
            return None
    with urllib.request.build_opener(NoRedirect).open(request, timeout=30) as response:
        return json.load(response)

if __name__ == "__main__":
    print(json.dumps(send(json.load(sys.stdin)), ensure_ascii=False))
