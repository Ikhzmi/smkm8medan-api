# Narasi Presenter ERD

**Durasi:** 2 sampai 3 menit  
**Dokumen:** `docs/ERD-smkm8medan.drawio`  
**Fokus:** struktur database dan relasi data landing page.

## Pembuka

"ERD ini memetakan 31 tabel domain Sistem Informasi SMK Muhammadiyah 8 Medan. Delapan tabel infrastruktur Laravel seperti cache, jobs, migrations, dan sessions tidak dimasukkan karena bukan bagian dari domain sekolah."

"Tujuannya bukan hanya menampilkan daftar tabel, tetapi menunjukkan bagaimana data mengalir dari autentikasi, akademik, pembelajaran, ujian, konten publik, sampai PPDB."

## Alur baca

"Kita membaca diagram dari kiri ke kanan. Di paling kiri ada autentikasi: tabel users menjadi akun dasar. Akun guru dan siswa terhubung satu-satu lewat user_id yang unik, sedangkan akun admin tidak terhubung ke keduanya."

"Masuk ke area akademik, majors menjadi induk classes. Setiap kelas punya jurusan dan wali kelas. Siswa menempel ke kelas melalui students.class_id. Mata pelajaran yang diajar di kelas dicatat di class_subjects dengan primary key gabungan class_id dan subject_id, sehingga satu mapel tidak tercatat dua kali di kelas yang sama."

"Di area pembelajaran ada materials, assignments, submissions, dan attendance. Di area CBT ada exams, questions, exam_codes, exam_unlocks, attempts, answers, dan exam_events. Satu ujian punya banyak soal, satu siswa punya banyak attempt, dan setiap attempt menyimpan jawaban serta event ujian."

"Di kanan ada konten publik: site_settings, videos, facilities, eskul, dan gallery. Paling kanan ada PPDB, suggestions, site_visits, dan login_events."

"Garis tegas berarti foreign key yang benar-benar ada di PostgreSQL. Garis putus-putus berarti relasi logis atau relasi baca, bukan constraint tabel."

## Relasi yang perlu disorot

- `users` ke `teachers` dan `students` memakai relasi 1:1 melalui `user_id` yang unik.
- `majors` ke `classes` menentukan jurusan setiap kelas.
- `teachers` ke `classes` melalui `wali_kelas_id` menentukan wali kelas.
- `class_subjects` memakai PK gabungan `class_id` dan `subject_id`.
- `teaching_assignments` memakai unique `teacher_id`, `class_id`, dan `subject_id` agar penugasan tidak duplikat.
- `exams` ke `questions` ke `attempts` ke `answers` membentuk alur ujian yang utuh.
- `teachers.is_principal` menandai kepala sekolah. Partial unique index `teachers_one_principal_idx` memastikan hanya satu guru yang bernilai true.

## Site settings dan landing page

"site_settings sengaja tidak punya garis relasi. Tabel ini adalah key-value global: primary key-nya key, isinya value JSONB. Tidak ada kolom foreign key, jadi memang tidak ada tabel lain yang bisa dihubungkan secara fisik. API publik membacanya sebagai konfigurasi identitas dan tampilan."

"Landing page juga bukan tabel, jadi tidak digambar sebagai kotak. Data jurusan dan kepala sekolah tetap dibaca dari majors dan teachers.is_principal oleh endpoint publik. Hubungan itu ada di kode aplikasi, bukan constraint database."

"Jurusan yang aktif ada empat: TKJ, DKV, AKL, dan TSM atau Teknik Sepeda Motor. Kode lama TBSM sudah dimigrasikan ke TSM, jadi tidak ada data ganda."

"Jadi perubahan jurusan atau kepala sekolah cukup dilakukan di data master, lalu landing page mengikuti. Teks kepala sekolah di site_settings tidak lagi menjadi sumber utama."

## Penutup

"Jadi ERD ini menunjukkan tiga hal: struktur data terpisah sesuai domain, relasi antar tabel dijaga oleh foreign key dan constraint, serta landing page memakai data yang sama dengan CMS, bukan salinan."

## Kalimat kunci bila waktu sempit

- "31 tabel domain, delapan tabel infrastruktur dikecualikan."
- "Garis tegas adalah foreign key asli, garis putus-putus adalah relasi logis tanpa constraint."
- "site_settings adalah konfigurasi global tanpa FK. Landing page bukan tabel."
- "Hanya satu kepala sekolah karena ada partial unique index."
- "Empat jurusan: TKJ, DKV, AKL, TSM."
