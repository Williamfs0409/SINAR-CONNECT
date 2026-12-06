<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buku Tabungan Siswa — {{ $student->nama_lengkap }} — TK Najmah Rugayah Darus</title>
    <style>
        @page { size: A5 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px;
            font-family: "Times New Roman", Georgia, serif;
            background: #eef2f7;
            color: #162433;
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
        .book-sheet {
            width: 148mm;
            min-height: 198mm;
            margin: 0 auto;
            padding: 11mm 10mm;
            background: #ffffff;
            border: 1.5px solid #2b4c70;
            border-radius: 4px;
            box-shadow: 0 10px 28px rgba(30, 41, 59, 0.14);
        }
        .book-header {
            display: grid;
            grid-template-columns: 54px 1fr;
            align-items: center;
            gap: 10px;
            padding-bottom: 8px;
            border-bottom: 2px solid #2b4c70;
        }
        .book-header img {
            width: 52px;
            height: 52px;
            object-fit: contain;
        }
        .book-header-text {
            text-align: center;
        }
        .book-header-text .title {
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.6px;
            color: #16304c;
        }
        .book-header-text .school {
            font-size: 11.5px;
            font-weight: 700;
            color: #2b4c70;
            margin-top: 2px;
        }
        .book-header-text .addr {
            font-size: 10px;
            color: #4a6078;
        }
        .meta-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 4px 12px;
            margin: 10px 0 8px;
            padding: 7px 9px;
            background: #f4f8fc;
            border: 1px solid #d2e0ee;
            font-size: 11.5px;
        }
        .meta-grid div span {
            color: #4a6078;
        }
        .summary-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px;
            margin-bottom: 9px;
            font-family: system-ui, -apple-system, sans-serif;
        }
        .summary-box {
            padding: 6px 8px;
            border: 1px solid #cbd9e8;
            border-radius: 6px;
            background: #fbfdff;
            text-align: center;
        }
        .summary-box small {
            display: block;
            font-size: 9.5px;
            text-transform: uppercase;
            color: #5a7087;
            font-weight: 700;
        }
        .summary-box strong {
            font-size: 12px;
            color: #16304c;
        }
        .ledger-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        .ledger-table th,
        .ledger-table td {
            border: 1px solid #3c5a78;
            padding: 4.5px 6px;
        }
        .ledger-table thead th {
            background: #e9f1f9;
            color: #16304c;
            font-weight: 700;
            text-align: center;
        }
        .ledger-table td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        .ledger-table td.center {
            text-align: center;
        }
        .ledger-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 14px;
            font-size: 11px;
        }
        .sign-box {
            width: 190px;
            text-align: center;
        }
        .sign-space { height: 42px; }
        .sign-name { font-weight: 700; text-decoration: underline; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .book-sheet {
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
        <div><strong>Buku Tabungan Siswa</strong> — {{ $student->nama_lengkap }}</div>
        <div class="toolbar-actions">
            <button type="button" class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
            <button type="button" class="btn btn-secondary" onclick="window.close()">Tutup</button>
        </div>
    </div>

    @php
        $classLabel = $roster ? trim(($roster->kelompok ?? '').' '.$roster->nama_kelas) : '—';
        $yearLabel = $roster->tahun_ajaran ?? '2026-2027';
        $minRows = max(14, $ledgerRows->count());
    @endphp

    <main class="book-sheet">
        <header class="book-header">
            <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo TK Najmah Rugayah Darus" onerror="this.style.visibility='hidden'">
            <div class="book-header-text">
                <div class="title">BUKU TABUNGAN SISWA</div>
                <div class="school">TK SWASTA NAJMAH RUGAYAH DARUS MEDAN</div>
                <div class="addr">Jl. Kapten Muslim No. 51, Medan Helvetia · NPSN 69797412</div>
            </div>
        </header>

        <div class="meta-grid">
            <div><span>Nama Siswa:</span> <strong>{{ $student->nama_lengkap }}</strong></div>
            <div><span>No. Siswa:</span> <strong>{{ !empty($student->no_induk) ? $student->no_induk : '—' }}</strong></div>
            <div><span>Kelas / Kelompok:</span> <strong>{{ $classLabel }}</strong></div>
            <div><span>Tahun Ajaran:</span> <strong>{{ $yearLabel }}</strong></div>
        </div>

        <div class="summary-strip">
            <div class="summary-box">
                <small>Total Masuk</small>
                <strong>Rp {{ number_format((float) $totalIn, 0, ',', '.') }}</strong>
            </div>
            <div class="summary-box">
                <small>Total Keluar</small>
                <strong>Rp {{ number_format((float) $totalOut, 0, ',', '.') }}</strong>
            </div>
            <div class="summary-box">
                <small>Saldo Akhir</small>
                <strong>Rp {{ number_format((float) $finalBalance, 0, ',', '.') }}</strong>
            </div>
        </div>

        <table class="ledger-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 72px;">Tanggal</th>
                    <th colspan="2">Tabungan</th>
                    <th rowspan="2" style="width: 82px;">Jumlah Sisa (Rp.)</th>
                    <th rowspan="2">Paraf / Keterangan</th>
                </tr>
                <tr>
                    <th style="width: 74px;">Masuk (Rp.)</th>
                    <th style="width: 74px;">Keluar (Rp.)</th>
                </tr>
            </thead>
            <tbody>
                @for ($i = 0; $i < $minRows; $i++)
                    @php $tx = $ledgerRows->get($i); @endphp
                    <tr>
                        <td class="center">{{ $tx ? date('d-m-Y', strtotime((string) $tx->tanggal)) : '' }}</td>
                        <td class="num">{{ $tx && $tx->masuk !== null ? number_format((float) $tx->masuk, 0, ',', '.') : ($tx ? '-' : '') }}</td>
                        <td class="num">{{ $tx && $tx->keluar !== null ? number_format((float) $tx->keluar, 0, ',', '.') : ($tx ? '-' : '') }}</td>
                        <td class="num"><strong>{{ $tx ? number_format((float) $tx->sisa, 0, ',', '.') : '' }}</strong></td>
                        <td style="font-size: 10px;">
                            @if ($tx)
                                {{ $tx->pencatat }}{{ !empty($tx->keterangan) ? ' · '.$tx->keterangan : '' }}
                            @endif
                        </td>
                    </tr>
                @endfor
            </tbody>
        </table>

        <footer class="ledger-footer">
            <div class="sign-box">
                <div>Medan, {{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }}</div>
                <div>Pengelola Tabungan / Kepala Sekolah,</div>
                <div class="sign-space"></div>
                <div class="sign-name">{{ $principalName }}</div>
            </div>
        </footer>
    </main>
</body>
</html>
