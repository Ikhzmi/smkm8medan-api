# SMKM 8 Medan API

REST API Laravel 13 untuk menggantikan akses Supabase Web SMKM 8 Medan.
Frontend React dan Flutter nantinya hanya memanggil API ini.

## Arsitektur

- Laravel 13 + PHP 8.4, Sanctum bearer token.
- PostgreSQL pada **Supabase project baru**, melalui Session pooler port 5432.
- Laravel adalah satu-satunya akses database. Supabase Auth, Storage,
  Realtime, `supabase-js`, Data API/PostgREST, anon key, dan service key tidak
  dipakai serta tidak boleh dimasukkan ke Web/mobile.
- File dikelola Laravel Storage: disk `public` untuk konten publik dan disk
  `local` untuk submission tugas privat.
- RLS diaktifkan tanpa policy pada semua tabel schema `public`; Laravel memakai
  role database `postgres` yang dapat melewati RLS.

## Menjalankan di Herd

1. Pastikan folder project dipetakan Herd sebagai `smkm8medan-api`.
2. Salin `.env.example` menjadi `.env`, lalu jalankan `php artisan key:generate`.
3. Isi hanya kredensial project Supabase baru pada `.env`:

   ```dotenv
   DB_CONNECTION=pgsql
   DB_HOST=host-session-pooler-dari-dashboard
   DB_PORT=5432
   DB_DATABASE=postgres
   DB_USERNAME=postgres.<project-ref>
   DB_PASSWORD=password-database
   DB_SSLMODE=require
   SUPABASE_NEW_PROJECT_CONFIRMED=true
   ```

   Ambil string tersebut dari dashboard Supabase project baru → **Connect** →
   **Session pooler**. Jangan memakai host langsung `db.<ref>.supabase.co` atau
   Transaction pooler port 6543.
4. Aktifkan `pdo_pgsql` dan `pgsql` pada `php.ini` Herd bila belum muncul dari
   `php -m`, lalu restart Herd.
5. Verifikasi tanpa mencetak password: `php artisan db:show` atau
   `php artisan migrate:status`.
6. Setelah project baru terkonfirmasi, development database dapat disiapkan:

   ```powershell
   php artisan migrate:fresh --seed --force
   php artisan db:secure-rls
   ```

   `migrate:fresh` menghapus schema public. Jangan jalankan pada database lama
   atau database berisi data penting.

Supabase free tier dapat dijeda otomatis bila project lama tidak aktif;
aktifkan kembali project sebelum demo. Sebelum demo/operasi destruktif, buat
backup dari mesin yang memiliki `pg_dump`:

```powershell
pg_dump --format=custom --file=smkm8medan-api-$(Get-Date -Format yyyyMMdd).dump "<connection-string-session-pooler>"
```

Jangan menaruh connection string, password, atau hasil dump di git.

## Test dan pemeriksaan

Test otomatis selalu menggunakan SQLite in-memory dari `phpunit.xml`, bukan
Supabase utama:

```powershell
php artisan test --compact
vendor/bin/pint --dirty --format agent
```

### Cleanup file orphan

Pemeriksaan storage selalu dry-run secara default:

```powershell
php artisan storage:prune-orphans --disk=public
php artisan storage:prune-orphans --disk=local
```

Periksa daftar kandidat sebelum menghapus. Penghapusan eksplisit memakai
`--delete`; command hanya menerima disk `public` atau `local` dan tidak pernah
menghapus file yang masih direferensikan database:

```powershell
php artisan storage:prune-orphans --disk=public --delete
```

Migrasi dan seeder juga diuji dengan SQLite temporary. Query pencarian API
sebaiknya memakai `ILIKE` di PostgreSQL dan fallback `LOWER(...) LIKE` pada
SQLite; jangan menggunakan asumsi MySQL.

## Akun development seeder

Semua akun seeder memakai password `password` dan hanya untuk development:

- `admin@smkm8medan.test` - admin
- `kepsek` - akun Kepala Sekolah (Sulastri, S.Pd.I)
- Username guru lain = nama depan tanpa gelar, contoh `luliadi`, `rafika-sari`,
  `muhammad-fauzul-iryandi` - dibuat oleh `TeacherAccountSeeder`
- `guru1@smkm8medan.test` sampai `guru3@smkm8medan.test` - guru demo LMS
- NISN `2026000001` sampai `2026000010` - siswa demo LMS

Ganti password sebelum demo. Password tidak dikembalikan endpoint dan tidak
ditulis ke log.

## Seeder konten sekolah

