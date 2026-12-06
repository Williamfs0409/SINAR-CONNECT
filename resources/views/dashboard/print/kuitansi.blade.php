<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kuitansi {{ $receiptNumber }} — TK Najmah Rugayah Darus</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px;
            background: #e9eff6;
            color: #1e293b;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
        }
        .toolbar {
            max-width: 190mm;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            gap: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #14365c;
            font-weight: 600;
            font-size: 12.5px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary {
            background: #14365c;
            border-color: #14365c;
            color: #ffffff;
        }
        .receipt {
            max-width: 190mm;
            margin: 0 auto;
            background: #ffffff;
            border: 2px solid #14365c;
            border-radius: 8px;
            padding: 18px 22px;
            box-shadow: 0 8px 24px rgba(15, 37, 64, 0.1);
        }
        .receipt-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding-bottom: 12px;
            border-bottom: 2px solid #14365c;
            margin-bottom: 14px;
        }
        .receipt-school {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .receipt-school img {
            width: 58px;
            height: 58px;
            object-fit: contain;
        }
        .receipt-school h1 {
            margin: 0;
            font-size: 15px;
            color: #0d2540;
            text-transform: uppercase;
        }
        .receipt-school p {
            margin: 2px 0 0;
            font-size: 11px;
            color: #526377;
        }
        .receipt-meta {
            text-align: right;
            font-size: 12px;
        }
        .receipt-no {
            font-size: 14px;
            font-weight: 800;
            color: #14365c;
        }
        .receipt-rows {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .receipt-rows th, .receipt-rows td {
            padding: 6px 8px;
            border-bottom: 1px dashed #cbd5e1;
            text-align: left;
            vertical-align: top;
        }
        .receipt-rows th {
            width: 28%;
            color: #475569;
            font-weight: 600;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            font-size: 12px;
        }
        .items-table th, .items-table td {
            border: 1px solid #94a3b8;
            padding: 6px 10px;
        }
        .items-table th {
            background: #eef4fa;
            color: #0d2540;
            text-align: left;
        }
        .items-table td.amount, .items-table th.amount { text-align: right; }
        .receipt-footer {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-top: 12px;
        }
        .total-pill {
            padding: 10px 16px;
            border: 2px solid #14365c;
            border-radius: 6px;
            background: #f6f9fc;
            font-size: 15px;
            font-weight: 800;
            color: #0d2540;
        }
        .signer {
            text-align: center;
            min-width: 180px;
        }
        .signer-space { height: 48px; }
        .signer-name { font-weight: 700; text-decoration: underline; }

        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .receipt { box-shadow: none; }
            .items-table th, .total-pill {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a class="btn" href="{{ route('dashboard.feature', ['section' => 'pembayaran']) }}">← Kembali ke Pembayaran</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF Kuitansi</button>
    </div>

    <section class="receipt">
        <header class="receipt-head">
            <div class="receipt-school">
                <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo TK Najmah Rugayah Darus">
                <div>
                    <h1>TK Swasta Najmah Rugayah Darus</h1>
                    <p>Jl. Kapten Muslim No. 51, Medan Helvetia · Telp. (061) 8450533</p>
                    @php
                        $bankText = ! empty($paymentSettings)
                            ? trim(($paymentSettings->bank_name ?? '').' '.($paymentSettings->account_number ?? '').(! empty($paymentSettings->account_holder) ? ' a.n. '.$paymentSettings->account_holder : ''))
                            : 'BSI 7276048637 a.n. Sri Hariati';
                    @endphp
                    <p>NPSN: 69797412 · Akreditasi A · {{ $bankText }}</p>
                </div>
            </div>
            <div class="receipt-meta">
                <div><strong>KUITANSI PEMBAYARAN</strong></div>
                <div class="receipt-no">{{ $receiptNumber }}</div>
                <div>Status: <strong>{{ $payment->status ?? 'Terverifikasi' }}</strong></div>
            </div>
        </header>

        <table class="receipt-rows">
            <tbody>
                <tr><th>Telah terima dari</th><td><strong>{{ $studentNames }}</strong> ({{ $classNames }})</td></tr>
                <tr><th>Uang sejumlah</th><td><em>{{ $amountInWords }}</em></td></tr>
                <tr><th>Metode pembayaran</th><td>{{ $payment->metode ?? 'Tunai' }}</td></tr>
                <tr><th>Tanggal pembayaran</th><td>{{ ! empty($payment->tanggal_bayar) ? \Carbon\Carbon::parse($payment->tanggal_bayar)->locale('id')->translatedFormat('d F Y, H:i').' WIB' : '—' }}</td></tr>
                @if (! empty($payment->catatan))
                    <tr><th>Catatan</th><td>{{ $payment->catatan }}</td></tr>
                @endif
            </tbody>
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 36px;">No</th>
                    <th>Untuk Pembayaran</th>
                    <th>Periode / Keterangan</th>
                    <th class="amount" style="width: 140px;">Jumlah (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($allocations as $i => $alloc)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $alloc->jenis_biaya }}</td>
                        <td>{{ $alloc->nama_kegiatan ?: ($alloc->periode ? \Carbon\Carbon::parse($alloc->periode)->locale('id')->translatedFormat('F Y') : '—') }}</td>
                        <td class="amount">Rp {{ number_format((float) $alloc->jumlah, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="text-align: center;">Pembayaran sekolah</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="receipt-footer">
            <div class="total-pill">
                Terbilang: Rp {{ number_format($totalAmount, 0, ',', '.') }}
            </div>
            <div class="signer">
                <div>Medan, {{ ! empty($payment->tanggal_bayar) ? \Carbon\Carbon::parse($payment->tanggal_bayar)->locale('id')->translatedFormat('d F Y') : now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }}</div>
                <div>Penerima / Bendahara Sekolah</div>
                <div class="signer-space"></div>
                <div class="signer-name">( {{ $principalName ?? 'Sri Hariati, S.Pt., S.Pd.AUD' }} )</div>
            </div>
        </div>
    </section>
</body>
</html>
