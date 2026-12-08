<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('siswa')
            || ! Schema::hasTable('rombel_siswa')
            || ! Schema::hasTable('kelas')
            || ! Schema::hasTable('tahun_ajaran')
            || ! Schema::hasTable('tagihan')
            || ! Schema::hasTable('jenis_biaya')) {
            return;
        }

        if (DB::table('siswa')->count() === 0) {
            return;
        }

        $joao = DB::table('siswa')
            ->whereRaw('LOWER(nama_lengkap) LIKE ?', ['%joao%'])
            ->first(['id_siswa', 'nama_lengkap']);

        if (! $joao) {
            return;
        }

        $roster = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('r.id_siswa', $joao->id_siswa)
            ->orderByDesc('ta.is_aktif')
            ->orderByDesc('ta.tahun_mulai')
            ->first(['r.id_rombel', 'k.kelompok', 'k.id_tahun_ajaran']);

        if (! $roster) {
            return;
        }

        $adminUserId = Schema::hasTable('users')
            ? DB::table('users')
                ->whereIn('role', ['admin', 'principal'])
                ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
                ->value('id_user')
            : null;

        // 1. Dummy tunggakan Field Trip (Kegiatan) — jatuh tempo lewat agar tampil di menu Tunggakan
        $fieldTripFeeType = DB::table('jenis_biaya')
            ->where('kategori', 'Kegiatan')
            ->orderBy('id_jenis_biaya')
            ->first(['id_jenis_biaya']);

        if ($fieldTripFeeType && Schema::hasTable('kegiatan') && Schema::hasColumn('tagihan', 'id_kegiatan')) {
            $activityName = 'Field Trip Edukasi Taman Hewan';
            $activity = DB::table('kegiatan')
                ->where('nama_kegiatan', $activityName)
                ->where('jenis', 'Field Trip')
                ->first(['id_kegiatan', 'biaya']);

            if ($activity) {
                $activityId = (int) $activity->id_kegiatan;
                $activityCost = (float) ($activity->biaya ?: 150000);
            } else {
                $activityCost = 150000.0;
                $activityId = (int) DB::table('kegiatan')->insertGetId([
                    'nama_kegiatan' => $activityName,
                    'jenis' => 'Field Trip',
                    'tanggal' => '2026-12-18',
                    'lokasi' => 'Taman Hewan Medan',
                    'deskripsi' => 'Kunjungan edukasi pengenalan satwa dan lingkungan untuk siswa TK.',
                    'biaya' => $activityCost,
                    'seluruh_sekolah' => 1,
                    'id_user_pembuat' => $adminUserId,
                    'created_at' => now(),
                ]);
            }

            $existsFieldTripBill = DB::table('tagihan')
                ->where('id_rombel', $roster->id_rombel)
                ->where('id_jenis_biaya', $fieldTripFeeType->id_jenis_biaya)
                ->where('id_kegiatan', $activityId)
                ->exists();

            if (! $existsFieldTripBill) {
                DB::table('tagihan')->insert([
                    'id_rombel' => $roster->id_rombel,
                    'id_jenis_biaya' => $fieldTripFeeType->id_jenis_biaya,
                    'periode' => null,
                    'id_kegiatan' => $activityId,
                    'nominal' => $activityCost,
                    'diskon' => 0,
                    'jatuh_tempo' => '2026-11-28',
                    'created_at' => now(),
                ]);
            }
        }

        // 2. Dummy tunggakan Biaya Pendaftaran/Perlengkapan (mis. Uang Outbond) — jatuh tempo lewat
        $registrationFees = DB::table('jenis_biaya')
            ->where('kategori', 'Pendaftaran')
            ->orderByRaw("CASE WHEN LOWER(nama) LIKE '%outbond%' THEN 0 WHEN LOWER(nama) LIKE '%buku%' THEN 1 ELSE 2 END")
            ->orderBy('id_jenis_biaya')
            ->get(['id_jenis_biaya', 'nama']);

        foreach ($registrationFees as $fee) {
            $alreadyBilled = DB::table('tagihan')
                ->where('id_rombel', $roster->id_rombel)
                ->where('id_jenis_biaya', $fee->id_jenis_biaya)
                ->whereNull('periode')
                ->exists();

            if ($alreadyBilled) {
                continue;
            }

            $nominal = 250000.0;
            if (Schema::hasTable('tarif')) {
                $tariffNominal = DB::table('tarif')
                    ->where('id_tahun_ajaran', $roster->id_tahun_ajaran)
                    ->where('kelompok', $roster->kelompok)
                    ->where('id_jenis_biaya', $fee->id_jenis_biaya)
                    ->value('nominal');
                if ($tariffNominal !== null && (float) $tariffNominal > 0) {
                    $nominal = (float) $tariffNominal;
                }
            }

            $payload = [
                'id_rombel' => $roster->id_rombel,
                'id_jenis_biaya' => $fee->id_jenis_biaya,
                'periode' => null,
                'nominal' => $nominal,
                'diskon' => 0,
                'jatuh_tempo' => '2026-11-20',
                'created_at' => now(),
            ];
            if (Schema::hasColumn('tagihan', 'id_kegiatan')) {
                $payload['id_kegiatan'] = null;
            }

            DB::table('tagihan')->insert($payload);
            break;
        }
    }

    public function down(): void
    {
        // Non-destructive dummy arrears seed migration
    }
};