`SchoolContentSeeder` (dipanggil otomatis oleh `DatabaseSeeder`) mengisi data
asli sekolah yang dipakai landing page & CMS: identitas sekolah, hero, profil
(visi/misi/sejarah/kartu kepala sekolah), copy semua section, tampilan,
24 tenaga pendidik, fasilitas (utama + pendukung), galeri, ekstrakurikuler, dan
video profil.

Landing page membaca data langsung dari tabel domain, bukan salinan teks:

- **Jurusan** dari tabel `majors`, diisi `MajorSeeder` dengan empat program:
  `TKJ`, `DKV`, `AKL`, dan `TSM` (Teknik Sepeda Motor).
- **Kepala sekolah** dari tabel `teachers` melalui kolom
  `is_principal` (partial unique index memastikan hanya satu guru). Endpoint
  `GET /public/site` menyertakan objek `principal`; foto, nama, dan jabatan
  selalu mengikuti Data Guru.
- **Identitas dan tampilan** dari tabel `site_settings`. Tabel ini key-value
  global (PK `key`, nilai JSONB) dan sengaja tidak memiliki foreign key;
  endpoint publik yang menyusun nilainya untuk landing page.

- **Aset foto** diunggah ke disk media (Supabase Storage) dari
  `database/seed-assets/` - URL tersimpan di kolom `*_url` database. Berkas
  tidak ada → seeder tetap jalan tanpa foto (aman untuk seed ulang di server).
- **Idempotent**: `firstOrNew`/`updateOrCreate` berdasarkan kunci unik (kode
  jurusan, nama guru, judul galeri/fasilitas/eskul), aman dijalankan berulang. Placeholder
  lama ("Guru 1", "Laboratorium Komputer", "Kegiatan Sekolah", "Profil SMKM 8
  Medan") otomatis dihapus.
- **Akun guru**: `TeacherAccountSeeder` membuat akun login untuk seluruh
  tenaga pendidik hasil `SchoolContentSeeder`; kepala sekolah memakai username
  `kepsek`, guru lain memakai slug nama depan. Akun yang sudah tertaut tidak
  diduplikasi saat seeder dijalankan ulang.
- **Data demo LMS** (kelas, siswa, jadwal, ujian) hanya dibuat saat
  `APP_ENV` bukan `production`.

Jalankan:

```bash
php artisan db:seed                    # semua (konten + akun + demo di dev)
php artisan db:seed --class=SchoolContentSeeder   # konten sekolah
php artisan db:seed --class=MajorSeeder          # hanya empat jurusan landing
```

Di server, jalankan `php artisan migrate --force` lebih dulu agar kolom
`teachers.is_principal` dan penggantian kode TBSM -> TSM tersedia sebelum
seeder atau landing page membaca data.

Setelah deploy backend, pastikan `GET /api/v1/admin/subjects` mengembalikan
array `classes` pada setiap mapel. Kalau field itu tidak ada, service masih
menjalankan kode lama dan pemetaan kelas tidak akan tersimpan. Deploy branch
`deploy` yang memuat fitur `class_subjects`, jalankan migrasi, lalu restart
service agar opcache ikut bersih.

## Endpoint

Kontrak lengkap dan contoh request ada di [`docs/API.md`](docs/API.md). Koleksi
siap impor untuk Postman tersedia di
[`docs/postman_collection.json`](docs/postman_collection.json). Base URL default
koleksi mengarah ke produksi (`https://smkm8medan-api-production.up.railway.app/api/v1`).
Jalankan **Login admin**, **Login guru**, atau **Login siswa** lebih dulu agar token
role tersimpan otomatis. Setiap request yang membutuhkan autentikasi sudah memiliki
header `Authorization: Bearer {{..._token}}` eksplisit, sedangkan endpoint publik
memakai `noauth`.
Dokumen analisis Web ada di `docs/analysis/01-feature-inventory.md` sampai
`09-frontend-migration-map.md`. Panduan mobile ada di
[`docs/MOBILE_HANDOFF.md`](docs/MOBILE_HANDOFF.md), dan spesifikasi OpenAPI
lengkap ada di [`docs/openapi.yaml`](docs/openapi.yaml). Diagram ERD ada di
[`docs/ERD-smkm8medan.drawio`](docs/ERD-smkm8medan.drawio); narasi presentasi
singkatnya ada di [`docs/ERD-presenter.md`](docs/ERD-presenter.md).

## Struktur utama

```text
app/Http/Controllers/Api/V1/  controller REST versi 1
app/Http/Requests/             validasi request
app/Models/                    model UUID domain
app/Services/                  logika sesi dan ujian
database/migrations/           schema PostgreSQL/SQLite-portable
database/seeders/              data development
docs/                          analisis, API, dan handoff
routes/api.php                 route /api/v1
```