# Key Performance Indicator (PHP + MySQL)

Aplikasi KPI berjenjang: target perusahaan diturunkan dari CEO ke Division Head, Unit Head, hingga Staff. Data tersimpan di database MySQL, sehingga semua orang memakai data yang sama dari perangkat masing-masing.

Versi satu file tanpa database ada di folder [`../kpi-demo/`](../kpi-demo/).

## Menjalankan di komputer sendiri

Dari folder utama repository, dengan Node.js, PHP 8, dan MySQL sudah terpasang (misalnya lewat XAMPP, dengan MySQL dinyalakan):

```bash
npm run setup
npm start
```

`npm run setup` membuat database dan tabelnya lalu menulis `config.php`. `npm start` menjalankan aplikasi di `http://localhost:8000` dan membukanya di browser. Penjelasan lengkapnya ada di [README utama](../README.md).

## Halaman admin

Pengelolaan aplikasi punya dua halaman admin. Akun admin terpisah dari akun anggota, tidak punya KPI, dan tidak muncul di aplikasi.

| Halaman | Link di komputer sendiri | Link di hosting |
| --- | --- | --- |
| sysAdmin | `http://localhost:8000/sysAdmin` | `https://domain-anda.com/kpi/sysAdmin` |
| infraAdmin | `http://localhost:8000/infraAdmin` | `https://domain-anda.com/kpi/infraAdmin` |

Alamat pendek di hosting memakai `mod_rewrite` (aturannya sudah ada di `.htaccess`, dan hampir semua hosting cPanel mengaktifkannya). Bila hosting Anda tidak mendukungnya, pakai alamat berakhiran `.php`: `sysadmin.php` dan `infraadmin.php`.

Semua akun admin yang aktif bisa masuk ke kedua halaman, apa pun perannya. Isi menu mengikuti halaman yang dibuka, bukan peran akun, jadi akun `admin` bisa membuka `/infraAdmin` dan akun `infraadmin` bisa membuka `/sysAdmin`. Peran (sysAdmin atau infraAdmin) hanya menjadi label akun. Sesi tiap halaman terpisah, jadi masuk ke `/sysAdmin` tidak otomatis membuka `/infraAdmin`; masuk sekali lagi di sana. Link umum `admin.php` tetap ada dan menampilkan menu sesuai peran akun.

| Halaman | Menu |
| --- | --- |
| **sysAdmin** | Ringkasan, Anggota dengan submenu Aktif dan Tidak aktif (tambah, ubah, atur role, nonaktifkan, hapus, ganti password, ganti password semua anggota sekaligus, buka kunci login), Pengaturan aplikasi, Penilaian KPI (ambang kategori dan rumus capaian), Tampilan, Akun admin, Catatan aktivitas |
| **infraAdmin** | Status server (PHP, database, HTTPS, izin file, ruang disk), Cadangan database (.sql), Mode pemeliharaan, Catatan aktivitas dan pembersihannya |

**Akun admin bawaan.** Saat aplikasi disiapkan, dua akun dibuat otomatis:

| Username | Password | Peran |
| --- | --- | --- |
| `admin` | `123456` | sysAdmin |
| `infraadmin` | `12345678` | infraAdmin |

Keduanya bisa masuk ke `/sysAdmin` maupun `/infraAdmin`.

Segera ganti kedua password ini di menu **Akun saya**. Selama belum diganti, halaman admin menampilkan pengingat dan Status server infraAdmin menandainya. Admin lain bisa ditambahkan dari menu **Akun admin** di `/sysAdmin`.

Akun bawaan hanya dibuat sekali. Bila Anda menghapusnya, akun itu tidak muncul lagi, dan bila username-nya sudah Anda pakai untuk akun lain, akun itu tidak ditimpa. Bila semua akun admin terhapus, halaman admin meminta username dan password CEO sebagai bukti lalu membuat akun admin baru.

Aturan pengaman:

- Password admin minimal 8 karakter. Sesi admin berakhir sendiri setelah 60 menit tanpa kegiatan.
- Server hanya menerima tindakan yang memang ada di halaman yang sedang dibuka (misalnya cadangan database hanya dari `/infraAdmin`).
- Harus selalu ada minimal satu sysAdmin aktif. Akun CEO tidak bisa dihapus, dan CEO satu-satunya tidak bisa dinonaktifkan.
- Saat mode pemeliharaan aktif, aplikasi menampilkan halaman pemberitahuan dan tidak ada yang bisa masuk, tetapi halaman admin tetap bisa dibuka.
- Semua tindakan admin tercatat di Catatan aktivitas.

