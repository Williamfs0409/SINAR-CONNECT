<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapor {{ $report->nama_lengkap }} ({{ $report->semester }} {{ $report->tahun_ajaran }}) — TK Najmah Rugayah Darus</title>
    <style>
        :root {
            --navy: #14365c;
            --navy-dark: #0d2540;
            --gold: #c69a2b;
            --slate-band: #4e6378;
            --soft-bg: #f6f9fc;
            --border: #c8d5e3;
            --ink: #1e293b;
            --muted: #526377;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px 48px;
            background: #e9eff6;
            color: var(--ink);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
            line-height: 1.5;
        }

        /* Toolbar cetak (disembunyikan saat print) */
        .print-toolbar {
            max-width: 210mm;
            margin: 0 auto 18px;
            padding: 12px 16px;
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 12px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 4px 16px rgba(15, 37, 64, 0.08);
        }
        .print-toolbar-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .print-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: var(--navy);
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .print-btn:hover { background: #f1f5f9; }
        .print-btn.is-active {
            background: #e2edf8;
            border-color: var(--navy);
            color: var(--navy-dark);
        }
        .print-btn-primary {
            background: var(--navy);
            border-color: var(--navy);
            color: #ffffff;
        }
        .print-btn-primary:hover { background: var(--navy-dark); }

        /* Lembar A4 */
        .a4-sheet {
            width: 210mm;
            min-height: 287mm;
            margin: 0 auto 20px;
            background: #ffffff;
            padding: 15mm 16mm;
            box-shadow: 0 8px 28px rgba(15, 37, 64, 0.12);
            border-radius: 4px;
            position: relative;
        }

        /* Halaman 1: Sampul & Identitas (Gambar III.9) */
        .cover-frame {
            border: 3px double var(--navy);
            padding: 14mm 12mm;
            min-height: 256mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbfd 100%);
        }
        .cover-header {
            text-align: center;
        }
        .cover-logo {
            width: 96px;
            height: 96px;
            object-fit: contain;
            margin: 0 auto 10px;
            display: block;
        }
        .cover-title {
            margin: 6px 0 2px;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: 0.05em;
            color: var(--navy-dark);
            text-transform: uppercase;
        }
        .cover-subtitle {
            margin: 0 0 14px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: var(--gold);
            text-transform: uppercase;
        }
        .cover-school-box {
            margin: 8px auto 16px;
            padding: 12px 18px;
            border-top: 2px solid var(--gold);
            border-bottom: 2px solid var(--gold);
            max-width: 150mm;
            text-align: center;
        }
        .cover-school-box h2 {
            margin: 0 0 4px;
            font-size: 16px;
            color: var(--navy-dark);
            letter-spacing: 0.04em;
        }
        .cover-school-box p {
            margin: 2px 0;
            font-size: 12px;
            color: var(--muted);
            font-weight: 600;
        }
        .cover-student-card {
            margin: 12px auto 16px;
            max-width: 145mm;
            border: 2px solid var(--navy);
            border-radius: 8px;
            padding: 12px 18px;
            text-align: center;
            background: #ffffff;
        }
        .cover-student-card small {
            display: block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: var(--muted);
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .cover-student-name {
            font-size: 18px;
            font-weight: 800;
            color: var(--navy-dark);
            text-transform: uppercase;
            margin: 0 0 4px;
        }
        .cover-student-meta {
            font-size: 12.5px;
            color: var(--navy);
            font-weight: 600;
        }
        .identity-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 12px;
        }
        .identity-table th, .identity-table td {
            padding: 5px 8px;
            border-bottom: 1px dashed #d7e1ec;
            vertical-align: top;
            text-align: left;
        }
        .identity-table th {
            width: 34%;
            color: var(--muted);
            font-weight: 600;
        }
        .identity-table td.colon {
            width: 12px;
            text-align: center;
            color: var(--muted);
        }
        .cover-footer {
            text-align: center;
            margin-top: 14px;
            padding-top: 10px;
            border-top: 1px solid var(--border);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: var(--navy-dark);
            text-transform: uppercase;
        }

        /* Kop Halaman Isi */
        .page-kop {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 8px;
            margin-bottom: 12px;
            border-bottom: 2.5px solid var(--navy);
        }
        .page-kop img {
            width: 52px;
            height: 52px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .page-kop-text h1 {
            margin: 0;
            font-size: 14.5px;
            color: var(--navy-dark);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .page-kop-text p {
            margin: 2px 0 0;
            font-size: 11px;
            color: var(--muted);
        }
        .mini-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 4px 18px;
            padding: 8px 12px;
            background: var(--soft-bg);
            border: 1px solid var(--border);
            border-radius: 6px;
            margin-bottom: 12px;
            font-size: 11.5px;
        }
        .mini-meta div strong { color: var(--navy-dark); }

        /* Narasi Kurikulum Merdeka (Gambar III.10 & Foto L.4) */
        .narasi-box {
            border: 1.5px solid #9cb0c5;
            border-radius: 6px;
            overflow: hidden;
            margin-bottom: 11px;
            break-inside: avoid;
        }
        .narasi-head {
            background: var(--slate-band);
            color: #ffffff;
            text-align: center;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.05em;
            padding: 5px 10px;
            text-transform: uppercase;
        }
        .narasi-body {
            padding: 9px 12px;
            font-size: 12px;
            text-align: justify;
            min-height: 48px;
            white-space: pre-line;
            background: #ffffff;
        }
        .refleksi-lines {
            min-height: 58px;
            background-image: repeating-linear-gradient(to bottom, transparent, transparent 22px, #e2e8f0 22px, #e2e8f0 23px);
        }

        /* Tabel Kehadiran (Foto L.4 kanan) */
        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0 18px;
            font-size: 12px;
            break-inside: avoid;
        }
        .attendance-table th, .attendance-table td {
            border: 1.5px solid #7f94aa;
            padding: 6px 10px;
            text-align: center;
        }
        .attendance-table thead tr:first-child th {
            background: var(--slate-band);
            color: #ffffff;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }
        .attendance-table thead tr:nth-child(2) th {
            background: #edf2f7;
            color: var(--navy-dark);
            font-weight: 700;
        }

        /* Tanda tangan (Foto L.4 kanan) */
        .signature-block {
            margin-top: 16px;
            break-inside: avoid;
            font-size: 12px;
        }
        .signature-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
            text-align: center;
            margin-bottom: 18px;
        }
        .signature-center {
            text-align: center;
        }
        .signature-space {
            height: 54px;
        }
        .signature-name {
            font-weight: 700;
            text-decoration: underline;
            color: var(--navy-dark);
        }

        /* Portofolio (Gambar III.11) */
        .portfolio-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .portfolio-card {
            border: 1.5px solid var(--border);
            border-radius: 8px;
            overflow: hidden;
            break-inside: avoid;
            background: #ffffff;
        }
        .portfolio-card img {
            width: 100%;
            height: 175px;
            object-fit: cover;
            object-position: center;
            display: block;
            border-bottom: 1px solid var(--border);
        }
        .portfolio-card-body {
            padding: 8px 10px;
            font-size: 11.5px;
        }
        .portfolio-card-date {
            font-size: 10.5px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 4px;
        }

        /* Tabel Rapor Iqro' 2 Semester (Gambar III.11 & III.12) */
        .iqro-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
        }
        .iqro-table thead {
            display: table-header-group;
        }
        .iqro-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .iqro-table th, .iqro-table td {
            border: 1px solid #6b7d90;
            padding: 3.5px 5px;
        }
        .iqro-table thead th {
            background: #dce5ef;
            color: var(--navy-dark);
            font-weight: 700;
            text-align: center;
        }
        .iqro-table tr.category-row td {
            background: #eef3f8;
            font-weight: 700;
            color: var(--navy-dark);
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }
        .iqro-table td.num { width: 28px; text-align: center; }
        .iqro-table td.check {
            width: 30px;
            text-align: center;
            font-weight: 800;
            font-size: 12px;
            color: var(--navy-dark);
        }
        .iqro-legend {
            margin-top: 10px;
            padding: 7px 10px;
            background: var(--soft-bg);
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 10.5px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        @page {
            size: A4 portrait;
            margin: 10mm;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .print-toolbar { display: none !important; }
            .a4-sheet {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 4mm 6mm;
                box-shadow: none;
                border-radius: 0;
                page-break-after: always;
                break-after: page;
            }
            .a4-sheet:last-of-type {
                page-break-after: auto;
                break-after: auto;
            }
            .cover-frame {
                min-height: 266mm;
            }
            .narasi-head,
            .attendance-table thead th,
            .iqro-table thead th,
            .iqro-table tr.category-row td,
            .mini-meta {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    @php
        $showSampul = $sectionFilter === 'semua' || $sectionFilter === 'sampul';
        $showNarasi = $sectionFilter === 'semua' || $sectionFilter === 'narasi';
        $showPortofolio = $sectionFilter === 'semua' || $sectionFilter === 'portofolio';
        $showIqro = $sectionFilter === 'semua' || $sectionFilter === 'iqro';

        $ayah = $guardians->get('Ayah');
        $ibu = $guardians->get('Ibu');
        $wali = $guardians->get('Wali');
        $parentSigner = $ayah?->nama_lengkap ?? $ibu?->nama_lengkap ?? $wali?->nama_lengkap ?? '........................................';
        $formattedReportDate = $report->tanggal_rapor
            ? \Carbon\Carbon::parse($report->tanggal_rapor)->locale('id')->translatedFormat('d F Y')
            : now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y');
        $romanNumerals = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    @endphp

    <div class="print-toolbar">
        <div class="print-toolbar-tabs">
            <a class="print-btn {{ $sectionFilter === 'semua' ? 'is-active' : '' }}" href="{{ route('database.report.print', ['report' => $report->id_rapor, 'bagian' => 'semua']) }}">Semua Halaman</a>
            <a class="print-btn {{ $sectionFilter === 'sampul' ? 'is-active' : '' }}" href="{{ route('database.report.print', ['report' => $report->id_rapor, 'bagian' => 'sampul']) }}">Sampul &amp; Identitas</a>
            <a class="print-btn {{ $sectionFilter === 'narasi' ? 'is-active' : '' }}" href="{{ route('database.report.print', ['report' => $report->id_rapor, 'bagian' => 'narasi']) }}">Narasi &amp; Kehadiran</a>
            <a class="print-btn {{ $sectionFilter === 'portofolio' ? 'is-active' : '' }}" href="{{ route('database.report.print', ['report' => $report->id_rapor, 'bagian' => 'portofolio']) }}">Portofolio</a>
            <a class="print-btn {{ $sectionFilter === 'iqro' ? 'is-active' : '' }}" href="{{ route('database.report.print', ['report' => $report->id_rapor, 'bagian' => 'iqro']) }}">Rapor Iqro' (2 Smt)</a>
        </div>
        <div style="display: flex; gap: 8px;">
            <a class="print-btn" href="{{ route('dashboard.feature', ['section' => 'rapor']) }}">← Kembali</a>
            <button type="button" class="print-btn print-btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>

    {{-- HALAMAN 1: SAMPUL & IDENTITAS RAPOR PAUD (Gambar III.9) --}}
    @if ($showSampul)
        <section class="a4-sheet">
            <div class="cover-frame">
                <div>
                    <div class="cover-header">
                        <img class="cover-logo" src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo TK Swasta Najmah Rugayah Darus">
                        <h1 class="cover-title">Laporan Capaian Perkembangan Anak</h1>
                        <p class="cover-subtitle">Pendidikan Anak Usia Dini (PAUD)</p>
                    </div>

                    <div class="cover-school-box">
                        <h2>TAMAN KANAK-KANAK NAJMAH RUGAYAH DARUS</h2>
                        <p>NPSN : 69797412 · NSS : 0020 7600 6039 · Akreditasi : A</p>
                        <p>Alamat : Jl. Kapten Muslim No. 51, Kelurahan Sei Sikambing C-II</p>
                        <p>Kecamatan Medan Helvetia, Kota Medan, Provinsi Sumatera Utara</p>
                    </div>

                    <div class="cover-student-card">
                        <small>Nama Peserta Didik</small>
                        <div class="cover-student-name">{{ $report->nama_lengkap }}</div>
                        <div class="cover-student-meta">
                            No. Induk : {{ $student->no_induk ?? '—' }}
                            @if (! empty($student?->nisn))
                                · NISN : {{ $student->nisn }}
                            @endif
                        </div>
                    </div>

                    <table class="identity-table">
                        <tbody>
                            <tr><th>Kelas / Kelompok</th><td class="colon">:</td><td>{{ $report->nama_kelas }} ({{ $report->kelompok }})</td></tr>
                            <tr><th>Semester / Tahun Ajaran</th><td class="colon">:</td><td>Semester {{ $report->semester }} · T.A. {{ $report->tahun_ajaran }}</td></tr>
                            <tr><th>Nama Panggilan</th><td class="colon">:</td><td>{{ $student->nama_panggilan ?? '—' }}</td></tr>
                            <tr><th>Tempat, Tanggal Lahir</th><td class="colon">:</td><td>{{ trim(($student->tempat_lahir ?? '—').(! empty($student?->tanggal_lahir) ? ', '.\Carbon\Carbon::parse($student->tanggal_lahir)->locale('id')->translatedFormat('d F Y') : '')) }}</td></tr>
                            <tr><th>Jenis Kelamin</th><td class="colon">:</td><td>{{ $student->jenis_kelamin ?? '—' }}</td></tr>
                            <tr><th>Agama</th><td class="colon">:</td><td>{{ $student->agama ?? 'Islam' }}</td></tr>
                            <tr><th>Pertumbuhan Fisik</th><td class="colon">:</td><td>Tinggi Badan: {{ $report->tinggi_badan ? $report->tinggi_badan.' cm' : '—' }} · Berat Badan: {{ $report->berat_badan ? $report->berat_badan.' kg' : '—' }}</td></tr>
                            <tr><th>Nama Ayah / Ibu</th><td class="colon">:</td><td>{{ trim(($ayah->nama_lengkap ?? '—').' / '.($ibu->nama_lengkap ?? '—')) }}</td></tr>
                            <tr><th>Alamat</th><td class="colon">:</td><td>{{ $student->alamat_domisili ?? $family->alamat ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="cover-footer">
                    Kementerian Pendidikan, Kebudayaan, Riset, dan Teknologi Republik Indonesia
                </div>
            </div>
        </section>
    @endif

    {{-- HALAMAN 2: NARASI KURIKULUM MERDEKA, P5, REFLEKSI, KEHADIRAN & PENGESAHAN (Gambar III.10 & Foto L.4) --}}
    @if ($showNarasi)
        <section class="a4-sheet">
            <header class="page-kop">
                <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo Sekolah">
                <div class="page-kop-text">
                    <h1>Laporan Hasil Belajar Kurikulum Merdeka PAUD</h1>
                    <p>TK Swasta Najmah Rugayah Darus · Jl. Kapten Muslim No. 51, Medan Helvetia · NPSN 69797412</p>
                </div>
            </header>

            <div class="mini-meta">
                <div><strong>Nama Peserta Didik:</strong> {{ $report->nama_lengkap }}</div>
                <div><strong>Kelas / Kelompok:</strong> {{ $report->nama_kelas }} ({{ $report->kelompok }})</div>
                <div><strong>No. Induk / NISN:</strong> {{ $student->no_induk ?? '—' }}{{ ! empty($student?->nisn) ? ' / '.$student->nisn : '' }}</div>
                <div><strong>Semester / T.A.:</strong> {{ $report->semester }} / {{ $report->tahun_ajaran }}</div>
                <div><strong>Tinggi / Berat Badan:</strong> {{ $report->tinggi_badan ? $report->tinggi_badan.' cm' : '—' }} / {{ $report->berat_badan ? $report->berat_badan.' kg' : '—' }}</div>
                <div><strong>Status Rapor:</strong> {{ $report->status }}</div>
            </div>

            <div class="narasi-box">
                <div class="narasi-head">1. Nilai Agama dan Budi Pekerti</div>
                <div class="narasi-body">{{ $report->narasi_agama_budi_pekerti ?: 'Belum diisi.' }}</div>
            </div>

            <div class="narasi-box">
                <div class="narasi-head">2. Jati Diri</div>
                <div class="narasi-body">{{ $report->narasi_jati_diri ?: 'Belum diisi.' }}</div>
            </div>

            <div class="narasi-box">
                <div class="narasi-head">3. Dasar-Dasar Literasi, Matematika, Sains, Teknologi, Rekayasa, dan Seni (STEAM)</div>
                <div class="narasi-body">{{ $report->narasi_literasi_steam ?: 'Belum diisi.' }}</div>
            </div>

            <div class="narasi-box">
                <div class="narasi-head">4. Profil Penguat Projek Pelajar Pancasila (P5)</div>
                <div class="narasi-body">{{ $report->narasi_p5 ?: 'Belum diisi.' }}</div>
            </div>

            <div class="narasi-box">
                <div class="narasi-head">Refleksi Orang Tua</div>
                <div class="narasi-body {{ empty($report->refleksi_orang_tua) ? 'refleksi-lines' : '' }}">{{ $report->refleksi_orang_tua ?: '' }}</div>
            </div>

            <table class="attendance-table">
                <thead>
                    <tr><th colspan="3">Kehadiran</th></tr>
                    <tr>
                        <th>Sakit</th>
                        <th>Izin</th>
                        <th>Tanpa Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>{{ $report->sakit ?? 0 }}</strong> Hari</td>
                        <td><strong>{{ $report->izin ?? 0 }}</strong> Hari</td>
                        <td><strong>{{ $report->tanpa_keterangan ?? 0 }}</strong> Hari</td>
                    </tr>
                </tbody>
            </table>

            <div class="signature-block">
                <div class="signature-row">
                    <div>
                        <div>Orang Tua Peserta Didik</div>
                        <div class="signature-space"></div>
                        <div class="signature-name">({{ $parentSigner }})</div>
                    </div>
                    <div>
                        <div>Medan, {{ $formattedReportDate }}</div>
                        <div>Guru Kelas {{ $report->nama_kelas }}</div>
                        <div class="signature-space"></div>
                        <div class="signature-name">({{ $report->guru_kelas ?? 'Wali Kelas' }})</div>
                    </div>
                </div>
                <div class="signature-center">
                    <div>Mengetahui,</div>
                    <div>Kepala TK Swasta Najmah Rugayah Darus</div>
                    <div class="signature-space"></div>
                    <div class="signature-name">({{ $principalName }})</div>
                </div>
            </div>
        </section>
    @endif

    {{-- HALAMAN 3: PORTOFOLIO PERKEMBANGAN BULANAN (Gambar III.11 & Foto L.4) --}}
    @if ($showPortofolio)
        <section class="a4-sheet">
            <header class="page-kop">
                <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo Sekolah">
                <div class="page-kop-text">
                    <h1>Portofolio Bukti Autentik Perkembangan Anak</h1>
                    <p>TK Swasta Najmah Rugayah Darus · {{ $report->nama_lengkap }} · {{ $report->nama_kelas }} ({{ $report->tahun_ajaran }})</p>
                </div>
            </header>

            @if ($portfolios->isEmpty())
                <p style="padding: 20px; text-align: center; border: 1px dashed var(--border); border-radius: 8px; color: var(--muted);">
                    Belum ada dokumentasi portofolio bulanan yang tercatat untuk siswa ini pada rombel aktif.
                </p>
            @else
                <div class="portfolio-grid">
                    @foreach ($portfolios as $portfolio)
                        <article class="portfolio-card">
                            @if (! empty($portfolio->foto))
                                <img src="{{ route('database.portfolio.photo', ['portfolio' => $portfolio->id_portofolio]) }}" alt="Portofolio {{ $report->nama_lengkap }}">
                            @endif
                            <div class="portfolio-card-body">
                                <div class="portfolio-card-date">{{ \Carbon\Carbon::parse($portfolio->tanggal)->locale('id')->translatedFormat('d F Y') }}</div>
                                <div>{{ $portfolio->narasi }}</div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    {{-- HALAMAN 4: LEMBAR RAPOR IQRO' DUA SEMESTER (Gambar III.11 & Gambar III.12) --}}
    @if ($showIqro)
        <section class="a4-sheet">
            <header class="page-kop">
                <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo Sekolah">
                <div class="page-kop-text">
                    <h1>Rapor Iqro' TK Swasta Najmah Rugayah Darus</h1>
                    <p>Laporan Capaian Hafalan &amp; Materi Keislaman Dua Semester (Skala BB, MB, BSH, BSB)</p>
                </div>
            </header>

            <div class="mini-meta">
                <div><strong>Nama:</strong> {{ $report->nama_lengkap }}</div>
                <div><strong>Kelas / Kelompok:</strong> {{ $report->nama_kelas }} ({{ $report->kelompok }})</div>
                <div><strong>No. Induk:</strong> {{ $student->no_induk ?? '—' }}</div>
                <div><strong>Tahun Ajaran:</strong> {{ $report->tahun_ajaran }}</div>
            </div>

            <table class="iqro-table">
                <thead>
                    <tr>
                        <th colspan="2">PERKEMBANGAN LAPORAN IQRO'</th>
                        <th colspan="4">PENILAIAN SEMESTER I</th>
                        <th colspan="4">PENILAIAN SEMESTER II</th>
                    </tr>
                    <tr>
                        <th style="width: 28px;">No</th>
                        <th>INDIKATOR</th>
                        <th>BB</th>
                        <th>MB</th>
                        <th>BSH</th>
                        <th>BSB</th>
                        <th>BB</th>
                        <th>MB</th>
                        <th>BSH</th>
                        <th>BSB</th>
                    </tr>
                </thead>
                <tbody>
                    @php $catIndex = 0; @endphp
                    @forelse ($iqroByCategory as $category => $items)
                        <tr class="category-row">
                            <td class="num">{{ $romanNumerals[$catIndex] ?? ($catIndex + 1) }}</td>
                            <td colspan="9">{{ $category }}</td>
                        </tr>
                        @foreach ($items as $itemIdx => $item)
                            <tr>
                                <td class="num">{{ $itemIdx + 1 }}</td>
                                <td>{{ $item->indikator }}</td>
                                @foreach (['BB', 'MB', 'BSH', 'BSB'] as $scale)
                                    <td class="check">{{ ($item->semester_1 ?? null) === $scale ? '✓' : '' }}</td>
                                @endforeach
                                @foreach (['BB', 'MB', 'BSH', 'BSB'] as $scale)
                                    <td class="check">{{ ($item->semester_2 ?? null) === $scale ? '✓' : '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @php $catIndex++; @endphp
                    @empty
                        <tr>
                            <td colspan="10" style="text-align: center; padding: 14px; color: var(--muted);">Belum ada indikator penilaian Iqro' untuk kelompok kelas ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div class="iqro-legend">
                <span><strong>Keterangan Skala:</strong></span>
                <span><strong>BB</strong> = Belum Berkembang</span>
                <span><strong>MB</strong> = Mulai Berkembang</span>
                <span><strong>BSH</strong> = Berkembang Sesuai Harapan</span>
                <span><strong>BSB</strong> = Berkembang Sangat Baik</span>
            </div>

            <div class="signature-block">
                <div class="signature-row">
                    <div>
                        <div>Mengetahui,</div>
                        <div>Kepala TK Swasta Najmah Rugayah Darus</div>
                        <div class="signature-space"></div>
                        <div class="signature-name">({{ $principalName }})</div>
                    </div>
                    <div>
                        <div>Medan, {{ $formattedReportDate }}</div>
                        <div>Guru Pendamping Iqro'</div>
                        <div class="signature-space"></div>
                        <div class="signature-name">({{ $report->guru_iqro ?? $report->guru_kelas ?? 'Guru Iqro\'' }})</div>
                    </div>
                </div>
            </div>
        </section>
    @endif
</body>
</html>
