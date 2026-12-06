"""Stream a request and three release files in fixed order."""
import shutil
import struct
import sys
from pathlib import Path

if __name__ == "__main__":
    directory = Path(sys.argv[1])
    for name in ("request", "release.manifest", "release.manifest.sig", "release.zip"):
        with (directory / name).open("rb") as source:
            sys.stdout.buffer.write(struct.pack(">Q", (directory / name).stat().st_size))
            shutil.copyfileobj(source, sys.stdout.buffer)
