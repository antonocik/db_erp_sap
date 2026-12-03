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

declare -A PAGE_MARKERS=(
    [index.php]="Ringkasan operasional"
    [produk.php]="Master Produk"
    [mitra.php]="Supplier &amp; Customer"
    [pembelian.php]="Purchase Order"
    [penjualan.php]="Sales Order"
    [pembayaran.php]="Pembayaran"
    [kartu_stok.php]="Kartu Stok"
    [laporan_persediaan.php]="Nilai Persediaan FIFO"
    [stock_opname.php]="Stock Opname"
    [retur.php]="Retur"
    [jurnal_keuangan.php]="Jurnal Keuangan"
    [laporan_labarugi.php]="Laporan Laba Rugi"
    [laporan_penjualan.php]="Laporan Penjualan &amp; Margin"
    [laporan_aging.php]="Aging Piutang &amp; Utang"
    [laporan_ppn.php]="Laporan PPN"
    [pengaturan.php]="Pengaturan Sistem"
    [audit_log.php]="Audit Log"
    [manajemen_user.php]="Manajemen User"
    [profil.php]="Profil &amp; Keamanan"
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

check_csv_export() {
    local path="$1"
    local marker="$2"

    curl -fsS -b "$COOKIE_JAR" "$BASE_URL/$path" -o "$PAGE_BODY"
    if ! grep -qF "$marker" "$PAGE_BODY"; then
        echo "FAIL $path did not return CSV containing '$marker'"
        exit 1
    fi
    echo "PASS $path"
}

check_csv_export "produk.php?export=csv" "kode,barcode,nama"
check_csv_export "laporan_persediaan.php?export=csv" "NILAI PERSEDIAAN FIFO"
check_csv_export "laporan_ppn.php?export=csv" "LAPORAN PPN"
check_csv_export "laporan_penjualan.php?export=csv" "LAPORAN PENJUALAN"
check_csv_export "laporan_aging.php?export=csv" "LAPORAN AGING"

# Printable documents are discovered from the list pages so the check works with any seed data.
check_print_document() {
    local list_path="$1"
    local link_pattern="$2"
    local marker="$3"

    curl -fsS -b "$COOKIE_JAR" "$BASE_URL/$list_path" -o "$PAGE_BODY"
    local doc_path
    doc_path="$(grep -oE "$link_pattern" "$PAGE_BODY" | head -1 | sed 's/&amp;/\&/g')"
    if [ -z "$doc_path" ]; then
        echo "FAIL $list_path has no printable document link"
        exit 1
    fi

    local http_code
    http_code="$(curl -sS -b "$COOKIE_JAR" -o "$PAGE_BODY" -w '%{http_code}' "$BASE_URL/$doc_path")"
    if [ "$http_code" != "200" ]; then
        echo "FAIL $doc_path returned HTTP $http_code"
        exit 1
    fi
    if grep -qE "Fatal error|SQLSTATE\[|Uncaught" "$PAGE_BODY"; then
        echo "FAIL $doc_path contains a PHP/database error"
        exit 1
    fi
    if ! grep -qF "$marker" "$PAGE_BODY"; then
        echo "FAIL $doc_path did not render the expected document ($marker)"
        exit 1
    fi
    echo "PASS $doc_path"
}

check_print_document "pembelian.php" 'cetak_dokumen\.php\?tipe=po&amp;id=[0-9]+' "PURCHASE ORDER"
check_print_document "penjualan.php" 'cetak_dokumen\.php\?tipe=so&amp;id=[0-9]+' "SALES ORDER"
check_print_document "penjualan.php" 'cetak_invoice\.php\?id=[0-9]+' "INVOICE"

echo "HTTP smoke tests passed"