### Menu Tampilan (sysAdmin)

Menu **Tampilan** di `/sysAdmin` mengatur tampilan aplikasi KPI untuk semua anggota. Perubahan berlaku saat halaman aplikasi dimuat ulang.

| Bagian | Isi |
| --- | --- |
| Warna template | Delapan warna siap pakai (Biru navy bawaan, Biru cerah, Toska, Hijau, Merah marun, Ungu, Oranye, Abu-abu grafit) atau warna sendiri. Mengubah warna tombol, menu, tautan, dan panel halaman masuk, termasuk di tampilan gelap |
| Tampilan gelap | Warna latar, menu, dan kartu saat aplikasi tampil gelap: delapan warna siap pakai (Biru malam bawaan, Navy, Abu-abu arang, Abu-abu redup, Biru petrol, Hijau hutan, Ungu terong, Cokelat kopi) atau warna sendiri. Warna sendiri yang terlalu terang atau mencolok otomatis digelapkan supaya tulisan tetap terbaca |
| Logo | Logo perusahaan di menu aplikasi, halaman admin, tab browser, dan halaman masuk (bila logo halaman masuk tidak diisi) |
| Halaman masuk | Logo halaman masuk (boleh berbeda dari logo perusahaan; bila kosong memakai logo perusahaan), gambar ilustrasi di sisi kiri (pengganti ilustrasi bawaan), gambar latar, warna latar (ikut warna template atau warna sendiri; tulisan di panel kiri otomatis putih atau gelap supaya tetap terbaca), dan pilihan menyembunyikan ilustrasi |
| Setelah masuk | Latar di belakang isi aplikasi: abu-abu bawaan, abu-abu dengan sentuhan warna template, warna sendiri (judul halaman otomatis terang bila warnanya gelap, dan di tampilan gelap warnanya dibuat lebih gelap), atau gambar latar dengan tiga tingkat kejelasan |

- Aplikasi tampil gelap bila perangkat anggota memakai mode gelap. Setiap anggota juga bisa memilih **Ikuti perangkat**, **Terang**, atau **Gelap** di menu **Pengaturan** aplikasi, kartu **Tampilan**. Pilihan anggota disimpan di browser yang dipakai.
- Gambar yang diterima: PNG, JPG, WEBP, atau GIF, paling besar 5 MB (bisa lebih kecil bila `upload_max_filesize` di hosting lebih kecil). Setiap gambar bisa dikembalikan ke bawaan dengan tombol **Pakai bawaan lagi**.
- Gambar disimpan di folder `uploads/`, bukan di database, jadi tidak ikut di cadangan `.sql`. Saat memindahkan aplikasi, salin juga folder ini. Folder ini harus bisa ditulis server; Status server infraAdmin memeriksanya.
- `uploads/.htaccess` mencegah file selain gambar dibuka dari folder ini.

## Bahasa

Pilihan bahasa ada di halaman masuk (kanan atas) dan di bagian atas setiap halaman, dengan ikon bola dunia. Pilihan ini juga ada di halaman admin `/sysAdmin` dan `/infraAdmin`.

| Wilayah | Bahasa |
| --- | --- |
| Asia | Bahasa Indonesia (bawaan), 简体中文 (Mandarin), 日本語 (Jepang), العربية (Arab) |
| Eropa | English (Inggris), Français (Prancis), Deutsch (Jerman), Español (Spanyol) |

- Pilihan disimpan di browser masing-masing, jadi setiap orang bisa memakai bahasanya sendiri. Bila belum memilih, aplikasi tampil dalam Bahasa Indonesia.
- Aplikasi dan halaman admin memakai pilihan yang sama: bahasa yang dipilih di salah satunya langsung berlaku di yang lain pada browser itu.
- Bahasa Arab ditampilkan dari kanan ke kiri.
- Nama bulan, tanda desimal, dan pesan dari server (misalnya "password salah") ikut bahasa yang dipilih.
- Data yang diisi sendiri tidak diterjemahkan: nama orang, jabatan, unit, nama KPI, pesan pemeliharaan yang ditulis infraAdmin, dan rincian di catatan aktivitas.
- Halaman pemasangan (`install.php`) dan perintah `npm run setup` masih berbahasa Indonesia.

