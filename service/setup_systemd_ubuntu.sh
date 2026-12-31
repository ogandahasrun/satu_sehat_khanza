#!/usr/bin/env bash
# ============================================================================
# Setup systemd Service & Timer (Ubuntu/Linux - mendukung LAMPP & Apache/Nginx)
# Penggunaan:
#   sudo bash service/setup_systemd_ubuntu.sh
#   sudo bash service/setup_systemd_ubuntu.sh --uninstall
# ============================================================================

set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
    echo "[ERROR] Jalankan skrip ini dengan sudo: sudo bash $0"
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$(dirname "${SCRIPT_DIR}")"
CLI_SCRIPT="${SCRIPT_DIR}/run_cli.php"

# Deteksi otomatis LAMPP (/opt/lampp) vs Apache/Nginx bawaan Ubuntu
IS_LAMPP=0
if [[ "${APP_DIR}" == /opt/lampp/* ]] || [[ -x "/opt/lampp/bin/php" && -f "/opt/lampp/etc/httpd.conf" ]]; then
    IS_LAMPP=1
fi

if [[ -z "${PHP_BIN:-}" ]]; then
    if [[ "${IS_LAMPP}" -eq 1 && -x "/opt/lampp/bin/php" ]]; then
        PHP_BIN="/opt/lampp/bin/php"
    else
        PHP_BIN="$(command -v php || echo /usr/bin/php)"
    fi
fi

if [[ -z "${WEB_USER:-}" ]]; then
    if [[ "${IS_LAMPP}" -eq 1 ]]; then
        DETECTED_USER="$(awk '/^User[[:space:]]+/ {print $2; exit}' /opt/lampp/etc/httpd.conf 2>/dev/null || true)"
        WEB_USER="${DETECTED_USER:-daemon}"
    else
        WEB_USER="www-data"
    fi
fi

if [[ -z "${WEB_GROUP:-}" ]]; then
    if [[ "${IS_LAMPP}" -eq 1 ]]; then
        DETECTED_GROUP="$(awk '/^Group[[:space:]]+/ {print $2; exit}' /opt/lampp/etc/httpd.conf 2>/dev/null || true)"
        WEB_GROUP="${DETECTED_GROUP:-${WEB_USER}}"
    else
        WEB_GROUP="${WEB_USER}"
    fi
fi

if [[ "${1:-}" == "--uninstall" ]]; then
    echo "[1/3] Menghentikan & menonaktifkan timer SatuSehat..."
    systemctl disable --now satusehat-fast.timer satusehat-full.timer 2>/dev/null || true
    systemctl stop satusehat-fast.service satusehat-full.service 2>/dev/null || true

    echo "[2/3] Menghapus file unit systemd..."
    rm -f /etc/systemd/system/satusehat-fast.service \
          /etc/systemd/system/satusehat-fast.timer \
          /etc/systemd/system/satusehat-full.service \
          /etc/systemd/system/satusehat-full.timer

    echo "[3/3] Reload systemd..."
    systemctl daemon-reload
    echo "Selesai! Service & timer SatuSehat sudah dihapus."
    exit 0
fi

if [[ ! -x "${PHP_BIN}" ]]; then
    echo "[ERROR] PHP CLI tidak ditemukan di ${PHP_BIN}."
    exit 1
fi

if [[ ! -f "${CLI_SCRIPT}" ]]; then
    echo "[ERROR] File ${CLI_SCRIPT} tidak ditemukan."
    exit 1
fi

echo "=== Konfigurasi Terdeteksi ==="
echo "  Mode     : $( [[ "${IS_LAMPP}" -eq 1 ]] && echo 'LAMPP (/opt/lampp)' || echo 'Native Linux' )"
echo "  App Dir  : ${APP_DIR}"
echo "  CLI      : ${CLI_SCRIPT}"
echo "  PHP Bin  : ${PHP_BIN}"
echo "  User     : ${WEB_USER}:${WEB_GROUP}"
echo ""

echo "[1/4] Memastikan hak akses folder storage SQLite & locks..."
mkdir -p "${SCRIPT_DIR}/storage/locks"
chown -R "${WEB_USER}:${WEB_GROUP}" "${SCRIPT_DIR}/storage"
chmod -R 775 "${SCRIPT_DIR}/storage"

echo "[2/4] Membuat unit systemd satusehat-fast (setiap 5 menit)..."
cat > /etc/systemd/system/satusehat-fast.service <<EOF
[Unit]
Description=SatuSehat PHP Service - Fast (Encounter & Radiologi)
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
User=${WEB_USER}
Group=${WEB_GROUP}
WorkingDirectory=${APP_DIR}
ExecStart=${PHP_BIN} ${CLI_SCRIPT} --mode=fast --trigger=systemd
EOF

cat > /etc/systemd/system/satusehat-fast.timer <<EOF
[Unit]
Description=Jalankan SatuSehat Fast (Encounter & Radiologi) setiap 5 menit

[Timer]
OnBootSec=1min
OnUnitInactiveSec=5min
Unit=satusehat-fast.service

[Install]
WantedBy=timers.target
EOF

echo "[3/4] Membuat unit systemd satusehat-full (setiap 4 jam)..."
cat > /etc/systemd/system/satusehat-full.service <<EOF
[Unit]
Description=SatuSehat PHP Service - Full (Seluruh Modul)
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
User=${WEB_USER}
Group=${WEB_GROUP}
WorkingDirectory=${APP_DIR}
ExecStart=${PHP_BIN} ${CLI_SCRIPT} --mode=full --trigger=systemd
EOF

cat > /etc/systemd/system/satusehat-full.timer <<EOF
[Unit]
Description=Jalankan SatuSehat Full (Semua Modul) setiap 4 jam

[Timer]
OnCalendar=00/4:01:00
Persistent=true
Unit=satusehat-full.service

[Install]
WantedBy=timers.target
EOF

echo "[4/4] Mengaktifkan timer di systemd..."
systemctl daemon-reload
systemctl enable --now satusehat-fast.timer satusehat-full.timer

echo ""
echo "=== Status Timer Aktif ==="
systemctl list-timers --all --no-pager | grep -E "NEXT|satusehat" || true

echo ""
echo "Perintah berguna:"
echo "  Uji jalan sekarang : sudo systemctl start satusehat-fast.service"
echo "  Lihat log fast     : journalctl -u satusehat-fast.service -n 30 --no-pager"
echo "  Lihat log full     : journalctl -u satusehat-full.service -n 30 --no-pager"
echo "  Hapus jadwal       : sudo bash ${SCRIPT_DIR}/setup_systemd_ubuntu.sh --uninstall"
