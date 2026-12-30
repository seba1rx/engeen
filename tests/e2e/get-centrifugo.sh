#!/usr/bin/env bash
# Downloads the official Centrifugo binary for the browser checks of the optional real time
# (tests/e2e/realtime.spec.ts) into storage/temp/centrifugo/, and checks its SHA-256.
# The version and checksum are the ones seba1rx/exhaust-websocket pins (>= 6.10.5).
set -euo pipefail
cd "$(dirname "$0")/../.."

VERSION=6.10.5
SHA256=5b6faa33973807f6f1703295c59d80f5bce728fb4586dcad686103eb10e778b2
FILE="centrifugo_${VERSION}_linux_amd64.tar.gz"
DIR=storage/temp/centrifugo

[ -x "$DIR/centrifugo" ] && exit 0
mkdir -p "$DIR"
curl -fsSL -o "$DIR/$FILE" "https://github.com/centrifugal/centrifugo/releases/download/v${VERSION}/${FILE}"
echo "$SHA256  $DIR/$FILE" | sha256sum -c - >/dev/null
tar -xzf "$DIR/$FILE" -C "$DIR" centrifugo
rm -f "$DIR/$FILE"
"$DIR/centrifugo" version