Terjemahan tampilan aplikasi ada di `assets/i18n.js`, pesan server di `lib/i18n.php`, dan halaman admin di `lib/i18n_admin.php`. Setiap baris berisi teks Indonesia diikuti terjemahannya, jadi untuk memperbaiki sebuah terjemahan cukup ubah teks di baris itu.

## Kebutuhan hosting

- PHP 8.0 atau lebih baru, dengan ekstensi **PDO MySQL** (hampir semua hosting sudah ada).
- Database **MySQL** atau **MariaDB**.
- Hosting biasa dengan cPanel sudah cukup. Tidak perlu VPS.

## Cara memasang

1. **Buat database** di panel hosting (cPanel: menu *MySQL Databases*). Catat nama database, nama pengguna, dan passwordnya.
2. **Unggah isi folder `kpi/`** ke hosting, misalnya ke `public_html/kpi/`.
3. **Buka `https://domain-anda.com/kpi/install.php`** di browser.
4. Isi data database, nama perusahaan, dan pilih data awal:
   - *Dengan data contoh*: 24 orang beserta KPI dan realisasi, untuk mencoba.
   - *Kosong, hanya akun CEO*: untuk langsung dipakai.
5. Klik **Pasang sekarang**. Tabel dibuat otomatis dan file `config.php` ditulis.
6. **Hapus `install.php`** dari hosting, lalu masuk dan ganti password lewat menu **Pengaturan**.

Jika hosting tidak mengizinkan aplikasi menulis file, salin `config.sample.php` menjadi `config.php` dan isi sendiri data databasenya.

## Akun contoh

Hanya ada bila Anda memasang dengan data contoh:

| Level | Username | Password |
| --- | --- | --- |
| CEO | `budi.santoso` | `12345678` |
| Division Head | `rina.wijaya` | `12345678` |
| Unit Head | `agus.prasetyo` | `12345678` |
| Staff | `dewi.lestari` | `12345678` |

Sebelum dipakai sungguhan, ganti semua password dan matikan tampilan akun contoh di menu **Pengaturan**.

## Fitur

