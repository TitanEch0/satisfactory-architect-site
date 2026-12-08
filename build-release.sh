#!/bin/bash
# Builds the release of the site:
#   release/public  = Svelte build (upstream/ui) + backend/public (.htaccess, api/index.php)
#   release/app     = backend/app (PHP, outside the web root)
#   release.zip     = both, uploaded to <root>/deploy/release.zip and unpacked by tools/deploy-runner.php
set -euo pipefail
cd "$(dirname "$0")"
ROOT="$(pwd)"

# the operator's legal notice is not part of the code: upstream/ui/.env (see upstream/ui/.env.example)
for VAR in VITE_IMPRINT_URL PUBLIC_SITE_URL; do
    if ! grep -qE "^$VAR=.+" upstream/ui/.env 2>/dev/null; then
        echo "upstream/ui/.env with $VAR is missing (copy upstream/ui/.env.example)" >&2
        exit 1
    fi
done

(cd upstream/ui && npm run build)

rm -rf release release.zip
mkdir -p release/public release/app
cp -r upstream/ui/build/. release/public/
cp -r backend/public/. release/public/
cp -r backend/app/. release/app/
cp backend/config.example.php release/config.example.php
git -C upstream rev-parse --short HEAD > release/VERSION

python - "$ROOT/release" "$ROOT/release.zip" <<'EOF'
import os, sys, zipfile
src, dst = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as z:
    for base, _, files in os.walk(src):
        for f in files:
            full = os.path.join(base, f)
            z.write(full, os.path.relpath(full, src).replace(os.sep, "/"))
print("zip:", dst, os.path.getsize(dst), "bytes")
EOF
sha256sum release.zip | cut -d' ' -f1 > release.sha256
echo "sha256: $(cat release.sha256)"
