#!/usr/bin/env bash
# Yüklenebilir zip: kök klasör qrms-demo-kilidi/, testler girmez. Çıktı: build/qrms-demo-kilidi-<sürüm>.zip
set -euo pipefail
cd "$(dirname "$0")/.."
surum="$(sed -n 's/^ \* Version: *//p' qrms-demo-kilidi/qrms-demo-kilidi.php)"
cikti="build/qrms-demo-kilidi-$surum.zip"
rm -f "$cikti"
zip -qrX "$cikti" qrms-demo-kilidi -x '*/.*'
echo "$cikti"
