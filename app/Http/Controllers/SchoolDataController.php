<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SchoolDataController extends Controller
{
    private const ROLE_MODULES = [
        'admin' => [
            'siswa', 'pendaftaran', 'guru', 'kelas', 'absensi', 'pembelajaran',
            'tugas', 'nilai', 'perkembangan', 'rapor', 'kegiatan', 'tagihan', 'pembayaran',
            'tabungan', 'saldo-tabungan', 'tunggakan', 'rekap-pembayaran', 'rekap-pendaftar', 'tarif',
            'diskon-siswa', 'kapasitas-kelas', 'keluarga-tanpa-akun',
            'keluarga', 'pengguna', 'kesiapan', 'kualitas', 'duplikat-siswa', 'audit',
        ],
        'principal' => [
            'siswa', 'pendaftaran', 'guru', 'kelas', 'absensi', 'pembelajaran',
            'tugas', 'nilai', 'perkembangan', 'rapor', 'kegiatan', 'tagihan', 'pembayaran',
            'tabungan', 'saldo-tabungan', 'tunggakan', 'rekap-pembayaran', 'rekap-pendaftar', 'tarif',
            'diskon-siswa', 'kapasitas-kelas', 'keluarga-tanpa-akun',
            'keluarga', 'pengguna', 'kesiapan', 'kualitas', 'duplikat-siswa', 'audit',
        ],
        'teacher' => [
            'siswa', 'kelas', 'absensi', 'pembelajaran', 'tugas', 'nilai',
            'perkembangan', 'rapor', 'kegiatan',
        ],
        'parent' => [
            'siswa', 'pendaftaran', 'absensi', 'tugas', 'nilai', 'rapor', 'kegiatan', 'tagihan',
            'pembayaran', 'tabungan', 'saldo-tabungan', 'tunggakan', 'perkembangan',
        ],
    ];

    private const MODULE_GROUPS = [
        'data' => [
            'title' => 'Data Sekolah',
            'role_titles' => ['teacher' => 'Kelas & Siswa', 'parent' => 'Anak Saya'],
            'modules' => ['siswa', 'guru', 'kelas', 'kapasitas-kelas', 'keluarga', 'pengguna'],
        ],
        'admissions' => [
            'title' => 'Penerimaan Siswa',
            'modules' => ['pendaftaran'],
        ],
        'academic' => [
            'title' => 'Akademik',
            'role_titles' => ['parent' => 'Belajar & Perkembangan'],
            'modules' => ['absensi', 'pembelajaran', 'tugas', 'nilai', 'perkembangan', 'rapor'],
        ],
        'activities' => [
            'title' => 'Kegiatan',
            'modules' => ['kegiatan'],
        ],
        'finance' => [
            'title' => 'Keuangan',
            'role_titles' => ['parent' => 'Keuangan Anak'],
            'modules' => [
                'tagihan', 'pembayaran', 'tabungan', 'saldo-tabungan', 'tunggakan',
                'rekap-pembayaran', 'tarif', 'diskon-siswa',
            ],
        ],
        'reports' => [
            'title' => 'Laporan & Pengawasan',
            'modules' => ['rekap-pendaftar', 'kesiapan', 'kualitas', 'duplikat-siswa', 'audit'],
        ],
    ];

    private const MODULES = [
        'siswa' => [
            'title' => 'Data Siswa',
            'description' => 'Data siswa yang sudah disamarkan sesuai view perlindungan database.',
            'view' => 'v_siswa_terlindungi',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'nama_kelas' => 'Kelas',
                'kelompok' => 'Kelompok',
                'tahun_ajaran' => 'Tahun ajaran',
                'nik_samar' => 'NIK',
                'nisn_samar' => 'NISN',
            ],
            'key' => 'id_siswa',
            'scope' => 'student',
            'order' => 'nama_lengkap',
        ],
        'pendaftaran' => [
            'title' => 'Pendaftaran',
            'description' => 'Status pendaftaran dan kelengkapan dokumen.',
            'view' => 'v_pendaftaran_detail',
            'key' => 'id_pendaftaran',
            'columns' => [
                'no_pendaftaran' => 'Nomor pendaftaran',
                'nama_lengkap' => 'Nama siswa',
                'kelompok_tujuan' => 'Kelompok tujuan',
                'tahun_ajaran' => 'Tahun ajaran',
                'status' => 'Status',
                'tanggal_daftar' => 'Tanggal daftar',
                'dokumen_valid' => 'Dokumen valid',
                'dokumen_diunggah' => 'Dokumen diunggah',
            ],
            'scope' => 'student',
            'order' => 'tanggal_daftar',
            'direction' => 'desc',
        ],
        'perkembangan' => [
            'title' => 'Perkembangan Siswa',
            'description' => 'Portofolio foto dan catatan perkembangan yang dibuat guru.',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'nama_kelas' => 'Kelas',
                'tanggal' => 'Tanggal',
                'narasi' => 'Catatan perkembangan',
                'foto' => 'Dokumentasi',
            ],
        ],
        'guru' => [
            'title' => 'Data Guru',
            'description' => 'Data kepegawaian, kelompok TK, dan kelas yang diampu.',
            'view' => 'v_guru_lengkap',
            'key' => 'id_guru',
            'columns' => [
                'nama_dengan_gelar' => 'Nama guru',
                'jabatan' => 'Jabatan',
                'status' => 'Status',
                'kelompok_diampu' => 'Kelompok (TK)',
                'kelas_diampu' => 'Kelas & peran',
                'email' => 'Email',
            ],
            'scope' => 'all',
            'order' => 'nama_lengkap',
        ],
        'absensi' => [
            'title' => 'Kehadiran',
            'description' => 'Rekap kehadiran per siswa dan bulan.',
            'view' => 'v_rekap_kehadiran_bulanan',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'nama_kelas' => 'Kelas',
                'tahun' => 'Tahun',
                'bulan' => 'Bulan',
                'hadir' => 'Hadir',
                'izin' => 'Izin',
                'sakit' => 'Sakit',
                'alfa' => 'Alfa',
                'persen_hadir' => 'Kehadiran (%)',
            ],
            'scope' => 'student',
            'teacher_scope' => 'class',
            'order' => 'tahun',
            'direction' => 'desc',
        ],
        'tugas' => [
            'title' => 'Tugas',
            'description' => 'Tugas kelas dan rekap pengumpulan.',
            'view' => 'v_status_pengumpulan_tugas',
            'key' => 'id_tugas',
            'columns' => [
                'judul' => 'Tugas',
                'nama_kelas' => 'Kelas',
                'tenggat' => 'Tenggat',
                'total_siswa' => 'Jumlah siswa',
                'sudah_mengumpulkan' => 'Sudah mengumpulkan',
                'terlambat' => 'Terlambat',
                'sudah_dinilai' => 'Sudah dinilai',
            ],
            'scope' => 'class',
            'order' => 'tenggat',
        ],
        'rapor' => [
            'title' => 'Rapor',
            'description' => 'Status rapor dan ringkasan kehadiran semester.',
            'view' => 'v_rapor_lengkap',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'no_induk' => 'No. siswa',
                'nama_kelas' => 'Kelas',
                'tahun_ajaran' => 'Tahun ajaran',
                'semester' => 'Semester',
                'status' => 'Status rapor',
                'tanggal_rapor' => 'Tanggal rapor',
                'sakit' => 'Sakit',
                'izin' => 'Izin',
                'tanpa_keterangan' => 'Alfa',
            ],
            'scope' => 'student',
            'teacher_scope' => 'roster',
            'order' => 'tanggal_rapor',
            'direction' => 'desc',
        ],
        'tagihan' => [
            'title' => 'Tagihan',
            'description' => 'Tagihan, pembayaran terverifikasi, dan sisa tagihan.',
            'view' => 'v_tagihan_detail',
            'key' => 'id_tagihan',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'nama_kelas' => 'Kelas',
                'jenis_biaya' => 'Jenis biaya',
                'periode' => 'Periode',
                'total_tagihan' => 'Total tagihan',
                'dibayar' => 'Dibayar',
                'sisa' => 'Sisa',
                'jatuh_tempo' => 'Jatuh tempo',
                'status_bayar' => 'Status',
            ],
            'scope' => 'student',
            'order' => 'jatuh_tempo',
        ],
        'tabungan' => [
            'title' => 'Riwayat Tabungan',
            'description' => 'Setoran dan penarikan tabungan yang tercatat.',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'tanggal' => 'Tanggal transaksi',
                'jenis' => 'Jenis',
                'jumlah' => 'Jumlah',
                'metode' => 'Metode',
                'keterangan' => 'Keterangan',
            ],
            'scope' => 'student',
            'order' => 'tanggal',
            'direction' => 'desc',
        ],
        'saldo-tabungan' => [
            'title' => 'Saldo Tabungan',
            'description' => 'Ringkasan saldo dan jumlah transaksi tabungan siswa.',
            'view' => 'v_saldo_tabungan',
            'key' => 'id_siswa',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'jumlah_transaksi' => 'Jumlah transaksi',
                'saldo' => 'Saldo',
                'transaksi_terakhir' => 'Transaksi terakhir',
            ],
            'scope' => 'student',
            'order' => 'nama_lengkap',
        ],
        'tunggakan' => [
            'title' => 'Tunggakan',
            'description' => 'Tagihan yang belum lunas dan lama keterlambatannya.',
            'view' => 'v_tunggakan',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'nama_kelas' => 'Kelas',
                'rincian_tunggakan' => 'Rincian tunggakan',
                'jumlah_tagihan_menunggak' => 'Tagihan belum lunas',
                'total_tunggakan' => 'Total tunggakan',
                'jatuh_tempo_tertua' => 'Jatuh tempo tertua',
                'keterlambatan_terlama_hari' => 'Terlambat (hari)',
            ],
            'scope' => 'student',
            'order' => 'jatuh_tempo_tertua',
            'direction' => 'asc',
        ],
        'rekap-pembayaran' => [
            'title' => 'Rekap Pembayaran',
            'description' => 'Penerimaan pembayaran per bulan, jenis biaya, siswa, dan metode.',
            'view' => 'v_rekap_pembayaran_bulanan',
            'columns' => [
                'bulan' => 'Bulan',
                'jenis_biaya' => 'Jenis biaya',
                'daftar_siswa' => 'Nama siswa',
                'metode' => 'Metode',
                'jumlah_kuitansi' => 'Jumlah kuitansi',
                'total_diterima' => 'Total diterima',
            ],
            'scope' => 'all',
            'order' => 'bulan',
            'direction' => 'desc',
        ],
        'rekap-pendaftar' => [
            'title' => 'Rekap Pendaftar',
            'description' => 'Jumlah pendaftar berdasarkan tahun ajaran dan kelompok.',
            'view' => 'v_rekap_pendaftar',
            'columns' => [
                'tahun_ajaran' => 'Tahun ajaran',
                'kelompok' => 'Kelompok',
                'total_pendaftar' => 'Total pendaftar',
                'diajukan' => 'Diajukan',
                'diverifikasi' => 'Diverifikasi',
                'diterima' => 'Diterima',
                'ditolak' => 'Ditolak',
            ],
            'scope' => 'all',
            'order' => 'tahun_ajaran',
            'direction' => 'desc',
        ],
        'duplikat-siswa' => [
            'title' => 'Pemeriksaan Data Ganda',
            'description' => 'Kandidat data siswa ganda untuk ditinjau administrator.',
            'view' => 'v_kandidat_duplikat_siswa',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'tanggal_lahir' => 'Tanggal lahir',
                'jumlah' => 'Jumlah catatan',
                'daftar_id_siswa' => 'ID catatan terkait',
            ],
            'scope' => 'all',
            'order' => 'nama_lengkap',
        ],
        'audit' => [
            'title' => 'Riwayat Perubahan',
            'description' => 'Aktivitas perubahan data yang tercatat pada sistem.',
            'columns' => [
                'waktu' => 'Waktu',
                'tabel' => 'Bagian',
                'id_record' => 'ID data',
                'aksi' => 'Aktivitas',
                'app_user_id' => 'ID pengguna',
                'db_user' => 'Akun sistem',
            ],
            'scope' => 'all',
            'order' => 'waktu',
            'direction' => 'desc',
        ],
        'tarif' => [
            'title' => 'Tarif Biaya',
            'description' => 'Daftar tarif berdasarkan tahun ajaran, kelompok, dan jenis biaya.',
            'columns' => [
                'tahun_ajaran' => 'Tahun ajaran',
                'kelompok' => 'Kelompok',
                'nama' => 'Jenis biaya',
                'kategori' => 'Kategori',
                'nominal' => 'Nominal',
            ],
            'scope' => 'all',
            'order' => 'tahun_ajaran',
            'direction' => 'desc',
        ],
        'kesiapan' => [
            'title' => 'Kesiapan Data',
            'description' => 'Pemeriksaan kelengkapan data operasional sekolah.',
            'view' => 'v_kesiapan_data',
            'columns' => [
                'komponen' => 'Komponen',
                'terisi' => 'Terisi',
                'dibutuhkan' => 'Dibutuhkan',
                'status' => 'Status',
                'keterangan' => 'Keterangan',
            ],
            'scope' => 'all',
            'order' => 'komponen',
        ],
        'kualitas' => [
            'title' => 'Kualitas Data',
            'description' => 'Catatan kelengkapan data untuk tindak lanjut administrator.',
            'view' => 'v_kualitas_data',
            'columns' => [
                'entitas' => 'Data',
                'nama' => 'Nama',
                'masalah' => 'Catatan',
            ],
            'scope' => 'all',
            'order' => 'entitas',
        ],
        'diskon-siswa' => [
            'title' => 'Diskon Siswa',
            'description' => 'Daftar siswa aktif penerima potongan biaya SPP bulanan.',
            'view' => 'v_diskon_siswa',
            'key' => 'id_rombel',
            'columns' => [
                'nama_lengkap' => 'Nama siswa',
                'nama_kelas' => 'Kelas',
                'diskon' => 'Kategori diskon',
                'tipe' => 'Tipe',
                'nilai' => 'Besaran potongan',
            ],
            'scope' => 'all',
            'order' => 'nama_lengkap',
        ],
        'kapasitas-kelas' => [
            'title' => 'Kapasitas Kelas',
            'description' => 'Kapasitas ruang kelas, siswa aktif, dan sisa kursi per tahun ajaran.',
            'view' => 'v_kapasitas_kelas',
            'columns' => [
                'tahun_ajaran' => 'Tahun ajaran',
                'kelompok' => 'Kelompok',
                'nama_kelas' => 'Kelas',
                'kapasitas' => 'Kapasitas',
                'siswa_aktif' => 'Siswa aktif',
                'sisa_kursi' => 'Sisa kursi',
                'status' => 'Status kapasitas',
            ],
            'scope' => 'all',
            'order' => 'tahun_ajaran',
            'direction' => 'desc',
        ],
        'keluarga-tanpa-akun' => [
            'title' => 'Keluarga Tanpa Akun',
            'description' => 'Keluarga siswa aktif yang belum dihubungkan ke akun orang tua.',
            'view' => 'v_keluarga_tanpa_akun',
            'columns' => [
                'id_keluarga' => 'ID keluarga',
                'nama_ayah' => 'Ayah',
                'nama_ibu' => 'Ibu',
                'no_hp_utama' => 'Nomor HP utama',
                'anak_aktif' => 'Siswa aktif',
            ],
            'scope' => 'all',
            'order' => 'id_keluarga',
        ],
        'keluarga' => [
            'title' => 'Data Keluarga',
            'description' => 'Kontak keluarga dan wali siswa.',
            'view' => 'v_keluarga_lengkap',
            'columns' => [
                'id_keluarga' => 'ID keluarga',
                'jumlah_siswa' => 'Jumlah siswa',
                'daftar_anak' => 'Nama anak',
                'akun_orangtua' => 'Akun orang tua (Email)',
                'nama_ayah' => 'Ayah',
                'nama_ibu' => 'Ibu',
                'nama_wali' => 'Wali',
                'no_hp_utama' => 'Nomor kontak',
            ],
            'scope' => 'all',
            'order' => 'id_keluarga',
        ],
    ];

    public function globalSearch(Request $request): JsonResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(array_key_exists($role, self::ROLE_MODULES), 403);

        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['items' => []]);
        }

        $allowedModules = self::ROLE_MODULES[$role] ?? [];
        $scope = $this->scopeFor($user, $role);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';
        $items = [];

        if (in_array('siswa', $allowedModules, true) && Schema::hasTable('siswa')) {
            $students = DB::table('siswa as s')
                ->when(in_array($role, ['teacher', 'parent'], true), fn (Builder $q) => $q->whereIn('s.id_siswa', $scope['studentIds']))
                ->where(function (Builder $w) use ($like): void {
                    $w->where('s.nama_lengkap', 'like', $like)
                        ->orWhere('s.nama_panggilan', 'like', $like);
                    if (Schema::hasColumn('siswa', 'nik')) {
                        $w->orWhere('s.nik', 'like', $like)
                            ->orWhere('s.nisn', 'like', $like)
                            ->orWhere('s.no_induk', 'like', $like);
                    }
                })
                ->orderBy('s.nama_lengkap')
                ->limit(5)
                ->get(['s.nama_lengkap', 's.nama_panggilan', 's.jenis_kelamin']);

            foreach ($students as $student) {
                $items[] = [
                    'category' => 'Data Siswa',
                    'label' => $student->nama_lengkap,
                    'meta' => trim(($student->nama_panggilan ?: '').' · '.$student->jenis_kelamin, ' ·'),
                    'url' => route('dashboard.feature', ['section' => 'siswa', 'q' => $student->nama_lengkap]),
                ];
            }
        }

        if (in_array('guru', $allowedModules, true) && Schema::hasTable('guru')) {
            $teachers = DB::table('guru')
                ->where(function (Builder $w) use ($like): void {
                    $w->where('nama_lengkap', 'like', $like)
                        ->orWhere('nuptk', 'like', $like)
                        ->orWhere('jabatan', 'like', $like);
                })
                ->orderBy('nama_lengkap')
                ->limit(5)
                ->get(['nama_lengkap', 'jabatan']);

            foreach ($teachers as $teacher) {
                $items[] = [
                    'category' => 'Data Guru',
                    'label' => $teacher->nama_lengkap,
                    'meta' => $teacher->jabatan ?: 'Guru',
                    'url' => route('dashboard.feature', ['section' => 'guru', 'q' => $teacher->nama_lengkap]),
                ];
            }
        }

        if (in_array('kelas', $allowedModules, true) && Schema::hasTable('kelas')) {
            $classes = DB::table('kelas')
                ->when($role === 'teacher', fn (Builder $q) => $q->whereIn('id_kelas', $scope['classIds']))
                ->where(function (Builder $w) use ($like): void {
                    $w->where('nama_kelas', 'like', $like)
                        ->orWhere('kelompok', 'like', $like);
                })
                ->orderBy('nama_kelas')
                ->limit(4)
                ->get(['nama_kelas', 'kelompok']);

            foreach ($classes as $class) {
                $items[] = [
                    'category' => 'Data Kelas',
                    'label' => $class->nama_kelas,
                    'meta' => 'Kelompok '.$class->kelompok,
                    'url' => route('dashboard.feature', ['section' => 'kelas', 'q' => $class->nama_kelas]),
                ];
            }
        }

        if (in_array('keluarga', $allowedModules, true) && $this->hasTableOrView('v_keluarga_lengkap')) {
            $families = DB::table('v_keluarga_lengkap')
                ->where(function (Builder $w) use ($like): void {
                    $w->where('nama_ayah', 'like', $like)
                        ->orWhere('nama_ibu', 'like', $like)
                        ->orWhere('no_kk', 'like', $like)
                        ->orWhere('no_hp_utama', 'like', $like);
                })
                ->limit(5)
                ->get(['nama_ayah', 'nama_ibu', 'no_hp_utama']);

            foreach ($families as $family) {
                $label = trim(implode(' / ', array_filter([$family->nama_ayah, $family->nama_ibu]))) ?: 'Keluarga';
                $keyword = $family->nama_ayah ?: ($family->nama_ibu ?: ($family->no_hp_utama ?: $query));
                $items[] = [
                    'category' => 'Data Keluarga',
                    'label' => $label,
                    'meta' => $family->no_hp_utama ?: 'Kontak belum ada',
                    'url' => route('dashboard.feature', ['section' => 'keluarga', 'q' => $keyword]),
                ];
            }
        }

        if (in_array('pengguna', $allowedModules, true) && Schema::hasTable('users')) {
            $users = DB::table('users')
                ->where(function (Builder $w) use ($like): void {
                    $w->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('role', 'like', $like);
                })
                ->orderBy('name')
                ->limit(5)
                ->get(['name', 'email', 'role']);

            foreach ($users as $account) {
                $items[] = [
                    'category' => 'Pengguna',
                    'label' => $account->name,
                    'meta' => trim(($account->email ?: '').' · '.$account->role, ' ·'),
                    'url' => route('dashboard.feature', ['section' => 'pengguna', 'q' => $account->name]),
                ];
            }
        }

        if (in_array('pendaftaran', $allowedModules, true) && Schema::hasTable('pendaftaran')) {
            $registrations = DB::table('pendaftaran')
                ->when($role === 'parent', fn (Builder $q) => $q->where('id_keluarga', $scope['familyId'] ?? -1))
                ->where(function (Builder $w) use ($like): void {
                    $w->where('nama_calon', 'like', $like)
                        ->orWhere('no_pendaftaran', 'like', $like)
                        ->orWhere('status', 'like', $like);
                })
                ->orderByDesc('tanggal_daftar')
                ->limit(4)
                ->get(['nama_calon', 'no_pendaftaran', 'status']);

            foreach ($registrations as $registration) {
                $items[] = [
                    'category' => 'Pendaftaran',
                    'label' => $registration->nama_calon,
                    'meta' => trim(($registration->no_pendaftaran ?: '').' · '.$registration->status, ' ·'),
                    'url' => route('dashboard.feature', ['section' => 'pendaftaran', 'q' => $registration->nama_calon]),
                ];
            }
        }

        if (in_array('tagihan', $allowedModules, true) && $this->hasTableOrView('v_tagihan_detail')) {
            $invoices = DB::table('v_tagihan_detail')
                ->when($role === 'parent', fn (Builder $q) => $q->whereIn('id_siswa', $scope['studentIds']))
                ->where(function (Builder $w) use ($like): void {
                    $w->where('nama_lengkap', 'like', $like)
                        ->orWhere('jenis_biaya', 'like', $like)
                        ->orWhere('periode', 'like', $like);
                })
                ->limit(4)
                ->get(['nama_lengkap', 'jenis_biaya', 'periode', 'status_bayar']);

            foreach ($invoices as $invoice) {
                $items[] = [
                    'category' => 'Tagihan',
                    'label' => $invoice->nama_lengkap.' — '.$invoice->jenis_biaya,
                    'meta' => trim(($invoice->periode ?: '').' · '.$invoice->status_bayar, ' ·'),
                    'url' => route('dashboard.feature', ['section' => 'tagihan', 'q' => $invoice->nama_lengkap]),
                ];
            }
        }

        if (in_array('tugas', $allowedModules, true) && Schema::hasTable('tugas')) {
            $tasks = DB::table('tugas')
                ->when(in_array($role, ['teacher', 'parent'], true), fn (Builder $q) => $q->whereIn('id_kelas', $scope['classIds']))
                ->where(function (Builder $w) use ($like): void {
                    $w->where('judul', 'like', $like)
                        ->orWhere('kategori', 'like', $like);
                })
                ->orderByDesc('tenggat')
                ->limit(4)
                ->get(['judul', 'kategori', 'tenggat']);

            foreach ($tasks as $task) {
                $items[] = [
                    'category' => 'Tugas',
                    'label' => $task->judul,
                    'meta' => trim(($task->kategori ?: '').' · Tenggat '.$task->tenggat, ' ·'),
                    'url' => route('dashboard.feature', ['section' => 'tugas', 'q' => $task->judul]),
                ];
            }
        }

        if (in_array('kegiatan', $allowedModules, true) && Schema::hasTable('kegiatan')) {
            $activities = DB::table('kegiatan')
                ->where(function (Builder $w) use ($like): void {
                    $w->where('nama_kegiatan', 'like', $like)
                        ->orWhere('jenis', 'like', $like)
                        ->orWhere('lokasi', 'like', $like);
                })
                ->orderByDesc('tanggal')
                ->limit(4)
                ->get(['nama_kegiatan', 'jenis', 'tanggal']);

            foreach ($activities as $activity) {
                $items[] = [
                    'category' => 'Kegiatan',
                    'label' => $activity->nama_kegiatan,
                    'meta' => trim(($activity->jenis ?: '').' · '.$activity->tanggal, ' ·'),
                    'url' => route('dashboard.feature', ['section' => 'kegiatan', 'q' => $activity->nama_kegiatan]),
                ];
            }
        }

        return response()->json(['items' => array_slice($items, 0, 20)]);
    }

    public function parentProgressCharts(): JsonResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->role === 'parent', 403);

        $scope = $this->scopeFor($user, 'parent');

        return response()->json($this->parentProgressChartData($scope));
    }

    public function show(?string $section = null): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(array_key_exists($role, self::ROLE_MODULES), 403);
        $allowedModules = self::ROLE_MODULES[$role] ?? [];
        $section ??= 'ringkasan';
        abort_unless($section === 'ringkasan' || in_array($section, $allowedModules, true), 404);

        $scope = $this->scopeFor($user, $role);
        $module = $section === 'ringkasan' ? null : $this->moduleDefinition($section, $role);
        $records = $module ? $this->recordsFor($section, $module, $scope, $role, $user) : null;
        $messageCenterReady = Schema::hasTable('messages');
        $passwordResetAttentionCount = in_array($role, ['admin', 'principal'], true) && Schema::hasTable('password_reset_requests')
            ? DB::table('password_reset_requests')->whereIn('status', ['pending', 'approved'])->count()
            : 0;

        return view('dashboard.school-dashboard', [
            'section' => $section,
            'role' => $role,
            'roleName' => $this->roleName($role),
            'user' => $user,
            'modules' => $this->menuFor($allowedModules),
            'moduleGroups' => $this->moduleGroupsFor($allowedModules, $role),
            'module' => $module,
            'records' => $records,
            'actions' => $this->actionDataFor($section, $user, $role, $scope),
            'hasLinkedStudents' => $role !== 'parent' || $scope['studentIds'] !== [],
            'cards' => $section === 'ringkasan' ? $this->summaryFor($role, $scope, $user) : [],
            'messageCenterReady' => $messageCenterReady,
            'passwordResetAttentionCount' => $passwordResetAttentionCount,
            'unreadMessageCount' => $messageCenterReady ? Message::query()
                ->where('recipient_id', $user->getKey())
                ->whereNull('read_at')
                ->count() : 0,
            'recentUnreadMessages' => $messageCenterReady ? Message::query()
                ->with('sender:id_user,name')
                ->where('recipient_id', $user->getKey())
                ->whereNull('read_at')
                ->latest()
                ->limit(5)
                ->get() : collect(),
        ]);
    }

    public function printStudent(int $student): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(in_array($role, ['admin', 'principal', 'teacher', 'parent'], true), 403);
        $scope = $this->scopeFor($user, $role);

        if (in_array($role, ['teacher', 'parent'], true)) {
            abort_unless(in_array($student, $scope['studentIds'], true), 403);
        }

        $studentRow = DB::table('siswa')->where('id_siswa', $student)->first();
        abort_unless($studentRow !== null, 404);

        $family = (! empty($studentRow->id_keluarga) && Schema::hasTable('keluarga'))
            ? DB::table('keluarga')->where('id_keluarga', $studentRow->id_keluarga)->first()
            : null;
        $guardians = ($family && Schema::hasTable('wali'))
            ? DB::table('wali')->where('id_keluarga', $family->id_keluarga)->get()->keyBy('hubungan')
            : collect();
        $contacts = ($family && Schema::hasTable('kontak_keluarga'))
            ? DB::table('kontak_keluarga')->where('id_keluarga', $family->id_keluarga)->orderBy('urutan')->pluck('nomor')
            : collect();

        $roster = Schema::hasTable('rombel_siswa')
            ? DB::table('rombel_siswa as r')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                ->where('r.id_siswa', $student)
                ->orderByDesc(DB::raw("CASE WHEN r.status = 'Aktif' THEN 1 ELSE 0 END"))
                ->orderByDesc('ta.tahun_mulai')
                ->first(['r.id_rombel', 'k.id_kelas', 'k.nama_kelas', 'k.kelompok', 'ta.nama as tahun_ajaran'])
            : null;

        $homeroomTeacher = null;
        if ($roster && Schema::hasTable('guru_kelas') && Schema::hasTable('guru')) {
            $guru = DB::table('guru_kelas as gk')
                ->join('guru as g', 'g.id_guru', '=', 'gk.id_guru')
                ->where('gk.id_kelas', $roster->id_kelas)
                ->orderByRaw("CASE WHEN gk.peran = 'Wali Kelas' THEN 0 ELSE 1 END")
                ->first(['g.nama_lengkap', 'g.gelar_belakang']);
            if ($guru) {
                $homeroomTeacher = trim(($guru->nama_lengkap ?? '').(! empty($guru->gelar_belakang) ? ', '.$guru->gelar_belakang : ''));
            }
        }

        $hideSensitive = $role === 'teacher';
        $maskSensitive = $role === 'principal';

        return view('dashboard.print.siswa', [
            'student' => $studentRow,
            'family' => $family,
            'guardians' => $guardians,
            'contacts' => $contacts,
            'roster' => $roster,
            'homeroomTeacher' => $homeroomTeacher,
            'principalName' => $this->resolvePrincipalName(),
            'hideSensitive' => $hideSensitive,
            'maskSensitive' => $maskSensitive,
        ]);
    }

    public function printReport(Request $request, int $report): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(in_array($role, ['admin', 'principal', 'teacher', 'parent'], true), 403);
        $scope = $this->scopeFor($user, $role);

        $reportRow = DB::table('v_rapor_lengkap as vr')
            ->where('vr.id_rapor', $report)
            ->first();
        abort_unless($reportRow !== null, 404);

        if ($role === 'parent') {
            abort_unless(in_array((int) $reportRow->id_siswa, $scope['studentIds'], true), 403);
        } elseif ($role === 'teacher') {
            abort_unless(in_array((int) $reportRow->id_rombel, $scope['rosterIds'], true), 403);
        }

        $student = Schema::hasTable('siswa')
            ? DB::table('siswa')->where('id_siswa', $reportRow->id_siswa)->first()
            : null;
        $family = ($student && ! empty($student->id_keluarga) && Schema::hasTable('keluarga'))
            ? DB::table('keluarga')->where('id_keluarga', $student->id_keluarga)->first()
            : null;

        $guardians = collect();
        if ($family && Schema::hasTable('wali')) {
            $guardians = DB::table('wali')
                ->where('id_keluarga', $family->id_keluarga)
                ->get()
                ->keyBy('hubungan');
        }

        $iqroRows = $this->hasTableOrView('v_rapor_iqro')
            ? DB::table('v_rapor_iqro')
                ->where('id_rombel', $reportRow->id_rombel)
                ->orderBy('urutan')
                ->get()
            : collect();
        if ($iqroRows->isEmpty() && Schema::hasTable('indikator_iqro')) {
            $gradeMap = Schema::hasTable('nilai_iqro')
                ? DB::table('nilai_iqro')
                    ->where('id_rombel', $reportRow->id_rombel)
                    ->get(['id_indikator', 'semester', 'skala'])
                    ->groupBy('id_indikator')
                : collect();
            $iqroRows = DB::table('indikator_iqro')
                ->where('kelompok', $reportRow->kelompok)
                ->orderBy('urutan')
                ->get(['id_indikator', 'kategori', 'nama as indikator', 'urutan'])
                ->map(function ($ind) use ($gradeMap) {
                    $grades = $gradeMap->get($ind->id_indikator, collect());
                    $ind->semester_1 = $grades->firstWhere('semester', 'Ganjil')?->skala;
                    $ind->semester_2 = $grades->firstWhere('semester', 'Genap')?->skala;

                    return $ind;
                });
        }
        $iqroByCategory = $iqroRows->groupBy(fn ($row) => $row->kategori ?: 'Indikator Iqro\'');

        $portfolios = Schema::hasTable('portofolio')
            ? DB::table('portofolio')
                ->where('id_rombel', $reportRow->id_rombel)
                ->orderBy('tanggal')
                ->get()
            : collect();

        $principalName = $reportRow->kepala_sekolah ?? null;
        if (! $principalName && Schema::hasTable('guru')) {
            $kepsek = DB::table('guru')
                ->where('jabatan', 'Kepala Sekolah')
                ->when(Schema::hasColumn('guru', 'status'), fn ($q) => $q->where('status', 'Aktif'))
                ->first();
            if ($kepsek) {
                $principalName = trim(($kepsek->nama_lengkap ?? '').(! empty($kepsek->gelar_belakang) ? ', '.$kepsek->gelar_belakang : ''));
            }
        }

        $sectionFilter = (string) $request->query('bagian', 'semua');
        if (! in_array($sectionFilter, ['semua', 'sampul', 'narasi', 'portofolio', 'iqro'], true)) {
            $sectionFilter = 'semua';
        }

        return view('dashboard.print.rapor', [
            'report' => $reportRow,
            'student' => $student,
            'family' => $family,
            'guardians' => $guardians,
            'iqroByCategory' => $iqroByCategory,
            'portfolios' => $portfolios,
            'principalName' => $principalName ?: 'Sri Hariati, S.Pt., S.Pd.AUD',
            'sectionFilter' => $sectionFilter,
        ]);
    }

    public function printPayment(int $payment): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(in_array($role, ['admin', 'principal', 'parent'], true), 403);
        $scope = $this->scopeFor($user, $role);

        $paymentRow = $this->hasTableOrView('v_pembayaran_detail')
            ? DB::table('v_pembayaran_detail')->where('id_pembayaran', $payment)->first()
            : DB::table('pembayaran')->where('id_pembayaran', $payment)->first();
        abort_unless($paymentRow !== null, 404);

        $allocations = DB::table('alokasi_pembayaran as ap')
            ->join('tagihan as tg', 'tg.id_tagihan', '=', 'ap.id_tagihan')
            ->join('rombel_siswa as rs', 'rs.id_rombel', '=', 'tg.id_rombel')
            ->join('siswa as s', 's.id_siswa', '=', 'rs.id_siswa')
            ->join('kelas as k', 'k.id_kelas', '=', 'rs.id_kelas')
            ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tg.id_jenis_biaya')
            ->leftJoin('kegiatan as kg', 'kg.id_kegiatan', '=', 'tg.id_kegiatan')
            ->where('ap.id_pembayaran', $payment)
            ->select([
                'ap.jumlah',
                'tg.periode',
                'jb.nama as jenis_biaya',
                'kg.nama_kegiatan',
                's.id_siswa',
                's.nama_lengkap',
                'k.nama_kelas',
                'k.kelompok',
            ])
            ->get();

        if ($role === 'parent') {
            $studentIdsInPayment = $allocations->pluck('id_siswa')->map(fn ($id) => (int) $id)->all();
            $allowed = array_intersect($studentIdsInPayment, $scope['studentIds']);
            abort_unless($allowed !== [], 403);
        }

        $totalAmount = (float) ($paymentRow->total_bayar ?? $allocations->sum('jumlah'));
        $receiptNumber = $paymentRow->no_kuitansi
            ?? ('KWT-'.date('Y', strtotime((string) ($paymentRow->tanggal_bayar ?? 'now'))).'-'.str_pad((string) $payment, 5, '0', STR_PAD_LEFT));
        $studentNames = $allocations->pluck('nama_lengkap')->unique()->implode(', ');
        $classNames = $allocations->map(fn ($a) => trim(($a->kelompok ?? '').' '.$a->nama_kelas))->unique()->implode(', ');

        return view('dashboard.print.kuitansi', [
            'payment' => $paymentRow,
            'allocations' => $allocations,
            'receiptNumber' => $receiptNumber,
            'totalAmount' => $totalAmount,
            'amountInWords' => trim($this->terbilang((int) round($totalAmount))).' Rupiah',
            'studentNames' => $studentNames ?: '—',
            'classNames' => $classNames ?: '—',
            'principalName' => $this->resolvePrincipalName(),
            'paymentSettings' => $this->resolvePaymentSettings(),
        ]);
    }

    public function printSppCard(int $student): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(in_array($role, ['admin', 'principal', 'parent'], true), 403);
        $scope = $this->scopeFor($user, $role);

        if ($role === 'parent') {
            abort_unless(in_array($student, array_map('intval', $scope['studentIds']), true), 403);
        }

        $studentRow = DB::table('siswa')->where('id_siswa', $student)->first();
        abort_unless($studentRow !== null, 404);

        $roster = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('r.id_siswa', $student)
            ->orderByDesc('ta.is_aktif')
            ->orderByDesc('ta.tahun_mulai')
            ->first(['r.id_rombel', 'k.nama_kelas', 'k.kelompok', 'ta.nama as tahun_ajaran', 'ta.tahun_mulai']);

        $parentNames = '';
        if (! empty($studentRow->id_keluarga) && Schema::hasTable('wali')) {
            $parentNames = DB::table('wali')
                ->where('id_keluarga', $studentRow->id_keluarga)
                ->orderByRaw("CASE hubungan WHEN 'Ayah' THEN 1 WHEN 'Ibu' THEN 2 ELSE 3 END")
                ->pluck('nama_lengkap')
                ->filter()
                ->implode(' / ');
        }

        $principalName = 'Sri Hariati, S.Pt., S.Pd.AUD';
        if (Schema::hasTable('guru')) {
            $kepsek = DB::table('guru')
                ->where('jabatan', 'Kepala Sekolah')
                ->when(Schema::hasColumn('guru', 'status'), fn ($q) => $q->where('status', 'Aktif'))
                ->first();
            if ($kepsek) {
                $principalName = trim(($kepsek->nama_lengkap ?? '').(! empty($kepsek->gelar_belakang) ? ', '.$kepsek->gelar_belakang : ''));
            }
        }

        $monthsOrder = [
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
        ];

        $monthlyRows = [];
        foreach ($monthsOrder as $monthNum => $monthName) {
            $monthlyRows[$monthNum] = (object) [
                'bulan' => $monthName,
                'tanggal_bayar' => null,
                'spp' => null,
                'iqro' => null,
                'status' => null,
                'penerima' => null,
            ];
        }

        if ($roster !== null && Schema::hasTable('tagihan') && Schema::hasTable('jenis_biaya')) {
            $bills = DB::table('tagihan as tg')
                ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tg.id_jenis_biaya')
                ->where('tg.id_rombel', $roster->id_rombel)
                ->whereNotNull('tg.periode')
                ->where('jb.kategori', 'Bulanan')
                ->orderBy('tg.periode')
                ->get(['tg.id_tagihan', 'tg.periode', 'tg.total_tagihan', 'jb.nama as jenis_biaya']);

            $billIds = $bills->pluck('id_tagihan')->all();
            $allocsByBill = collect();
            if ($billIds !== [] && Schema::hasTable('alokasi_pembayaran') && Schema::hasTable('pembayaran')) {
                $allocsByBill = DB::table('alokasi_pembayaran as ap')
                    ->join('pembayaran as p', 'p.id_pembayaran', '=', 'ap.id_pembayaran')
                    ->leftJoin('users as u', 'u.id_user', '=', 'p.id_user_verifikator')
                    ->leftJoin('users as u2', 'u2.id_user', '=', 'p.id_user_pencatat')
                    ->whereIn('ap.id_tagihan', $billIds)
                    ->where('p.status', 'Terverifikasi')
                    ->orderByDesc('p.tanggal_bayar')
                    ->get([
                        'ap.id_tagihan',
                        'ap.jumlah',
                        'p.tanggal_bayar',
                        'u.name as verifikator',
                        'u2.name as pencatat',
                    ])
                    ->groupBy('id_tagihan');
            }

            foreach ($bills as $bill) {
                $monthNum = (int) date('n', strtotime((string) $bill->periode));
                if (! isset($monthlyRows[$monthNum])) {
                    continue;
                }
                $billAllocs = $allocsByBill->get($bill->id_tagihan, collect());
                $paid = (float) $billAllocs->sum('jumlah');
                $latestAlloc = $billAllocs->first();

                if ($paid > 0) {
                    $isIqro = stripos((string) $bill->jenis_biaya, 'iqro') !== false;
                    if ($isIqro) {
                        $monthlyRows[$monthNum]->iqro = ($monthlyRows[$monthNum]->iqro ?? 0) + $paid;
                    } else {
                        $monthlyRows[$monthNum]->spp = ($monthlyRows[$monthNum]->spp ?? 0) + $paid;
                    }
                    $monthlyRows[$monthNum]->tanggal_bayar = $latestAlloc?->tanggal_bayar;
                    $monthlyRows[$monthNum]->penerima = $latestAlloc?->verifikator ?: $latestAlloc?->pencatat ?: 'Admin';
                    $monthlyRows[$monthNum]->status = $paid >= (float) $bill->total_tagihan ? 'Lunas' : 'Sebagian';
                } elseif ($monthlyRows[$monthNum]->status === null) {
                    $monthlyRows[$monthNum]->status = 'Belum Bayar';
                }
            }
        }

        $otherPayments = collect();
        if ($roster !== null && Schema::hasTable('tagihan') && Schema::hasTable('jenis_biaya') && Schema::hasTable('alokasi_pembayaran') && Schema::hasTable('pembayaran')) {
            $otherPayments = DB::table('alokasi_pembayaran as ap')
                ->join('pembayaran as p', 'p.id_pembayaran', '=', 'ap.id_pembayaran')
                ->join('tagihan as tg', 'tg.id_tagihan', '=', 'ap.id_tagihan')
                ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tg.id_jenis_biaya')
                ->leftJoin('kegiatan as kg', 'kg.id_kegiatan', '=', 'tg.id_kegiatan')
                ->leftJoin('users as u', 'u.id_user', '=', 'p.id_user_verifikator')
                ->leftJoin('users as u2', 'u2.id_user', '=', 'p.id_user_pencatat')
                ->where('tg.id_rombel', $roster->id_rombel)
                ->where('jb.kategori', '<>', 'Bulanan')
                ->where('p.status', 'Terverifikasi')
                ->orderBy('p.tanggal_bayar')
                ->get([
                    'p.tanggal_bayar',
                    'jb.nama as jenis_biaya',
                    'kg.nama_kegiatan',
                    'ap.jumlah',
                    'u.name as verifikator',
                    'u2.name as pencatat',
                ]);
        }

        return view('dashboard.print.kartu-spp', [
            'student' => $studentRow,
            'roster' => $roster,
            'parentNames' => $parentNames ?: '—',
            'monthlyRows' => array_values($monthlyRows),
            'otherPayments' => $otherPayments,
            'principalName' => $principalName,
            'paymentSettings' => $this->resolvePaymentSettings(),
        ]);
    }

    public function printSavingsBook(int $student): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $role = $user->role;
        abort_unless(in_array($role, ['admin', 'principal', 'parent'], true), 403);
        $scope = $this->scopeFor($user, $role);

        if ($role === 'parent') {
            abort_unless(in_array($student, array_map('intval', $scope['studentIds']), true), 403);
        }

        $studentRow = DB::table('siswa')->where('id_siswa', $student)->first();
        abort_unless($studentRow !== null, 404);

        $roster = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('r.id_siswa', $student)
            ->orderByDesc('ta.is_aktif')
            ->orderByDesc('ta.tahun_mulai')
            ->first(['k.nama_kelas', 'k.kelompok', 'ta.nama as tahun_ajaran']);

        $rawTransactions = Schema::hasTable('transaksi_tabungan')
            ? DB::table('transaksi_tabungan as tt')
                ->leftJoin('users as u', 'u.id_user', '=', 'tt.id_user_pencatat')
                ->where('tt.id_siswa', $student)
                ->orderBy('tt.tanggal')
                ->orderBy('tt.id_transaksi')
                ->get([
                    'tt.id_transaksi',
                    'tt.tanggal',
                    'tt.jenis',
                    'tt.jumlah',
                    'tt.metode',
                    'tt.keterangan',
                    'u.name as pencatat',
                ])
            : collect();

        $runningBalance = 0.0;
        $totalIn = 0.0;
        $totalOut = 0.0;
        $ledgerRows = $rawTransactions->map(function ($tx) use (&$runningBalance, &$totalIn, &$totalOut): object {
            $amount = (float) $tx->jumlah;
            $isDeposit = $tx->jenis === 'Setor';
            if ($isDeposit) {
                $runningBalance += $amount;
                $totalIn += $amount;
            } else {
                $runningBalance -= $amount;
                $totalOut += $amount;
            }

            return (object) [
                'tanggal' => $tx->tanggal,
                'masuk' => $isDeposit ? $amount : null,
                'keluar' => ! $isDeposit ? $amount : null,
                'sisa' => $runningBalance,
                'metode' => $tx->metode,
                'keterangan' => $tx->keterangan,
                'pencatat' => $tx->pencatat ?: 'Petugas',
            ];
        });

        $principalName = 'Sri Hariati, S.Pt., S.Pd.AUD';
        if (Schema::hasTable('guru')) {
            $kepsek = DB::table('guru')
                ->where('jabatan', 'Kepala Sekolah')
                ->when(Schema::hasColumn('guru', 'status'), fn ($q) => $q->where('status', 'Aktif'))
                ->first();
            if ($kepsek) {
                $principalName = trim(($kepsek->nama_lengkap ?? '').(! empty($kepsek->gelar_belakang) ? ', '.$kepsek->gelar_belakang : ''));
            }
        }

        return view('dashboard.print.buku-tabungan', [
            'student' => $studentRow,
            'roster' => $roster,
            'ledgerRows' => $ledgerRows,
            'totalIn' => $totalIn,
            'totalOut' => $totalOut,
            'finalBalance' => $runningBalance,
            'principalName' => $principalName,
        ]);
    }

    private function terbilang(int $number): string
    {
        if ($number === 0) {
            return 'Nol';
        }
        $words = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        return match (true) {
            $number < 12 => $words[$number],
            $number < 20 => $this->terbilang($number - 10).' Belas',
            $number < 100 => trim($this->terbilang(intdiv($number, 10)).' Puluh '.$this->terbilang($number % 10)),
            $number < 200 => trim('Seratus '.$this->terbilang($number - 100)),
            $number < 1000 => trim($this->terbilang(intdiv($number, 100)).' Ratus '.$this->terbilang($number % 100)),
            $number < 2000 => trim('Seribu '.$this->terbilang($number - 1000)),
            $number < 1000000 => trim($this->terbilang(intdiv($number, 1000)).' Ribu '.$this->terbilang($number % 1000)),
            $number < 1000000000 => trim($this->terbilang(intdiv($number, 1000000)).' Juta '.$this->terbilang($number % 1000000)),
            default => number_format($number, 0, ',', '.'),
        };
    }

    private function actionDataFor(string $section, User $user, string $role, array $scope): array
    {
        $data = [];
        $classes = DB::table('kelas as k')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->select(['k.id_kelas', 'k.nama_kelas', 'k.kelompok', 'ta.nama as tahun_ajaran', 'ta.is_aktif as tahun_ajaran_aktif'])
            ->orderByDesc('ta.is_aktif')
            ->orderByDesc('ta.tahun_mulai')
            ->orderBy('k.kelompok')
            ->orderBy('k.nama_kelas');

        if ($role === 'teacher' && $section === 'kegiatan') {
            $classes->where('ta.is_aktif', true)
                ->where('k.nama_kelas', '<>', 'Belum Ditentukan');
        } elseif ($role === 'parent' || $role === 'teacher') {
            $classes->whereIn('k.id_kelas', $scope['classIds']);
        }
        $data['classes'] = $classes->get();

        if (in_array($role, ['teacher', 'parent', 'admin', 'principal'], true) && Schema::hasTable('rombel_siswa')) {
            $rosterSelect = [
                'r.id_rombel',
                'r.id_siswa',
                'r.id_kelas',
                's.nama_lengkap',
                'k.nama_kelas',
                'k.kelompok',
            ];
            if (Schema::hasColumn('siswa', 'no_induk')) {
                $rosterSelect[] = 's.no_induk';
            }
            $students = DB::table('rombel_siswa as r')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->where('r.status', 'Aktif')
                ->select($rosterSelect)
                ->orderBy('s.nama_lengkap');
            if ($role === 'teacher') {
                $students->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                    ->whereIn('r.id_kelas', $scope['classIds'])
                    ->where('ta.is_aktif', true);
            } elseif ($role === 'parent') {
                $students->whereIn('r.id_siswa', $scope['studentIds']);
            }
            $data['rosters'] = $students->get();
        }

        if ($section === 'absensi' && in_array($role, ['teacher', 'admin', 'principal'], true) && Schema::hasTable('rombel_siswa') && Schema::hasTable('absensi')) {
            $allAttendanceClasses = in_array($role, ['admin', 'principal'], true)
                ? $data['classes']->where('nama_kelas', '<>', 'Belum Ditentukan')->values()
                : $data['classes'];
            $academicYears = $allAttendanceClasses
                ->unique('tahun_ajaran')
                ->map(fn ($item) => (object) [
                    'tahun_ajaran' => $item->tahun_ajaran,
                    'tahun_ajaran_aktif' => (bool) ($item->tahun_ajaran_aktif ?? false),
                ])
                ->values();

            $selectedClassParam = request()->query('kelas');
            $selectedYearParam = request()->query('tahun_ajaran');

            if ($selectedYearParam !== null && $academicYears->contains('tahun_ajaran', $selectedYearParam)) {
                $selectedAcademicYear = $selectedYearParam;
            } elseif ($selectedClassParam !== null && $allAttendanceClasses->contains('id_kelas', (int) $selectedClassParam)) {
                $selectedAcademicYear = $allAttendanceClasses->firstWhere('id_kelas', (int) $selectedClassParam)->tahun_ajaran;
            } else {
                $selectedAcademicYear = $academicYears->first()->tahun_ajaran ?? null;
            }

            $attendanceClasses = $selectedAcademicYear !== null
                ? $allAttendanceClasses->where('tahun_ajaran', $selectedAcademicYear)->values()
                : $allAttendanceClasses;

            if ($selectedClassParam !== null) {
                abort_unless($allAttendanceClasses->contains('id_kelas', (int) $selectedClassParam), 403);
                $selectedClass = $attendanceClasses->contains('id_kelas', (int) $selectedClassParam)
                    ? (int) $selectedClassParam
                    : ($attendanceClasses->first()->id_kelas ?? null);
            } else {
                $selectedClass = $attendanceClasses->first()->id_kelas ?? null;
            }

            $date = request()->query('tanggal', now('Asia/Jakarta')->toDateString());
            $data['attendanceDate'] = $date;
            $data['selectedClass'] = $selectedClass;
            $data['selectedAcademicYear'] = $selectedAcademicYear;
            $data['attendanceAcademicYears'] = $academicYears;
            $data['attendanceClasses'] = $attendanceClasses;
            $data['attendanceRoster'] = $selectedClass
                ? DB::table('rombel_siswa as r')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->leftJoin('absensi as a', function ($join) use ($date): void {
                        $join->on('a.id_rombel', '=', 'r.id_rombel')->where('a.tanggal', '=', $date);
                    })
                    ->where('r.id_kelas', $selectedClass)
                    ->where('r.status', 'Aktif')
                    ->orderBy('s.nama_lengkap')
                    ->get([
                        'r.id_rombel',
                        's.nama_lengkap',
                        'a.status as status_absensi',
                        'a.keterangan',
                    ])
                : collect();
        }

        if ($section === 'absensi' && $role === 'parent' && Schema::hasTable('absensi') && Schema::hasTable('rombel_siswa')) {
            $data['parentAttendanceHistory'] = DB::table('absensi as a')
                ->join('rombel_siswa as r', 'r.id_rombel', '=', 'a.id_rombel')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->whereIn('r.id_siswa', $scope['studentIds'])
                ->orderByDesc('a.tanggal')
                ->limit(60)
                ->get([
                    's.nama_lengkap',
                    'k.nama_kelas',
                    'a.tanggal',
                    'a.status',
                    'a.keterangan',
                ]);
        }

        if ($section === 'pendaftaran' && in_array($role, ['admin', 'principal'], true)) {
            abort_unless(
                Schema::hasTable('registration_settings'),
                503,
                'Pengaturan pendaftaran belum tersedia. Terapkan migrasi terlebih dahulu.'
            );
            $registrationSettings = DB::table('registration_settings')
                ->where('id', 1)
                ->first();
            abort_if($registrationSettings === null, 503, 'Pengaturan pendaftaran belum diinisialisasi.');
            $data['registrationIsOpen'] = (bool) $registrationSettings->is_open;
            $data['applications'] = DB::table('pendaftaran as p')
                ->join('v_pendaftaran_detail as d', 'd.id_pendaftaran', '=', 'p.id_pendaftaran')
                ->join('siswa as s', 's.id_siswa', '=', 'p.id_siswa')
                ->leftJoin('keluarga as f', 'f.id_keluarga', '=', 's.id_keluarga')
                ->leftJoin('users as u', 'u.id_user', '=', 'f.id_user')
                ->whereIn('p.status', ['Diajukan', 'Diverifikasi'])
                ->orderByDesc('p.created_at')
                ->select([
                    'p.id_pendaftaran',
                    'p.id_tahun_ajaran',
                    'p.kelompok',
                    'p.status',
                    'd.nama_lengkap',
                    'd.no_pendaftaran',
                    'd.tahun_ajaran',
                    'd.dokumen_valid',
                    'd.dokumen_diunggah',
                    's.nama_panggilan',
                    's.tempat_lahir',
                    's.tanggal_lahir',
                    's.jenis_kelamin',
                    'f.no_kk',
                    'f.alamat',
                    'u.email',
                ])
                ->selectSub(
                    DB::table('wali as w')
                        ->select('w.nama_lengkap')
                        ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                        ->orderBy('w.created_at')
                        ->limit(1),
                    'nama_wali'
                )
                ->selectSub(
                    DB::table('wali as w')
                        ->select('w.hubungan')
                        ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                        ->orderBy('w.created_at')
                        ->limit(1),
                    'hubungan_wali'
                )
                ->selectSub(
                    DB::table('kontak_keluarga as kk')
                        ->select('kk.nomor')
                        ->whereColumn('kk.id_keluarga', 'f.id_keluarga')
                        ->orderBy('kk.urutan')
                        ->limit(1),
                    'nomor_wali'
                )
                ->get();
            $data['registrationDocuments'] = DB::table('dokumen_pendaftaran as d')
                ->join('pendaftaran as p', 'p.id_pendaftaran', '=', 'd.id_pendaftaran')
                ->join('siswa as s', 's.id_siswa', '=', 'p.id_siswa')
                ->whereIn('p.status', ['Diajukan', 'Diverifikasi'])
                ->orderBy('d.created_at')
                ->get([
                    'd.id_dokumen',
                    'd.id_pendaftaran',
                    'd.jenis',
                    'd.file_path',
                    'd.status_verifikasi',
                    'd.catatan',
                    's.nama_lengkap',
                ])
                ->map(function ($document) {
                    $disk = Storage::disk('local');
                    $document->file_size_bytes = $document->file_path && $disk->exists($document->file_path)
                        ? $disk->size($document->file_path)
                        : null;

                    return $document;
                });
            $data['documentsByRegistration'] = $data['registrationDocuments']->groupBy('id_pendaftaran');
            $data['teachers'] = Schema::hasTable('guru')
                ? DB::table('guru')
                    ->where('status', 'Aktif')
                    ->orderBy('nama_lengkap')
                    ->get(['id_guru', 'nama_lengkap', 'gelar_belakang'])
                : collect();
        }

        if ($section === 'pendaftaran' && $role === 'parent') {
            $applications = DB::table('pendaftaran as p')
                ->join('siswa as s', 's.id_siswa', '=', 'p.id_siswa')
                ->leftJoin('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'p.id_tahun_ajaran')
                ->whereIn('p.id_siswa', $scope['studentIds'])
                ->whereIn('p.status', ['Diajukan', 'Diverifikasi', 'Ditolak'])
                ->orderByDesc('p.created_at')
                ->get([
                    'p.id_pendaftaran',
                    'p.status',
                    'p.kelompok',
                    'p.catatan_verifikasi',
                    'p.tanggal_verifikasi',
                    'ta.nama as tahun_ajaran',
                    's.id_siswa',
                    's.nama_lengkap',
                    's.nama_panggilan',
                    's.jenis_kelamin',
                    's.tempat_lahir',
                    's.tanggal_lahir',
                    's.alamat_domisili',
                ]);
            $applicationIds = $applications->pluck('id_pendaftaran')->all();
            $documents = $applicationIds === []
                ? collect()
                : DB::table('dokumen_pendaftaran')
                    ->whereIn('id_pendaftaran', $applicationIds)
                    ->get(['id_dokumen', 'id_pendaftaran', 'jenis', 'file_path', 'status_verifikasi', 'catatan'])
                    ->groupBy('id_pendaftaran');

            $data['parentApplications'] = $applications->map(function ($application) use ($documents): object {
                $applicationDocuments = $documents->get($application->id_pendaftaran, collect())->keyBy('jenis');
                $application->requiredDocuments = collect(config('registration.required_documents'))
                    ->map(function ($label, $key) use ($applicationDocuments): array {
                        return [
                            'key' => $key,
                            'label' => $label,
                            'document' => $applicationDocuments->get($label),
                        ];
                    })
                    ->values();

                return $application;
            });
        }

        if ($section === 'siswa' && in_array($role, ['admin', 'principal'], true)) {
            $studentColumns = [
                'id_siswa',
                'nama_lengkap',
                'nama_panggilan',
                'tempat_lahir',
                'tanggal_lahir',
                'jenis_kelamin',
                'alamat_domisili',
            ];
            if (Schema::hasColumn('siswa', 'nik')) {
                $studentColumns = array_merge($studentColumns, [
                    'id_keluarga',
                    'no_induk',
                    'nik',
                    'nisn',
                    'agama',
                    'anak_ke',
                ]);
            }

            $studentProfileQuery = DB::table('siswa')->orderBy('nama_lengkap');
            $studentSearch = trim((string) request()->query('q', ''));
            if ($studentSearch !== '') {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $studentSearch).'%';
                $studentProfileQuery->where(function (Builder $where) use ($like): void {
                    $where->where('nama_lengkap', 'like', $like)
                        ->orWhere('nama_panggilan', 'like', $like)
                        ->orWhere('alamat_domisili', 'like', $like);
                    if (Schema::hasColumn('siswa', 'nik')) {
                        $where->orWhere('no_induk', 'like', $like)
                            ->orWhere('nik', 'like', $like)
                            ->orWhere('nisn', 'like', $like);
                    }
                });
            }

            $data['studentProfiles'] = $studentProfileQuery
                ->paginate(30, $studentColumns, 'profile_page')
                ->withQueryString();

            if (Schema::hasTable('keluarga')) {
                $familyQuery = DB::table('keluarga as f')->orderBy('f.id_keluarga');
                if ($this->hasTableOrView('v_keluarga_lengkap')) {
                    $familyQuery->leftJoin('v_keluarga_lengkap as vf', 'vf.id_keluarga', '=', 'f.id_keluarga')
                        ->select([
                            'f.id_keluarga',
                            'f.no_kk',
                            'f.alamat',
                            'vf.nama_ayah',
                            'vf.nama_ibu',
                            DB::raw("CONCAT_WS(' / ', vf.nama_ayah, vf.nama_ibu) as wali_names"),
                        ]);
                } else {
                    $familyQuery->select([
                        'f.id_keluarga',
                        DB::raw("'' as no_kk"),
                        DB::raw("'' as wali_names"),
                    ]);
                }
                $data['allFamilies'] = $familyQuery->get();
                $data['families'] = $data['allFamilies'];
            }

            if (Schema::hasTable('rombel_siswa') && Schema::hasTable('kelas')) {
                $activeClassCols = ['k.id_kelas', 'k.nama_kelas', 'k.kelompok', 'ta.nama as tahun_ajaran'];
                if (Schema::hasColumn('kelas', 'kapasitas')) {
                    $activeClassCols[] = 'k.kapasitas';
                }
                $data['activeClasses'] = DB::table('kelas as k')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                    ->where('ta.is_aktif', true)
                    ->where('k.nama_kelas', '<>', 'Belum Ditentukan')
                    ->orderBy('k.kelompok')
                    ->orderBy('k.nama_kelas')
                    ->get($activeClassCols);

                $data['discounts'] = Schema::hasTable('diskon')
                    ? DB::table('diskon')->orderBy('id_diskon')->get()
                    : collect();

                $placementColumns = [
                    'r.id_rombel',
                    'r.id_siswa',
                    'r.id_kelas',
                    's.nama_lengkap',
                    'k.nama_kelas',
                    'k.kelompok',
                    'ta.nama as tahun_ajaran',
                ];
                if (Schema::hasColumn('rombel_siswa', 'id_diskon')) {
                    $placementColumns[] = 'r.id_diskon';
                }

                $data['studentPlacements'] = DB::table('rombel_siswa as r')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                    ->where('r.status', 'Aktif')
                    ->orderByRaw("CASE WHEN k.nama_kelas = 'Belum Ditentukan' THEN 0 ELSE 1 END")
                    ->orderBy('s.nama_lengkap')
                    ->get($placementColumns);
            }
        }

        if ($section === 'guru' && in_array($role, ['admin', 'principal'], true) && Schema::hasTable('guru')) {
            $data['teachers'] = DB::table('guru')->orderBy('nama_lengkap')->get();
            $data['teacherUsers'] = Schema::hasTable('users')
                ? DB::table('users')
                    ->whereIn('role', ['guru', 'kepala_sekolah', 'teacher', 'principal'])
                    ->orderBy('name')
                    ->get(['id_user', 'name', 'email', 'role'])
                : collect();
            $data['activeClasses'] = Schema::hasTable('kelas') && Schema::hasTable('tahun_ajaran')
                ? DB::table('kelas as k')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                    ->where('ta.is_aktif', true)
                    ->where('k.nama_kelas', '<>', 'Belum Ditentukan')
                    ->orderBy('k.kelompok')
                    ->orderBy('k.nama_kelas')
                    ->get(['k.id_kelas', 'k.nama_kelas', 'k.kelompok', 'ta.nama as tahun_ajaran'])
                : collect();
            $data['classAssignments'] = Schema::hasTable('guru_kelas') && Schema::hasTable('kelas')
                ? DB::table('guru_kelas as gk')
                    ->join('guru as g', 'g.id_guru', '=', 'gk.id_guru')
                    ->join('kelas as k', 'k.id_kelas', '=', 'gk.id_kelas')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                    ->where('ta.is_aktif', true)
                    ->orderBy('k.nama_kelas')
                    ->orderBy('gk.peran')
                    ->get(['gk.id_kelas', 'gk.id_guru', 'gk.peran', 'g.nama_lengkap', 'k.nama_kelas', 'k.kelompok'])
                : collect();
        }

        if ($section === 'kelas' && in_array($role, ['admin', 'principal'], true) && Schema::hasTable('kelas')) {
            $data['schoolYears'] = Schema::hasTable('tahun_ajaran')
                ? DB::table('tahun_ajaran')->orderByDesc('tahun_mulai')->get()
                : collect();
            $teacherCols = ['id_guru', 'nama_lengkap'];
            if (Schema::hasColumn('guru', 'gelar_belakang')) {
                $teacherCols[] = 'gelar_belakang';
            }
            if (Schema::hasColumn('guru', 'jabatan')) {
                $teacherCols[] = 'jabatan';
            }
            $data['teachers'] = Schema::hasTable('guru')
                ? DB::table('guru')
                    ->when(Schema::hasColumn('guru', 'status'), fn ($q) => $q->where('status', 'Aktif'))
                    ->orderBy('nama_lengkap')
                    ->get($teacherCols)
                : collect();
            $classCols = ['k.id_kelas', 'k.id_tahun_ajaran', 'k.kelompok', 'k.nama_kelas', 'ta.nama as tahun_ajaran'];
            if (Schema::hasColumn('kelas', 'kapasitas')) {
                $classCols[] = 'k.kapasitas';
            }
            $managedClassesQuery = DB::table('kelas as k')
                ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                ->select($classCols)
                ->orderByDesc('ta.tahun_mulai')
                ->orderBy('k.kelompok')
                ->orderBy('k.nama_kelas');
            if (Schema::hasTable('guru_kelas')) {
                $managedClassesQuery->selectSub(
                    DB::table('guru_kelas as gk')
                        ->whereColumn('gk.id_kelas', 'k.id_kelas')
                        ->where('gk.peran', 'Wali Kelas')
                        ->limit(1)
                        ->select('gk.id_guru'),
                    'id_wali_kelas'
                );
            }
            $data['managedClasses'] = $managedClassesQuery->get();
        }

        if ($section === 'duplikat-siswa' && in_array($role, ['admin', 'principal'], true)) {
            $data['allStudents'] = Schema::hasTable('siswa')
                ? DB::table('siswa')->orderBy('nama_lengkap')->get(['id_siswa', 'nama_lengkap', 'tanggal_lahir', 'id_keluarga'])
                : collect();
            $data['students'] = $data['allStudents'];

            if (Schema::hasTable('keluarga')) {
                $dupFamilyQuery = DB::table('keluarga as f')->orderBy('f.id_keluarga');
                if ($this->hasTableOrView('v_keluarga_lengkap')) {
                    $dupFamilyQuery->leftJoin('v_keluarga_lengkap as vf', 'vf.id_keluarga', '=', 'f.id_keluarga')
                        ->select([
                            'f.id_keluarga',
                            'f.no_kk',
                            'f.alamat',
                            DB::raw("CONCAT_WS(' / ', vf.nama_ayah, vf.nama_ibu) as wali_names"),
                        ])
                        ->selectSub(
                            DB::table('siswa as s')
                                ->whereColumn('s.id_keluarga', 'f.id_keluarga')
                                ->selectRaw('COUNT(*)'),
                            'jumlah_siswa'
                        );
                } else {
                    $dupFamilyQuery->select([
                        'f.id_keluarga',
                        DB::raw("'' as no_kk"),
                        DB::raw("'' as alamat"),
                        DB::raw("'' as wali_names"),
                        DB::raw('0 as jumlah_siswa'),
                    ]);
                }
                $data['allFamilies'] = $dupFamilyQuery->get();
                $data['families'] = $data['allFamilies'];
            }
        }

        if ($section === 'tugas') {
            if (in_array($role, ['teacher', 'admin', 'principal'], true) && Schema::hasTable('pengumpulan_tugas')) {
                $baseSubmissionsQuery = DB::table('pengumpulan_tugas as pt')
                    ->join('tugas as t', 't.id_tugas', '=', 'pt.id_tugas')
                    ->join('rombel_siswa as r', 'r.id_rombel', '=', 'pt.id_rombel')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa');
                if ($role === 'teacher') {
                    $baseSubmissionsQuery->whereIn('t.id_kelas', $scope['classIds']);
                }
                $submissionColumns = [
                    'pt.id_pengumpulan',
                    't.id_kelas',
                    't.judul',
                    's.nama_lengkap',
                    'pt.dikumpulkan_pada',
                    'pt.dinilai_pada',
                    DB::raw("CASE WHEN pt.nilai IS NULL THEN 'Menunggu Penilaian' ELSE 'Dinilai' END as status"),
                    'pt.nilai',
                    'pt.umpan_balik',
                    'pt.file_path',
                ];
                $data['submissions'] = (clone $baseSubmissionsQuery)
                    ->whereNull('pt.nilai')
                    ->orderByDesc('pt.dikumpulkan_pada')
                    ->get($submissionColumns);
                $data['gradedSubmissions'] = (clone $baseSubmissionsQuery)
                    ->whereNotNull('pt.nilai')
                    ->orderByDesc('pt.dinilai_pada')
                    ->orderByDesc('pt.dikumpulkan_pada')
                    ->get($submissionColumns);
            } elseif ($role === 'parent') {
                $baseParentTasksQuery = DB::table('tugas as t')
                    ->join('rombel_siswa as r', 'r.id_kelas', '=', 't.id_kelas')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->leftJoin('pengumpulan_tugas as pt', function ($join): void {
                        $join->on('pt.id_tugas', '=', 't.id_tugas')
                            ->on('pt.id_rombel', '=', 'r.id_rombel');
                    })
                    ->whereIn('r.id_siswa', $scope['studentIds'])
                    ->where('r.status', 'Aktif');
                $parentTaskColumns = [
                    't.id_tugas',
                    'r.id_siswa',
                    't.judul',
                    't.lampiran as has_attachment',
                    's.nama_lengkap',
                    't.tenggat',
                    'pt.id_pengumpulan',
                    'pt.dikumpulkan_pada',
                    'pt.dinilai_pada',
                    'pt.nilai',
                    'pt.umpan_balik',
                    'pt.file_path as submission_file',
                ];
                $data['parentTasks'] = (clone $baseParentTasksQuery)
                    ->whereNull('pt.nilai')
                    ->orderByDesc('t.tenggat')
                    ->get($parentTaskColumns);
                $data['parentGradedTasks'] = (clone $baseParentTasksQuery)
                    ->whereNotNull('pt.nilai')
                    ->orderByDesc('pt.dinilai_pada')
                    ->orderByDesc('t.tenggat')
                    ->get($parentTaskColumns);
            }
        }

        if ($section === 'nilai' && Schema::hasTable('indikator_iqro')) {
            if (in_array($role, ['teacher', 'admin', 'principal'], true)) {
                $indicatorsQuery = DB::table('indikator_iqro')->orderBy('kelompok')->orderBy('urutan');
                if ($role === 'teacher') {
                    $teacherGroups = $data['classes']->pluck('kelompok')->unique()->values()->all();
                    if ($teacherGroups !== []) {
                        $indicatorsQuery->whereIn('kelompok', $teacherGroups);
                    }
                }
                $data['indicators'] = $indicatorsQuery->get([
                    'id_indikator', 'kelompok', 'kategori', 'nama', 'urutan',
                ]);
            }

            if (Schema::hasTable('nilai_iqro') && Schema::hasTable('rombel_siswa') && Schema::hasTable('siswa') && Schema::hasTable('kelas')) {
                $hasNoInduk = Schema::hasColumn('siswa', 'no_induk');
                $hasSchoolYear = Schema::hasTable('tahun_ajaran');
                $matrixRosterCols = [
                    'r.id_rombel',
                    'r.id_siswa',
                    's.nama_lengkap',
                    'k.nama_kelas',
                    'k.kelompok',
                ];
                if ($hasNoInduk) {
                    $matrixRosterCols[] = 's.no_induk';
                }
                if ($hasSchoolYear) {
                    $matrixRosterCols[] = 'ta.nama as tahun_ajaran';
                }

                $matrixRosterQuery = DB::table('rombel_siswa as r')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                    ->when($hasSchoolYear, fn (Builder $q) => $q->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')->where('ta.is_aktif', true))
                    ->where('r.status', 'Aktif');

                if ($role === 'parent') {
                    $matrixRosterQuery->whereIn('r.id_siswa', $scope['studentIds']);
                } elseif ($role === 'teacher') {
                    $matrixRosterQuery->whereIn('r.id_rombel', $scope['rosterIds']);
                }

                $iqroMatrixRosters = $matrixRosterQuery
                    ->orderBy('s.nama_lengkap')
                    ->get($matrixRosterCols);

                $data['iqroMatrixRosters'] = $iqroMatrixRosters;
                $requestedRombelId = (int) request()->query('rombel_id', 0);
                $selectedRoster = $iqroMatrixRosters->firstWhere('id_rombel', $requestedRombelId)
                    ?? $iqroMatrixRosters->first();

                if ($selectedRoster !== null) {
                    $data['selectedIqroRoster'] = $selectedRoster;
                    $groupIndicators = DB::table('indikator_iqro')
                        ->where('kelompok', $selectedRoster->kelompok)
                        ->orderBy('urutan')
                        ->orderBy('id_indikator')
                        ->get(['id_indikator', 'kategori', 'nama', 'urutan']);

                    $scores = DB::table('nilai_iqro')
                        ->where('id_rombel', $selectedRoster->id_rombel)
                        ->get(['id_indikator', 'semester', 'skala']);

                    $scoreMap = [];
                    foreach ($scores as $score) {
                        $scoreMap[$score->id_indikator][$score->semester] = $score->skala;
                    }

                    $data['iqroMatrixGroups'] = $groupIndicators
                        ->map(fn ($ind): object => (object) [
                            'id_indikator' => $ind->id_indikator,
                            'kategori' => $ind->kategori,
                            'nama' => $ind->nama,
                            'semester_1' => $scoreMap[$ind->id_indikator]['Ganjil'] ?? null,
                            'semester_2' => $scoreMap[$ind->id_indikator]['Genap'] ?? null,
                        ])
                        ->groupBy('kategori');

                    $data['selectedIqroReportId'] = Schema::hasTable('rapor')
                        ? DB::table('rapor')
                            ->where('id_rombel', $selectedRoster->id_rombel)
                            ->orderByDesc('tanggal_rapor')
                            ->value('id_rapor')
                        : null;
                }
            }
        }

        if ($section === 'rapor') {
            $hasStudentNoInduk = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'no_induk');
            $hasRaporGuruIqro = Schema::hasTable('rapor') && Schema::hasColumn('rapor', 'id_guru_iqro');
            $reportColumns = [
                'vr.id_rapor', 'vr.id_rombel', 'vr.id_siswa', 'vr.nama_lengkap', 'vr.nama_kelas', 'vr.kelompok', 'vr.tahun_ajaran',
                'vr.semester', 'vr.status', 'vr.tanggal_rapor', 'vr.tinggi_badan', 'vr.berat_badan',
                'vr.sakit', 'vr.izin', 'vr.tanpa_keterangan',
                'vr.narasi_agama_budi_pekerti', 'vr.narasi_jati_diri',
                'vr.narasi_literasi_steam', 'vr.narasi_p5', 'vr.refleksi_orang_tua',
                'vr.guru_kelas', 'vr.guru_iqro', 'vr.kepala_sekolah',
            ];
            if ($hasStudentNoInduk) {
                $reportColumns[] = 's.no_induk';
            }
            if ($hasRaporGuruIqro) {
                $reportColumns[] = 'rp.id_guru_iqro';
            }

            $baseReportQuery = function () use ($hasStudentNoInduk, $hasRaporGuruIqro): Builder {
                $q = DB::table('v_rapor_lengkap as vr')->whereNotNull('vr.id_rapor');
                if ($hasStudentNoInduk) {
                    $q->leftJoin('siswa as s', 's.id_siswa', '=', 'vr.id_siswa');
                }
                if ($hasRaporGuruIqro) {
                    $q->leftJoin('rapor as rp', 'rp.id_rapor', '=', 'vr.id_rapor');
                }

                return $q;
            };

            if ($role === 'parent') {
                $data['parentReports'] = $baseReportQuery()
                    ->whereIn('vr.id_siswa', $scope['studentIds'])
                    ->orderByDesc('vr.tanggal_rapor')
                    ->get($reportColumns);
                $data['raporStudentOptions'] = $data['parentReports']
                    ->unique('id_siswa')
                    ->sortBy('nama_lengkap')
                    ->values();
            } elseif (in_array($role, ['teacher', 'principal', 'admin'], true)) {
                $detailedReportsQuery = $baseReportQuery()
                    ->orderByDesc('vr.tanggal_rapor')
                    ->orderBy('vr.nama_lengkap');
                if ($role === 'teacher') {
                    $detailedReportsQuery->whereIn('vr.id_rombel', $scope['rosterIds']);
                }
                $data['detailedReports'] = $detailedReportsQuery->get($reportColumns);
                $data['raporStudentOptions'] = ($data['detailedReports']->isNotEmpty()
                    ? $data['detailedReports']
                    : ($data['rosters'] ?? collect()))
                    ->unique('id_siswa')
                    ->sortBy('nama_lengkap')
                    ->values();
                if (in_array($role, ['teacher', 'admin', 'principal'], true) && Schema::hasTable('guru')) {
                    $iqroCols = ['id_guru', 'nama_lengkap'];
                    if (Schema::hasColumn('guru', 'gelar_belakang')) {
                        $iqroCols[] = 'gelar_belakang';
                    }
                    if (Schema::hasColumn('guru', 'jabatan')) {
                        $iqroCols[] = 'jabatan';
                    }
                    $data['teachers'] = DB::table('guru')
                        ->when(Schema::hasColumn('guru', 'status'), fn ($q) => $q->where('status', 'Aktif'))
                        ->orderBy('nama_lengkap')
                        ->get($iqroCols);
                    $data['iqroTeachers'] = $data['teachers'];
                }
            }
        }

        if ($section === 'kegiatan') {
            $activities = DB::table('v_laporan_kegiatan')
                ->orderByDesc('id_kegiatan')
                ->orderByDesc('tanggal');
            if (in_array($role, ['teacher', 'parent'], true)) {
                $activities->where(function (Builder $where) use ($scope, $role, $user): void {
                    $where->where('seluruh_sekolah', true)
                        ->orWhereExists(function (Builder $activityClass) use ($scope): void {
                            $activityClass->selectRaw('1')
                                ->from('kegiatan_kelas as kk')
                                ->whereColumn('kk.id_kegiatan', 'v_laporan_kegiatan.id_kegiatan')
                                ->whereIn('kk.id_kelas', $scope['classIds']);
                        });
                    if ($role === 'teacher') {
                        $where->orWhereExists(function (Builder $createdActivity) use ($user): void {
                            $createdActivity->selectRaw('1')
                                ->from('kegiatan as k')
                                ->whereColumn('k.id_kegiatan', 'v_laporan_kegiatan.id_kegiatan')
                                ->where('k.id_user_pembuat', $user->getKey());
                        });
                    }
                });
            }
            $data['activities'] = $activities->get([
                'id_kegiatan', 'nama_kegiatan', 'tanggal', 'seluruh_sekolah',
            ]);
            $data['activityPhotos'] = DB::table('dokumentasi_kegiatan as d')
                ->join('kegiatan as k', 'k.id_kegiatan', '=', 'd.id_kegiatan')
                ->leftJoin('kegiatan_kelas as kk', 'kk.id_kegiatan', '=', 'k.id_kegiatan')
                ->where(function (Builder $query) use ($role, $scope, $user): void {
                    if ($role === 'teacher') {
                        $query->where('k.seluruh_sekolah', true)
                            ->orWhereIn('kk.id_kelas', $scope['classIds'])
                            ->orWhere('k.id_user_pembuat', $user->getKey());
                    } elseif ($role === 'parent') {
                        $query->where('k.seluruh_sekolah', true)
                            ->orWhereIn('kk.id_kelas', $scope['classIds']);
                    }
                })
                ->orderByDesc('d.created_at')
                ->get([
                    'd.id_dokumentasi', 'd.tahap', 'd.keterangan', 'd.created_at',
                    'k.nama_kegiatan', 'k.tanggal',
                ]);
        }

        if (in_array($section, ['tagihan', 'pembayaran'], true)) {
            $bills = DB::table('v_tagihan_detail')->orderByDesc('jatuh_tempo');
            if ($role === 'parent') {
                $bills->whereIn('id_siswa', $scope['studentIds']);
            }
            $data['bills'] = $bills->get([
                'id_tagihan', 'id_siswa', 'nama_lengkap', 'jenis_biaya',
                'periode', 'total_tagihan', 'dibayar', 'sisa', 'jatuh_tempo',
            ]);
        }

        if ($section === 'tagihan' && in_array($role, ['admin', 'principal'], true)) {
            $schoolYear = DB::table('tahun_ajaran')->where('is_aktif', true)->first();
            $data['activeSchoolYear'] = $schoolYear;
            $data['billRosters'] = $schoolYear
                ? DB::table('rombel_siswa as r')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                    ->where('r.status', 'Aktif')
                    ->where('k.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                    ->orderBy('s.nama_lengkap')
                    ->get([
                        'r.id_rombel', 's.nama_lengkap', 'k.nama_kelas', 'k.kelompok',
                    ])
                : collect();
            $data['billClasses'] = $schoolYear
                ? DB::table('kelas')
                    ->where('id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                    ->where('nama_kelas', '<>', 'Belum Ditentukan')
                    ->orderBy('kelompok')
                    ->orderBy('nama_kelas')
                    ->get(['id_kelas', 'nama_kelas', 'kelompok'])
                : collect();
            $data['billTariffs'] = $schoolYear
                ? DB::table('tarif as tf')
                    ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tf.id_jenis_biaya')
                    ->where('tf.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                    ->orderByRaw("CASE jb.kategori WHEN 'Bulanan' THEN 0 WHEN 'Pendaftaran' THEN 1 WHEN 'Kegiatan' THEN 2 ELSE 3 END")
                    ->orderBy('jb.nama')
                    ->orderBy('tf.kelompok')
                    ->get(['tf.id_jenis_biaya', 'tf.kelompok', 'tf.nominal', 'jb.nama', 'jb.kategori'])
                : collect();
            $data['monthlyTariffs'] = $data['billTariffs'];
            $data['fieldTripFeeType'] = DB::table('jenis_biaya')
                ->where('kategori', 'Kegiatan')
                ->orderBy('id_jenis_biaya')
                ->first(['id_jenis_biaya', 'nama', 'kategori']);
            $data['fieldTrips'] = Schema::hasTable('kegiatan')
                ? DB::table('kegiatan as k')
                    ->where('k.jenis', 'Field Trip')
                    ->orderByDesc('k.id_kegiatan')
                    ->orderByDesc('k.tanggal')
                    ->select([
                        'k.id_kegiatan',
                        'k.nama_kegiatan',
                        'k.tanggal',
                        'k.lokasi',
                        'k.biaya',
                    ])
                    ->selectSub(
                        DB::table('tagihan as t')
                            ->whereColumn('t.id_kegiatan', 'k.id_kegiatan')
                            ->selectRaw('COUNT(*)'),
                        'tagihan_dibuat'
                    )
                    ->get()
                : collect();
        }

        if ($section === 'pembayaran' && in_array($role, ['admin', 'principal'], true)) {
            $data['pendingPayments'] = DB::table('v_pembayaran_detail as v')
                ->join('pembayaran as p', 'p.id_pembayaran', '=', 'v.id_pembayaran')
                ->where('v.status', 'Menunggu Verifikasi')
                ->orderByDesc('v.tanggal_bayar')
                ->get([
                    'v.id_pembayaran', 'v.no_kuitansi', 'v.tanggal_bayar',
                    'v.metode', 'v.total_bayar', 'p.catatan',
                ]);
            $data['cancellablePayments'] = DB::table('v_pembayaran_detail as v')
                ->join('pembayaran as p', 'p.id_pembayaran', '=', 'v.id_pembayaran')
                ->whereIn('v.status', ['Terverifikasi', 'Menunggu Verifikasi'])
                ->orderByDesc('v.tanggal_bayar')
                ->limit(30)
                ->get([
                    'v.id_pembayaran', 'v.no_kuitansi', 'v.tanggal_bayar',
                    'v.metode', 'v.status', 'v.total_bayar', 'p.catatan',
                ]);
            $data['activeStudents'] = DB::table('rombel_siswa as r')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->where('r.status', 'Aktif')
                ->orderBy('s.nama_lengkap')
                ->distinct()
                ->get(['s.id_siswa', 's.nama_lengkap']);
            $data['pendingSavingsTransfers'] = Schema::hasTable('setoran_tabungan')
                ? DB::table('setoran_tabungan as st')
                    ->join('siswa as s', 's.id_siswa', '=', 'st.id_siswa')
                    ->where('st.status', 'Menunggu Verifikasi')
                    ->orderByDesc('st.created_at')
                    ->get([
                        'st.id',
                        'st.id_siswa',
                        's.nama_lengkap',
                        'st.jumlah',
                        'st.metode',
                        'st.catatan',
                        'st.created_at',
                    ])
                : collect();
        }

        if ($section === 'kegiatan' && in_array($role, ['admin', 'principal'], true)) {
            $data['fieldTrips'] = DB::table('kegiatan as k')
                ->where('k.jenis', 'Field Trip')
                ->orderByDesc('k.id_kegiatan')
                ->orderByDesc('k.tanggal')
                ->select([
                    'k.id_kegiatan',
                    'k.nama_kegiatan',
                    'k.tanggal',
                    'k.lokasi',
                    'k.biaya',
                ])
                ->selectSub(
                    DB::table('tagihan as t')
                        ->whereColumn('t.id_kegiatan', 'k.id_kegiatan')
                        ->selectRaw('COUNT(*)'),
                    'tagihan_dibuat'
                )
                ->get();
        }

        if ($section === 'pembayaran') {
            $data['paymentSettings'] = Schema::hasTable('payment_settings')
                ? DB::table('payment_settings')->where('id', 1)->first()
                : null;
            $data['payableBills'] = collect($data['bills'] ?? [])
                ->filter(fn (object $bill): bool => (float) $bill->sisa > 0)
                ->values();
            if ($role === 'parent') {
                $data['parentStudents'] = DB::table('siswa')
                    ->whereIn('id_siswa', $scope['studentIds'])
                    ->orderBy('nama_lengkap')
                    ->get(['id_siswa', 'nama_lengkap']);
                $data['parentSavingsTransfers'] = Schema::hasTable('setoran_tabungan')
                    ? DB::table('setoran_tabungan as st')
                        ->join('siswa as s', 's.id_siswa', '=', 'st.id_siswa')
                        ->whereIn('st.id_siswa', $scope['studentIds'])
                        ->orderByDesc('st.created_at')
                        ->limit(20)
                        ->get([
                            'st.id',
                            's.nama_lengkap',
                            'st.jumlah',
                            'st.metode',
                            'st.status',
                            'st.catatan',
                            'st.created_at',
                        ])
                    : collect();
            }
        }

        if ($section === 'keluarga' && in_array($role, ['admin', 'principal'], true)) {
            $data['unlinkedFamilies'] = DB::table('keluarga as f')
                ->join('siswa as s', 's.id_keluarga', '=', 'f.id_keluarga')
                ->whereNull('f.id_user')
                ->orderBy('f.id_keluarga')
                ->get(['f.id_keluarga', 's.nama_lengkap'])
                ->groupBy('id_keluarga')
                ->map(fn ($students, $familyId): object => (object) [
                    'id_keluarga' => $familyId,
                    'studentNames' => $students->pluck('nama_lengkap')->filter()->implode(', '),
                ])
                ->values();
            $data['unlinkedParents'] = DB::table('users as u')
                ->leftJoin('keluarga as f', 'f.id_user', '=', 'u.id_user')
                ->where('u.role', 'orang_tua')
                ->where('u.is_active', true)
                ->whereNull('f.id_keluarga')
                ->orderBy('u.name')
                ->get(['u.id_user', 'u.name', 'u.email']);
        }

        if ($section === 'tarif' && in_array($role, ['admin', 'principal'], true)) {
            $data['schoolYears'] = DB::table('tahun_ajaran')
                ->orderByDesc('tahun_mulai')
                ->get(['id_tahun_ajaran', 'nama']);
            $data['feeTypes'] = DB::table('jenis_biaya')
                ->orderBy('kategori')
                ->orderBy('nama')
                ->get(['id_jenis_biaya', 'nama', 'kategori']);
        }

        if ($section === 'diskon-siswa' && in_array($role, ['admin', 'principal'], true)) {
            $data['discounts'] = Schema::hasTable('diskon')
                ? DB::table('diskon')->orderBy('id_diskon')->get()
                : collect();
            $data['activeRosters'] = Schema::hasTable('rombel_siswa') && Schema::hasTable('siswa') && Schema::hasTable('kelas')
                ? DB::table('rombel_siswa as r')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                    ->where('r.status', 'Aktif')
                    ->orderBy('s.nama_lengkap')
                    ->get([
                        'r.id_rombel',
                        'r.id_diskon',
                        's.nama_lengkap',
                        'k.nama_kelas',
                        'k.kelompok',
                    ])
                : collect();
        }

        if ($section === 'ringkasan' && $role === 'parent') {
            $data['parentProgressCharts'] = $this->parentProgressChartData($scope);
        }

        if ($section === 'perkembangan' && $role === 'teacher') {
            $data['portfolioRosters'] = $data['rosters'] ?? collect();
        }

        if ($section === 'perkembangan' && in_array($role, ['teacher', 'admin', 'principal'], true) && Schema::hasTable('grafik_perkembangan')) {
            $metricsQuery = DB::table('grafik_perkembangan as gp')
                ->join('rombel_siswa as r', 'r.id_rombel', '=', 'gp.id_rombel')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->select([
                    'gp.id',
                    'gp.tanggal',
                    'gp.agama_budi_pekerti',
                    'gp.jati_diri',
                    'gp.literasi_steam',
                    'gp.motorik_sosial',
                    'gp.catatan',
                    's.nama_lengkap',
                    'k.nama_kelas',
                ])
                ->orderByDesc('gp.tanggal')
                ->orderByDesc('gp.id')
                ->limit(25);
            if ($role === 'teacher') {
                $metricsQuery->whereIn('r.id_kelas', $scope['classIds']);
            }
            $data['progressMetrics'] = $metricsQuery->get();
        }

        if ($section === 'rekap-pembayaran' && in_array($role, ['admin', 'principal'], true) && DB::connection()->getDriverName() === 'mysql') {
            $monthStart = now('Asia/Jakarta')->startOfMonth()->toDateString();
            $monthEnd = now('Asia/Jakarta')->endOfMonth()->toDateString();
            $reportSets = $this->callReadProcedure('CALL sp_laporan_keuangan(?, ?)', [$monthStart, $monthEnd]);
            $data['financialReportBreakdown'] = collect($reportSets[0] ?? []);
            $data['financialReportSummary'] = $reportSets[1][0] ?? null;
        }

        if ($section === 'absensi' && DB::connection()->getDriverName() === 'mysql') {
            $recapClassId = (int) request()->query('kelas', (int) (($data['classes'][0]->id_kelas ?? null) ?: ($scope['classIds'][0] ?? 0)));
            $recapMonth = (int) request()->query('bulan', (int) now('Asia/Jakarta')->month);
            $recapYear = (int) request()->query('tahun', (int) now('Asia/Jakarta')->year);
            if ($recapClassId > 0) {
                $recapSets = $this->callReadProcedure('CALL sp_rekap_kehadiran(?, ?, ?)', [$recapClassId, $recapMonth, $recapYear]);
                $data['attendanceProcedureRecap'] = collect($recapSets[0] ?? []);
            }
        }

        return $data;
    }

    private function scopeFor(User $user, string $role): array
    {
        $scope = ['studentIds' => [], 'classIds' => [], 'rosterIds' => []];

        if ($role === 'teacher') {
            $teacherId = DB::table('guru')->where('id_user', $user->getKey())->value('id_guru');
            if ($teacherId !== null) {
                $scope['classIds'] = DB::table('guru_kelas as gk')
                    ->join('kelas as k', 'k.id_kelas', '=', 'gk.id_kelas')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
                    ->where('gk.id_guru', $teacherId)
                    ->where('ta.is_aktif', true)
                    ->pluck('gk.id_kelas')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
            if ($scope['classIds'] !== []) {
                $activeRosters = DB::table('rombel_siswa')
                    ->whereIn('id_kelas', $scope['classIds'])
                    ->where('status', 'Aktif')
                    ->get(['id_rombel', 'id_siswa']);
                $scope['rosterIds'] = $activeRosters
                    ->pluck('id_rombel')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
                $scope['studentIds'] = $activeRosters
                    ->pluck('id_siswa')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }
        } elseif ($role === 'parent') {
            $familyId = DB::table('keluarga')
                ->where('id_user', $user->getKey())
                ->value('id_keluarga');
            if ($familyId !== null) {
                $scope['studentIds'] = DB::table('siswa')
                    ->where('id_keluarga', $familyId)
                    ->pluck('id_siswa')
                    ->all();
            }
            if ($scope['studentIds'] !== []) {
                $scope['classIds'] = DB::table('rombel_siswa')
                    ->whereIn('id_siswa', $scope['studentIds'])
                    ->where('status', 'Aktif')
                    ->pluck('id_kelas')
                    ->unique()
                    ->all();
            }
        }

        return $scope;
    }

    private function menuFor(array $allowedModules): array
    {
        $menu = [];
        foreach ($allowedModules as $key) {
            $definition = self::MODULES[$key] ?? null;
            if ($definition === null) {
                $definition = $this->customModuleDefinition($key);
            }
            if ($definition !== null) {
                $menu[$key] = $definition['title'];
            }
        }

        return $menu;
    }

    private function moduleGroupsFor(array $allowedModules, string $role): array
    {
        $menu = $this->menuFor($allowedModules);
        $groups = [];

        foreach (self::MODULE_GROUPS as $group) {
            $groupModules = [];
            foreach ($group['modules'] as $module) {
                if (isset($menu[$module])) {
                    $groupModules[$module] = $menu[$module];
                }
            }

            if ($groupModules !== []) {
                $groups[] = [
                    'title' => $group['role_titles'][$role] ?? $group['title'],
                    'modules' => $groupModules,
                ];
            }
        }

        return $groups;
    }

    private function moduleDefinition(string $section, string $role): array
    {
        if ($section === 'siswa') {
            $hasNoInduk = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'no_induk');
            $hasNickname = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'nama_panggilan');
            $hasBirthDate = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'tanggal_lahir');
            $hasFamilyView = $this->hasTableOrView('v_keluarga_lengkap');

            if ($role === 'teacher') {
                return [
                    'title' => 'Data Siswa',
                    'description' => 'Data siswa dan kelas yang Anda ampu tanpa informasi identitas sensitif.',
                    'view' => 'v_siswa_guru',
                    'columns' => array_filter([
                        'no_induk' => $hasNoInduk ? 'No. siswa' : null,
                        'nama_lengkap' => 'Nama siswa',
                        'nama_panggilan' => $hasNickname ? 'Panggilan' : null,
                        'jenis_kelamin' => 'JK',
                        'nama_kelas' => 'Kelas',
                        'kelompok' => 'Kelompok',
                        'tahun_ajaran' => 'Tahun ajaran',
                    ]),
                    'key' => 'id_siswa',
                    'scope' => 'student',
                    'order' => 'nama_lengkap',
                ];
            }

            $showFamilyContacts = $hasFamilyView && in_array($role, ['admin', 'parent'], true);

            return [
                'title' => 'Data Siswa',
                'description' => $role === 'principal'
                    ? 'Ringkasan data siswa lengkap dengan identitas sensitif (NIK/NISN) disamarkan.'
                    : 'Daftar induk siswa aktif beserta kelas, orang tua, kontak, dan identitas terlindungi.',
                'view' => 'v_siswa_terlindungi',
                'columns' => array_filter([
                    'no_induk' => $hasNoInduk ? 'No. siswa' : null,
                    'nama_lengkap' => 'Nama siswa',
                    'jenis_kelamin' => 'JK',
                    'tanggal_lahir' => $hasBirthDate ? 'Tgl. lahir' : null,
                    'nama_kelas' => 'Kelas',
                    'kelompok' => 'Kelompok',
                    'tahun_ajaran' => 'Tahun ajaran',
                    'nama_orang_tua' => $showFamilyContacts ? 'Orang tua' : null,
                    'no_hp_utama' => $showFamilyContacts ? 'No. HP' : null,
                    'nik_samar' => 'NIK',
                    'nisn_samar' => 'NISN',
                ]),
                'key' => 'id_siswa',
                'scope' => 'student',
                'order' => 'nama_lengkap',
            ];
        }

        if ($section === 'tugas' && $role === 'parent') {
            return [
                'title' => 'Tugas Anak',
                'description' => 'Status pengumpulan tugas untuk anak yang terhubung ke akun ini.',
                'view' => 'v_pengumpulan_detail',
                'columns' => [
                    'judul' => 'Tugas',
                    'nama_lengkap' => 'Nama siswa',
                    'dikumpulkan_pada' => 'Waktu pengumpulan',
                    'tenggat' => 'Tenggat',
                    'status' => 'Status',
                    'nilai' => 'Nilai',
                ],
                'scope' => 'student',
                'order' => 'tenggat',
                'direction' => 'desc',
            ];
        }

        return self::MODULES[$section] ?? $this->customModuleDefinition($section) ?? abort(404);
    }

    private function customModuleDefinition(string $section): ?array
    {
        return match ($section) {
            'kelas' => ['title' => 'Data Kelas', 'description' => 'Kelas, kapasitas, tahun ajaran, dan siswa aktif.', 'columns' => array_filter([
                'nama_kelas' => 'Nama kelas',
                'kelompok' => 'Kelompok',
                'tahun_ajaran' => 'Tahun ajaran',
                'wali_kelas' => 'Wali kelas',
                'kapasitas' => Schema::hasColumn('kelas', 'kapasitas') ? 'Kapasitas' : null,
                'jumlah_siswa' => 'Siswa aktif',
            ])],
            'pembelajaran' => ['title' => 'Rencana Pembelajaran', 'description' => 'Rencana pembelajaran berdasarkan kelas dan guru.', 'columns' => array_filter([
                'tanggal' => 'Tanggal',
                'jenis' => Schema::hasColumn('rencana_pembelajaran', 'jenis') ? 'Jenis' : null,
                'nama_kelas' => 'Kelas',
                'tema' => 'Tema',
                'subtema' => 'Subtema',
                'tujuan' => Schema::hasColumn('rencana_pembelajaran', 'tujuan') ? 'Tujuan & kegiatan' : null,
                'nama_guru' => 'Guru',
                'status' => 'Status',
            ])],
            'nilai' => ['title' => "Nilai Iqro'", 'description' => "Capaian indikator Iqro' tiap siswa dan semester.", 'columns' => [
                'nama_lengkap' => 'Nama siswa', 'kategori' => 'Kategori', 'indikator' => 'Indikator',
                'semester_1' => 'Ganjil', 'semester_2' => 'Genap',
            ]],
            'kegiatan' => ['title' => 'Dokumentasi Kegiatan', 'description' => 'Foto kegiatan kelas yang diunggah guru dan dapat dilihat oleh orang tua siswa terkait.', 'columns' => [
                'nama_kegiatan' => 'Kegiatan', 'jenis' => 'Jenis', 'tanggal' => 'Tanggal', 'lokasi' => 'Lokasi',
                'kelas_terlibat' => 'Kelas', 'laporan_sebelum' => 'Sebelum', 'laporan_selama' => 'Selama',
                'laporan_sesudah' => 'Sesudah',
            ]],
            'pembayaran' => ['title' => 'Pembayaran', 'description' => 'Kuitansi, siswa pembayar, dan status verifikasi pembayaran.', 'columns' => [
                'no_kuitansi' => 'Kuitansi', 'nama_siswa' => 'Nama siswa', 'tanggal_bayar' => 'Tanggal', 'metode' => 'Metode',
                'status' => 'Status', 'jumlah_tagihan' => 'Jumlah tagihan', 'total_bayar' => 'Total bayar',
                'catatan' => 'Catatan',
            ]],
            'pengguna' => ['title' => 'Pengguna', 'description' => 'Akun yang terdaftar pada sistem beserta anak yang terhubung untuk akun orang tua.', 'columns' => array_filter([
                'name' => 'Nama',
                'email' => 'Email',
                'nama_anak' => (Schema::hasTable('keluarga') && Schema::hasTable('siswa')) ? 'Anak terhubung' : null,
                'role' => 'Peran',
                'is_active' => 'Status akun',
            ])],
            default => null,
        };
    }

    private function recordsFor(string $section, array $module, array $scope, string $role, User $user): mixed
    {
        $query = match ($section) {
            'siswa' => $role === 'teacher'
                ? $this->teacherStudentsQuery($scope)
                : $this->studentsQuery($scope, $role),
            'guru' => $this->teacherQuery(),
            'kelas' => $this->classQuery($scope, $role),
            'keluarga' => $this->familyQuery(),
            'pembelajaran' => $this->lessonQuery($scope, $role),
            'nilai' => $this->iqroQuery($scope, $role),
            'perkembangan' => $this->portfolioQuery($scope, $role),
            'rapor' => $this->raporQuery($scope, $role),
            'kegiatan' => $this->activityQuery($scope, $role, $user->getKey()),
            'pembayaran' => $role === 'parent'
                ? $this->parentPaymentsQuery($scope)
                : $this->adminPaymentsQuery(),
            'rekap-pembayaran' => $this->paymentRecapQuery(),
            'tarif' => DB::table('tarif as tf')
                ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'tf.id_tahun_ajaran')
                ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tf.id_jenis_biaya')
                ->select([
                    'tf.id_tarif',
                    'ta.nama as tahun_ajaran',
                    'tf.kelompok',
                    'jb.nama',
                    'jb.kategori',
                    'tf.nominal',
                ])
                ->orderByDesc('ta.tahun_mulai')
                ->orderBy('tf.kelompok'),
            'audit' => DB::table('audit_log')
                ->select(['waktu', 'tabel', 'id_record', 'aksi', 'app_user_id', 'db_user'])
                ->orderByDesc('waktu'),
            'pengguna' => $this->usersQuery(),
            'tabungan' => $this->savingsQuery($scope, $role),
            'tugas' => $role === 'parent'
                ? $this->parentTasksQuery($scope)
                : $this->viewQuery($module, $scope, $role),
            default => $this->viewQuery($module, $scope, $role),
        };

        if (! in_array($section, ['siswa', 'guru', 'kelas', 'pembelajaran', 'nilai', 'perkembangan', 'rapor', 'kegiatan', 'pembayaran', 'rekap-pembayaran', 'pengguna', 'tabungan', 'tarif', 'audit'], true)) {
            $direction = $module['direction'] ?? 'asc';
            $query->orderBy($module['order'] ?? array_key_first($module['columns']), $direction);
        }

        $search = trim((string) request()->query('q', ''));
        if ($search !== '') {
            $searchableColumns = array_keys($module['columns']);
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query = DB::query()
                ->fromSub($query, 'searchable_rows')
                ->where(function (Builder $where) use ($searchableColumns, $like): void {
                    foreach ($searchableColumns as $column) {
                        $where->orWhere($column, 'like', $like);
                    }
                });
        }

        $paginator = $query->paginate(30)->withQueryString();

        if (($module['view'] ?? null) === 'v_tunggakan' && $this->hasTableOrView('v_tagihan_detail')) {
            $studentIds = $paginator->getCollection()
                ->pluck('id_siswa')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($studentIds !== []) {
                $today = now('Asia/Jakarta')->toDateString();
                $overdueQuery = DB::table('v_tagihan_detail as v')
                    ->whereIn('v.id_siswa', $studentIds)
                    ->where('v.sisa', '>', 0)
                    ->where('v.jatuh_tempo', '<', $today)
                    ->orderBy('v.jatuh_tempo')
                    ->orderBy('v.id_tagihan');

                $hasActivityJoin = Schema::hasTable('tagihan')
                    && Schema::hasTable('kegiatan')
                    && Schema::hasColumn('tagihan', 'id_kegiatan');

                if ($hasActivityJoin) {
                    $overdueQuery
                        ->leftJoin('tagihan as tg', 'tg.id_tagihan', '=', 'v.id_tagihan')
                        ->leftJoin('kegiatan as kg', 'kg.id_kegiatan', '=', 'tg.id_kegiatan');
                }

                $selectCols = ['v.id_siswa', 'v.jenis_biaya', 'v.periode', 'v.sisa', 'v.jatuh_tempo'];
                if ($hasActivityJoin) {
                    $selectCols[] = 'kg.nama_kegiatan';
                }

                $overdueByStudent = $overdueQuery->get($selectCols)->groupBy('id_siswa');

                foreach ($paginator->getCollection() as $row) {
                    $items = $overdueByStudent->get($row->id_siswa, collect());
                    $row->rincian_tunggakan = $items->map(function (object $item): string {
                        $label = (string) ($item->jenis_biaya ?? 'Tagihan');
                        if (! empty($item->nama_kegiatan)) {
                            $label .= ' · '.$item->nama_kegiatan;
                        } elseif (! empty($item->periode)) {
                            $label .= ' ('.date('M Y', strtotime((string) $item->periode)).')';
                        }
                        $amount = 'Rp '.number_format((float) $item->sisa, 0, ',', '.');

                        return $label.' — '.$amount.' (JT '.$item->jatuh_tempo.')';
                    })->implode("\n");
                }
            }
        }

        return $paginator;
    }

    private function viewQuery(array $module, array $scope, string $role): Builder
    {
        $columns = array_keys($module['columns']);
        $isArrearsView = ($module['view'] ?? null) === 'v_tunggakan';
        if ($isArrearsView) {
            $columns = array_values(array_diff($columns, ['rincian_tunggakan']));
            $columns[] = 'id_siswa';
        }
        if (isset($module['key'])) {
            $columns[] = $module['key'];
        }
        if (($module['view'] ?? null) === 'v_rekap_kehadiran_bulanan') {
            $columns[] = 'id_siswa';
            $columns[] = 'id_kelas';
        }
        if (($module['view'] ?? null) === 'v_tagihan_detail') {
            $columns[] = 'id_siswa';
        }
        $selectColumns = array_unique($columns);
        if ($isArrearsView) {
            $selectColumns[] = DB::raw("'' as rincian_tunggakan");
        }
        $query = DB::table($module['view'])->select($selectColumns);

        if (($module['view'] ?? null) === 'v_tagihan_detail' && Schema::hasTable('tagihan')) {
            $query->selectSub(
                DB::table('tagihan')->select('nominal')->whereColumn('tagihan.id_tagihan', 'v_tagihan_detail.id_tagihan')->limit(1),
                'edit_nominal'
            );
            $query->selectSub(
                DB::table('tagihan')->select('diskon')->whereColumn('tagihan.id_tagihan', 'v_tagihan_detail.id_tagihan')->limit(1),
                'edit_diskon'
            );
        } elseif (($module['view'] ?? null) === 'v_status_pengumpulan_tugas' && Schema::hasTable('tugas') && Schema::hasColumn('tugas', 'deskripsi')) {
            $query->selectSub(
                DB::table('tugas')->select('deskripsi')->whereColumn('tugas.id_tugas', 'v_status_pengumpulan_tugas.id_tugas')->limit(1),
                'edit_deskripsi'
            );
        } elseif (($module['view'] ?? null) === 'v_pendaftaran_detail' && Schema::hasTable('pendaftaran') && Schema::hasColumn('pendaftaran', 'catatan_verifikasi')) {
            $query->selectSub(
                DB::table('pendaftaran')->select('catatan_verifikasi')->whereColumn('pendaftaran.id_pendaftaran', 'v_pendaftaran_detail.id_pendaftaran')->limit(1),
                'edit_catatan_verifikasi'
            );
        }

        $effectiveScope = $role === 'teacher'
            ? ($module['teacher_scope'] ?? $module['scope'] ?? 'all')
            : ($module['scope'] ?? 'all');

        if (in_array($role, ['teacher', 'parent'], true) && $effectiveScope === 'student') {
            $query->whereIn('id_siswa', $scope['studentIds']);
        } elseif (in_array($role, ['teacher', 'parent'], true) && $effectiveScope === 'class') {
            $query->whereIn('id_kelas', $scope['classIds']);
        } elseif ($role === 'teacher' && $effectiveScope === 'roster') {
            $query->whereIn('id_rombel', $scope['rosterIds']);
        }

        return $query;
    }

    private function raporQuery(array $scope, string $role): Builder
    {
        $hasStudentNoInduk = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'no_induk');
        $columns = [
            'vr.id_rapor',
            'vr.id_siswa',
            'vr.id_rombel',
            'vr.nama_lengkap',
            $hasStudentNoInduk ? 's.no_induk' : DB::raw('NULL as no_induk'),
            'vr.nama_kelas',
            'vr.tahun_ajaran',
            'vr.semester',
            'vr.status',
            'vr.tanggal_rapor',
            'vr.tinggi_badan',
            'vr.berat_badan',
            'vr.sakit',
            'vr.izin',
            'vr.tanpa_keterangan',
            'vr.narasi_agama_budi_pekerti',
            'vr.narasi_jati_diri',
            'vr.narasi_literasi_steam',
            'vr.narasi_p5',
        ];

        $query = DB::table('v_rapor_lengkap as vr')->select($columns);

        if ($hasStudentNoInduk) {
            $query->leftJoin('siswa as s', 's.id_siswa', '=', 'vr.id_siswa');
        }

        if ($role === 'parent') {
            $query->whereIn('vr.id_siswa', $scope['studentIds']);
        } elseif ($role === 'teacher') {
            $query->whereIn('vr.id_rombel', $scope['rosterIds']);
        }

        $selectedStudentId = (int) request()->query('siswa_id', 0);
        if ($selectedStudentId > 0) {
            $query->where('vr.id_siswa', $selectedStudentId);
        }

        return $query
            ->orderByDesc('vr.tanggal_rapor')
            ->orderBy('vr.nama_lengkap');
    }

    private function teacherQuery(): Builder
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $groupConcatExpr = $isSqlite
            ? "GROUP_CONCAT(DISTINCT kl.kelompok)"
            : "GROUP_CONCAT(DISTINCT kl.kelompok ORDER BY kl.kelompok SEPARATOR ', ')";
        $classConcatExpr = $isSqlite
            ? "GROUP_CONCAT(kl.nama_kelas || ' · ' || kl.kelompok || ' (' || gk.peran || ')', ', ')"
            : "GROUP_CONCAT(CONCAT(kl.nama_kelas, ' · ', kl.kelompok, ' (', gk.peran, ')') ORDER BY kl.kelompok, kl.nama_kelas SEPARATOR ', ')";

        $teacherSelect = [
            'vg.id_guru',
            'vg.nama_dengan_gelar',
            'vg.nama_lengkap',
            'vg.jabatan',
            'vg.status',
            'vg.email',
        ];
        if (Schema::hasTable('guru')) {
            if (Schema::hasColumn('guru', 'gelar_belakang')) {
                $teacherSelect[] = 'g.gelar_belakang';
            }
            if (Schema::hasColumn('guru', 'no_hp')) {
                $teacherSelect[] = 'g.no_hp';
            }
        }

        return DB::table('v_guru_lengkap as vg')
            ->when(Schema::hasTable('guru'), fn (Builder $q) => $q->leftJoin('guru as g', 'g.id_guru', '=', 'vg.id_guru'))
            ->select($teacherSelect)
            ->selectSub(
                DB::table('guru_kelas as gk')
                    ->join('kelas as kl', 'kl.id_kelas', '=', 'gk.id_kelas')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'kl.id_tahun_ajaran')
                    ->whereColumn('gk.id_guru', 'vg.id_guru')
                    ->where('ta.is_aktif', true)
                    ->selectRaw($groupConcatExpr),
                'kelompok_diampu'
            )
            ->selectSub(
                DB::table('guru_kelas as gk')
                    ->join('kelas as kl', 'kl.id_kelas', '=', 'gk.id_kelas')
                    ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'kl.id_tahun_ajaran')
                    ->whereColumn('gk.id_guru', 'vg.id_guru')
                    ->where('ta.is_aktif', true)
                    ->selectRaw($classConcatExpr),
                'kelas_diampu'
            )
            ->orderBy('vg.nama_lengkap');
    }

    private function studentsQuery(array $scope, string $role): Builder
    {
        $hasNoInduk = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'no_induk');
        $hasBirthDate = Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'tanggal_lahir');
        $showFamilyContacts = $this->hasTableOrView('v_keluarga_lengkap') && in_array($role, ['admin', 'parent'], true);

        $select = [
            'v.id_siswa',
            'v.nama_lengkap',
            'v.jenis_kelamin',
            'v.nama_kelas',
            'v.kelompok',
            'v.tahun_ajaran',
            'v.nik_samar',
            'v.nisn_samar',
        ];
        if ($hasNoInduk) {
            $select[] = 's.no_induk';
        }
        if ($hasBirthDate) {
            $select[] = 's.tanggal_lahir';
        }
        if ($showFamilyContacts) {
            $parentExpr = DB::connection()->getDriverName() === 'sqlite'
                ? "COALESCE(vf.nama_ayah, vf.nama_ibu, '')"
                : "NULLIF(CONCAT_WS(' / ', NULLIF(vf.nama_ayah, ''), NULLIF(vf.nama_ibu, '')), '')";
            $select[] = DB::raw($parentExpr.' as nama_orang_tua');
            $select[] = 'vf.no_hp_utama';
        }

        $query = DB::table('v_siswa_terlindungi as v')
            ->leftJoin('siswa as s', 's.id_siswa', '=', 'v.id_siswa');

        if ($showFamilyContacts) {
            $query->leftJoin('v_keluarga_lengkap as vf', 'vf.id_keluarga', '=', 's.id_keluarga');
        }

        if ($role === 'parent') {
            $query->whereIn('v.id_siswa', $scope['studentIds']);
        }

        return $query
            ->select($select)
            ->orderBy('v.nama_lengkap');
    }

    private function teacherStudentsQuery(array $scope): Builder
    {
        $select = [
            's.id_siswa',
            's.nama_lengkap',
            's.jenis_kelamin',
            'k.nama_kelas',
            'k.kelompok',
            'ta.nama as tahun_ajaran',
        ];
        if (Schema::hasColumn('siswa', 'no_induk')) {
            $select[] = 's.no_induk';
        }
        if (Schema::hasColumn('siswa', 'nama_panggilan')) {
            $select[] = 's.nama_panggilan';
        }

        return DB::table('rombel_siswa as r')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->whereIn('r.id_kelas', $scope['classIds'])
            ->where('r.status', 'Aktif')
            ->where('ta.is_aktif', true)
            ->select($select)
            ->distinct()
            ->orderBy('s.nama_lengkap')
            ->orderBy('k.nama_kelas');
    }

    private function usersQuery(): Builder
    {
        $query = DB::table('users as u')
            ->select([
                'u.id_user',
                'u.name',
                'u.email',
                'u.role',
                'u.is_active',
            ]);

        if (Schema::hasTable('keluarga') && Schema::hasTable('siswa')) {
            $childrenConcatExpr = DB::connection()->getDriverName() === 'sqlite'
                ? "GROUP_CONCAT(s.nama_lengkap, ', ')"
                : "GROUP_CONCAT(DISTINCT s.nama_lengkap ORDER BY s.nama_lengkap SEPARATOR ', ')";

            $query->selectSub(
                DB::table('keluarga as f')
                    ->join('siswa as s', 's.id_keluarga', '=', 'f.id_keluarga')
                    ->whereColumn('f.id_user', 'u.id_user')
                    ->selectRaw($childrenConcatExpr),
                'nama_anak'
            );
        }

        return $query->orderBy('u.name');
    }

    private function familyQuery(): Builder
    {
        $childrenConcatExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "GROUP_CONCAT(s.nama_lengkap, ', ')"
            : "GROUP_CONCAT(s.nama_lengkap ORDER BY s.nama_lengkap SEPARATOR ', ')";

        $query = DB::table('keluarga as f')
            ->leftJoin('v_keluarga_lengkap as vf', 'vf.id_keluarga', '=', 'f.id_keluarga')
            ->leftJoin('users as u', 'u.id_user', '=', 'f.id_user')
            ->select([
                'f.id_keluarga',
                'vf.nama_ayah',
                'vf.nama_ibu',
                'vf.no_hp_utama',
                'u.email as akun_orangtua',
                'f.no_kk',
                'f.alamat',
            ])
            ->selectSub(
                DB::table('siswa as s')
                    ->whereColumn('s.id_keluarga', 'f.id_keluarga')
                    ->selectRaw('COUNT(*)'),
                'jumlah_siswa'
            )
            ->selectSub(
                DB::table('siswa as s')
                    ->whereColumn('s.id_keluarga', 'f.id_keluarga')
                    ->selectRaw($childrenConcatExpr),
                'daftar_anak'
            )
            ->selectSub(
                DB::table('wali as w')
                    ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                    ->where('w.hubungan', 'Wali')
                    ->orderBy('w.id_wali')
                    ->limit(1)
                    ->select('w.nama_lengkap'),
                'nama_wali'
            )
            ->selectSub(
                DB::table('wali as w')
                    ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                    ->orderBy('w.id_wali')
                    ->limit(1)
                    ->select('w.id_wali'),
                'edit_wali_id'
            )
            ->selectSub(
                DB::table('wali as w')
                    ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                    ->orderBy('w.id_wali')
                    ->limit(1)
                    ->select('w.nama_lengkap'),
                'edit_wali_name'
            )
            ->selectSub(
                DB::table('wali as w')
                    ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                    ->orderBy('w.id_wali')
                    ->limit(1)
                    ->select('w.hubungan'),
                'edit_wali_relationship'
            )
            ->selectSub(
                DB::table('kontak_keluarga as k')
                    ->whereColumn('k.id_keluarga', 'f.id_keluarga')
                    ->orderBy('k.urutan')
                    ->limit(1)
                    ->select('k.nomor'),
                'edit_primary_phone'
            );

        if (Schema::hasTable('wali')) {
            foreach (['ayah' => 'Ayah', 'ibu' => 'Ibu'] as $slug => $rel) {
                foreach (['tempat_lahir', 'tanggal_lahir', 'pendidikan', 'pekerjaan'] as $col) {
                    if (Schema::hasColumn('wali', $col)) {
                        $query->selectSub(
                            DB::table('wali as w')
                                ->whereColumn('w.id_keluarga', 'f.id_keluarga')
                                ->where('w.hubungan', $rel)
                                ->orderBy('w.id_wali')
                                ->limit(1)
                                ->select('w.'.$col),
                            'edit_'.$slug.'_'.$col
                        );
                    }
                }
            }
        }

        return $query->orderBy('f.id_keluarga');
    }

    private function classQuery(array $scope, string $role): Builder
    {
        $select = [
            'k.id_kelas',
            'k.nama_kelas',
            'k.kelompok',
            'ta.nama as tahun_ajaran',
        ];
        if (Schema::hasColumn('kelas', 'kapasitas')) {
            $select[] = 'k.kapasitas';
        }

        $teacherConcatExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "GROUP_CONCAT(g.nama_lengkap, ' & ')"
            : "GROUP_CONCAT(g.nama_lengkap ORDER BY FIELD(gk.peran, 'Wali Kelas', 'Pendamping'), g.nama_lengkap SEPARATOR ' & ')";

        $query = DB::table('kelas as k')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->select($select)
            ->selectSub(
                DB::table('guru_kelas as gk')
                    ->join('guru as g', 'g.id_guru', '=', 'gk.id_guru')
                    ->whereColumn('gk.id_kelas', 'k.id_kelas')
                    ->selectRaw($teacherConcatExpr),
                'wali_kelas'
            )
            ->selectSub(
                DB::table('rombel_siswa as r')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('r.id_kelas', 'k.id_kelas')
                    ->where('r.status', 'Aktif'),
                'jumlah_siswa'
            );

        if ($role === 'teacher' || $role === 'parent') {
            $query->whereIn('k.id_kelas', $scope['classIds']);
        }

        return $query->orderByDesc('ta.tahun_mulai')->orderBy('k.nama_kelas');
    }

    private function lessonQuery(array $scope, string $role): Builder
    {
        $select = [
            'rp.id_rencana',
            'rp.tanggal',
            'k.nama_kelas',
            'rp.tema',
            'rp.subtema',
            'rp.kegiatan',
            'rp.alat_bahan',
            'g.nama_lengkap as nama_guru',
            'rp.status',
        ];
        if (Schema::hasColumn('rencana_pembelajaran', 'jenis')) {
            $select[] = 'rp.jenis';
        }
        if (Schema::hasColumn('rencana_pembelajaran', 'tujuan')) {
            $select[] = 'rp.tujuan';
        }

        $query = DB::table('rencana_pembelajaran as rp')
            ->join('kelas as k', 'k.id_kelas', '=', 'rp.id_kelas')
            ->join('guru as g', 'g.id_guru', '=', 'rp.id_guru')
            ->select($select);

        if ($role === 'teacher') {
            $query->whereIn('rp.id_kelas', $scope['classIds'])
                ->where('g.id_user', auth()->id());
        }

        return $query->orderByDesc('rp.tanggal');
    }

    private function iqroQuery(array $scope, string $role): Builder
    {
        $iqroSelect = [
            'i.id_rombel',
            's.nama_lengkap',
            'i.kategori',
            'i.indikator',
            'i.semester_1',
            'i.semester_2',
        ];
        if (Schema::hasColumn('v_rapor_iqro', 'id_indikator')) {
            $iqroSelect[] = 'i.id_indikator';
        } elseif (Schema::hasTable('indikator_iqro')) {
            $iqroSelect[] = 'ind.id_indikator';
        }

        $query = DB::table('v_rapor_iqro as i')
            ->join('siswa as s', 's.id_siswa', '=', 'i.id_siswa')
            ->when(
                ! Schema::hasColumn('v_rapor_iqro', 'id_indikator') && Schema::hasTable('indikator_iqro'),
                fn (Builder $q) => $q->leftJoin('indikator_iqro as ind', function ($join): void {
                    $join->on('ind.nama', '=', 'i.indikator')
                        ->on('ind.kategori', '=', 'i.kategori');
                })
            )
            ->select($iqroSelect);

        if ($role === 'teacher') {
            $query->whereIn('i.id_rombel', $scope['rosterIds']);
        } elseif ($role === 'parent') {
            $query->whereIn('i.id_siswa', $scope['studentIds']);
        }

        return $query->orderBy('s.nama_lengkap')->orderBy('i.urutan');
    }

    private function portfolioQuery(array $scope, string $role): Builder
    {
        $query = DB::table('portofolio as p')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 'p.id_rombel')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->select([
                'p.id_portofolio',
                's.nama_lengkap',
                'k.nama_kelas',
                'p.tanggal',
                'p.narasi',
                'p.foto',
            ]);

        if ($role === 'teacher') {
            $query->whereIn('r.id_kelas', $scope['classIds']);
        } elseif ($role === 'parent') {
            $query->whereIn('r.id_siswa', $scope['studentIds']);
        }

        return $query->orderByDesc('p.tanggal');
    }

    private function activityQuery(array $scope, string $role, int $userId): Builder
    {
        $query = DB::table('v_laporan_kegiatan')->select([
            'id_kegiatan', 'nama_kegiatan', 'jenis', 'tanggal', 'lokasi', 'kelas_terlibat',
            'laporan_sebelum', 'laporan_selama', 'laporan_sesudah',
        ]);

        if (in_array($role, ['teacher', 'parent'], true)) {
            $query->where(function (Builder $where) use ($scope, $role, $userId): void {
                $where->where('seluruh_sekolah', true)
                    ->orWhereExists(function (Builder $classActivity) use ($scope): void {
                        $classActivity->selectRaw('1')
                            ->from('kegiatan_kelas as kk')
                            ->whereColumn('kk.id_kegiatan', 'v_laporan_kegiatan.id_kegiatan')
                            ->whereIn('kk.id_kelas', $scope['classIds']);
                    });
                if ($role === 'teacher') {
                    $where->orWhereExists(function (Builder $createdActivity) use ($userId): void {
                        $createdActivity->selectRaw('1')
                            ->from('kegiatan as k')
                            ->whereColumn('k.id_kegiatan', 'v_laporan_kegiatan.id_kegiatan')
                            ->where('k.id_user_pembuat', $userId);
                    });
                }
            });
        }

        return $query->orderByDesc('id_kegiatan')->orderByDesc('tanggal');
    }

    private function adminPaymentsQuery(): Builder
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $studentConcat = $isSqlite
            ? "GROUP_CONCAT(DISTINCT s.nama_lengkap)"
            : "GROUP_CONCAT(DISTINCT s.nama_lengkap ORDER BY s.nama_lengkap SEPARATOR ', ')";

        $query = DB::table('v_pembayaran_detail as v')
            ->join('pembayaran as p', 'p.id_pembayaran', '=', 'v.id_pembayaran')
            ->select([
                'v.id_pembayaran',
                'v.no_kuitansi',
                'v.tanggal_bayar',
                'v.metode',
                'v.status',
                'v.jumlah_tagihan',
                'v.total_bayar',
                'p.catatan',
            ]);

        if (Schema::hasTable('alokasi_pembayaran') && Schema::hasTable('tagihan') && Schema::hasTable('rombel_siswa') && Schema::hasTable('siswa')) {
            $query->selectSub(
                DB::table('alokasi_pembayaran as a')
                    ->join('tagihan as t', 't.id_tagihan', '=', 'a.id_tagihan')
                    ->join('rombel_siswa as r', 'r.id_rombel', '=', 't.id_rombel')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->whereColumn('a.id_pembayaran', 'v.id_pembayaran')
                    ->selectRaw($studentConcat),
                'nama_siswa'
            );
        } else {
            $query->addSelect(DB::raw("'' as nama_siswa"));
        }

        return $query->orderByDesc('v.tanggal_bayar');
    }

    private function paymentRecapQuery(): Builder
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $query = DB::table('v_rekap_pembayaran_bulanan as vr')
            ->select([
                'vr.bulan',
                'vr.jenis_biaya',
                'vr.metode',
                'vr.jumlah_kuitansi',
                'vr.total_diterima',
            ]);

        if (Schema::hasTable('pembayaran') && Schema::hasTable('alokasi_pembayaran') && Schema::hasTable('tagihan') && Schema::hasTable('jenis_biaya') && Schema::hasTable('rombel_siswa') && Schema::hasTable('siswa')) {
            $monthExpr = $isSqlite
                ? "strftime('%Y-%m', p.tanggal_bayar)"
                : "DATE_FORMAT(p.tanggal_bayar, '%Y-%m')";
            $studentConcat = $isSqlite
                ? "GROUP_CONCAT(DISTINCT s.nama_lengkap)"
                : "GROUP_CONCAT(DISTINCT s.nama_lengkap ORDER BY s.nama_lengkap SEPARATOR ', ')";

            $query->selectSub(
                DB::table('pembayaran as p')
                    ->join('alokasi_pembayaran as a', 'a.id_pembayaran', '=', 'p.id_pembayaran')
                    ->join('tagihan as t', 't.id_tagihan', '=', 'a.id_tagihan')
                    ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 't.id_jenis_biaya')
                    ->join('rombel_siswa as r', 'r.id_rombel', '=', 't.id_rombel')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->where('p.status', 'Terverifikasi')
                    ->whereRaw("{$monthExpr} = vr.bulan")
                    ->whereColumn('jb.nama', 'vr.jenis_biaya')
                    ->whereColumn('p.metode', 'vr.metode')
                    ->selectRaw($studentConcat),
                'daftar_siswa'
            );
        } else {
            $query->addSelect(DB::raw("'' as daftar_siswa"));
        }

        return $query->orderByDesc('vr.bulan');
    }

    private function parentPaymentsQuery(array $scope): Builder
    {
        $isMysql = DB::connection()->getDriverName() === 'mysql';
        $receiptExpr = $isMysql
            ? 'fn_no_kuitansi(p.id_pembayaran, p.tanggal_bayar)'
            : "'KWT-' || COALESCE(strftime('%Y', p.tanggal_bayar), '2026') || '-' || printf('%05d', p.id_pembayaran)";
        $studentConcat = $isMysql
            ? "GROUP_CONCAT(DISTINCT s.nama_lengkap ORDER BY s.nama_lengkap SEPARATOR ', ')"
            : "GROUP_CONCAT(DISTINCT s.nama_lengkap)";

        return DB::table('pembayaran as p')
            ->join('alokasi_pembayaran as a', 'a.id_pembayaran', '=', 'p.id_pembayaran')
            ->join('tagihan as t', 't.id_tagihan', '=', 'a.id_tagihan')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 't.id_rombel')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->whereIn('r.id_siswa', $scope['studentIds'])
            ->select([
                'p.id_pembayaran',
                DB::raw("{$receiptExpr} as no_kuitansi"),
                DB::raw("{$studentConcat} as nama_siswa"),
                'p.tanggal_bayar',
                'p.metode',
                'p.status',
                'p.catatan',
            ])
            ->selectRaw('COUNT(DISTINCT t.id_tagihan) as jumlah_tagihan')
            ->selectRaw('SUM(a.jumlah) as total_bayar')
            ->groupBy('p.id_pembayaran', 'p.tanggal_bayar', 'p.metode', 'p.status', 'p.catatan')
            ->orderByDesc('p.tanggal_bayar');
    }

    private function parentTasksQuery(array $scope): Builder
    {
        return DB::table('tugas as t')
            ->join('rombel_siswa as r', 'r.id_kelas', '=', 't.id_kelas')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->leftJoin('pengumpulan_tugas as pt', function ($join): void {
                $join->on('pt.id_tugas', '=', 't.id_tugas')
                    ->on('pt.id_rombel', '=', 'r.id_rombel');
            })
            ->whereIn('r.id_siswa', $scope['studentIds'])
            ->where('r.status', 'Aktif')
            ->select([
                't.judul',
                's.nama_lengkap',
                'pt.dikumpulkan_pada',
                't.tenggat',
                'pt.nilai',
            ])
            ->selectRaw(
                "CASE WHEN pt.id_pengumpulan IS NULL THEN 'Belum dikumpulkan' "
                ."WHEN pt.nilai IS NOT NULL THEN 'Dinilai' "
                ."WHEN DATE(pt.dikumpulkan_pada) > t.tenggat THEN 'Terlambat' "
                ."ELSE 'Dikumpulkan' END as status"
            )
            ->orderByDesc('t.tenggat');
    }

    private function savingsQuery(array $scope, string $role): Builder
    {
        $query = DB::table('transaksi_tabungan as tt')
            ->join('siswa as s', 's.id_siswa', '=', 'tt.id_siswa')
            ->select([
                'tt.id_transaksi',
                'tt.id_siswa',
                's.nama_lengkap',
                'tt.tanggal',
                'tt.jenis',
                'tt.jumlah',
                'tt.metode',
                'tt.keterangan',
            ]);

        if ($role === 'parent') {
            $query->whereIn('tt.id_siswa', $scope['studentIds']);
        }

        return $query->orderByDesc('tt.tanggal');
    }

    private function summaryFor(string $role, array $scope, ?User $user = null): array
    {
        if (in_array($role, ['admin', 'principal'], true)) {
            $overview = DB::table('v_dashboard_kepala_sekolah')->first();

            return [
                ['label' => 'Siswa aktif', 'value' => $overview->siswa_aktif ?? 0],
                ['label' => 'Pendaftaran menunggu', 'value' => $overview->pendaftar_menunggu ?? 0],
                ['label' => 'Penerimaan bulan ini', 'value' => $this->rupiah($overview->penerimaan_bulan_ini ?? 0)],
                ['label' => 'Total tunggakan', 'value' => $this->rupiah($overview->total_tunggakan ?? 0)],
                ['label' => 'Kehadiran hari ini', 'value' => ($overview->persen_hadir_hari_ini ?? 0).'%'],
                ['label' => 'Saldo tabungan', 'value' => $this->rupiah($overview->total_saldo_tabungan ?? 0)],
            ];
        }

        if ($role === 'teacher') {
            $activeStudents = DB::table('rombel_siswa')
                ->whereIn('id_kelas', $scope['classIds'])
                ->where('status', 'Aktif')
                ->distinct()
                ->count('id_siswa');
            $todayAttendance = DB::table('absensi')
                ->whereIn('id_rombel', DB::table('rombel_siswa')
                    ->select('id_rombel')
                    ->whereIn('id_kelas', $scope['classIds'])
                    ->where('status', 'Aktif'))
                ->whereDate('tanggal', now('Asia/Jakarta')->toDateString())
                ->count();

            return [
                ['label' => 'Siswa di kelas', 'value' => $activeStudents],
                ['label' => 'Absensi tercatat hari ini', 'value' => $todayAttendance],
                ['label' => 'Rencana pembelajaran', 'value' => DB::table('rencana_pembelajaran')->whereIn('id_kelas', $scope['classIds'])->count()],
            ];
        }

        if ($user instanceof User && DB::connection()->getDriverName() === 'mysql') {
            $sets = $this->callReadProcedure('CALL sp_portal_ringkasan_anak(?)', [(int) $user->getKey()]);
            $children = collect($sets[0] ?? []);
            $unpaid = DB::table('v_tagihan_detail')
                ->whereIn('id_siswa', $scope['studentIds'])
                ->where('sisa', '>', 0)
                ->sum('sisa');

            return [
                ['label' => 'Anak terhubung', 'value' => $children->isNotEmpty() ? $children->count() : count($scope['studentIds'])],
                ['label' => 'Tagihan belum lunas', 'value' => $this->rupiah($unpaid)],
                ['label' => 'Saldo tabungan', 'value' => $this->rupiah($children->sum('saldo_tabungan'))],
            ];
        }

        $unpaid = DB::table('v_tagihan_detail')
            ->whereIn('id_siswa', $scope['studentIds'])
            ->where('sisa', '>', 0)
            ->sum('sisa');

        return [
            ['label' => 'Anak terhubung', 'value' => count($scope['studentIds'])],
            ['label' => 'Tagihan belum lunas', 'value' => $this->rupiah($unpaid)],
            ['label' => 'Saldo tabungan', 'value' => $this->rupiah(
                DB::table('v_saldo_tabungan')->whereIn('id_siswa', $scope['studentIds'])->sum('saldo')
            )],
        ];
    }

    /**
     * Execute a read-only MySQL stored procedure and drain all result sets cleanly.
     *
     * @param  array<int, mixed>  $bindings
     * @return array<int, array<int, object>>
     */
    private function callReadProcedure(string $sql, array $bindings): array
    {
        $pdo = DB::connection()->getPdo();
        $statement = $pdo->prepare($sql);
        $statement->execute($bindings);
        $resultSets = [];
        do {
            if ($statement->columnCount() > 0) {
                $resultSets[] = $statement->fetchAll(\PDO::FETCH_OBJ);
            }
        } while ($statement->nextRowset());
        $statement->closeCursor();

        return $resultSets;
    }

    private function roleName(string $role): string
    {
        return [
            'admin' => 'Administrator',
            'principal' => 'Kepala Sekolah',
            'teacher' => 'Guru',
            'parent' => 'Orang Tua',
        ][$role] ?? 'Pengguna';
    }

    private function rupiah(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    /**
     * Build real-time student progress chart payload for the parent dashboard.
     *
     * @return array{updatedAt: string, children: array<int, array<string, mixed>>}
     */
    private function parentProgressChartData(array $scope): array
    {
        $updatedAt = now('Asia/Jakarta')->format('H:i:s');
        $studentIds = $scope['studentIds'] ?? [];
        if ($studentIds === [] || ! Schema::hasTable('rombel_siswa') || ! Schema::hasTable('siswa') || ! Schema::hasTable('kelas')) {
            return ['updatedAt' => $updatedAt, 'children' => []];
        }

        $rosters = DB::table('rombel_siswa as r')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->whereIn('r.id_siswa', $studentIds)
            ->where('r.status', 'Aktif')
            ->orderBy('s.nama_lengkap')
            ->get([
                'r.id_rombel',
                'r.id_kelas',
                's.id_siswa',
                's.nama_lengkap',
                'k.nama_kelas',
                'k.kelompok',
            ]);

        $monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $now = now('Asia/Jakarta');
        $recentMonths = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $now->copy()->startOfMonth()->subMonths($i);
            $recentMonths[] = [
                'key' => $m->format('Y-m'),
                'label' => $monthLabels[(int) $m->month - 1].' '.$m->format('y'),
            ];
        }

        $children = [];
        foreach ($rosters as $roster) {
            $rosterId = (int) $roster->id_rombel;
            $classId = (int) $roster->id_kelas;

            // 1. Attendance trend (last 6 months)
            $attendanceByMonth = [];
            $totals = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0];
            if (Schema::hasTable('absensi')) {
                $rows = DB::table('absensi')
                    ->where('id_rombel', $rosterId)
                    ->where('tanggal', '>=', $now->copy()->startOfMonth()->subMonths(5)->toDateString())
                    ->get(['tanggal', 'status']);

                foreach ($rows as $row) {
                    $ym = substr((string) $row->tanggal, 0, 7);
                    $attendanceByMonth[$ym] ??= ['hadir' => 0, 'total' => 0];
                    $attendanceByMonth[$ym]['total']++;
                    $status = (string) $row->status;
                    if ($status === 'Hadir') {
                        $attendanceByMonth[$ym]['hadir']++;
                        $totals['hadir']++;
                    } elseif ($status === 'Izin') {
                        $totals['izin']++;
                    } elseif ($status === 'Sakit') {
                        $totals['sakit']++;
                    } elseif ($status === 'Alfa') {
                        $totals['alfa']++;
                    }
                }
            }

            $attendanceSeries = [];
            foreach ($recentMonths as $m) {
                $bucket = $attendanceByMonth[$m['key']] ?? ['hadir' => 0, 'total' => 0];
                $pct = $bucket['total'] > 0 ? round(($bucket['hadir'] / $bucket['total']) * 100, 1) : null;
                $attendanceSeries[] = [
                    'label' => $m['label'],
                    'percent' => $pct,
                    'hadir' => $bucket['hadir'],
                    'total' => $bucket['total'],
                ];
            }

            // 2. Iqro progress distribution (BB / MB / BSH / BSB)
            $iqroCounts = ['BB' => 0, 'MB' => 0, 'BSH' => 0, 'BSB' => 0];
            $iqroScoreSum = 0;
            $iqroTotal = 0;
            $scaleWeights = ['BB' => 25, 'MB' => 50, 'BSH' => 75, 'BSB' => 100];
            if (Schema::hasTable('nilai_iqro')) {
                $iqroRows = DB::table('nilai_iqro')
                    ->where('id_rombel', $rosterId)
                    ->get(['skala']);
                foreach ($iqroRows as $row) {
                    $scale = (string) $row->skala;
                    if (array_key_exists($scale, $iqroCounts)) {
                        $iqroCounts[$scale]++;
                        $iqroScoreSum += $scaleWeights[$scale];
                        $iqroTotal++;
                    }
                }
            }
            $iqroAverage = $iqroTotal > 0 ? round($iqroScoreSum / $iqroTotal, 1) : 0;

            // 3. Tasks & Portfolio progress
            $taskStats = ['total' => 0, 'graded' => 0, 'submitted' => 0, 'pending' => 0];
            if (Schema::hasTable('tugas') && Schema::hasTable('pengumpulan_tugas')) {
                $classTasks = DB::table('tugas')
                    ->where('id_kelas', $classId)
                    ->pluck('id_tugas')
                    ->all();
                $taskStats['total'] = count($classTasks);
                if ($classTasks !== []) {
                    $submissions = DB::table('pengumpulan_tugas')
                        ->where('id_rombel', $rosterId)
                        ->whereIn('id_tugas', $classTasks)
                        ->get(['nilai']);
                    foreach ($submissions as $sub) {
                        if ($sub->nilai !== null) {
                            $taskStats['graded']++;
                        } else {
                            $taskStats['submitted']++;
                        }
                    }
                    $taskStats['pending'] = max(0, $taskStats['total'] - $taskStats['graded'] - $taskStats['submitted']);
                }
            }

            $portfolioCount = Schema::hasTable('portofolio')
                ? DB::table('portofolio')->where('id_rombel', $rosterId)->count()
                : 0;
            $latestPortfolio = Schema::hasTable('portofolio')
                ? DB::table('portofolio')
                    ->where('id_rombel', $rosterId)
                    ->orderByDesc('tanggal')
                    ->first(['tanggal', 'narasi'])
                : null;

            $aspectHistory = [];
            $latestAspects = null;
            if (Schema::hasTable('grafik_perkembangan')) {
                $metricRows = DB::table('grafik_perkembangan')
                    ->where('id_rombel', $rosterId)
                    ->orderByDesc('tanggal')
                    ->orderByDesc('id')
                    ->limit(8)
                    ->get([
                        'tanggal',
                        'agama_budi_pekerti',
                        'jati_diri',
                        'literasi_steam',
                        'motorik_sosial',
                        'catatan',
                    ])
                    ->reverse()
                    ->values();

                foreach ($metricRows as $metric) {
                    $avg = round((
                        (int) $metric->agama_budi_pekerti
                        + (int) $metric->jati_diri
                        + (int) $metric->literasi_steam
                        + (int) $metric->motorik_sosial
                    ) / 4, 1);
                    $aspectHistory[] = [
                        'tanggal' => (string) $metric->tanggal,
                        'agama_budi_pekerti' => (int) $metric->agama_budi_pekerti,
                        'jati_diri' => (int) $metric->jati_diri,
                        'literasi_steam' => (int) $metric->literasi_steam,
                        'motorik_sosial' => (int) $metric->motorik_sosial,
                        'average' => $avg,
                        'catatan' => $metric->catatan,
                    ];
                }
                if ($aspectHistory !== []) {
                    $latestAspects = $aspectHistory[count($aspectHistory) - 1];
                }
            }

            $children[] = [
                'id_siswa' => (int) $roster->id_siswa,
                'nama_lengkap' => (string) $roster->nama_lengkap,
                'nama_kelas' => (string) $roster->nama_kelas,
                'kelompok' => (string) $roster->kelompok,
                'aspects' => [
                    'latest' => $latestAspects,
                    'history' => $aspectHistory,
                ],
                'attendance' => [
                    'series' => $attendanceSeries,
                    'totals' => $totals,
                ],
                'iqro' => [
                    'counts' => $iqroCounts,
                    'total' => $iqroTotal,
                    'average' => $iqroAverage,
                ],
                'tasks' => $taskStats,
                'portfolio' => [
                    'count' => $portfolioCount,
                    'latestDate' => $latestPortfolio->tanggal ?? null,
                    'latestNote' => $latestPortfolio ? \Illuminate\Support\Str::limit((string) $latestPortfolio->narasi, 110) : null,
                ],
            ];
        }

        return [
            'updatedAt' => $updatedAt,
            'children' => $children,
        ];
    }

    private function hasTableOrView(string $name): bool
    {
        return Schema::hasTable($name) || Schema::hasView($name);
    }

    private function resolvePrincipalName(): string
    {
        if (Schema::hasTable('guru')) {
            $kepsek = DB::table('guru')
                ->where('jabatan', 'Kepala Sekolah')
                ->when(Schema::hasColumn('guru', 'status'), fn ($q) => $q->where('status', 'Aktif'))
                ->first();
            if ($kepsek) {
                $full = trim(($kepsek->nama_lengkap ?? '').(! empty($kepsek->gelar_belakang) ? ', '.$kepsek->gelar_belakang : ''));
                if ($full !== '') {
                    return $full;
                }
            }
        }

        return 'Sri Hariati, S.Pt., S.Pd.AUD';
    }

    private function resolvePaymentSettings(): ?object
    {
        if (! Schema::hasTable('payment_settings')) {
            return null;
        }

        return DB::table('payment_settings')->first();
    }
}
