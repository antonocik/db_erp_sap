#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8080}"
COOKIE_JAR="$(mktemp)"
LOGIN_PAGE="$(mktemp)"
DASHBOARD_PAGE="$(mktemp)"
PAGE_BODY="$(mktemp)"
trap 'rm -f "$COOKIE_JAR" "$LOGIN_PAGE" "$DASHBOARD_PAGE" "$PAGE_BODY"' EXIT

for _ in $(seq 1 30); do
    if curl -fsS "$BASE_URL/login.php" -o /dev/null; then
        break
    fi
    sleep 1
done

curl -fsS -c "$COOKIE_JAR" "$BASE_URL/login.php" -o "$LOGIN_PAGE"
TOKEN="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$LOGIN_PAGE" | head -1)"
if [ -z "$TOKEN" ]; then
    echo "FAIL login page has no CSRF token"
    exit 1
fi

curl -fsS -L -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
    --data-urlencode "csrf_token=$TOKEN" \
    --data-urlencode "username=admin" \
    --data-urlencode "password=admin123" \
    "$BASE_URL/proses_login.php" -o "$DASHBOARD_PAGE"

if ! grep -q "Ringkasan operasional" "$DASHBOARD_PAGE"; then
    echo "FAIL login did not reach dashboard"
    exit 1
fi
if ! grep -q 'id="operationalTrendChart"' "$DASHBOARD_PAGE"; then
    echo "FAIL dashboard trend chart was not rendered"
    exit 1
fi

declare -A PAGE_MARKERS=(
    [index.php]="Ringkasan operasional"
    [produk.php]="Master Produk"
    [mitra.php]="Supplier &amp; Customer"
    [pembelian.php]="Purchase Order"
    [penjualan.php]="Sales Order"
    [pembayaran.php]="Pembayaran"
    [kartu_stok.php]="Kartu Stok"
    [stock_opname.php]="Stock Opname"
    [retur.php]="Retur"
    [jurnal_keuangan.php]="Jurnal Keuangan"
    [laporan_labarugi.php]="Laporan Laba Rugi"
    [audit_log.php]="Audit Log"
    [manajemen_user.php]="Manajemen User"
    [pengaturan_perusahaan.php]="Simpan profil perusahaan"
    [profil.php]="Profil &amp; Keamanan"
    [aging.php]="Aging Piutang"
    [gudang.php]="Kelola Gudang"
    [transfer_stok.php]="Transfer Antar Gudang"
    [saran_pengadaan.php]="Saran Pengadaan"
    [persetujuan.php]="Persetujuan Dokumen"
    [lampiran.php]="Lampiran Transaksi"
    [batch.php]="Batch &amp; Kedaluwarsa"
    [barcode.php]="Pencarian Barcode"
    [buku_besar.php]="Buku Besar Double-Entry"
)

for path in "${!PAGE_MARKERS[@]}"; do
    HTTP_CODE="$(curl -sS -b "$COOKIE_JAR" -o "$PAGE_BODY" -w '%{http_code}' "$BASE_URL/$path")"
    if [ "$HTTP_CODE" != "200" ]; then
        echo "FAIL $path returned HTTP $HTTP_CODE"
        exit 1
    fi
    if grep -qE "Fatal error|SQLSTATE\[|Uncaught" "$PAGE_BODY"; then
        echo "FAIL $path contains a PHP/database error"
        exit 1
    fi
    if ! grep -qF "${PAGE_MARKERS[$path]}" "$PAGE_BODY"; then
        echo "FAIL $path did not render the expected page (${PAGE_MARKERS[$path]})"
        exit 1
    fi
    if [ "$path" != "index.php" ] && grep -q "Ringkasan operasional" "$PAGE_BODY"; then
        echo "FAIL $path fell back to the dashboard"
        exit 1
    fi
    echo "PASS $path"
done

curl -fsS -D "$LOGIN_PAGE" -b "$COOKIE_JAR" \
    "$BASE_URL/aging.php?export=csv" -o "$PAGE_BODY"
if ! grep -qi '^Content-Type: text/csv' "$LOGIN_PAGE" ||
   ! grep -q 'Jenis,.*Mitra' "$PAGE_BODY" ||
   ! grep -q 'TOTAL SISA' "$PAGE_BODY"; then
    echo "FAIL aging CSV export did not include its expected headers and totals"
    exit 1
fi
echo "PASS aging CSV export"

echo "HTTP smoke tests passed"
