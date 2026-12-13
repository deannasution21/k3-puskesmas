# Production VPS — Monitoring K3 Puskesmas

> Dokumen sumber-kebenaran untuk server produksi. **Sengaja TIDAK memuat kredensial rahasia** (password/APP_KEY tidak ditulis di sini).
> Terakhir diperbarui: 2026-12-13.

## 1. Ringkasan

- Domain: **https://k3puskesmasptk.my.id**
- Server: `vps-puskesmas7991` (digitalku VH1), IP **139.180.138.255**
- Status: live, HTTPS valid (Let's Encrypt via Caddy), login Dinas & Puskesmas terverifikasi.
- Arsitektur: frontend Vue (SPA) dilayani Laravel dari `public/spa` — satu domain, tanpa CORS/domain terpisah.

## 2. Akses Server

- SSH: `root@139.180.138.255`
- Password root: lihat `cred.md` (lokal, **di-gitignore**, jangan commit).
- Key SSH otomatis dari PC dev: `~/.ssh/k3vps` (ed25519).
- OpenSSH Windows: bila muncul `Bad owner or permissions on ~/.ssh/config`, gunakan config kosong:

  ```powershell
  ssh -F "$env:USERPROFILE/.ssh/empty_sshconfig" -i "$env:USERPROFILE/.ssh/k3vps" root@139.180.138.255
  ```

## 3. Spesifikasi

- 1 vCPU, RAM ~950 MB, swap 2.4 GB (`/swapfile`), disk 23 GB (~16 GB free)
- OS: Ubuntu 26.04.1 LTS (Resolute), hostname `vps-puskesmas7991`

## 4. Stack & Versi

- PHP 8.5.4 (CLI + FPM) + OPcache
- MariaDB 11.8.6
- Caddy 2.6.2 (reverse proxy + auto HTTPS)
- Laravel 13 + Sanctum (auth SPA berbasis session/cookie)
- Vue 3 + Vite (build base `/spa/`)
- Node hanya dipakai untuk build di **lokal** (tidak dipasang di server)

## 5. Path & Konfigurasi Penting

- Aplikasi: `/var/www/k3-puskesmas` (backend di `backend/`, SPA di `backend/public/spa`)
- Env app: `/var/www/k3-puskesmas/backend/.env` (berisi `APP_KEY` & password DB)
- PHP-FPM: `/etc/php/8.5/fpm/conf.d/99-k3.ini`, pool `/etc/php/8.5/fpm/pool.d/www.conf`
- Batas upload PHP: `upload_max_filesize=20M`, `post_max_size=30M`, `memory_limit=192M` (di `99-k3.ini`)
- MariaDB tuning: `/etc/mysql/mariadb.conf.d/99-k3-tuning.cnf`
- Caddy: `/etc/caddy/Caddyfile`
- Script operasional: `/root/setup/` (`redeploy.sh`, `backup.sh`, script phase, `v.php`)
- Kredensial Puskesmas: `/root/setup/puskesmas_credentials.txt`
- Password DB: `/root/setup/dbpass.txt` (chmod 600)
- Backup: `/root/backups/`

## 6. Konfigurasi Aplikasi (.env produksi — ringkas, tanpa nilai rahasia)

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://k3puskesmasptk.my.id`, `APP_LOCALE=id`
- `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=k3_puskesmas`, `DB_USERNAME=k3app`
- `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`
- `SESSION_DOMAIN=null`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`
- `SESSION_LIFETIME=480` (8 jam) — agar form Observasi yang panjang tidak logout di tengah pengisian
- `SANCTUM_STATEFUL_DOMAINS=k3puskesmasptk.my.id`, `FRONTEND_URL=https://k3puskesmasptk.my.id`
- `FILESYSTEM_DISK=local` (lampiran tersimpan di `storage/app/private`)
- `PERIODE_OFFSET_BULAN=1` → periode pengisian = **bulan lalu** (0 = bulan berjalan). Ubah di `.env` bila aturan klien berubah.
- Perhitungan periode memakai zona **Asia/Jakarta** (`app/Support/Periode.php`); timezone global app tetap UTC.

## 7. Database

- Nama DB: `k3_puskesmas`, user aplikasi: `k3app`@`127.0.0.1` dan `k3app`@`localhost`.
- Password DB: `/root/setup/dbpass.txt` (chmod 600). Root MariaDB pakai `unix_socket` (tanpa password via socket).
- Tuning 1 GB (`99-k3-tuning.cnf`): `innodb_buffer_pool_size=128M`, `innodb_log_file_size=64M`,
  `innodb_flush_method=O_DIRECT`, `max_connections=60`, `table_open_cache=200`,
  `tmp_table_size=32M`, `max_heap_table_size=32M`, `performance_schema=OFF`, `skip-name-resolve`.

## 8. Firewall & Swap

- UFW aktif: allow `22/tcp`, `OpenSSH`, `80/tcp`, `443/tcp`.
- Swap `/swapfile` 2.3G (persisten di `/etc/fstab`), `vm.swappiness=10` (`/etc/sysctl.d/99-swappiness.conf`).
- MariaDB hanya listen `127.0.0.1:3306` (tidak diekspos ke internet).

## 9. Seed & Akun

- Seed data master (sekali, saat DB kosong):

  ```bash
  cd /var/www/k3-puskesmas/backend
  php artisan db:seed --force
  ```

  Menjalankan `DinasAdminSeeder + PuskesmasSeeder + QuestionnaireItemSeeder + ObservationItemSeeder`.
  **Jangan** memakai `deploy:seed-once` untuk produksi data real (itu menambah `DummyHistorySeeder` 3 bulan).
- Dinas (superadmin): username `admindinas` — password dikelola terpisah (**jangan** ditulis di repo); ganti setelah login pertama.
- Puskesmas: 23 akun. Kredensial lengkap (username + password) ada di server:
  `/root/setup/puskesmas_credentials.txt`. Pola password **tidak** dicatat di dokumen repo.
- Setelah setup ini terverifikasi: item Kuesioner aktif = 56, Observasi aktif = 117, submission = 0 (tanpa dummy).

## 10. Deploy / Update

**Backend (di server):**

```bash
bash /root/setup/redeploy.sh
```

Isinya: `git fetch --all` + `git reset --hard origin/main`, `composer install --no-dev --optimize-autoloader`,
`php artisan migrate --force`, `config:cache`, `view:cache`, `chown` storage, `systemctl reload php8.5-fpm`.

**Frontend (dibangun di LOKAL, karena Node tidak dipasang di server):**

```powershell
cd frontend
npm run build   # Vite base "/spa/", output: frontend/dist
```

Lalu unggah isi `frontend/dist` ke `/var/www/k3-puskesmas/backend/public/spa` (hapus folder lama dulu),
dan di server jalankan:

```bash
chown -R www-data:www-data /var/www/k3-puskesmas/backend/public/spa
chmod -R a+rX /var/www/k3-puskesmas/backend/public/spa   # WAJIB: scp bisa membuat folder 0707 -> Caddy tak bisa akses -> blank page
```

## 11. Backup & Restore

- Cron harian 02:00: `/root/setup/backup.sh` → `/root/backups/db-*.sql.gz` + `storage-*.tar.gz` (retensi 7).
- Backup manual: `/root/setup/backup.sh`
- Restore DB: `gunzip -c /root/backups/db-TS.sql.gz | mariadb k3_puskesmas`
- Restore lampiran: `tar xzf /root/backups/storage-TS.tar.gz -C /var/www/k3-puskesmas/backend/storage/app`

## 12. Verifikasi Cepat

```bash
curl -s -o /dev/null -w '%{http_code}' https://k3puskesmasptk.my.id/up   # 200
curl -s -o /dev/null -w '%{http_code}' https://k3puskesmasptk.my.id/     # 200
systemctl is-active php8.5-fpm mariadb caddy                             # active/active/active
mariadb -N -e 'select count(*) from k3_puskesmas.puskesmas'              # 23
free -m
ss -ltnp | grep -E ':80|:443|:3306'
tail -n 50 /var/www/k3-puskesmas/backend/storage/logs/laravel.log
```

## 13. DNS

- Domain dikelola pada DNS **digitalku** (nameserver Cloudflare: `ganz`/`hattie.ns.cloudflare.com`).
- Record: `A @` dan `A www` → `139.180.138.255`, **DNS-only (grey cloud)** agar Caddy bisa menerbitkan Let's Encrypt.

## 14. Troubleshooting / Gotchas

- **Sanctum "Session store not set on request"**: muncul bila request tidak punya header `Origin`/`Referer`
  (mis. uji `curl` mentah). Browser asli mengirimnya. Untuk uji manual tambahkan:
  `-H "Origin: https://k3puskesmasptk.my.id" -H "Referer: https://k3puskesmasptk.my.id/login"`.
- **`route:cache` tidak dipakai**: `routes/web.php` memakai `Route::fallback(Closure)` → `route:cache` gagal.
  Cukup `config:cache` + `view:cache` (script redeploy sudah begitu).
- **Script dibuat dari Windows = CRLF**: normalisasi `tr -d '\r' < file > file.lf` sebelum `bash`.
- **Blank page padahal title/HTML termuat**: biasanya folder `public/spa` hasil `scp` bermode `0707`
  (group `---`). Caddy (user `caddy`, anggota group `www-data`) tak bisa menembus folder → aset `/spa/*`
  jatuh ke fallback HTML (index.html) → browser gagal eksekusi JS. Perbaiki:
  `chmod -R a+rX /var/www/k3-puskesmas/backend/public/spa`. Cek:
  `curl -I https://k3puskesmasptk.my.id/spa/assets/<file>.js` harus `text/javascript`.
- **`storage:link` "already exists"**: aman, abaikan.
- **Dev frontend lokal**: Vite harus port **5173** dan `SANCTUM_STATEFUL_DOMAINS=localhost:5173`; kalau port beda → login 500.
- **Periode pengisian = bulan lalu** (default, `PERIODE_OFFSET_BULAN=1`), dihitung di zona **Asia/Jakarta**:
  mis. Desember 2026 → November 2026; Januari 2027 → Desember 2026. Mengisi bulan berjalan ditolak (422).
  Ubah offset di `backend/.env` bila aturan klien berubah, lalu `php artisan config:cache`.
- **Push sebelum redeploy**: server menarik `origin/main`. Commit lokal wajib di-push dulu.

## 15. Riwayat Perubahan Infra

- **2026-12-13**: VPS lama terminated → VPS baru (Ubuntu 26.04) di-provision; stack PHP 8.5/MariaDB 11.8/Caddy 2.6;
  deploy dari GitHub (`main` = `98c0e2a`, termasuk 4 commit yang sebelumnya belum ter-push); seed master (tanpa dummy);
  DNS ke `139.180.138.255`; HTTPS aktif; backup cron terpasang; UFW aktif; tuning untuk 1 GB RAM.

