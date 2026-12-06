<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kartu Pembayaran SPP — {{ $student->nama_lengkap }} — TK Najmah Rugayah Darus</title>
    <style>
        @page { size: A5 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px;
            font-family: "Times New Roman", Georgia, serif;
            background: #eef2f7;
            color: #1e2430;
        }
        .toolbar {
            max-width: 148mm;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            background: #ffffff;
            border: 1px solid #d5e0ec;
            border-radius: 10px;
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 13px;
        }
        .toolbar-actions { display: flex; gap: 8px; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 8px;
            border: 1px solid #1f5c99;
            background: #1f5c99;
            color: #fff;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-secondary {
            background: #fff;
            color: #1f5c99;
        }
        .card-sheet {
            width: 148mm;
            min-height: 195mm;
            margin: 0 auto;
            padding: 12mm 11mm;
            background: #fce4ec;
            border: 2px solid #8c2d52;
            border-radius: 4px;
            box-shadow: 0 10px 28px rgba(30, 41, 59, 0.14);
            position: relative;
        }
        .card-header {
            display: grid;
            grid-template-columns: 58px 1fr;
            align-items: center;
            gap: 10px;
            padding-bottom: 8px;
            border-bottom: 2px solid #6b1d3d;
        }
        .card-header img {
            width: 56px;
            height: 56px;
            object-fit: contain;
        }
        .card-header-text {
            text-align: center;
        }
        .card-header-text .kicker {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.3px;
            color: #4a1228;
        }
        .card-header-text .org {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            line-height: 1.25;
            color: #3a0d1f;
        }
        .card-header-text .addr {
            font-size: 10.5px;
            color: #4a1228;
            margin-top: 2px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 8px;
            font-size: 12px;
        }
        .meta-table td {
            padding: 3px 2px;
            vertical-align: middle;
        }
        .meta-table td.label {
            width: 105px;
            font-weight: 700;
            color: #3a0d1f;
        }
        .meta-table td.colon {
            width: 12px;
            text-align: center;
        }
        .digit-boxes {
            display: inline-flex;
            gap: 2px;
        }
        .digit-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            border: 1px solid #6b1d3d;
            background: rgba(255, 255, 255, 0.72);
            font-family: "Courier New", monospace;
            font-size: 11px;
            font-weight: 700;
        }
        .spp-table {
            width: 100%;
            border-collapse: collapse;
            background: rgba(255, 255, 255, 0.55);
            font-size: 11.5px;
        }
        .spp-table th,
        .spp-table td {
            border: 1px solid #6b1d3d;
            padding: 4.5px 6px;
        }
        .spp-table th {
            background: rgba(140, 45, 82, 0.14);
            color: #3a0d1f;
            font-weight: 700;
            text-align: center;
        }
        .spp-table td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        .spp-table td.center {
            text-align: center;
        }
        .card-footer {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 10px;
            margin-top: 12px;
            font-size: 11px;
            align-items: start;
        }
        .note-box {
            line-height: 1.45;
            color: #3a0d1f;
        }
        .note-box strong {
            display: block;
            margin-bottom: 2px;
            text-decoration: underline;
        }
        .sign-box {
            text-align: center;
            color: #3a0d1f;
        }
        .sign-space {
            height: 44px;
        }
        .sign-name {
            font-weight: 700;
            text-decoration: underline;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .card-sheet {
                box-shadow: none;
                margin: 0 auto;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div><strong>Kartu Pembayaran SPP &amp; Iqro'</strong> — {{ $student->nama_lengkap }}</div>
        <div class="toolbar-actions">
            <button type="button" class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close()">Tutup</button>
        </div>
    </div>

    @php
        $noIndukDigits = str_split(str_pad(preg_replace('/\D+/', '', (string) ($student->no_induk ?? '')), 5, ' ', STR_PAD_LEFT));
        $noIndukDigits = array_slice($noIndukDigits, -5);
        $classLabel = $roster ? trim(($roster->kelompok ?? '').' '.$roster->nama_kelas) : '—';
        $yearLabel = $roster->tahun_ajaran ?? '2026-2027';
    @endphp

    <main class="card-sheet">
        <header class="card-header">
            <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo TK Najmah Rugayah Darus" onerror="this.style.visibility='hidden'">
            <div class="card-header-text">
                <div class="kicker">Kartu Uang Sekolah</div>
                <div class="org">YAYASAN PENDIDIKAN ISLAM<br>KELOMPOK BERMAIN / TK NAJMAH RUGAYAH DARUS</div>
                <div class="addr">Jl. Kapten Muslim No. 51 Medan · T.A. {{ $yearLabel }}</div>
            </div>
        </header>

        <table class="meta-table">
            <tr>
                <td class="label">Nama</td>
                <td class="colon">:</td>
                <td><strong>{{ $student->nama_lengkap }}</strong> ({{ $classLabel }})</td>
            </tr>
            <tr>
                <td class="label">Nama Orang Tua</td>
                <td class="colon">:</td>
                <td>{{ $parentNames }}</td>
            </tr>
            <tr>
                <td class="label">No. Urut / Induk</td>
                <td class="colon">:</td>
                <td>
                    <span class="digit-boxes">
                        @foreach ($noIndukDigits as $digit)
                            <span class="digit-box">{{ trim($digit) !== '' ? $digit : '' }}</span>
                        @endforeach
                    </span>
                    @if (!empty($student->no_induk))
                        <span style="margin-left: 6px; font-size: 11px;">({{ $student->no_induk }})</span>
                    @endif
                </td>
            </tr>
        </table>

        <table class="spp-table">
            <thead>
                <tr>
                    <th style="width: 78px;">Bulan</th>
                    <th style="width: 82px;">Tanggal Bayar</th>
                    <th style="width: 76px;">SPP (Rp)</th>
                    <th style="width: 68px;">IQRO' (Rp)</th>
                    <th>T. Tangan Penerima</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($monthlyRows as $row)
                    <tr>
                        <td><strong>{{ $row->bulan }}</strong></td>
                        <td class="center">{{ $row->tanggal_bayar ? date('d-m-Y', strtotime((string) $row->tanggal_bayar)) : '' }}</td>
                        <td class="num">{{ $row->spp !== null ? number_format((float) $row->spp, 0, ',', '.') : '' }}</td>
                        <td class="num">{{ $row->iqro !== null ? number_format((float) $row->iqro, 0, ',', '.') : '' }}</td>
                        <td class="center" style="font-size: 10.5px;">
                            @if ($row->penerima)
                                {{ $row->penerima }}{{ $row->status ? ' ('.$row->status.')' : '' }}
                            @elseif ($row->status === 'Belum Bayar')
                                <span style="color: #8a4a63; font-style: italic;">Belum bayar</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if (($otherPayments ?? collect())->isNotEmpty())
            <div style="margin-top: 10px;">
                <div style="font-size: 11px; font-weight: 700; color: #3a0d1f; margin-bottom: 4px; text-transform: uppercase;">
                    Pembayaran Kegiatan &amp; Pendaftaran Terverifikasi
                </div>
                <table class="spp-table">
                    <thead>
                        <tr>
                            <th style="width: 78px;">Tanggal</th>
                            <th>Jenis Biaya</th>
                            <th style="width: 82px;">Jumlah (Rp)</th>
                            <th>Penerima</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($otherPayments as $op)
                            <tr>
                                <td class="center">{{ $op->tanggal_bayar ? date('d-m-Y', strtotime((string) $op->tanggal_bayar)) : '—' }}</td>
                                <td>{{ $op->jenis_biaya }}{{ !empty($op->nama_kegiatan) ? ' — '.$op->nama_kegiatan : '' }}</td>
                                <td class="num">{{ number_format((float) $op->jumlah, 0, ',', '.') }}</td>
                                <td class="center" style="font-size: 10.5px;">{{ $op->verifikator ?: ($op->pencatat ?: 'Admin') }} (Lunas)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <footer class="card-footer">
            <div class="note-box">
                <strong>Catatan :</strong>
                Uang Sekolah selambat-lambatnya<br>
                Dibayar Tgl. 10 tiap bulan.<br>
                @if (! empty($paymentSettings))
                    Transfer: {{ $paymentSettings->bank_name }} {{ $paymentSettings->account_number }}<br>
                    a.n. {{ $paymentSettings->account_holder }}
                @else
                    Transfer: BSI 7276048637<br>
                    a.n. Sri Hariati
                @endif
            </div>
            <div class="sign-box">
                <div>Medan, {{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }}</div>
                <div>Kepala Sekolah,</div>
                <div class="sign-space"></div>
                <div class="sign-name">{{ $principalName }}</div>
            </div>
        </footer>
    </main>
</body>
</html>
