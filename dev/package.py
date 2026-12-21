"""Build and verify the PrestaShop module, without development or operator files."""
import argparse
import hashlib
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
MODULE = ROOT / "cloudprint"
OUTPUT = ROOT / "dist" / "cloudprint.zip"


def manifest():
    expected = set((ROOT / "dev" / "package-files.txt").read_text().splitlines())
    entries = list(MODULE.rglob("*"))
    if MODULE.is_symlink() or any(entry.is_symlink() for entry in entries):
        raise SystemExit("The module must not contain symbolic links")
    actual = {entry.relative_to(ROOT).as_posix() for entry in entries if entry.is_file()}
    if expected != actual:
        raise SystemExit(f"Unexpected or missing module files: {sorted(expected ^ actual)}")
    return sorted(expected)


def build(files):
    OUTPUT.parent.mkdir(exist_ok=True)
    with ZipFile(OUTPUT, "w") as archive:
        for name in files:
            entry = ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, (ROOT / name).read_bytes(), compress_type=ZIP_DEFLATED)


def verify(files):
    with ZipFile(OUTPUT) as archive:
        if archive.namelist() != files:
            raise SystemExit("Unexpected ZIP contents or duplicate paths")
        for entry in archive.infolist():
            if entry.external_attr >> 16 != 0o100644 or archive.read(entry) != (ROOT / entry.filename).read_bytes():
                raise SystemExit(f"Invalid ZIP entry: {entry.filename}")
    print(f"{hashlib.sha256(OUTPUT.read_bytes()).hexdigest()}  dist/cloudprint.zip")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true", help="verify the existing archive without rebuilding")
    files = manifest()
    if not parser.parse_args().check:
        build(files)
    verify(files)
