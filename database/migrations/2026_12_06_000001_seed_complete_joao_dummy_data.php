<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('siswa') || ! Schema::hasTable('rombel_siswa') || ! Schema::hasTable('kelas')) {
            return;
        }

        // Skip in empty SQLite test databases
        if (DB::table('siswa')->count() === 0) {
            return;
        }

        $joao = DB::table('siswa')
            ->whereRaw('LOWER(nama_lengkap) LIKE ?', ['%joao%'])
            ->first();

        if (! $joao) {
            return;
        }

        $studentId = (int) $joao->id_siswa;
        $familyId = $joao->id_keluarga ? (int) $joao->id_keluarga : null;

        // 1. Lengkapi biodata siswa Joao (tanpa menimpa yang sudah terisi)
        $studentUpdates = [];
        $fillIfEmpty = function (string $col, mixed $value) use ($joao, &$studentUpdates): void {
            if (Schema::hasColumn('siswa', $col) && empty($joao->{$col})) {
                $studentUpdates[$col] = $value;
            }
        };

        $fillIfEmpty('nama_panggilan', 'Joao');
        if (Schema::hasColumn('siswa', 'no_induk') && empty($joao->no_induk)) {
            $candidateNoInduk = '26.134';
            if (! DB::table('siswa')->where('no_induk', $candidateNoInduk)->where('id_siswa', '<>', $studentId)->exists()) {
                $studentUpdates['no_induk'] = $candidateNoInduk;
            }
        }
        if (Schema::hasColumn('siswa', 'nisn') && empty($joao->nisn)) {
            $candidateNisn = '3210065290';
            if (! DB::table('siswa')->where('nisn', $candidateNisn)->where('id_siswa', '<>', $studentId)->exists()) {
                $studentUpdates['nisn'] = $candidateNisn;
            }
        }
        if (Schema::hasColumn('siswa', 'nik') && empty($joao->nik)) {
            $candidateNik = '1271031505210008';
            if (! DB::table('siswa')->where('nik', $candidateNik)->where('id_siswa', '<>', $studentId)->exists()) {
                $studentUpdates['nik'] = $candidateNik;
            }
        }
        $fillIfEmpty('tempat_lahir', 'Medan');
        $fillIfEmpty('tanggal_lahir', '2021-05-15');
        $fillIfEmpty('jenis_kelamin', 'Laki-Laki');
        $fillIfEmpty('agama', 'Islam');
        $fillIfEmpty('anak_ke', 1);
        $fillIfEmpty('alamat_domisili', 'Jl. Kapten Muslim Gg. Sejahtera No. 18, Medan Helvetia');

        if ($studentUpdates !== []) {
            if (Schema::hasColumn('siswa', 'updated_at')) {
                $studentUpdates['updated_at'] = now();
            }
            DB::table('siswa')->where('id_siswa', $studentId)->update($studentUpdates);
        }

        // 2. Lengkapi data keluarga & wali (Ayah / Ibu) + kontak
        if ($familyId !== null && Schema::hasTable('keluarga')) {
            $family = DB::table('keluarga')->where('id_keluarga', $familyId)->first();
            if ($family && empty($family->alamat)) {
                DB::table('keluarga')->where('id_keluarga', $familyId)->update([
                    'alamat' => 'Jl. Kapten Muslim Gg. Sejahtera No. 18, Medan Helvetia',
                ]);
            }
            if (Schema::hasTable('wali')) {
                $hasAyah = DB::table('wali')->where('id_keluarga', $familyId)->where('hubungan', 'Ayah')->exists();
                if (! $hasAyah) {
                    DB::table('wali')->insert([
                        'id_keluarga' => $familyId,
                        'hubungan' => 'Ayah',
                        'nama_lengkap' => 'Cristiano',
                        'tempat_lahir' => 'Medan',
                        'tanggal_lahir' => '1992-02-05',
                        'pendidikan' => 'S1',
                        'pekerjaan' => 'Wiraswasta',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $hasIbu = DB::table('wali')->where('id_keluarga', $familyId)->where('hubungan', 'Ibu')->exists();
                if (! $hasIbu) {
                    DB::table('wali')->insert([
                        'id_keluarga' => $familyId,
                        'hubungan' => 'Ibu',
                        'nama_lengkap' => 'Georgina Putri',
                        'tempat_lahir' => 'Medan',
                        'tanggal_lahir' => '1994-07-19',
                        'pendidikan' => 'S1',
                        'pekerjaan' => 'Ibu Rumah Tangga',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
            if (Schema::hasTable('kontak_keluarga') && ! DB::table('kontak_keluarga')->where('id_keluarga', $familyId)->exists()) {
                DB::table('kontak_keluarga')->insert([
                    'id_keluarga' => $familyId,
                    'nomor' => '081265009977',
                    'urutan' => 1,
                ]);
            }
        }

        // Ambil rombel aktif Joao
        $rombel = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->where('r.id_siswa', $studentId)
            ->orderByDesc(DB::raw("CASE WHEN r.status = 'Aktif' THEN 1 ELSE 0 END"))
            ->orderByDesc('r.id_rombel')
            ->first(['r.id_rombel', 'r.id_kelas', 'k.kelompok', 'k.nama_kelas']);

        if (! $rombel) {
            return;
        }

        $rombelId = (int) $rombel->id_rombel;
        $classId = (int) $rombel->id_kelas;
        $kelompok = $rombel->kelompok ?: 'TK A';
        $fallbackUserId = DB::table('users')->where('role', 'admin')->value('id_user') ?? 1;
        $teacherId = DB::table('guru_kelas')->where('id_kelas', $classId)->value('id_guru')
            ?? DB::table('guru')->orderBy('id_guru')->value('id_guru')
            ?? 1;

        // 3. Grafik Perkembangan (4 bulan terakhir)
        if (Schema::hasTable('grafik_perkembangan')) {
            $existingCount = DB::table('grafik_perkembangan')->where('id_rombel', $rombelId)->count();
            if ($existingCount < 3) {
                $grafikCols = Schema::getColumnListing('grafik_perkembangan');
                $series = [
                    [now('Asia/Jakarta')->subMonths(3)->startOfMonth()->addDays(14)->toDateString(), 76, 74, 72, 75, 'Joao mulai berani tampil di depan kelas dan mengikuti doa pagi dengan tertib.'],
                    [now('Asia/Jakarta')->subMonths(2)->startOfMonth()->addDays(14)->toDateString(), 82, 80, 79, 82, 'Perkembangan motorik halus saat mewarnai dan menyusun balok meningkat pesat.'],
                    [now('Asia/Jakarta')->subMonth()->startOfMonth()->addDays(14)->toDateString(), 88, 86, 85, 89, 'Sangat antusias mengikuti hafalan surah pendek, Iqro\', dan kegiatan kelompok.'],
                    [now('Asia/Jakarta')->toDateString(), 93, 91, 90, 94, 'Capaian semua aspek berkembang sangat baik dan mandiri dalam aktivitas harian.'],
                ];
                foreach ($series as [$tgl, $a, $j, $l, $m, $note]) {
                    if (DB::table('grafik_perkembangan')->where('id_rombel', $rombelId)->where('tanggal', $tgl)->exists()) {
                        continue;
                    }
                    $row = [
                        'id_rombel' => $rombelId,
                        'tanggal' => $tgl,
                        'agama_budi_pekerti' => $a,
                        'jati_diri' => $j,
                        'literasi_steam' => $l,
                        'motorik_sosial' => $m,
                        'catatan' => $note,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    if (in_array('id_guru', $grafikCols, true)) {
                        $row['id_guru'] = $teacherId;
                    }
                    DB::table('grafik_perkembangan')->insert($row);
                }
            }
        }

        // 4. Absensi 4 bulan terakhir (hindari hari Minggu)
        if (Schema::hasTable('absensi')) {
            $attRows = [];
            foreach ([3, 2, 1, 0] as $mBack) {
                $base = now('Asia/Jakarta')->subMonths($mBack)->startOfMonth();
                foreach ([2, 5, 9, 12, 16, 19] as $dOff) {
                    $c = $base->copy()->addDays($dOff);
                    if ($c->isSunday() || $c->greaterThan(now('Asia/Jakarta'))) {
                        continue;
                    }
                    $tgl = $c->toDateString();
                    if (DB::table('absensi')->where('id_rombel', $rombelId)->where('tanggal', $tgl)->exists()) {
                        continue;
                    }
                    $status = ($mBack === 2 && $dOff === 12) ? 'Sakit' : (($mBack === 1 && $dOff === 9) ? 'Izin' : 'Hadir');
                    $attRows[] = [
                        'id_rombel' => $rombelId,
                        'tanggal' => $tgl,
                        'status' => $status,
                        'keterangan' => match ($status) {
                            'Sakit' => 'Istirahat di rumah (konfirmasi orang tua)',
                            'Izin' => 'Acara keluarga',
                            default => 'Hadir tepat waktu',
                        },
                        'id_user_pencatat' => $fallbackUserId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
            if ($attRows !== []) {
                DB::table('absensi')->insertOrIgnore($attRows);
            }
        }

        // 5. Nilai Iqro' LENGKAP Semester Ganjil & Genap untuk seluruh indikator kelompok Joao
        if (Schema::hasTable('nilai_iqro') && Schema::hasTable('indikator_iqro')) {
            $indicators = DB::table('indikator_iqro')
                ->where('kelompok', $kelompok)
                ->orderBy('urutan')
                ->get(['id_indikator']);
            $scalesS1 = ['BSH', 'BSB', 'BSH', 'BSH', 'MB', 'BSB'];
            $scalesS2 = ['BSB', 'BSB', 'BSH', 'BSB', 'BSH', 'BSB'];
            $iqroRows = [];
            foreach ($indicators as $idx => $ind) {
                $iqroRows[] = [
                    'id_rombel' => $rombelId,
                    'id_indikator' => $ind->id_indikator,
                    'semester' => 'Ganjil',
                    'skala' => $scalesS1[$idx % count($scalesS1)],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $iqroRows[] = [
                    'id_rombel' => $rombelId,
                    'id_indikator' => $ind->id_indikator,
                    'semester' => 'Genap',
                    'skala' => $scalesS2[$idx % count($scalesS2)],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            foreach (array_chunk($iqroRows, 100) as $chunk) {
                DB::table('nilai_iqro')->insertOrIgnore($chunk);
            }
        }

        // 6. Portofolio bulanan (minimal 3 entri)
        if (Schema::hasTable('portofolio') && DB::table('portofolio')->where('id_rombel', $rombelId)->count() < 3) {
            $portfolioItems = [
                [now('Asia/Jakarta')->subMonths(2)->startOfMonth()->addDays(10)->toDateString(), 'portofolio/portfolio-demo-1.jpg', 'Pada kegiatan ini Joao sedang mewarnai pohon berwarna hijau dan mengenal bentuk geometri dengan sangat antusias dan kreatif.'],
                [now('Asia/Jakarta')->subMonth()->startOfMonth()->addDays(12)->toDateString(), 'portofolio/portfolio-demo-2.jpg', 'Joao dan teman-teman melakukan eksperimen sains sederhana bersama guru. Joao aktif bertanya dan mampu bekerja sama dengan baik.'],
                [now('Asia/Jakarta')->subDays(3)->toDateString(), 'portofolio/portfolio-demo-3.jpg', 'Joao menunjukkan kemandirian saat merapikan alat bermain, berani bercerita di depan kelas, dan lancar melafalkan doa harian.'],
            ];
            foreach ($portfolioItems as [$tgl, $fotoPath, $narasi]) {
                if (DB::table('portofolio')->where('id_rombel', $rombelId)->where('tanggal', $tgl)->exists()) {
                    continue;
                }
                DB::table('portofolio')->insert([
                    'id_rombel' => $rombelId,
                    'tanggal' => $tgl,
                    'foto' => $fotoPath,
                    'narasi' => $narasi,
                    'id_guru' => $teacherId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 7. Pengumpulan tugas untuk semua tugas kelas Joao
        if (Schema::hasTable('tugas') && Schema::hasTable('pengumpulan_tugas')) {
            $classTasks = DB::table('tugas')->where('id_kelas', $classId)->orderBy('id_tugas')->get();
            foreach ($classTasks as $tIdx => $task) {
                if (DB::table('pengumpulan_tugas')->where('id_tugas', $task->id_tugas)->where('id_rombel', $rombelId)->exists()) {
                    continue;
                }
                DB::table('pengumpulan_tugas')->insertOrIgnore([
                    'id_tugas' => $task->id_tugas,
                    'id_rombel' => $rombelId,
                    'file_path' => 'pengumpulan-tugas/hasil-karya.png',
                    'catatan_ortu' => 'Joao mengerjakan tugas dengan sangat semangat di rumah.',
                    'dikumpulkan_pada' => now('Asia/Jakarta')->subDays(2)->format('Y-m-d 16:00:00'),
                    'nilai' => $tIdx % 2 === 0 ? 'BSB' : 'BSH',
                    'umpan_balik' => 'Alhamdulillah, hasil karya Joao sangat rapi dan menunjukkan kreativitas yang baik.',
                    'id_guru_penilai' => $task->id_guru ?? $teacherId,
                    'dinilai_pada' => now('Asia/Jakarta')->subDay()->format('Y-m-d 09:00:00'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 8. Rapor Ganjil lengkap untuk Joao
        if (Schema::hasTable('rapor') && ! DB::table('rapor')->where('id_rombel', $rombelId)->where('semester', 'Ganjil')->exists()) {
            DB::table('rapor')->insert([
                'id_rombel' => $rombelId,
                'semester' => 'Ganjil',
                'tanggal_rapor' => now('Asia/Jakarta')->toDateString(),
                'tinggi_badan' => 108.5,
                'berat_badan' => 18.2,
                'narasi_agama_budi_pekerti' => 'Alhamdulillah, ananda Joao terbiasa mengucapkan salam, membaca doa sebelum dan sesudah belajar, mengikuti praktik sholat dhuha dengan tertib, serta mampu melafalkan surah-surah pendek dan huruf hijaiyah dengan baik.',
                'narasi_jati_diri' => 'Ananda Joao menunjukkan sikap percaya diri, sabar menunggu giliran saat bermain bersama teman, mampu mengenali emosi diri, serta memiliki koordinasi motorik kasar dan halus yang berkembang sesuai harapan.',
                'narasi_literasi_steam' => 'Ananda Joao memiliki rasa ingin tahu yang tinggi dalam kegiatan eksperimen dan mewarnai. Ananda mampu mengelompokkan benda berdasarkan warna dan bentuk, mengenal huruf serta angka 1-20, dan berani menceritakan hasil karyanya.',
                'narasi_p5' => 'Pada semester ini, dalam Projek Penguatan Profil Pelajar Pancasila (P5) bertema Aku Cinta Indonesia dan Kebersamaan, ananda Joao aktif bergotong royong membuat karya bersama teman, menjaga kebersihan kelas, serta bangga menampilkan hasil karyanya.',
                'refleksi_orang_tua' => 'Terima kasih Ibu Guru atas bimbingan dan perhatiannya. Di rumah Joao semakin mandiri, rajin berdoa, dan selalu bersemangat menceritakan kegiatannya di sekolah.',
                'id_guru_kelas' => $teacherId,
                'id_guru_iqro' => $teacherId,
                'status' => 'Final',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 9. Transaksi Tabungan Joao (jika belum ada)
        if (Schema::hasTable('transaksi_tabungan') && DB::table('transaksi_tabungan')->where('id_siswa', $studentId)->count() === 0) {
            DB::table('transaksi_tabungan')->insert([
                [
                    'id_siswa' => $studentId,
                    'jenis' => 'Setor',
                    'jumlah' => 100000,
                    'metode' => 'Transfer',
                    'tanggal' => now('Asia/Jakarta')->subMonths(2)->format('Y-m-d 09:00:00'),
                    'keterangan' => 'Setoran tabungan awal',
                    'id_user_pencatat' => $fallbackUserId,
                    'created_at' => now(),
                ],
                [
                    'id_siswa' => $studentId,
                    'jenis' => 'Setor',
                    'jumlah' => 50000,
                    'metode' => 'Tunai',
                    'tanggal' => now('Asia/Jakarta')->subMonth()->format('Y-m-d 09:30:00'),
                    'keterangan' => 'Setoran tabungan bulanan',
                    'id_user_pencatat' => $fallbackUserId,
                    'created_at' => now(),
                ],
                [
                    'id_siswa' => $studentId,
                    'jenis' => 'Setor',
                    'jumlah' => 50000,
                    'metode' => 'Transfer',
                    'tanggal' => now('Asia/Jakarta')->subDays(4)->format('Y-m-d 10:00:00'),
                    'keterangan' => 'Setoran tabungan Desember',
                    'id_user_pencatat' => $fallbackUserId,
                    'created_at' => now(),
                ],
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive demo data migration
    }
};
