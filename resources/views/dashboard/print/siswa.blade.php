<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Siswa {{ $student->nama_lengkap }} — TK Najmah Rugayah Darus</title>
    <style>
        :root {
            --navy: #14365c;
            --navy-dark: #0d2540;
            --border: #9fb3c8;
            --soft-bg: #f6f9fc;
            --ink: #1e293b;
            --muted: #526377;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px;
            background: #e9eff6;
            color: var(--ink);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
            line-height: 1.5;
        }
        .toolbar {
            max-width: 210mm;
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
            color: var(--navy);
            font-weight: 600;
            font-size: 12.5px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary {
            background: var(--navy);
            border-color: var(--navy);
            color: #ffffff;
        }
        .sheet {
            width: 210mm;
            min-height: 270mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 15mm 16mm;
            border-radius: 4px;
            box-shadow: 0 8px 24px rgba(15, 37, 64, 0.12);
        }
        .kop {
            display: flex;
            align-items: center;
            gap: 14px;
            padding-bottom: 10px;
            border-bottom: 3px double var(--navy);
            margin-bottom: 14px;
        }
        .kop img {
            width: 62px;
            height: 62px;
            object-fit: contain;
        }
        .kop h1 {
            margin: 0;
            font-size: 16px;
            color: var(--navy-dark);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .kop p {
            margin: 2px 0 0;
            font-size: 11.5px;
            color: var(--muted);
        }
        .doc-title {
            text-align: center;
            margin: 6px 0 14px;
        }
        .doc-title h2 {
            margin: 0;
            font-size: 15px;
            color: var(--navy-dark);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .doc-title p {
            margin: 2px 0 0;
            font-size: 12px;
            color: var(--muted);
            font-weight: 600;
        }
        .student-card {
            border: 1.5px solid var(--navy);
            border-radius: 8px;
            padding: 14px 16px;
            background: #ffffff;
        }
        .student-card-grid {
            display: grid;
            grid-template-columns: 1fr 34mm;
            gap: 14px;
            align-items: start;
        }
        .photo-frame {
            width: 32mm;
            height: 42mm;
            border: 1.5px dashed var(--navy);
            border-radius: 4px;
            background: var(--soft-bg);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: var(--muted);
            font-size: 11px;
            font-weight: 600;
            padding: 6px;
        }
        .bio-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }
        .bio-table th, .bio-table td {
            padding: 5.5px 6px;
            border-bottom: 1px dashed #d7e1ec;
            vertical-align: top;
            text-align: left;
        }
        .bio-table th {
            width: 38%;
            color: var(--muted);
            font-weight: 600;
        }
        .bio-table td.colon {
            width: 12px;
            text-align: center;
            color: var(--muted);
        }
        .section-divider {
            margin: 14px 0 6px;
            padding: 5px 10px;
            background: #eef4fa;
            border-left: 4px solid var(--navy);
            font-size: 12px;
            font-weight: 700;
            color: var(--navy-dark);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .signature-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
            margin-top: 28px;
            text-align: center;
            font-size: 12px;
        }
        .sig-space { height: 54px; }
        .sig-name { font-weight: 700; text-decoration: underline; color: var(--navy-dark); }

        @page { size: A4 portrait; margin: 10mm; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { width: auto; min-height: auto; padding: 4mm 6mm; box-shadow: none; }
            .section-divider, .photo-frame {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    @php
        $ayah = $guardians->get('Ayah');
        $ibu = $guardians->get('Ibu');
        $wali = $guardians->get('Wali');

        $maskId = function (?string $val, int $left, int $right): string {
            if (! $val) {
                return '—';
            }
            $len = strlen($val);
            if ($len <= ($left + $right)) {
                return $val;
            }
            return substr($val, 0, $left).str_repeat('*', $len - $left - $right).substr($val, -$right);
        };

        $displayNik = $hideSensitive ? '— (Dilindungi)' : ($maskSensitive ? $maskId($student->nik ?? null, 4, 4) : ($student->nik ?: '—'));
        $displayNisn = $hideSensitive ? '— (Dilindungi)' : ($maskSensitive ? $maskId($student->nisn ?? null, 3, 3) : ($student->nisn ?: '—'));
        $displayAddress = $hideSensitive ? '— (Dilindungi)' : ($student->alamat_domisili ?: ($family->alamat ?? '—'));
        $displayPhone = $hideSensitive ? '— (Dilindungi)' : ($contacts->isNotEmpty() ? $contacts->implode(' / ') : '—');
        $ttlSiswa = trim(($student->tempat_lahir ?: '—').(! empty($student->tanggal_lahir) ? ', '.\Carbon\Carbon::parse($student->tanggal_lahir)->locale('id')->translatedFormat('d F Y') : ''));
        $formatWaliTtl = fn ($w) => $w ? trim(($w->tempat_lahir ?: '').(! empty($w->tanggal_lahir) ? ', '.\Carbon\Carbon::parse($w->tanggal_lahir)->locale('id')->translatedFormat('d F Y') : ''), ', ') : '';
    @endphp

    <div class="toolbar">
        <a class="btn" href="{{ route('dashboard.feature', ['section' => 'siswa']) }}">← Kembali ke Data Siswa</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF Data Murid</button>
    </div>

    <section class="sheet">
        <header class="kop">
            <img src="{{ asset('images/sinar-school-logo.png') }}" alt="Logo TK Swasta Najmah Rugayah Darus">
            <div>
                <h1>TK Swasta Najmah Rugayah Darus Medan</h1>
                <p>Jl. Kapten Muslim No. 51, Kel. Sei Sikambing C-II, Kec. Medan Helvetia · Telp. (061) 8450533</p>
                <p>NPSN : 69797412 · NSS : 0020 7600 6039 · Akreditasi : A</p>
            </div>
        </header>

        <div class="doc-title">
            <h2>Data Induk Peserta Didik {{ $roster ? '— Kelas '.$roster->nama_kelas.' ('.$roster->kelompok.')' : '' }}</h2>
            <p>Tahun Ajaran {{ $roster->tahun_ajaran ?? '2026-2027' }}{{ $homeroomTeacher ? ' · Wali Kelas: '.$homeroomTeacher : '' }}</p>
        </div>

        <div class="student-card">
            <div class="student-card-grid">
                <div>
                    <div class="section-divider" style="margin-top: 0;">A. Biodata Peserta Didik</div>
                    <table class="bio-table">
                        <tbody>
                            <tr><th>Nama Lengkap</th><td class="colon">:</td><td><strong>{{ $student->nama_lengkap }}</strong></td></tr>
                            <tr><th>Nama Panggilan</th><td class="colon">:</td><td>{{ $student->nama_panggilan ?: '—' }}</td></tr>
                            <tr><th>No. Induk / NIS</th><td class="colon">:</td><td>{{ $student->no_induk ?: '—' }}</td></tr>
                            <tr><th>NIK</th><td class="colon">:</td><td>{{ $displayNik }}</td></tr>
                            <tr><th>NISN</th><td class="colon">:</td><td>{{ $displayNisn }}</td></tr>
                            <tr><th>Jenis Kelamin</th><td class="colon">:</td><td>{{ $student->jenis_kelamin ?: '—' }}</td></tr>
                            <tr><th>Tempat, Tanggal Lahir</th><td class="colon">:</td><td>{{ $ttlSiswa }}</td></tr>
                            <tr><th>Agama</th><td class="colon">:</td><td>{{ $student->agama ?: 'Islam' }}</td></tr>
                            <tr><th>Anak Ke</th><td class="colon">:</td><td>{{ $student->anak_ke ?: '—' }}</td></tr>
                            <tr><th>Alamat Anak Didik</th><td class="colon">:</td><td>{{ $displayAddress }}</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="photo-frame">
                    <span>Pas Foto</span>
                    <span>3 × 4 cm</span>
                </div>
            </div>

            <div class="section-divider">B. Data Orang Tua / Wali</div>
            <table class="bio-table">
                <tbody>
                    <tr>
                        <th>Nama Lengkap Ayah</th>
                        <td class="colon">:</td>
                        <td>{{ $ayah->nama_lengkap ?? '—' }}{{ $formatWaliTtl($ayah) ? ' ('.$formatWaliTtl($ayah).')' : '' }}</td>
                    </tr>
                    <tr>
                        <th>Nama Lengkap Ibu</th>
                        <td class="colon">:</td>
                        <td>{{ $ibu->nama_lengkap ?? '—' }}{{ $formatWaliTtl($ibu) ? ' ('.$formatWaliTtl($ibu).')' : '' }}</td>
                    </tr>
                    @if ($wali)
                        <tr>
                            <th>Nama Wali</th>
                            <td class="colon">:</td>
                            <td>{{ $wali->nama_lengkap }}</td>
                        </tr>
                    @endif
                    <tr>
                        <th>Pekerjaan Ayah / Ibu</th>
                        <td class="colon">:</td>
                        <td>{{ ($ayah->pekerjaan ?? '—').' / '.($ibu->pekerjaan ?? '—') }}</td>
                    </tr>
                    <tr>
                        <th>Pendidikan Ayah / Ibu</th>
                        <td class="colon">:</td>
                        <td>{{ ($ayah->pendidikan ?? '—').' / '.($ibu->pendidikan ?? '—') }}</td>
                    </tr>
                    <tr>
                        <th>No. HP Orang Tua</th>
                        <td class="colon">:</td>
                        <td>{{ $displayPhone }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="signature-row">
            <div>
                <div>Mengetahui,</div>
                <div>Kepala TK Swasta Najmah Rugayah Darus</div>
                <div class="sig-space"></div>
                <div class="sig-name">( {{ $principalName ?? 'Sri Hariati, S.Pt., S.Pd.AUD' }} )</div>
            </div>
            <div>
                <div>Medan, {{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }}</div>
                <div>Wali Kelas {{ $roster->nama_kelas ?? '' }}</div>
                <div class="sig-space"></div>
                <div class="sig-name">( {{ $homeroomTeacher ?: 'Wali Kelas' }} )</div>
            </div>
        </div>
    </section>
</body>
</html>
