<?php

namespace Database\Seeders;

use App\Models\Major;
use Database\Seeders\Concerns\SeedsMediaAssets;
use Illuminate\Database\Seeder;

/**
 * Empat program keahlian yang tampil di landing page.
 *
 * Seeder ini menjadi sumber tunggal data jurusan: kode, nama, biaya,
 * kurikulum, fasilitas, dan foto. Landing page membaca tabel majors,
 * bukan menyalin data jurusan ke site_settings.
 */
class MajorSeeder extends Seeder
{
    use SeedsMediaAssets;

    public function run(): void
    {
        $this->renameLegacyTbsm();

        foreach ($this->majors() as $data) {
            $foto = $data['foto'];
            unset($data['foto']);

            $major = Major::query()->firstOrNew(['kode' => $data['kode']]);
            $uploaded = $this->seedAsset($foto, 'branding/jurusan');
            $major->fill($data + ['is_active' => true]);
            $major->foto_url = $uploaded ?? $major->foto_url;
            $major->save();
        }
    }

    /**
     * Database lama masih memakai kode TBSM. Ganti ke TSM agar landing page
     * tidak menampilkan jurusan ganda saat seeder dijalankan ulang.
     */
    private function renameLegacyTbsm(): void
    {
        $legacy = Major::query()->where('kode', 'TBSM')->first();

        if (! $legacy) {
            return;
        }

        if (Major::query()->where('kode', 'TSM')->exists()) {
            $legacy->update(['is_active' => false]);

            return;
        }

        $legacy->update(['kode' => 'TSM', 'nama' => 'Teknik Sepeda Motor']);
    }

