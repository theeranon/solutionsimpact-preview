#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
DIST_ROOT="${SCRIPT_DIR}/dist"
PACKAGE_ROOT="${DIST_ROOT}/certificate-system"
INITIAL_SETUP=false

if [[ "${1:-}" == "--initial" ]]; then
  INITIAL_SETUP=true
elif [[ -n "${1:-}" ]]; then
  echo "Usage: bash deployment/build-upload-package.sh [--initial]" >&2
  exit 1
fi

php "${SCRIPT_DIR}/validate-production-config.php" "${APP_ROOT}/config.php"

case "${PACKAGE_ROOT}" in
  "${SCRIPT_DIR}"/dist/*) ;;
  *) echo "ERROR: Unsafe package path." >&2; exit 1 ;;
esac

rm -rf "${PACKAGE_ROOT}"
mkdir -p "${PACKAGE_ROOT}"

rsync_options=(
  -a
  --exclude='/deployment/'
  --exclude='/tests/'
  --exclude='/docs/'
  --exclude='/README.md'
  --exclude='/config.example.php'
  --exclude='/config.local.php'
  --exclude='/config.local.php.example'
  --exclude='/.env'
  --exclude='/.env.*'
  --exclude='/storage/database.sqlite*'
  --exclude='/storage/uploads/*'
  --exclude='/database/schema.sqlite.sql'
  --exclude='/bin/install-local.php'
  --exclude='/.DS_Store'
)
if [[ "${INITIAL_SETUP}" != true ]]; then
  rsync_options+=(--exclude='/setup.php')
fi
rsync "${rsync_options[@]}" "${APP_ROOT}/" "${PACKAGE_ROOT}/"

mkdir -p "${PACKAGE_ROOT}/storage/uploads"
touch "${PACKAGE_ROOT}/storage/uploads/.gitkeep"

required_files=(
  ".htaccess"
  "config.php"
  "index.php"
  "admin/index.php"
  "api/health.php"
  "app/bootstrap.php"
  "database/schema.mysql.sql"
  "storage/.htaccess"
)
if [[ "${INITIAL_SETUP}" == true ]]; then
  required_files+=("setup.php")
fi

for relative_path in "${required_files[@]}"; do
  if [[ ! -f "${PACKAGE_ROOT}/${relative_path}" ]]; then
    echo "ERROR: Package missing ${relative_path}." >&2
    exit 1
  fi
done

for forbidden_path in \
  "config.local.php" \
  "storage/database.sqlite" \
  "database/schema.sqlite.sql" \
  "bin/install-local.php" \
  "deployment" \
  "tests" \
  "docs"; do
  if [[ -e "${PACKAGE_ROOT}/${forbidden_path}" ]]; then
    echo "ERROR: Local-only file entered package: ${forbidden_path}." >&2
    exit 1
  fi
done

forbidden_file="$(find "${PACKAGE_ROOT}" -type f \( \
  -name 'config.local.php' -o \
  -name 'config.local.php.*' -o \
  -iname '*credentials*' -o \
  -name '.env' -o \
  -name '.env.*' -o \
  -name '*.sqlite' -o \
  -name '*.sqlite-*' -o \
  -name '*.pem' -o \
  -name '*.key' -o \
  -name '*.p12' -o \
  -name '*.pfx' \
\) -print -quit)"
if [[ -n "${forbidden_file}" ]]; then
  echo "ERROR: Sensitive/local file entered package: ${forbidden_file#${PACKAGE_ROOT}/}." >&2
  exit 1
fi

while IFS= read -r -d '' php_file; do
  php -l "${php_file}" >/dev/null
done < <(find "${PACKAGE_ROOT}" -type f -name '*.php' -print0)

find "${PACKAGE_ROOT}" -type d -exec chmod 0755 {} +
find "${PACKAGE_ROOT}" -type f -exec chmod 0644 {} +
chmod 0755 "${PACKAGE_ROOT}/storage/uploads"
chmod 0600 "${PACKAGE_ROOT}/config.php"

config_mode="$(php -r 'printf("%04o", fileperms($argv[1]) & 0777);' "${PACKAGE_ROOT}/config.php")"
if [[ "${config_mode}" != "0600" && "${config_mode}" != "0640" ]]; then
  echo "ERROR: Package config.php mode is ${config_mode}; expected 0600 or 0640." >&2
  exit 1
fi

(
  cd "${PACKAGE_ROOT}"
  find . -type f ! -name 'config.php' -print | LC_ALL=C sort
) > "${DIST_ROOT}/upload-manifest.txt"

echo "Package ready: ${PACKAGE_ROOT}"
echo "Manifest: ${DIST_ROOT}/upload-manifest.txt"
echo "Initial setup page included: ${INITIAL_SETUP}"
echo "Production config mode: ${config_mode}"
echo "Next: php deployment/upload-ftp.php"
