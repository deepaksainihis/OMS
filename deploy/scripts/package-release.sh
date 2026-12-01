#!/usr/bin/env bash
# =============================================================================
# OMS — package the committed code for shared-hosting deployment (build PC).
#
#   bash deploy/scripts/package-release.sh
#   -> dist/oms-<commit>.tar.gz  (backend/ + deploy/ only; no vendor, no .env,
#                                 no storage contents, no mobile app source)
#
# Upload it and the deploy script, then run cpanel-deploy.sh on the server:
#   scp dist/oms-<commit>.tar.gz deploy/scripts/cpanel-deploy.sh user@host:~/oms/uploads/
# =============================================================================
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

if ! git diff --quiet || ! git diff --cached --quiet; then
  echo "Uncommitted changes — commit first (only committed code is packaged)." >&2
  exit 1
fi

SHA="$(git rev-parse --short HEAD)"
mkdir -p dist
git -c core.autocrlf=false -c core.eol=lf archive --format=tar.gz -o "dist/oms-$SHA.tar.gz" HEAD backend deploy
echo "dist/oms-$SHA.tar.gz ($(du -h "dist/oms-$SHA.tar.gz" | cut -f1))"
