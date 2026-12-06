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
            || ! Schema::hasTable('tagihan')
            || ! Schema::hasTable('jenis_biaya')
            || ! Schema::hasTable('pembayaran')
            || ! Schema::hasTable('alokasi_pembayaran')) {
            return;
        }

        if (DB::table('siswa')->count() === 0) {
            return;
        }

        $joao = DB::table('siswa')
            ->whereRaw('LOWER(nama_lengkap) LIKE ?', ['%joao%'])
            ->first();

        if (! $joao) {
            return;
        }

        $roster = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('r.id_siswa', $joao->id_siswa)
            ->orderByDesc('ta.is_aktif')
            ->orderByDesc('ta.tahun_mulai')
            ->first(['r.id_rombel', 'r.id_diskon', 'k.kelompok', 'k.id_tahun_ajaran', 'ta.tahun_mulai']);

        if (! $roster) {
            return;
        }

        $sppFeeType = DB::table('jenis_biaya')
            ->where('kategori', 'Bulanan')
            ->orderByRaw("CASE WHEN LOWER(nama) LIKE '%spp%' THEN 0 ELSE 1 END")
            ->first(['id_jenis_biaya']);

        if (! $sppFeeType) {
            return;
        }

        $nominal = 250000.0;
        if (Schema::hasTable('tarif')) {
            $tariffNominal = DB::table('tarif')
                ->where('id_tahun_ajaran', $roster->id_tahun_ajaran)
                ->where('kelompok', $roster->kelompok)
                ->where('id_jenis_biaya', $sppFeeType->id_jenis_biaya)
                ->value('nominal');
            if ($tariffNominal !== null && (float) $tariffNominal > 0) {
                $nominal = (float) $tariffNominal;
            }
        }

        $discountAmount = 0.0;
        if (! empty($roster->id_diskon) && Schema::hasTable('diskon')) {
            $disc = DB::table('diskon')->where('id_diskon', $roster->id_diskon)->first();
            if ($disc) {
                $discType = $disc->tipe ?? $disc->jenis ?? 'Nominal';
                $discVal = (float) ($disc->nilai ?? 0);
                $discountAmount = $discType === 'Persen'
                    ? round($nominal * ($discVal / 100), 2)
                    : min($nominal, $discVal);
            }
        }
        $payableAmount = max(0.0, $nominal - $discountAmount);

        $adminUserId = DB::table('users')
            ->whereIn('role', ['admin', 'principal'])
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->value('id_user');

        $startYear = (int) ($roster->tahun_mulai ?: 2026);
        $months = [
            [$startYear.'-07-01', $startYear.'-07-10', $startYear.'-07-07 09:15:00', 'Tunai', true],
            [$startYear.'-08-01', $startYear.'-08-10', $startYear.'-08-08 09:30:00', 'Tunai', true],
            [$startYear.'-09-01', $startYear.'-09-10', $startYear.'-09-06 08:45:00', 'Tunai', true],
            [$startYear.'-10-01', $startYear.'-10-10', $startYear.'-10-08 09:20:00', 'Tunai', true],
            [$startYear.'-11-01', $startYear.'-11-10', $startYear.'-11-09 10:05:00', 'Tunai', true],
            [$startYear.'-12-01', $startYear.'-12-10', $startYear.'-12-05 09:30:00', 'Tunai', true],
        ];

        foreach ($months as [$periode, $dueDate, $paidAt, $method, $shouldPay]) {
            $bill = DB::table('tagihan')
                ->where('id_rombel', $roster->id_rombel)
                ->where('id_jenis_biaya', $sppFeeType->id_jenis_biaya)
                ->where('periode', $periode)
                ->first(['id_tagihan', 'nominal', 'diskon']);

            if ($bill) {
                $billId = (int) $bill->id_tagihan;
                $billTotal = max(0.0, (float) $bill->nominal - (float) $bill->diskon);
            } else {
                $billId = (int) DB::table('tagihan')->insertGetId([
                    'id_rombel' => $roster->id_rombel,
                    'id_jenis_biaya' => $sppFeeType->id_jenis_biaya,
                    'periode' => $periode,
                    'nominal' => $nominal,
                    'diskon' => $discountAmount,
                    'jatuh_tempo' => $dueDate,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $billTotal = $payableAmount;
            }

            if ($shouldPay && $billTotal > 0) {
                $alreadyAllocated = (float) DB::table('alokasi_pembayaran as ap')
                    ->join('pembayaran as p', 'p.id_pembayaran', '=', 'ap.id_pembayaran')
                    ->where('ap.id_tagihan', $billId)
                    ->whereIn('p.status', ['Terverifikasi', 'Menunggu Verifikasi'])
                    ->sum('ap.jumlah');

                $remaining = round($billTotal - $alreadyAllocated, 2);
                if ($remaining > 0) {
                    $paymentId = (int) DB::table('pembayaran')->insertGetId([
                        'tanggal_bayar' => $paidAt,
                        'metode' => $method,
                        'bukti_transfer' => null,
                        'status' => 'Terverifikasi',
                        'catatan' => 'Pembayaran SPP Bulanan '.date('F Y', strtotime($periode)),
                        'id_user_pencatat' => $adminUserId,
                        'id_user_verifikator' => $adminUserId,
                        'tanggal_verifikasi' => $paidAt,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('alokasi_pembayaran')->insert([
                        'id_pembayaran' => $paymentId,
                        'id_tagihan' => $billId,
                        'jumlah' => $remaining,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive demo seed migration
    }
};
