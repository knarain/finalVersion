"""Build a review-only backend transfer archive. Never installs or runs migrations."""
from pathlib import Path
import hashlib
import io
import json
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parent.parent
commit = subprocess.check_output(["git", "rev-parse", "--short", "HEAD"], cwd=ROOT, text=True).strip()
output = ROOT / "artifacts" / ("rashmi-private-business-" + commit + ".tar.gz")
output.parent.mkdir(exist_ok=True)

payload = [
    "backend/app/Commands/InstallPrivateBusiness.php",
    "backend/app/Controllers/Api/Business.php",
    "backend/app/Database/Migrations/2026_12_28_000006_CreatePrivateClientsEvents.php",
    "backend/app/Database/Migrations/2026_12_28_000007_CreatePrivateBusinessDocuments.php",
    "backend/app/Database/Migrations/2026_12_28_000008_CreatePrivatePaymentsReceipts.php",
    "backend/composer.json", "backend/composer.lock", "backend/vendor/autoload.php",
]
for directory in ["backend/app/Libraries/Business", "backend/app/Resources/business-fonts",
                  "backend/app/Resources/business-documents",
                  "backend/vendor/composer", "backend/vendor/dompdf",
                  "backend/vendor/masterminds", "backend/vendor/sabberworm"]:
    payload.extend(str(p.relative_to(ROOT)).replace("\\", "/")
                   for p in (ROOT / directory).rglob("*") if p.is_file())

files = {}
for name in sorted(set(payload)):
    p = ROOT / name
    if not p.is_file() or not p.stat().st_size:
        raise SystemExit("Required file missing or empty: " + name)
    # Explicit allowlist only; no environment, runtime storage, uploads or logs.
    if any(part.startswith(".env") for part in p.parts):
        raise SystemExit("Environment file refused")
    files["payload/" + name.removeprefix("backend/")] = p.read_bytes()
for name in ["app/Config/Routes.php", "app/Libraries/StaffPolicy.php"]:
    files["review/" + name] = (ROOT / "backend" / name).read_bytes()
files["PRIVATE-BUSINESS-REVIEW.md"] = (ROOT / "deployment/PRIVATE-BUSINESS-REVIEW.md").read_bytes()
files["READ-ME-FIRST.txt"] = b"""Review-only staging backend transfer package

Extract only into a NEW private directory under your SSH home, never directly
into public_html or the backend. This archive does not install anything.

payload/ contains new module files and matching Composer runtime files.
review/ contains Routes.php and StaffPolicy.php as comparison references ONLY.
Do not replace those server files wholesale: compare and merge the business
route block and its staff policy rule while preserving existing server rules.

Before copying any payload: back up the staging backend, writable storage and
staging database. Compare the server composer.json/lock and installed runtime
with this package; do not replace Composer metadata if the server has additional
or different dependencies. Use a reviewed locked Composer install in that case.
Verify Phase 0 is active and the target database is staging. Confirm existing
album ID type, InnoDB, trigger privileges and private writable protection.

No .env, credentials, existing uploads, writable files, SQL dumps, public assets,
backend framework files, frontend build output or deployment workflows included.
The package DOES NOT send quotes by email or WhatsApp; that feature is pending.

manifest.json records SHA-256 for each included file. The archive checksum is
provided separately as a transfer check, not as a replacement for code review.
Follow PRIVATE-BUSINESS-REVIEW.md. No generic migrate/refresh/rollback commands.
Do not apply any migration until the staging preflight has been reviewed.
"""
manifest = {"source_commit": commit, "purpose": "staging review; no automatic installation",
            "files": {name: hashlib.sha256(data).hexdigest() for name, data in sorted(files.items())}}
files["manifest.json"] = json.dumps(manifest, indent=2).encode() + b"\n"
with tarfile.open(output, "w:gz") as archive:
    for name, data in sorted(files.items()):
        info = tarfile.TarInfo(name)
        info.size = len(data)
        info.mode = 0o600
        archive.addfile(info, io.BytesIO(data))
with tarfile.open(output, "r:gz") as archive:
    assert set(archive.getnames()) == set(files)
    for item in archive.getmembers():
        assert item.isfile() and not item.name.startswith("/") and ".." not in Path(item.name).parts
        assert archive.extractfile(item).read() == files[item.name]
checksum = hashlib.sha256(output.read_bytes()).hexdigest()
output.with_name(output.name + ".sha256").write_text(checksum + "  " + output.name + "\n", encoding="ascii")
print(output)
print("Files:", len(files), "Bytes:", output.stat().st_size)
print("SHA256:", checksum)
print("Archive contents and hashes verified. No installation or migration performed.")
