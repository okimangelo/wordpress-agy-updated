#!/usr/bin/env bash
# WordPress AGY + Roots Trellis-Inspired Zero-Downtime Atomic Release Deployer
#
# Directory structure on target server:
#   <DEPLOY_ROOT>/
#     shared/.env
#     shared/wp-content/uploads/
#     releases/<TIMESTAMP>/
#     current -> releases/<TIMESTAMP>
#
# Usage:
#   DEPLOY_ROOT=/srv/www/example.com REPO_URL=https://github.com/okimangelo/wordpress-agy-updated.git ./ops/trellis/deploy.sh [branch]

set -euo pipefail

BRANCH="${1:-main}"
DEPLOY_ROOT="${DEPLOY_ROOT:-/srv/www/wordpress-agy}"
REPO_URL="${REPO_URL:-https://github.com/okimangelo/wordpress-agy-updated.git}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"
TIMESTAMP="$(date -u +%Y%m%d%H%M%S)"
RELEASE_DIR="${DEPLOY_ROOT}/releases/${TIMESTAMP}"
SHARED_DIR="${DEPLOY_ROOT}/shared"
CURRENT_LINK="${DEPLOY_ROOT}/current"

echo "==> [Trellis/AGY Deploy] Starting atomic release ${TIMESTAMP} (branch: ${BRANCH})"

mkdir -p "${DEPLOY_ROOT}/releases" "${SHARED_DIR}/wp-content/uploads"

if [[ ! -f "${SHARED_DIR}/.env" ]]; then
  echo "ERROR: Missing ${SHARED_DIR}/.env — provision secrets before deploying." >&2
  exit 1
fi

echo "==> Cloning ${REPO_URL} (${BRANCH}) into ${RELEASE_DIR}"
git clone --depth 1 --branch "${BRANCH}" "${REPO_URL}" "${RELEASE_DIR}"

echo "==> Linking shared .env and wp-content/uploads"
ln -sfn "${SHARED_DIR}/.env" "${RELEASE_DIR}/.env"
rm -rf "${RELEASE_DIR}/wp-content/uploads"
ln -sfn "${SHARED_DIR}/wp-content/uploads" "${RELEASE_DIR}/wp-content/uploads"
cp "${RELEASE_DIR}/wp-config-bedrock.php" "${RELEASE_DIR}/wp-config.php"

if command -v composer >/dev/null 2>&1 && [[ -f "${RELEASE_DIR}/composer.json" ]]; then
  echo "==> Installing Bedrock Composer dependencies (--no-dev)"
  composer install --working-dir="${RELEASE_DIR}" --no-dev --optimize-autoloader --no-interaction
fi

SAGE_DIR="${RELEASE_DIR}/wp-content/themes/agy-builder"
if command -v npm >/dev/null 2>&1 && [[ -f "${SAGE_DIR}/package.json" ]]; then
  echo "==> Building Sage Vite + Tailwind production assets"
  (cd "${SAGE_DIR}" && npm ci && npm run build)
fi

echo "==> Running WordPress AGY core pre-flight tests"
php "${RELEASE_DIR}/tests/agy/run-tests.php"

echo "==> Atomically switching current symlink -> ${RELEASE_DIR}"
ln -sfn "${RELEASE_DIR}" "${CURRENT_LINK}.tmp"
mv -Tf "${CURRENT_LINK}.tmp" "${CURRENT_LINK}"

echo "==> Pruning old releases (keeping last ${KEEP_RELEASES})"
(
  cd "${DEPLOY_ROOT}/releases"
  ls -1dt */ | tail -n +"$((KEEP_RELEASES + 1))" | xargs -r rm -rf
)

echo "==> Release ${TIMESTAMP} is live at ${CURRENT_LINK}"
