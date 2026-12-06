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
            || ! Schema::hasTable('tagihan')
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

        $rombelIds = DB::table('rombel_siswa')
            ->where('id_siswa', $joao->id_siswa)
            ->pluck('id_rombel')
            ->all();

        if ($rombelIds === []) {
            return;
        }

        $adminUserId = DB::table('users')
            ->whereIn('role', ['admin', 'principal'])
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->value('id_user');

        $bills = DB::table('tagihan')
            ->whereIn('id_rombel', $rombelIds)
            ->orderBy('id_tagihan')
            ->get(['id_tagihan', 'periode', 'nominal', 'diskon']);

        $paidAt = now('Asia/Jakarta')->format('Y-m-d 09:30:00');

        foreach ($bills as $bill) {
            $billTotal = max(0.0, (float) $bill->nominal - (float) $bill->diskon);
            if ($billTotal <= 0) {
                continue;
            }

            $allocated = (float) DB::table('alokasi_pembayaran as ap')
                ->join('pembayaran as p', 'p.id_pembayaran', '=', 'ap.id_pembayaran')
                ->where('ap.id_tagihan', $bill->id_tagihan)
                ->whereIn('p.status', ['Terverifikasi', 'Menunggu Verifikasi'])
                ->sum('ap.jumlah');

            $remaining = round($billTotal - $allocated, 2);
            if ($remaining <= 0) {
                continue;
            }

            $paymentDate = $bill->periode
                ? date('Y-m-08 09:30:00', strtotime((string) $bill->periode))
                : $paidAt;
            if ($paymentDate > $paidAt) {
                $paymentDate = $paidAt;
            }

            $paymentId = (int) DB::table('pembayaran')->insertGetId([
                'tanggal_bayar' => $paymentDate,
                'metode' => 'Tunai',
                'bukti_transfer' => null,
                'status' => 'Terverifikasi',
                'catatan' => 'Pelunasan tagihan Joao',
                'id_user_pencatat' => $adminUserId,
                'id_user_verifikator' => $adminUserId,
                'tanggal_verifikasi' => $paymentDate,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('alokasi_pembayaran')->insert([
                'id_pembayaran' => $paymentId,
                'id_tagihan' => $bill->id_tagihan,
                'jumlah' => $remaining,
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive demo seed migration
    }
};
