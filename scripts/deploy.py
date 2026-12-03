"""Render the portfolio and publish it over certificate-verified FTPS."""
import ftplib
import hashlib
import io
import os
import ssl
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from app import create_app


def build():
    assets = {
        path.relative_to(ROOT / "static").as_posix(): path.read_bytes()
        for path in sorted((ROOT / "static").rglob("*"))
        if path.is_file()
    }
    revision = hashlib.sha256()
    for name, data in assets.items():
        revision.update(name.encode() + b"\0" + hashlib.sha256(data).digest())
    directory = "portfolio-" + revision.hexdigest()[:16]
    with create_app().test_client() as client:
        page = client.get("/")
    if page.status_code != 200 or not page.data.startswith(b"<!doctype html>") or b"<?" in page.data:
        raise RuntimeError("Expected a static HTML portfolio.")
    return directory, assets, page.data.replace(b"/static/", f"/{directory}/".encode())


def upload(ftp, name, data, verify=False):
    ftp.storbinary(f"STOR {name}", io.BytesIO(data))
    if verify:
        received = io.BytesIO()
        ftp.retrbinary(f"RETR {name}", received.write)
        if received.getvalue() != data:
            raise RuntimeError(f"Remote verification failed for {name}.")


def deploy():
    username = os.environ.get("PROFREEHOST_FTP_USERNAME")
    password = os.environ.get("PROFREEHOST_FTP_PASSWORD")
    if not username or not password:
        raise SystemExit("Add the two ProFreeHost FTP credentials as GitHub Actions secrets.")
    directory, assets, html = build()
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=35) as ftp:
        ftp.connect("ftpupload.net")
        ftp.login(username, password)
        ftp.prot_p()
        ftp.cwd("htdocs")
        for path in (directory, f"{directory}/resume"):
            try:
                ftp.cwd(path)
            except ftplib.error_perm as error:
                if not str(error).startswith("550"):
                    raise
                ftp.mkd(path)
            else:
                ftp.cwd(".." if path == directory else "../..")
        for name, data in assets.items():
            if Path(name).parent.as_posix() not in {".", "resume"}:
                raise RuntimeError(f"Unexpected asset directory for {name}.")
            upload(ftp, f"{directory}/{name}", data, verify=name.endswith((".pdf", ".js", ".css")))
        stage = "portfolio-stage-" + hashlib.sha256(html).hexdigest()[:16] + ".php"
        upload(ftp, stage, html, verify=True)
        ftp.rename(stage, "index.php")
    print("Published the static portfolio to ProFreeHost.")


if __name__ == "__main__":
    deploy()
