#!/usr/bin/env bash
# Membangun paket unggah KOPDES POS untuk InfinityFree dari branch main.
#
# Pemakaian: deploy/infinityfree/bangun-paket.sh <folder-keluaran> <berkas-env> [dump-nasional.sql.gz dump-regional.sql.gz]
#
# Hasilnya folder <keluaran>/htdocs yang isinya (bukan foldernya) diunggah ke htdocs lewat FileZilla.
# InfinityFree menghapus berkas ZIP dan berkas di atas 10 MB, serta membatasi jumlah berkas (inode),
# sehingga vendor/ dirampingkan dulu menjadi sekitar 6.400 berkas.
set -euo pipefail

KELUAR=${1:?folder keluaran}
ENV_SUMBER=${2:?berkas .env produksi (lihat env.contoh)}
DUMP_NASIONAL=${3:-}
DUMP_REGIONAL=${4:-}
REPO=$(git rev-parse --show-toplevel)
H="$KELUAR/htdocs"

rm -rf "$H" && mkdir -p "$H"
git -C "$REPO" archive origin/main | tar -x -C "$H"

(cd "$H" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)

# Rampingkan vendor/: tes, dokumentasi, dan berkas pengembang tidak dipakai di produksi.
find "$H/vendor" -depth -type d \( -iname tests -o -iname test -o -iname docs -o -iname doc -o -iname .github -o -iname examples -o -iname benchmarks -o -name .git \) -exec rm -rf {} +
find "$H/vendor" -type f -iname '*.md' -delete
find "$H/vendor/nesbot/carbon/src/Carbon/Lang" -type f ! -name 'id*' ! -name 'en*' -delete 2>/dev/null || true
rm -rf "$H/vendor/laravel/framework/bin/splitsh-lite" "$H/vendor/nunomaduro/termwind/art"
(cd "$H" && composer dump-autoload --no-dev -o --quiet)
rm -rf "$H/tests" "$H/deploy" "$H/docs/gambar" "$H/package.json" "$H/vite.config.js" "$H/phpunit.xml"

# Kerangka akar domain: index.php meneruskan ke public/, .htaccess menutup .env, vendor/, dan storage/.
NAMA="pasang-$(openssl rand -hex 12)"
cp "$REPO/deploy/infinityfree/index.php" "$H/index.php"
sed "s/NAMA_PEMASANG/$NAMA/" "$REPO/deploy/infinityfree/htaccess.txt" > "$H/.htaccess"
cp "$REPO/deploy/infinityfree/pasang.php" "$H/$NAMA.php"

# .env dengan APP_KEY baru bila belum diisi.
cp "$ENV_SUMBER" "$H/.env"
if ! grep -q '^APP_KEY=base64:' "$H/.env"; then
    KUNCI="base64:$(openssl rand -base64 32)"
    sed -i "s#^APP_KEY=.*#APP_KEY=$KUNCI#" "$H/.env"
fi

# Database kasir unit (simulasi satu komputer unit) dan dump data demo untuk diimpor halaman pemasang.
touch "$H/storage/app/kopdes_local.sqlite"
(cd "$H" && DB_CONNECTION=sqlite KOPDES_LOCAL_DB_PATH="$H/storage/app/kopdes_local.sqlite" php artisan migrate --database=kopdes_local --path=database/migrations/local --force --no-interaction >/dev/null)
if [ -n "$DUMP_NASIONAL" ]; then
    mkdir -p "$H/storage/app/pasang"
    cp "$DUMP_NASIONAL" "$H/storage/app/pasang/01-nasional.sql.gz"
    cp "$DUMP_REGIONAL" "$H/storage/app/pasang/02-regional-sumut.sql.gz"
fi

echo "Paket siap di $H ($(find "$H" -type f | wc -l) berkas)."
echo "Halaman pemasang: https://<domain-anda>/$NAMA.php"
