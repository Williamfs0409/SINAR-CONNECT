<?php

use Database\Seeders\OperationalDataSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rombel_siswa') || ! Schema::hasTable('kelas') || ! Schema::hasTable('tahun_ajaran')) {
            return;
        }

        // Skip in empty test databases (PHPUnit SQLite)
        if (DB::table('rombel_siswa')->where('status', 'Aktif')->count() === 0) {
            return;
        }

        // 1. Run baseline OperationalDataSeeder safely (idempotent per table)
        try {
            (new OperationalDataSeeder())->run();
        } catch (\Throwable $e) {
            // Continue so per-student backfill still executes even if a baseline table already has custom rows
        }

        $activeRombels = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('r.status', 'Aktif')
            ->where('ta.is_aktif', true)
            ->orderBy('r.id_rombel')
            ->get(['r.id_rombel', 'r.id_siswa', 'r.id_kelas', 'k.kelompok', 'k.nama_kelas']);

        if ($activeRombels->isEmpty()) {
            return;
        }

        $fallbackUserId = DB::table('users')->where('role', 'admin')->value('id_user')
            ?? DB::table('users')->value('id_user')
            ?? 1;
        $fallbackTeacherId = Schema::hasTable('guru')
            ? (DB::table('guru')->orderBy('id_guru')->value('id_guru') ?? 1)
            : 1;

        $teacherByClass = Schema::hasTable('guru_kelas')
            ? DB::table('guru_kelas')->pluck('id_guru', 'id_kelas')->all()
            : [];

        // 2. Grafik Perkembangan Aspek (3 bulan terakhir) untuk SEMUA siswa aktif yang belum punya data
        if (Schema::hasTable('grafik_perkembangan')) {
            $grafikCols = Schema::getColumnListing('grafik_perkembangan');
            $existingGrafikRombels = DB::table('grafik_perkembangan')->distinct()->pluck('id_rombel')->all();
            $existingGrafikMap = array_flip($existingGrafikRombels);

            $grafikDates = [
                now('Asia/Jakarta')->subMonths(2)->startOfMonth()->addDays(14)->toDateString(),
                now('Asia/Jakarta')->subMonth()->startOfMonth()->addDays(14)->toDateString(),
                now('Asia/Jakarta')->toDateString(),
            ];
            $grafikNotes = [
                'Menunjukkan antusiasme tinggi saat kegiatan kelompok dan hafalan doa harian.',
                'Perkembangan motorik halus, kemandirian, dan komunikasi dengan teman semakin baik.',
                'Sangat aktif saat sesi literasi, berhitung sederhana, dan praktik Iqro\'.',
            ];

            $grafikRows = [];
            foreach ($activeRombels as $idx => $rombel) {
                if (isset($existingGrafikMap[$rombel->id_rombel])) {
                    continue;
                }
                $baseAgama = 74 + ($idx % 10);
                $baseJati = 72 + (($idx * 3) % 12);
                $baseSteam = 71 + (($idx * 5) % 12);
                $baseMotorik = 75 + (($idx * 7) % 11);
                $teacherId = $teacherByClass[$rombel->id_kelas] ?? $fallbackTeacherId;

                foreach ($grafikDates as $mIdx => $tgl) {
                    $step = $mIdx * 6;
                    $row = [
                        'id_rombel' => $rombel->id_rombel,
                        'tanggal' => $tgl,
                        'agama_budi_pekerti' => min(98, $baseAgama + $step),
                        'jati_diri' => min(98, $baseJati + $step),
                        'literasi_steam' => min(98, $baseSteam + $step),
                        'motorik_sosial' => min(98, $baseMotorik + $step),
                        'catatan' => $grafikNotes[$mIdx],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    if (in_array('id_guru', $grafikCols, true)) {
                        $row['id_guru'] = $teacherId;
                    }
                    $grafikRows[] = $row;
                }
            }

            foreach (array_chunk($grafikRows, 100) as $chunk) {
                DB::table('grafik_perkembangan')->insert($chunk);
            }
        }

        // 3. Kehadiran (4 bulan terakhir) untuk siswa aktif yang belum punya catatan absensi 6 bulan terakhir
        if (Schema::hasTable('absensi')) {
            $sixMonthsAgo = now('Asia/Jakarta')->subMonths(5)->startOfMonth()->toDateString();
            $rombelsWithAttendance = DB::table('absensi')
                ->where('tanggal', '>=', $sixMonthsAgo)
                ->distinct()
                ->pluck('id_rombel')
                ->all();
            $attMap = array_flip($rombelsWithAttendance);

            $attDates = [];
            foreach ([3, 2, 1, 0] as $monthsBack) {
                $base = now('Asia/Jakarta')->subMonths($monthsBack)->startOfMonth();
                foreach ([2, 5, 9, 12, 16] as $dayOffset) {
                    $candidate = $base->copy()->addDays($dayOffset);
                    if ($candidate->lessThanOrEqualTo(now('Asia/Jakarta'))) {
                        $attDates[] = $candidate->toDateString();
                    }
                }
            }

            $attRows = [];
            foreach ($activeRombels as $rIdx => $rombel) {
                if (isset($attMap[$rombel->id_rombel])) {
                    continue;
                }
                foreach ($attDates as $dIdx => $tgl) {
                    $mod = ($rIdx + $dIdx) % 14;
                    $status = match (true) {
                        $mod === 5 => 'Izin',
                        $mod === 11 => 'Sakit',
                        default => 'Hadir',
                    };
                    $attRows[] = [
                        'id_rombel' => $rombel->id_rombel,
                        'tanggal' => $tgl,
                        'status' => $status,
                        'keterangan' => match ($status) {
                            'Izin' => 'Acara keluarga',
                            'Sakit' => 'Istirahat di rumah',
                            default => 'Hadir tepat waktu',
                        },
                        'id_user_pencatat' => $fallbackUserId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            foreach (array_chunk($attRows, 150) as $chunk) {
                DB::table('absensi')->insertOrIgnore($chunk);
            }
        }

        // 4. Nilai Iqro' untuk siswa aktif yang belum punya nilai indikator
        if (Schema::hasTable('nilai_iqro') && Schema::hasTable('indikator_iqro')) {
            $rombelsWithIqro = DB::table('nilai_iqro')->distinct()->pluck('id_rombel')->all();
            $iqroMap = array_flip($rombelsWithIqro);
            $indicatorsByGroup = DB::table('indikator_iqro')->orderBy('urutan')->get()->groupBy('kelompok');
            $fallbackIndicators = DB::table('indikator_iqro')->orderBy('urutan')->limit(6)->get();
            $scales = ['BSB', 'BSH', 'BSB', 'BSH', 'MB', 'BSH'];

            $iqroRows = [];
            foreach ($activeRombels as $rIdx => $rombel) {
                if (isset($iqroMap[$rombel->id_rombel])) {
                    continue;
                }
                $groupInds = ($indicatorsByGroup->get($rombel->kelompok) ?? $fallbackIndicators)->take(6);
                foreach ($groupInds as $iIdx => $ind) {
                    $iqroRows[] = [
                        'id_rombel' => $rombel->id_rombel,
                        'id_indikator' => $ind->id_indikator,
                        'semester' => 'Ganjil',
                        'skala' => $scales[($rIdx + $iIdx) % count($scales)],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            foreach (array_chunk($iqroRows, 150) as $chunk) {
                DB::table('nilai_iqro')->insertOrIgnore($chunk);
            }
        }

        // 5. Pengumpulan tugas untuk siswa aktif yang belum mengumpulkan tugas kelasnya
        if (Schema::hasTable('tugas') && Schema::hasTable('pengumpulan_tugas')) {
            $tasksByClass = DB::table('tugas')->orderBy('id_tugas')->get()->groupBy('id_kelas');
            $existingSubs = DB::table('pengumpulan_tugas')
                ->get(['id_tugas', 'id_rombel'])
                ->mapWithKeys(fn ($s) => [$s->id_tugas.':'.$s->id_rombel => true])
                ->all();

            $subRows = [];
            foreach ($activeRombels as $rIdx => $rombel) {
                $classTasks = $tasksByClass->get($rombel->id_kelas) ?? collect();
                foreach ($classTasks as $tIdx => $task) {
                    if (isset($existingSubs[$task->id_tugas.':'.$rombel->id_rombel])) {
                        continue;
                    }
                    $isGraded = $tIdx === 0 || ($rIdx % 2 === 0);
                    $teacherId = $task->id_guru ?? ($teacherByClass[$rombel->id_kelas] ?? $fallbackTeacherId);
                    $subRows[] = [
                        'id_tugas' => $task->id_tugas,
                        'id_rombel' => $rombel->id_rombel,
                        'file_path' => 'pengumpulan-tugas/hasil-karya.png',
                        'catatan_ortu' => 'Ananda mengerjakan tugas dengan antusias bersama orang tua di rumah.',
                        'dikumpulkan_pada' => now('Asia/Jakarta')->subDays(3)->format('Y-m-d 15:30:00'),
                        'nilai' => $isGraded ? (($rIdx + $tIdx) % 2 === 0 ? 'BSB' : 'BSH') : null,
                        'umpan_balik' => $isGraded ? 'Alhamdulillah, hasil karya rapi dan ananda sangat kreatif.' : null,
                        'id_guru_penilai' => $isGraded ? $teacherId : null,
                        'dinilai_pada' => $isGraded ? now('Asia/Jakarta')->subDays(2)->format('Y-m-d 09:15:00') : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            foreach (array_chunk($subRows, 100) as $chunk) {
                DB::table('pengumpulan_tugas')->insertOrIgnore($chunk);
            }
        }

        // 6. Portofolio perkembangan untuk siswa aktif yang belum punya portofolio
        if (Schema::hasTable('portofolio')) {
            $rombelsWithPortfolio = DB::table('portofolio')->distinct()->pluck('id_rombel')->all();
            $portMap = array_flip($rombelsWithPortfolio);
            $portRows = [];

            foreach ($activeRombels as $idx => $rombel) {
                if (isset($portMap[$rombel->id_rombel])) {
                    continue;
                }
                $portRows[] = [
                    'id_rombel' => $rombel->id_rombel,
                    'tanggal' => now('Asia/Jakarta')->subDays(($idx % 12) + 2)->toDateString(),
                    'foto' => 'portofolio/portfolio-demo-'.(($idx % 3) + 1).'.jpg',
                    'narasi' => 'Ananda aktif berpartisipasi dalam kegiatan kelas, mampu bekerja sama dengan teman sebaya, dan antusias menceritakan hasil karyanya.',
                    'id_guru' => $teacherByClass[$rombel->id_kelas] ?? $fallbackTeacherId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($portRows, 100) as $chunk) {
                DB::table('portofolio')->insert($chunk);
            }
        }

        // 7. Rapor Ganjil untuk siswa aktif yang belum punya rapor
        if (Schema::hasTable('rapor')) {
            $rombelsWithRapor = DB::table('rapor')->distinct()->pluck('id_rombel')->all();
            $raporMap = array_flip($rombelsWithRapor);
            $raporRows = [];

            foreach ($activeRombels as $idx => $rombel) {
                if (isset($raporMap[$rombel->id_rombel])) {
                    continue;
                }
                $teacherId = $teacherByClass[$rombel->id_kelas] ?? $fallbackTeacherId;
                $raporRows[] = [
                    'id_rombel' => $rombel->id_rombel,
                    'semester' => 'Ganjil',
                    'tanggal_rapor' => now('Asia/Jakarta')->toDateString(),
                    'tinggi_badan' => 104.0 + ($idx % 10),
                    'berat_badan' => 16.5 + ($idx % 6),
                    'narasi_agama_budi_pekerti' => 'Alhamdulillah, ananda terbiasa mengucapkan salam, membaca doa sebelum belajar, serta mengenal huruf hijaiyah dengan baik.',
                    'narasi_jati_diri' => 'Ananda mampu mengenali emosi diri, sabar menunggu giliran, dan memiliki koordinasi motorik yang berkembang sesuai harapan.',
                    'narasi_literasi_steam' => 'Ananda menunjukkan rasa ingin tahu tinggi, mampu mengelompokkan bentuk serta warna, dan mengenal bilangan 1-10.',
                    'narasi_p5' => 'Dalam projek cinta lingkungan, ananda aktif bergotong royong merapikan alat bermain dan merawat tanaman sekolah.',
                    'refleksi_orang_tua' => $idx % 2 === 0
                        ? 'Terima kasih Ibu Guru atas bimbingannya, di rumah ananda semakin mandiri dan semangat belajar.'
                        : null,
                    'id_guru_kelas' => $teacherId,
                    'id_guru_iqro' => $teacherId,
                    'status' => 'Final',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($raporRows, 100) as $chunk) {
                DB::table('rapor')->insertOrIgnore($chunk);
            }
        }

        // 8. Diskon siswa jika masih sedikit
        if (Schema::hasTable('diskon') && Schema::hasColumn('rombel_siswa', 'id_diskon')) {
            if (DB::table('rombel_siswa')->whereNotNull('id_diskon')->count() < 4) {
                $discountIds = DB::table('diskon')->orderBy('id_diskon')->pluck('id_diskon')->all();
                if ($discountIds !== []) {
                    foreach ($activeRombels->take(6) as $i => $rombel) {
                        DB::table('rombel_siswa')
                            ->where('id_rombel', $rombel->id_rombel)
                            ->whereNull('id_diskon')
                            ->update(['id_diskon' => $discountIds[$i % count($discountIds)]]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive demo seed migration
    }
};
