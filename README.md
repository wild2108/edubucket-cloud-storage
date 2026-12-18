# EduBucket — Aplikasi Simulasi Bucket Storage

Aplikasi web PHP 8.3 + Apache untuk simulasi penyimpanan dokumen institusi pendidikan. Aplikasi menyediakan lima bucket awal, folder, unggah banyak file (drag-and-drop), pencarian nama/lokasi file, dan penghapusan bucket tambahan. File disimpan pada filesystem server.

## Fitur
- Lima bucket sesuai ketentuan UAS: akademik, dosen, materi, administrasi, arsip.
- Folder awal pada setiap bucket dan fitur membuat folder tambahan.
- Unggah PDF, DOCX, XLSX, JPG/JPEG (maksimal 20 MB per file), termasuk drag-and-drop.
- Pencarian berdasarkan nama file atau nama folder.
- Buka/unduh file tersimpan.
- Buat dan hapus bucket tambahan. Lima bucket bawaan dilindungi agar tidak terhapus.
- 15 dokumen PDF contoh (3 pada setiap bucket) untuk demonstrasi awal.

## Menjalankan secara lokal

Persyaratan: Docker Desktop.

```bash
docker build -t edubucket .
docker run --rm -p 8080:80 -v "$(pwd)/storage:/var/www/storage" edubucket
```

Buka `http://localhost:8080`.

Tanpa Docker, gunakan PHP 8.3:

```bash
php -S localhost:8000 -t public
```

Pastikan folder `storage/buckets` dapat ditulis oleh proses PHP. Buka `http://localhost:8000`.

## Deploy ke Railway

1. Buat repository GitHub dan upload seluruh isi folder project ini.
2. Di Railway pilih **New Project → Deploy from GitHub Repo**, lalu pilih repository.
3. Railway akan mendeteksi `Dockerfile` dan membangun aplikasi.
4. Pada service aplikasi buka **Settings → Volumes → Add Volume**.
5. Mount volume ke path **`/var/www/storage/buckets`**. Ini penting agar file yang diunggah tetap tersimpan setelah redeploy/restart.
6. Pastikan health check path `/`, lalu deploy.
7. Buka **Settings → Networking → Generate Domain** untuk mendapatkan URL publik.
8. Uji URL publik: buat bucket tambahan, buat folder, unggah dokumen, cari dokumen, buka/unduh file, lalu restart/redeploy dan pastikan file tetap ada.

Catatan: aplikasi ini merupakan simulasi bucket storage berbasis filesystem server. Untuk penggunaan institusi skala produksi, gunakan object storage khusus (misalnya Amazon S3, Cloudflare R2, atau Azure Blob Storage), autentikasi/otorisasi pengguna, audit log, backup, enkripsi, dan kebijakan akses privat.

## Struktur direktori

```text
bucket-storage/
├── public/
│   └── index.php
├── storage/
│   └── buckets/
│       ├── bucket-akademik/
│       ├── bucket-dosen/
│       ├── bucket-materi/
│       ├── bucket-administrasi/
│       └── bucket-arsip/
├── Dockerfile
├── railway.toml
└── README.md
```

## Pengujian yang disarankan
1. Pastikan lima bucket awal tampil.
2. Buka masing-masing bucket dan periksa folder.
3. Pastikan ada minimal tiga PDF contoh pada setiap bucket.
4. Unggah file PDF/DOCX/XLSX/JPG ke folder yang sesuai.
5. Cari berdasarkan sebagian nama file dan pastikan hasilnya sesuai.
6. Buka/unduh salah satu file.
7. Buat bucket tambahan, lalu hapus bucket tambahan tersebut.
8. Di Railway, uji persistensi file setelah restart/redeploy.