    /** @return list<array<string,mixed>> */
    private function majors(): array
    {
        return [
            [
                'kode' => 'TKJ',
                'nama' => 'Teknik Komputer dan Jaringan',
                'tagline' => 'Spesialis Cloud, Infrastruktur Jaringan & Cyber Security',
                'deskripsi' => 'Membekali siswa dengan keahlian perakitan komputer, manajemen server cloud, konfigurasi router Mikrotik & Cisco, fiber optic, serta administrasi sistem operasi jaringan modern.',
                'biaya_pendaftaran' => 825000,
                'spp_bulanan' => 275000,
                'warna' => '#0284C7',
                'warna_soft' => '#E0F2FE',
                'ikon' => 'network',
                'foto' => 'images/tkj.png',
                'kurikulum' => [
                    'Administrasi Infrastruktur Jaringan (AIJ)',
                    'Administrasi Server Jaringan (ASJ)',
                    'Teknologi Jaringan Berbasis Luas (WAN & Fiber Optic)',
                    'Perakitan Komputer & Maintenance Hardware',
                    'Sistem Keamanan Jaringan & Cloud Computing',
                    'MikroTik Certified Network Associate (MTCNA)',
                ],
                'fasilitas' => [
                    'Laboratorium Cisco Networking Academy',
                    'MikroTik Training Center & Routerboard Rack',
                    'Server Data Center Mandiri ber-AC',
                    'Fiber Optic Fusion Splicer Toolset',
                    'High-Speed Gigabit LAN & IoT Sandbox',
                ],
                'karir' => [
                    'Network Administrator',
                    'Cloud Infrastructure Specialist',
                    'IT Support & Systems Engineer',
                    'Cybersecurity Junior Analyst',
                    'Fiber Optic Technician',
                ],
                'sertifikasi' => ['Cisco CCNA Introduction', 'MikroTik MTCNA', 'BNSP Klaster Jaringan Komputer'],
            ],
            [
                'kode' => 'DKV',
                'nama' => 'Desain Komunikasi Visual',
                'tagline' => 'Pencipta Karya Animasi 3D, Motion Graphic & Creative Branding',
                'deskripsi' => 'Mengembangkan potensi visual siswa dalam pembuatan animasi motion graphics, branding visual perusahaan, video editing profesional, fotografi studio, serta UI/UX interface digital.',
                'biaya_pendaftaran' => 825000,
                'spp_bulanan' => 300000,
                'warna' => '#FF6B00',
                'warna_soft' => '#FFF7ED',
                'ikon' => 'palette',
                'foto' => 'images/dkv.png',
                'kurikulum' => [
                    'Motion Graphics & 3D Modeling (Blender & After Effects)',
                    'Desain Grafis Vektor & Ilustrasi Digital (Illustrator)',
                    'Videografi, Sinematografi & Editing Audio-Visual',
                    'Fotografi Studio & Lighting Commercial',
                    'Digital Marketing & Creative Content Strategy',
                    'UI/UX Design & Prototyping Web/Mobile',
                ],
                'fasilitas' => [
                    'Creative Lab Workstation iMac & Core-i7',
                    'Soundproof Green Screen & Podcast Studio',
                    'Wacom & Huion Drawing Tablets',
                    'DSLR & Mirrorless 4K Cinema Camera Kits',
                    'Continuous Softbox & Strobe Lighting Sets',
                ],
                'karir' => [
                    'Motion Graphic Animator',
                    'Creative Director / Art Director',
                    'UI/UX Interface Designer',
                    'Professional Video Editor & Colorist',
                    'Commercial Photographer & Brand Strategist',
                ],
                'sertifikasi' => ['Adobe Certified Associate (Illustrator & Premiere)', 'BNSP Pembuatan Desain Grafis'],
            ],
            [
                'kode' => 'AKL',
                'nama' => 'Akuntansi & Keuangan Lembaga',
                'tagline' => 'Ahli Pembukuan Modern, Perpajakan & Perbankan Syariah Digital',
                'deskripsi' => 'Mempersiapkan tenaga akuntan muda yang cakap dalam pembukuan dagang & manufaktur, otomasi akuntansi komputer (MYOB/Accurate), laporan keuangan pemerintah, dan operasional perbankan syariah.',
                'biaya_pendaftaran' => 825000,
                'spp_bulanan' => 275000,
                'warna' => '#059669',
                'warna_soft' => '#ECFDF5',
                'ikon' => 'calculator',
                'foto' => 'images/akuntansi.png',
                'kurikulum' => [
                    'Komputer Akuntansi (MYOB Premier & Accurate Accounting)',
                    'Akuntansi Perusahaan Jasa, Dagang & Manufaktur',
                    'Akuntansi Lembaga / Instansi Pemerintah',
                    'Praktikum Perpajakan (e-SPT & PPh / PPN)',
                    'Administrasi Perbankan Syariah & Lembaga Keuangan Mikro',
                    'Manajemen Kas Kecil & Spreadsheet Finansial Lanjut',
                ],
                'fasilitas' => [
                    'Laboratorium Mini Bank Syariah Mapan',
                    'Tax Center Terpadu & Simulasi DJP Online',
                    'Ruang Komputer Akuntansi Terlisensi MYOB',
                    'Mesin Kasir POS & Penghitung Uang Otomatis',
                    'Sistem Pembukuan Cloud Terintegrasi',
                ],
                'karir' => [
                    'Staff Akuntan Publik / Junior Auditor',
                    'Customer Service & Teller Perbankan',
                    'Tax Compliance Specialist',
                    'Financial Budgeting Officer',
                    'Wirausahawan Mandiri Finansial',
                ],
                'sertifikasi' => ['Sertifikasi Kompetensi BNSP Teknisi Akuntansi Yunior', 'Certified MYOB Professional'],
            ],
            [
                'kode' => 'TSM',
                'nama' => 'Teknik Sepeda Motor',
                'tagline' => 'Teknisi Profesional Roda Dua, Injeksi Modern & Bengkel Resmi',
                'deskripsi' => 'Program keahlian teknik mekanik sepeda motor berstandar bengkel ATPM resmi. Mempelajari sistem kelistrikan injeksi EFI, overhaul mesin, sistem rem ABS, dan manajemen wirausaha bengkel modern.',
                'biaya_pendaftaran' => 825000,
                'spp_bulanan' => 275000,
                'warna' => '#DC2626',
                'warna_soft' => '#FEE2E2',
                'ikon' => 'wrench',
                'foto' => 'images/tsm.png',
                'kurikulum' => [
                    'Pemeliharaan Mesin Sepeda Motor (PMSM)',
                    'Pemeliharaan Sasis & Sistem Suspensi (PKS)',
                    'Pemeliharaan Kelistrikan & Sensor Injeksi EFI',
                    'Diagnosis Kerusakan Komputerisasi (OBD Scanner)',
                    'Manajemen Pengelolaan Bengkel & Sparepart',
                ],
                'fasilitas' => [
                    'Bengkel Praktik TSM Standar ATPM',
                    'Unit Sepeda Motor Uji Praktik Injeksi Terbaru',
                    'Hydraulic Bike Lift & Diagnostic Scanner',
                    'Toolbox Mekanik Lengkap Berstandar Industri',
                ],
                'karir' => [
                    'Teknisi Bengkel Resmi ATPM',
                    'Service Advisor Sepeda Motor',
                    'Owner & Wirausaha Bengkel Mandiri',
                    'Quality Control Mekanik Perakitan',
                ],
                'sertifikasi' => ['BNSP Teknisi Sepeda Motor', 'Sertifikasi Uji Emisi & EFI'],
            ],
        ];
    }
}