- **KPI berjenjang.** Setiap KPI dapat dihubungkan ke KPI atasan. Realisasi atasan bisa dihitung otomatis sebagai jumlah atau rata-rata KPI bawahannya.
- **Bobot dan skor.** Tiap KPI punya bobot, target bulanan, dan arah penilaian: makin tinggi makin baik, makin rendah makin baik, stabil (tepat target), atau ya/tidak. Ambang kategori, rumus capaian, dan batas capaian (bawaan maksimal 120 persen) diatur di sysAdmin. Lihat [Penilaian KPI](#penilaian-kpi).
- **Alur persetujuan.** Staf mengisi lalu mengajukan realisasi. Atasan langsung menyetujui atau mengembalikan dengan catatan. Realisasi yang sudah disetujui tidak bisa diubah sendiri oleh staf.
- **Dashboard per level**, **Pohon KPI**, **Struktur Organisasi**, dan **Laporan** skor bulanan yang bisa disalin ke Excel.
- **8 bahasa tampilan**: Indonesia, Mandarin, Jepang, Arab, Inggris, Prancis, Jerman, dan Spanyol. Lihat [Bahasa](#bahasa).
- **Periode bebas.** Lihat [Memilih periode](#memilih-periode).
- **Laporan dengan empat tab.** Lihat [Laporan](#laporan).
- **Strategy Map** (peta strategi Balanced Scorecard). Lihat [Strategy Map](#strategy-map).
- **Inisiatif strategis** yang terhubung ke KPI. Lihat [Inisiatif](#inisiatif).
- **Penilaian KPI** yang bisa diatur: ambang kategori dan rumus capaian. Lihat [Penilaian KPI](#penilaian-kpi).

### Laporan

Menu **Laporan** punya empat tab. Semua tab mengikuti periode, cakupan (Tim saya atau seluruh wilayah), dan filter level di kanan atas.

Saat filter level diisi **Division Head**, **Unit Head**, atau **Staff**, muncul pilihan kedua di sebelahnya:

- Untuk **Division Head**, pilihannya **Semua divisi** atau satu divisi.
- Untuk **Unit Head** dan **Staff**, pilihannya **Semua unit** atau satu unit, misalnya Unit Penjualan Retail. Staff ikut unit kepala unitnya. Staff yang langsung di bawah kepala divisi ikut divisi itu.
- Pilihan ini berlaku di keempat tab dan di tombol **Salin tabel**. Pilihan kembali ke "Semua" saat level diganti, dan diingat oleh browser.

| Tab | Isi |
| --- | --- |
| Skor anggota | Sebaran penilaian anggota dan tabel skor bulanan (seperti sebelumnya) |
| Status KPI | Jumlah KPI per status capaian (bawaan ≥100, 90–99, 75–89, <75, mengikuti [Penilaian KPI](#penilaian-kpi), serta belum ada data; rata-rata periode) dan per status pengisian bulan terakhir periode (belum diisi, draf, menunggu persetujuan, dikembalikan, disetujui, otomatis). Klik angka untuk melihat daftar KPI-nya. Ada juga tabel jumlah per divisi atau unit |
| Drilldown KPI | Tabel KPI teratas yang bisa dibuka satu per satu (atau **Buka semua**) sampai KPI staf, dengan target, realisasi, capaian, rata-rata periode, dan status. KPI yang belum dihubungkan ke KPI atasan dikumpulkan di bagian bawah |
| KPI kosong | KPI yang realisasinya belum diisi: jumlah dan daftar bulan kosong, serta bulan terakhir diisi. Bisa memeriksa seluruh periode atau hanya bulan terakhir. Bulan yang belum berjalan dan KPI otomatis tidak dihitung |

Setiap tabel punya tombol **Salin tabel** untuk ditempel ke Excel.

#### Mengunduh laporan (CSV atau PDF)

Tombol **Unduh** ada di kanan atas halaman Laporan. Pilih **CSV** atau **PDF**. File berisi tab yang sedang dibuka, dengan periode, cakupan, filter level, dan pilihan divisi/unit yang sama.

- **CSV** bisa dibuka di Excel atau Google Sheets. Baris pertama berisi judul, periode, dan filter, lalu setiap tabel tab itu dipisah oleh baris kosong.
  - Angka ditulis tanpa pemisah ribuan.
  - Bila aplikasi memakai Bahasa Indonesia, Prancis, Jerman, atau Spanyol, kolom dipisah titik koma (;) dan desimal memakai koma. Ini yang diharapkan Excel di komputer dengan pengaturan wilayah tersebut.
  - Untuk bahasa lain, kolom dipisah koma dan desimal memakai titik.
  - Kalau Excel menaruh semua isi di satu kolom, buka lewat **Data > Dari Teks/CSV**.
- **PDF** berukuran A4 mendatar, siap dicetak atau dibagikan.
  - Isinya logo, judul, keterangan periode dan filter, tabel berwarna seperti di layar, dan nomor halaman.
  - Kepala tabel diulang di setiap halaman.
  - Untuk bahasa dengan huruf Latin, teks PDF bisa dicari dan disalin.
  - Untuk bahasa Tionghoa, Jepang, dan Arab (atau nama dengan huruf khusus), setiap halaman disimpan sebagai gambar supaya hurufnya tampil benar. Ukuran filenya jadi lebih besar.
- Drilldown KPI selalu diunduh dengan semua KPI turunan terbuka, sampai ke staf.
- File dibuat di browser, jadi tidak perlu internet atau program tambahan di server.

### Strategy Map

Menu **Strategy Map** menampilkan peta strategi perusahaan dengan cara Balanced Scorecard:

- Empat baris perspektif, dari atas ke bawah: **Keuangan**, **Pelanggan**, **Proses Internal**, serta **Pembelajaran & Pertumbuhan**.
- Setiap kotak adalah satu **sasaran strategis**, misalnya "Pengiriman tepat waktu".
- **Panah** menunjukkan sebab-akibat. Sasaran di bawah mendukung sasaran di atasnya. Arahkan kursor ke sebuah sasaran untuk menyorot panah dan sasaran yang berhubungan.
- Setiap sasaran diukur dengan satu atau beberapa **KPI**. Warna kotak adalah rata-rata capaian KPI tersebut dalam periode yang dipilih, dengan warna yang sama seperti di halaman lain.
- **Visi** perusahaan tampil di atas peta.
- Klik sebuah sasaran untuk melihat KPI pengukurnya, KPI Anda yang ikut mendukung (termasuk KPI turunannya), serta sasaran yang didukung dan mendukungnya.
- Di **KPI Saya**, KPI yang mendukung sebuah sasaran diberi label nama sasaran itu.

Siapa yang bisa apa:

- Semua anggota bisa melihat peta, sasaran, dan panahnya.
- Warna dan angka capaian hanya dihitung dari KPI yang boleh dilihat anggota itu, sesuai [Hak akses](#hak-akses). KPI di luar cakupannya ditulis "Di luar cakupan Anda".
- Hanya **CEO** dan **Superuser** yang bisa menambah, mengubah, menggeser, dan menghapus sasaran, serta mengubah visi.

Cara menambah sasaran (CEO atau Superuser):

1. Klik **Tambah sasaran**, atau tombol **+** di ujung baris perspektif.
2. Isi nama, pilih perspektif, dan tambahkan keterangan bila perlu.
3. Centang KPI pengukurnya. Kotak cari membantu mencari KPI atau nama pemiliknya.
4. Pilih sasaran yang **mendukung** sasaran ini (Didukung oleh) dan sasaran yang **didukungnya** (Mendukung). Panah dibuat otomatis.
5. Klik **Simpan**.

Di layar ponsel, panah diganti tulisan "Mendukung: ..." di bawah setiap sasaran. Data contoh sudah berisi 9 sasaran dan visi. Pemasangan lama mendapat tabel baru secara otomatis saat halaman pertama kali dibuka setelah pembaruan. Bila pemasangan lama memakai data contoh, contoh sasaran ikut ditambahkan.

### Inisiatif

Menu **Inisiatif** berisi program atau proyek untuk mencapai target KPI, misalnya "Program kartu member pelanggan".

- Setiap inisiatif punya **PIC** (penanggung jawab), tanggal mulai dan selesai, **status** (Belum mulai, Berjalan, Tertunda, Tuntas), **progres** dalam persen, anggaran (opsional), dan catatan progres.
- Setiap inisiatif **terhubung ke satu atau beberapa KPI**. Daftar inisiatif menampilkan rata-rata capaian KPI terkait dalam periode yang dipilih.
- Lewat KPI itu, inisiatif otomatis **mendukung sasaran** di Strategy Map: bila KPI-nya mengukur sebuah sasaran, atau diturunkan dari KPI pengukur sasaran. Kotak sasaran di Strategy Map menampilkan jumlah inisiatifnya, dan rincian sasaran mendaftar inisiatif tersebut.
- Di **KPI Saya** dan halaman KPI lain, KPI yang terhubung diberi label nama inisiatifnya. Klik label untuk membuka rincian inisiatif.
- Inisiatif yang belum tuntas padahal tanggal selesainya sudah lewat ditandai **Terlambat**.
- Kotak ringkasan di atas daftar (Semua, Berjalan, Tuntas, Terlambat) bisa diklik untuk menyaring. Daftar juga bisa disaring per status dan per sasaran.

Siapa yang bisa apa:

- Semua anggota bisa melihat semua inisiatif. Capaian KPI hanya terlihat untuk KPI dalam cakupan masing-masing.
- **CEO** dan **Superuser** bisa menambah, mengubah, dan menghapus inisiatif.
- **PIC** bisa memperbarui status, progres, dan catatan progres inisiatifnya sendiri lewat tombol **Perbarui progres**.

Data contoh sudah berisi 6 inisiatif. Pemasangan lama mendapat tabel baru secara otomatis saat halaman pertama kali dibuka setelah pembaruan, dan bila memakai data contoh, contoh inisiatif ikut ditambahkan.

### Penilaian KPI

Menu **Penilaian KPI** di `/sysAdmin` mengatur cara capaian KPI dihitung dan diberi warna. Pengaturannya berlaku untuk semua anggota, semua halaman, laporan, dan unduhan CSV/PDF.

**KPI Threshold (ambang kategori).** Tiga angka batas menentukan empat kategori:

| Kategori | Bawaan |
| --- | --- |
| Melampaui | capaian ≥ 100 |
| Memenuhi | 90–99 |
| Perlu perhatian | 75–89 |
| Di bawah target | < 75 |

Angkanya bisa diubah, misalnya 110 / 100 / 80. Batas harus bilangan bulat dan makin kecil dari atas ke bawah. Tombol **Pakai bawaan** mengembalikan 100 / 90 / 75. Ambang yang sama dipakai untuk warna capaian KPI, skor anggota, tab Status KPI, kotak di Beranda, dan keterangan warna.

**KPI Performance (rumus capaian).** Capaian setiap KPI dihitung per bulan dari realisasi dan target, sesuai **Arah penilaian** yang dipilih di formulir KPI:

| Arah penilaian | Rumus | Contoh |
| --- | --- | --- |
| ↑ Positif: makin tinggi makin baik | (Realisasi ÷ Target) × 100 | Target 200, realisasi 180: capaian 90% |
| ↓ Negatif: makin rendah makin baik | Pilih salah satu di sysAdmin: (Target ÷ Realisasi) × 100 (bawaan), atau (2 − Realisasi ÷ Target) × 100 | Target 5, realisasi 6: 83,3% dengan rumus pertama, 80% dengan rumus kedua |
| ◎ Stabil: tepat target | 100 selama realisasi masih dalam toleransi ± X% dari target (bawaan 5%). Di luar toleransi: 100 − (selisih dalam % − toleransi) | Toleransi 5%, target 100: realisasi 103 capaian 100%, realisasi 110 capaian 95% |
| ✓ Ya/Tidak | 100 bila realisasi ≥ target, selain itu 0 | Laporan terkirim tepat waktu: target 1, realisasi 1 atau 0 |

**Batas capaian.** Capaian per KPI dibatasi:

- **Maksimum** (bawaan 120%): capaian di atas angka ini tidak menambah skor. Angka ini tidak boleh lebih kecil dari ambang Melampaui.
- **Minimum** (bawaan 0%): capaian di bawah angka ini dihitung sama dengan angka ini.

Skor anggota tetap rata-rata capaian KPI-nya yang ditimbang dengan bobot KPI.

Catatan:

- Batas capaian maksimum dulu ada di **Pengaturan aplikasi** sysAdmin dan sekarang pindah ke menu ini. CEO masih bisa mengubahnya dari halaman **Pengaturan** di aplikasi, dan halaman itu juga menampilkan ringkasan rumus dan ambang yang berlaku.
- KPI lama tetap memakai arah penilaian yang sudah dipilih. Bila tidak ada yang diubah, hasil perhitungan sama seperti sebelumnya.

### Memilih periode

Tombol **Periode** di kanan atas membuka kalender dua kolom:

1. Di kolom **Mulai**, pilih tahun lalu bulan awal. Contoh: April 2026.
2. Di kolom **Selesai**, pilih tahun lalu bulan akhir. Contoh: November 2026. Periode boleh melewati pergantian tahun, misalnya November 2025 sampai Februari 2026.
3. Bila perlu, pakai tab **Bulan**, **Kuartal**, **Semester**, atau **Tahun** di samping. Dengan tab Kuartal, sekali klik langsung memilih tiga bulan penuh.
4. Klik **Terapkan**. **Batal** atau tombol Esc menutup kalender tanpa mengubah apa pun.

Setelah diterapkan:

- **Rata-rata skor** dihitung dari semua bulan dalam periode. Rata-rata ini tampil di Beranda, KPI Saya, Tim, dan Laporan.
- Laporan hanya menampilkan kolom bulan dalam periode, ditambah kolom rata-rata. Tombol salin ke Excel ikut menyalin kolom yang sama.
- Hal yang sifatnya bulanan, seperti mengisi realisasi, menyetujui, dan skor bulanan, memakai **bulan terakhir** periode. Untuk mengisi data bulan yang sudah lewat (termasuk tahun lalu), cukup pilih periode yang berakhir di bulan itu.
- Periode awal setelah masuk adalah Januari sampai bulan berjalan pada **Tahun penilaian** di Pengaturan. Pilihan Anda disimpan di browser.

## Hak akses

| Level | Yang bisa dilakukan |
| --- | --- |
| Staff | Melihat dan mengisi KPI sendiri, melihat struktur organisasi |
| Unit Head | Semua di atas, ditambah menetapkan KPI staf dan menyetujui realisasi staf |
| Division Head | Semua di atas, untuk seluruh unit di divisinya |
| CEO | Semua data, menambah dan menghapus anggota, serta mengubah pengaturan |

Skor hanya terlihat untuk diri sendiri dan bawahan. Pemeriksaan hak akses dilakukan di server, bukan hanya di tampilan.

### Role anggota

Selain level, setiap anggota punya **role** yang diatur sysAdmin di menu **Anggota** (buka anggota, pilih role, lalu Simpan). Role menambah hak di luar tim sendiri. Level tetap mengikuti atasan.

| Role | Yang bisa dilakukan |
| --- | --- |
| Anggota biasa (bawaan) | Sesuai levelnya seperti tabel di atas |
| Pemantau | Ditambah melihat KPI, skor, pohon KPI, dan laporan semua anggota di seluruh perusahaan, tanpa bisa mengubahnya. Cocok untuk HR atau auditor |
| Pengelola KPI | Ditambah menetapkan dan mengubah KPI semua anggota di **satu divisi atau unit** yang dipilih sysAdmin, termasuk kepalanya. Bila tidak dipilih, wilayahnya divisi anggota itu sendiri. Tidak bisa mengubah data anggota atau pengaturan |
| Superuser | Seperti CEO: melihat semua anggota, menetapkan dan mengubah KPI siapa pun di seluruh perusahaan, menambah dan mengubah anggota di Struktur Organisasi, dan mengubah pengaturan perusahaan. Cocok untuk divisi atau unit yang menyusun KPI perusahaan. Data akun CEO tetap hanya bisa diubah CEO sendiri |

- CEO selalu punya semua hak, jadi tidak diberi role.
- Persetujuan realisasi tetap oleh atasan langsung, apa pun role-nya. Realisasi yang langsung tercatat disetujui tetap hanya milik CEO.
- Role hanya bisa diubah di `/sysAdmin`, tidak dari dalam aplikasi.
- Pemantau, Pengelola KPI, dan Superuser yang punya tim bisa memilih cakupan **Tim saya** atau wilayahnya (seluruh perusahaan, atau divisi/unit yang dikelola) di halaman Tim, Pohon KPI, dan Laporan.
- Pemasangan lama otomatis mendapat kolom yang dibutuhkan saat halaman pertama kali dibuka setelah pembaruan.

## Keamanan

- Password disimpan dalam bentuk hash (`password_hash`), tidak pernah dikirim ke browser.
- Semua perintah database memakai *prepared statement*.
- Setiap permintaan yang mengubah data diperiksa token CSRF dan hak aksesnya.
- Akun terkunci 15 menit setelah 8 kali percobaan masuk yang gagal.
- Gunakan HTTPS pada hosting Anda agar password tidak terbaca di jaringan.

## Cadangan data

Menu **Pengaturan** menyediakan unduhan data dalam bentuk JSON, termasuk visi, sasaran Strategy Map, dan inisiatif. Untuk cadangan yang lengkap, gunakan juga fasilitas *backup database* di panel hosting.

## Isi folder

| Berkas | Keterangan |
| --- | --- |
| `index.php` | Halaman aplikasi |
| `api.php` | Titik masuk API (JSON) |
| `sysadmin.php`, `infraadmin.php` | Halaman masuk tiap peran admin, dibuka lewat alamat pendek `/sysAdmin` dan `/infraAdmin` |
| `admin.php` | Halaman admin, dipakai oleh kedua link di atas |
| `install.php` | Halaman pemasangan, hapus setelah selesai |
| `config.php` | Data koneksi database, dibuat otomatis |
| `lib/` | Program inti: database, login, hak akses, pemasangan, data contoh, tampilan dari menu Tampilan (`ui.php`), terjemahan pesan server (`i18n.php`) |
| `uploads/` | Logo dan gambar yang diunggah sysAdmin di menu Tampilan |
| `assets/` | Tampilan: `app.css`, `app.js`, terjemahan tampilan (`i18n.js`), pembuat PDF unduhan laporan (`pdf.js`), `admin.css`, `logo.png` |
