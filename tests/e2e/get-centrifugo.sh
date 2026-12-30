#!/usr/bin/env bash
# Downloads the official Centrifugo binary for the browser checks of the optional real time
# (tests/e2e/realtime.spec.ts) into storage/temp/centrifugo/, and checks its SHA-256.
# The version is the one seba1rx/exhaust-websocket requires (>= 6.10.5); the checksums are
# those of centrifugo_6.10.5_checksums.txt in the official release.
set -euo pipefail
cd "$(dirname "$0")/../.."

VERSION=6.10.5
DIR=storage/temp/centrifugo

case "$(uname -s)_$(uname -m)" in
  Linux_x86_64)   PLATFORM=linux_amd64;  SHA256=5b6faa33973807f6f1703295c59d80f5bce728fb4586dcad686103eb10e778b2 ;;
  Linux_aarch64|Linux_arm64)
                  PLATFORM=linux_arm64;  SHA256=9a0efd2e1dc152c696faf0d57635a42730891bf71e6934b817b3e0d09a5b6817 ;;
  Darwin_x86_64)  PLATFORM=darwin_amd64; SHA256=630c0107b2cd80c9d4abb36f2d28a3b232d918b1bb6d524f566dffad18d9ab54 ;;
  Darwin_arm64)   PLATFORM=darwin_arm64; SHA256=93882ae6b3c98cd87a5bb487948f8e638e01463514146e0076375cee8fe472ea ;;
  *)
    echo "no Centrifugo $VERSION binary for $(uname -s) $(uname -m): install it yourself at $DIR/centrifugo" >&2
    exit 2 ;;
esac

# a binary already there is kept only if it is the pinned version
if [ -x "$DIR/centrifugo" ] && "$DIR/centrifugo" version 2>/dev/null | grep -qw "v$VERSION"; then
  exit 0
fi

sha256() {
  if command -v sha256sum >/dev/null; then sha256sum "$1" | cut -d' ' -f1; else shasum -a 256 "$1" | cut -d' ' -f1; fi
}

FILE="centrifugo_${VERSION}_${PLATFORM}.tar.gz"
mkdir -p "$DIR"
curl -fsSL -o "$DIR/$FILE" "https://github.com/centrifugal/centrifugo/releases/download/v${VERSION}/${FILE}"
if [ "$(sha256 "$DIR/$FILE")" != "$SHA256" ]; then
  rm -f "$DIR/$FILE"
  echo "checksum mismatch for $FILE" >&2
  exit 1
fi
tar -xzf "$DIR/$FILE" -C "$DIR" centrifugo
rm -f "$DIR/$FILE"
"$DIR/centrifugo" version
