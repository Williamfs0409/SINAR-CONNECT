<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ImageUploadService;
use App\Support\PasswordPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SchoolFeatureController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploads) {}

    public function updateStudentProfile(Request $request, int $studentId): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'nama_panggilan' => ['nullable', 'string', 'max:100'],
            'nik' => ['nullable', 'digits:16'],
            'nisn' => ['nullable', 'digits:10'],
            'no_induk' => ['nullable', 'string', 'max:30'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date', 'before_or_equal:today'],
            'jenis_kelamin' => ['required', Rule::in(['Laki-Laki', 'Perempuan'])],
            'agama' => ['nullable', 'string', 'max:30'],
            'anak_ke' => ['nullable', 'integer', 'min:1', 'max:20'],
            'alamat_domisili' => ['nullable', 'string', 'max:2000'],
        ]);

        $exists = DB::table('siswa')->where('id_siswa', $studentId)->exists();
        abort_unless($exists, 404);

        $payload = [
            'nama_lengkap' => $data['nama_lengkap'],
            'nama_panggilan' => $data['nama_panggilan'] ?? null,
            'tempat_lahir' => $data['tempat_lahir'] ?? null,
            'tanggal_lahir' => $data['tanggal_lahir'],
            'jenis_kelamin' => $data['jenis_kelamin'],
            'alamat_domisili' => $data['alamat_domisili'] ?? null,
            'updated_at' => now(),
        ];

        foreach (['nik', 'nisn', 'no_induk', 'agama', 'anak_ke'] as $optionalColumn) {
            if (array_key_exists($optionalColumn, $data) && Schema::hasColumn('siswa', $optionalColumn)) {
                $payload[$optionalColumn] = $data[$optionalColumn];
            }
        }

        DB::table('siswa')->where('id_siswa', $studentId)->update($payload);

        return back()->with('status', 'Profil siswa berhasil diperbarui.');
    }

    public function storeStudent(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_keluarga' => ['nullable', 'integer', Rule::exists('keluarga', 'id_keluarga')],
            'nama_ayah' => ['nullable', 'string', 'max:100'],
            'nama_ibu' => ['nullable', 'string', 'max:100'],
            'nomor_telepon' => ['nullable', 'string', 'max:16'],
            'no_kk' => ['nullable', 'digits:16'],
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'nama_panggilan' => ['nullable', 'string', 'max:100'],
            'nik' => ['nullable', 'digits:16', Rule::unique('siswa', 'nik')],
            'nisn' => ['nullable', 'digits:10', Rule::unique('siswa', 'nisn')],
            'no_induk' => ['nullable', 'string', 'max:30', Rule::unique('siswa', 'no_induk')],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date', 'before_or_equal:today'],
            'jenis_kelamin' => ['required', Rule::in(['Laki-Laki', 'Perempuan'])],
            'agama' => ['nullable', 'string', 'max:30'],
            'anak_ke' => ['nullable', 'integer', 'min:1', 'max:20'],
            'alamat_domisili' => ['nullable', 'string', 'max:2000'],
            'id_kelas' => ['nullable', 'integer', Rule::exists('kelas', 'id_kelas')],
            'id_diskon' => ['nullable', 'integer'],
        ]);

        if (empty($data['id_keluarga']) && ! filled($data['nama_ayah'] ?? null) && ! filled($data['nama_ibu'] ?? null)) {
            throw ValidationException::withMessages([
                'id_keluarga' => 'Pilih keluarga yang sudah ada atau isi minimal nama Ayah/Ibu untuk membuat keluarga baru.',
            ]);
        }

        DB::transaction(function () use ($data): void {
            $familyId = $data['id_keluarga'] ?? null;
            if (! $familyId) {
                $familyId = DB::table('keluarga')->insertGetId([
                    'no_kk' => $data['no_kk'] ?? null,
                    'alamat' => $data['alamat_domisili'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if (filled($data['nama_ayah'] ?? null)) {
                    DB::table('wali')->insert([
                        'id_keluarga' => $familyId,
                        'hubungan' => 'Ayah',
                        'nama_lengkap' => $data['nama_ayah'],
                        'created_at' => now(),
                    ]);
                }
                if (filled($data['nama_ibu'] ?? null)) {
                    DB::table('wali')->insert([
                        'id_keluarga' => $familyId,
                        'hubungan' => 'Ibu',
                        'nama_lengkap' => $data['nama_ibu'],
                        'created_at' => now(),
                    ]);
                }
                if (filled($data['nomor_telepon'] ?? null)) {
                    DB::table('kontak_keluarga')->insert([
                        'id_keluarga' => $familyId,
                        'nomor' => $data['nomor_telepon'],
                        'urutan' => 1,
                    ]);
                }
            }

            $studentPayload = [
                'id_keluarga' => $familyId,
                'nama_lengkap' => $data['nama_lengkap'],
                'nama_panggilan' => $data['nama_panggilan'] ?? null,
                'tempat_lahir' => $data['tempat_lahir'] ?? null,
                'tanggal_lahir' => $data['tanggal_lahir'],
                'jenis_kelamin' => $data['jenis_kelamin'],
                'alamat_domisili' => $data['alamat_domisili'] ?? null,
                'created_at' => now(),
            ];
            foreach (['nik', 'nisn', 'no_induk', 'agama', 'anak_ke'] as $col) {
                if (Schema::hasColumn('siswa', $col)) {
                    $studentPayload[$col] = $data[$col] ?? ($col === 'agama' ? 'Islam' : null);
                }
            }

            $studentId = DB::table('siswa')->insertGetId($studentPayload);

            if (! empty($data['id_kelas']) && Schema::hasTable('rombel_siswa')) {
                $this->assertClassHasCapacity((int) $data['id_kelas'], $studentId);
                $rombelPayload = [
                    'id_siswa' => $studentId,
                    'id_kelas' => (int) $data['id_kelas'],
                    'status' => 'Aktif',
                    'tanggal_masuk' => now()->toDateString(),
                    'created_at' => now(),
                ];
                if (Schema::hasColumn('rombel_siswa', 'id_diskon')) {
                    $rombelPayload['id_diskon'] = ($data['id_diskon'] ?? null) ?: null;
                }
                DB::table('rombel_siswa')->insert($rombelPayload);
            }
        });

        return back()->with('status', 'Data siswa baru berhasil ditambahkan.');
    }

    public function placeStudent(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_siswa' => ['required', 'integer', Rule::exists('siswa', 'id_siswa')],
            'id_kelas' => ['required', 'integer', Rule::exists('kelas', 'id_kelas')],
            'id_diskon' => ['nullable', 'integer'],
        ]);

        if ($this->isMysql()) {
            $activeRombel = DB::table('rombel_siswa as r')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->where('r.id_siswa', $data['id_siswa'])
                ->where('r.status', 'Aktif')
                ->first(['r.id_rombel', 'k.id_tahun_ajaran']);
            $targetYearId = DB::table('kelas')->where('id_kelas', $data['id_kelas'])->value('id_tahun_ajaran');

            if ($activeRombel && (int) $activeRombel->id_tahun_ajaran === (int) $targetYearId) {
                $this->callProcedure(
                    'CALL sp_tempatkan_siswa(?, ?)',
                    [(int) $activeRombel->id_rombel, (int) $data['id_kelas']],
                    'id_kelas'
                );

                if (Schema::hasColumn('rombel_siswa', 'id_diskon')) {
                    DB::table('rombel_siswa')
                        ->where('id_rombel', $activeRombel->id_rombel)
                        ->update([
                            'id_diskon' => ($data['id_diskon'] ?? null) ?: null,
                            'updated_at' => now(),
                        ]);
                }

                return back()->with('status', 'Penempatan kelas dan kategori diskon siswa berhasil diperbarui.');
            }
        }

        DB::transaction(function () use ($data): void {
            $this->assertClassHasCapacity((int) $data['id_kelas'], (int) $data['id_siswa']);

            $activeRombel = DB::table('rombel_siswa')
                ->where('id_siswa', $data['id_siswa'])
                ->where('status', 'Aktif')
                ->lockForUpdate()
                ->first();

            $updatePayload = [
                'id_kelas' => (int) $data['id_kelas'],
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('rombel_siswa', 'id_diskon')) {
                $updatePayload['id_diskon'] = ($data['id_diskon'] ?? null) ?: null;
            }

            if ($activeRombel) {
                DB::table('rombel_siswa')
                    ->where('id_rombel', $activeRombel->id_rombel)
                    ->update($updatePayload);
            } else {
                DB::table('rombel_siswa')->insert([
                    'id_siswa' => (int) $data['id_siswa'],
                    'id_kelas' => (int) $data['id_kelas'],
                    'id_diskon' => Schema::hasColumn('rombel_siswa', 'id_diskon') ? (($data['id_diskon'] ?? null) ?: null) : null,
                    'status' => 'Aktif',
                    'tanggal_masuk' => now()->toDateString(),
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with('status', 'Penempatan kelas dan kategori diskon siswa berhasil diperbarui.');
    }

    public function updateFamilyProfile(Request $request, int $familyId): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'no_kk' => ['nullable', 'digits:16'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'wali_name' => ['nullable', 'string', 'max:100'],
            'hubungan' => ['required_with:wali_name', 'nullable', Rule::in(['Ayah', 'Ibu', 'Wali'])],
            'nama_ayah' => ['nullable', 'string', 'max:100'],
            'tempat_lahir_ayah' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir_ayah' => ['nullable', 'date', 'before_or_equal:today'],
            'pendidikan_ayah' => ['nullable', 'string', 'max:30'],
            'pekerjaan_ayah' => ['nullable', 'string', 'max:100'],
            'nama_ibu' => ['nullable', 'string', 'max:100'],
            'tempat_lahir_ibu' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir_ibu' => ['nullable', 'date', 'before_or_equal:today'],
            'pendidikan_ibu' => ['nullable', 'string', 'max:30'],
            'pekerjaan_ibu' => ['nullable', 'string', 'max:100'],
            'nama_wali' => ['nullable', 'string', 'max:100'],
            'nomor' => ['nullable', 'string', 'max:16'],
        ]);

        DB::transaction(function () use ($familyId, $data): void {
            $family = DB::table('keluarga')
                ->where('id_keluarga', $familyId)
                ->lockForUpdate()
                ->first();
            abort_unless($family !== null, 404);

            DB::table('keluarga')->where('id_keluarga', $familyId)->update([
                'no_kk' => $data['no_kk'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'updated_at' => now(),
            ]);

            $hasBirthPlace = Schema::hasColumn('wali', 'tempat_lahir');
            $hasBirthDate = Schema::hasColumn('wali', 'tanggal_lahir');
            $hasEducation = Schema::hasColumn('wali', 'pendidikan');
            $hasOccupation = Schema::hasColumn('wali', 'pekerjaan');

            $upsertGuardian = function (string $relation, ?string $name, array $extra) use ($familyId, $hasBirthPlace, $hasBirthDate, $hasEducation, $hasOccupation): void {
                $existing = DB::table('wali')
                    ->where('id_keluarga', $familyId)
                    ->where('hubungan', $relation)
                    ->first();

                $extraPayload = [];
                if ($hasBirthPlace && array_key_exists('tempat_lahir', $extra)) {
                    $extraPayload['tempat_lahir'] = filled($extra['tempat_lahir']) ? $extra['tempat_lahir'] : null;
                }
                if ($hasBirthDate && array_key_exists('tanggal_lahir', $extra)) {
                    $extraPayload['tanggal_lahir'] = filled($extra['tanggal_lahir']) ? $extra['tanggal_lahir'] : null;
                }
                if ($hasEducation && array_key_exists('pendidikan', $extra)) {
                    $extraPayload['pendidikan'] = filled($extra['pendidikan']) ? $extra['pendidikan'] : null;
                }
                if ($hasOccupation && array_key_exists('pekerjaan', $extra)) {
                    $extraPayload['pekerjaan'] = filled($extra['pekerjaan']) ? $extra['pekerjaan'] : null;
                }

                if ($existing) {
                    $update = $extraPayload;
                    if (filled($name)) {
                        $update['nama_lengkap'] = $name;
                    }
                    if ($update !== []) {
                        $update['updated_at'] = now();
                        DB::table('wali')->where('id_wali', $existing->id_wali)->update($update);
                    }
                } elseif (filled($name)) {
                    DB::table('wali')->insert(array_merge([
                        'id_keluarga' => $familyId,
                        'hubungan' => $relation,
                        'nama_lengkap' => $name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ], $extraPayload));
                }
            };

            $hasStructuredFields = array_key_exists('nama_ayah', $data)
                || array_key_exists('nama_ibu', $data)
                || array_key_exists('nama_wali', $data)
                || array_key_exists('pekerjaan_ayah', $data)
                || array_key_exists('pekerjaan_ibu', $data);

            if ($hasStructuredFields) {
                $upsertGuardian('Ayah', $data['nama_ayah'] ?? null, [
                    'tempat_lahir' => $data['tempat_lahir_ayah'] ?? null,
                    'tanggal_lahir' => $data['tanggal_lahir_ayah'] ?? null,
                    'pendidikan' => $data['pendidikan_ayah'] ?? null,
                    'pekerjaan' => $data['pekerjaan_ayah'] ?? null,
                ]);
                $upsertGuardian('Ibu', $data['nama_ibu'] ?? null, [
                    'tempat_lahir' => $data['tempat_lahir_ibu'] ?? null,
                    'tanggal_lahir' => $data['tanggal_lahir_ibu'] ?? null,
                    'pendidikan' => $data['pendidikan_ibu'] ?? null,
                    'pekerjaan' => $data['pekerjaan_ibu'] ?? null,
                ]);
                if (filled($data['nama_wali'] ?? null)) {
                    $upsertGuardian('Wali', $data['nama_wali'], []);
                }
            } elseif (filled($data['wali_name'] ?? null)) {
                $matchingRelation = DB::table('wali')
                    ->where('id_keluarga', $familyId)
                    ->where('hubungan', $data['hubungan'])
                    ->first();

                if ($matchingRelation) {
                    DB::table('wali')->where('id_wali', $matchingRelation->id_wali)->update([
                        'nama_lengkap' => $data['wali_name'],
                        'updated_at' => now(),
                    ]);
                } else {
                    $guardianCount = DB::table('wali')->where('id_keluarga', $familyId)->count();
                    $firstGuardian = DB::table('wali')
                        ->where('id_keluarga', $familyId)
                        ->orderBy('id_wali')
                        ->first();

                    if ($guardianCount === 1 && $firstGuardian) {
                        DB::table('wali')->where('id_wali', $firstGuardian->id_wali)->update([
                            'nama_lengkap' => $data['wali_name'],
                            'hubungan' => $data['hubungan'],
                            'updated_at' => now(),
                        ]);
                    } else {
                        DB::table('wali')->insert([
                            'id_keluarga' => $familyId,
                            'nama_lengkap' => $data['wali_name'],
                            'hubungan' => $data['hubungan'],
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            if (filled($data['nomor'] ?? null)) {
                $contact = DB::table('kontak_keluarga')
                    ->where('id_keluarga', $familyId)
                    ->orderBy('urutan')
                    ->first();

                if ($contact) {
                    DB::table('kontak_keluarga')->where('id_kontak', $contact->id_kontak)
                        ->update(['nomor' => $data['nomor']]);
                } else {
                    DB::table('kontak_keluarga')->insert([
                        'id_keluarga' => $familyId,
                        'nomor' => $data['nomor'],
                        'urutan' => 1,
                    ]);
                }
            }
        });

        return back()->with('status', 'Data keluarga berhasil diperbarui.');
    }

    public function storeFamily(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'no_kk' => ['nullable', 'digits:16', Rule::unique('keluarga', 'no_kk')],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'nama_ayah' => ['nullable', 'string', 'max:100'],
            'tempat_lahir_ayah' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir_ayah' => ['nullable', 'date', 'before_or_equal:today'],
            'pendidikan_ayah' => ['nullable', 'string', 'max:30'],
            'pekerjaan_ayah' => ['nullable', 'string', 'max:100'],
            'nama_ibu' => ['nullable', 'string', 'max:100'],
            'tempat_lahir_ibu' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir_ibu' => ['nullable', 'date', 'before_or_equal:today'],
            'pendidikan_ibu' => ['nullable', 'string', 'max:30'],
            'pekerjaan_ibu' => ['nullable', 'string', 'max:100'],
            'nama_wali' => ['nullable', 'string', 'max:100'],
            'nomor' => ['nullable', 'string', 'max:16'],
        ]);

        if (! filled($data['nama_ayah'] ?? null) && ! filled($data['nama_ibu'] ?? null) && ! filled($data['nama_wali'] ?? null)) {
            throw ValidationException::withMessages([
                'nama_ayah' => 'Isi minimal salah satu nama orang tua/wali (Ayah, Ibu, atau Wali).',
            ]);
        }

        DB::transaction(function () use ($data): void {
            $familyId = DB::table('keluarga')->insertGetId([
                'no_kk' => $data['no_kk'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $hasBirthPlace = Schema::hasColumn('wali', 'tempat_lahir');
            $hasBirthDate = Schema::hasColumn('wali', 'tanggal_lahir');
            $hasEducation = Schema::hasColumn('wali', 'pendidikan');
            $hasOccupation = Schema::hasColumn('wali', 'pekerjaan');

            $guardianSpecs = [
                'Ayah' => ['name' => 'nama_ayah', 'birthplace' => 'tempat_lahir_ayah', 'birthdate' => 'tanggal_lahir_ayah', 'education' => 'pendidikan_ayah', 'occupation' => 'pekerjaan_ayah'],
                'Ibu' => ['name' => 'nama_ibu', 'birthplace' => 'tempat_lahir_ibu', 'birthdate' => 'tanggal_lahir_ibu', 'education' => 'pendidikan_ibu', 'occupation' => 'pekerjaan_ibu'],
                'Wali' => ['name' => 'nama_wali', 'birthplace' => null, 'birthdate' => null, 'education' => null, 'occupation' => null],
            ];

            foreach ($guardianSpecs as $relation => $spec) {
                if (filled($data[$spec['name']] ?? null)) {
                    $row = [
                        'id_keluarga' => $familyId,
                        'hubungan' => $relation,
                        'nama_lengkap' => $data[$spec['name']],
                        'created_at' => now(),
                    ];
                    if ($hasBirthPlace && $spec['birthplace'] && filled($data[$spec['birthplace']] ?? null)) {
                        $row['tempat_lahir'] = $data[$spec['birthplace']];
                    }
                    if ($hasBirthDate && $spec['birthdate'] && filled($data[$spec['birthdate']] ?? null)) {
                        $row['tanggal_lahir'] = $data[$spec['birthdate']];
                    }
                    if ($hasEducation && $spec['education'] && filled($data[$spec['education']] ?? null)) {
                        $row['pendidikan'] = $data[$spec['education']];
                    }
                    if ($hasOccupation && $spec['occupation'] && filled($data[$spec['occupation']] ?? null)) {
                        $row['pekerjaan'] = $data[$spec['occupation']];
                    }
                    DB::table('wali')->insert($row);
                }
            }

            if (filled($data['nomor'] ?? null)) {
                DB::table('kontak_keluarga')->insert([
                    'id_keluarga' => $familyId,
                    'nomor' => $data['nomor'],
                    'urutan' => 1,
                ]);
            }
        });

        return back()->with('status', 'Data keluarga baru berhasil ditambahkan.');
    }

    public function updateRegistrationStatus(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'is_open' => ['required', 'boolean'],
        ]);
        abort_unless(
            Schema::hasTable('registration_settings'),
            503,
            'Pengaturan pendaftaran belum tersedia. Terapkan migrasi terlebih dahulu.'
        );
        abort_unless(
            DB::table('registration_settings')->where('id', 1)->exists(),
            503,
            'Pengaturan pendaftaran belum diinisialisasi.'
        );

        DB::table('registration_settings')->where('id', 1)->update([
            'is_open' => (bool) $data['is_open'],
            'updated_at' => now(),
        ]);

        return redirect()
            ->route('dashboard.feature', ['section' => 'pendaftaran'])
            ->with('status', $data['is_open']
                ? 'Pendaftaran siswa baru berhasil dibuka.'
                : 'Pendaftaran siswa baru berhasil ditutup.');
    }

    public function updateUserProfile(Request $request, int $userId): RedirectResponse
    {
        $this->userFor(['admin']);
        abort_unless(DB::table('users')->where('id_user', $userId)->exists(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($userId, 'id_user')],
        ]);

        DB::table('users')->where('id_user', $userId)->update([
            ...$data,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Profil akun pengguna berhasil diperbarui.');
    }

    public function destroyStudent(Request $request, int $studentId): RedirectResponse
    {
        $this->userFor(['admin']);
        abort_unless(DB::table('siswa')->where('id_siswa', $studentId)->exists(), 404);

        if (! $request->boolean('force')) {
            $this->assertNoDeleteDependencies($studentId, [
                ['pendaftaran', 'id_siswa', 'pendaftaran'],
                ['rombel_siswa', 'id_siswa', 'riwayat kelas'],
                ['transaksi_tabungan', 'id_siswa', 'transaksi tabungan'],
            ], 'siswa');

            DB::table('siswa')->where('id_siswa', $studentId)->delete();

            return back()->with('status', 'Data siswa berhasil dihapus.');
        }

        // Lindungi siswa yang sudah memiliki transaksi keuangan (tagihan / tabungan)
        if (Schema::hasTable('transaksi_tabungan')
            && DB::table('transaksi_tabungan')->where('id_siswa', $studentId)->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Data siswa tidak dapat dihapus karena masih memiliki riwayat transaksi tabungan.',
            ]);
        }

        $rosterIds = Schema::hasTable('rombel_siswa')
            ? DB::table('rombel_siswa')->where('id_siswa', $studentId)->pluck('id_rombel')->all()
            : [];

        if ($rosterIds !== [] && Schema::hasTable('tagihan')
            && DB::table('tagihan')->whereIn('id_rombel', $rosterIds)->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Data siswa tidak dapat dihapus karena masih memiliki data tagihan/pembayaran.',
            ]);
        }

        DB::transaction(function () use ($studentId, $rosterIds): void {
            if (Schema::hasTable('pendaftaran')) {
                $registrationIds = DB::table('pendaftaran')
                    ->where('id_siswa', $studentId)
                    ->pluck('id_pendaftaran')
                    ->all();

                if ($registrationIds !== [] && Schema::hasTable('dokumen_pendaftaran')) {
                    $docPaths = DB::table('dokumen_pendaftaran')
                        ->whereIn('id_pendaftaran', $registrationIds)
                        ->pluck('file_path')
                        ->filter()
                        ->all();
                    foreach ($docPaths as $path) {
                        Storage::disk('local')->delete($path);
                    }
                    DB::table('dokumen_pendaftaran')->whereIn('id_pendaftaran', $registrationIds)->delete();
                }

                DB::table('pendaftaran')->where('id_siswa', $studentId)->delete();
            }

            if ($rosterIds !== []) {
                foreach (['absensi', 'nilai_iqro', 'pengumpulan_tugas', 'portofolio', 'rapor'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->whereIn('id_rombel', $rosterIds)->delete();
                    }
                }
                DB::table('rombel_siswa')->whereIn('id_rombel', $rosterIds)->delete();
            }

            DB::table('siswa')->where('id_siswa', $studentId)->delete();
        });

        return back()->with('status', 'Data siswa berhasil dihapus.');
    }

    public function destroyFamily(int $familyId): RedirectResponse
    {
        $this->userFor(['admin']);
        $family = DB::table('keluarga')->where('id_keluarga', $familyId)->first();
        abort_unless($family !== null, 404);

        $this->assertNoDeleteDependencies($familyId, [
            ['siswa', 'id_keluarga', 'data siswa'],
        ], 'keluarga');

        DB::transaction(function () use ($familyId): void {
            if (Schema::hasTable('kontak_keluarga')) {
                DB::table('kontak_keluarga')->where('id_keluarga', $familyId)->delete();
            }
            if (Schema::hasTable('wali')) {
                DB::table('wali')->where('id_keluarga', $familyId)->delete();
            }

            DB::table('keluarga')->where('id_keluarga', $familyId)->delete();
        });

        return back()->with('status', 'Data keluarga berhasil dihapus.');
    }

    public function destroyUser(int $userId): RedirectResponse
    {
        $this->userFor(['admin']);
        $target = DB::table('users')->where('id_user', $userId)->first();
        abort_unless($target !== null, 404);

        if ((int) auth()->id() === $userId) {
            throw ValidationException::withMessages([
                'delete' => 'Akun yang sedang digunakan tidak dapat dihapus.',
            ]);
        }

        if ($target->role === 'admin'
            && DB::table('users')->where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'delete' => 'Administrator aktif terakhir tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($userId): void {
            if (Schema::hasTable('keluarga') && Schema::hasColumn('keluarga', 'id_user')) {
                DB::table('keluarga')->where('id_user', $userId)->update(['id_user' => null]);
            }
            if (Schema::hasTable('guru') && Schema::hasColumn('guru', 'id_user')) {
                DB::table('guru')->where('id_user', $userId)->update(['id_user' => null]);
            }
            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('password_reset_requests')) {
                if (Schema::hasColumn('password_reset_requests', 'user_id')) {
                    DB::table('password_reset_requests')->where('user_id', $userId)->delete();
                }
                if (Schema::hasColumn('password_reset_requests', 'reviewed_by')) {
                    DB::table('password_reset_requests')->where('reviewed_by', $userId)->update(['reviewed_by' => null]);
                }
            }
            if (Schema::hasTable('messages')) {
                DB::table('messages')
                    ->where('sender_id', $userId)
                    ->orWhere('recipient_id', $userId)
                    ->delete();
            }

            DB::table('users')->where('id_user', $userId)->delete();
        });

        return back()->with('status', 'Akun pengguna berhasil dihapus.');
    }

    public function updateRegistration(Request $request, int $registrationId): RedirectResponse
    {
        $this->userFor(['admin', 'principal']);
        $registration = DB::table('pendaftaran')->where('id_pendaftaran', $registrationId)->first();
        abort_unless($registration !== null, 404);

        $data = $request->validate([
            'nama_calon' => ['nullable', 'string', 'max:100'],
            'kelompok_tujuan' => ['required', Rule::in(['KB', 'TK A', 'TK B'])],
            'catatan_verifikasi' => ['nullable', 'string', 'max:500'],
        ]);

        $payload = [
            'kelompok_tujuan' => $data['kelompok_tujuan'],
        ];
        if (! empty($data['nama_calon']) && Schema::hasColumn('pendaftaran', 'nama_calon')) {
            $payload['nama_calon'] = $data['nama_calon'];
        }
        if (Schema::hasColumn('pendaftaran', 'catatan_verifikasi')) {
            $payload['catatan_verifikasi'] = $data['catatan_verifikasi'] ?? null;
        } elseif (Schema::hasColumn('pendaftaran', 'catatan')) {
            $payload['catatan'] = $data['catatan_verifikasi'] ?? null;
        }
        if (Schema::hasColumn('pendaftaran', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        DB::table('pendaftaran')->where('id_pendaftaran', $registrationId)->update($payload);

        if (! empty($data['nama_calon']) && ! empty($registration->id_siswa) && Schema::hasTable('siswa')) {
            DB::table('siswa')
                ->where('id_siswa', $registration->id_siswa)
                ->update(['nama_lengkap' => $data['nama_calon']]);
        }

        return back()->with('status', 'Data pendaftaran berhasil diperbarui.');
    }

    public function reviewRegistration(Request $request, int $registrationId): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verify', 'accept', 'reject'])],
            'class_id' => ['nullable', 'integer'],
            'teacher_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'documents' => ['nullable', 'array'],
            'documents.*.status_verifikasi' => ['required', Rule::in(['Valid', 'Tidak Valid'])],
            'documents.*.catatan' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($data['documents'])) {
            $applicationExists = DB::table('pendaftaran')
                ->where('id_pendaftaran', $registrationId)
                ->exists();
            abort_unless($applicationExists, 404);

            foreach ($data['documents'] as $documentId => $documentData) {
                DB::table('dokumen_pendaftaran')
                    ->where('id_dokumen', (int) $documentId)
                    ->where('id_pendaftaran', $registrationId)
                    ->update([
                        'status_verifikasi' => $documentData['status_verifikasi'],
                        'catatan' => $documentData['catatan'] ?? null,
                        'updated_at' => now(),
                    ]);
            }
        }

        if ($this->isMysql()) {
            $application = DB::table('pendaftaran')->where('id_pendaftaran', $registrationId)->first();
            abort_unless($application !== null, 404);

            if ($data['decision'] === 'verify') {
                if (Schema::hasTable('dokumen_pendaftaran')) {
                    $requiredDocs = array_values(config('registration.required_documents'));
                    $uploadedTypes = DB::table('dokumen_pendaftaran')
                        ->where('id_pendaftaran', $registrationId)
                        ->pluck('jenis')
                        ->all();
                    $hasInvalid = DB::table('dokumen_pendaftaran')
                        ->where('id_pendaftaran', $registrationId)
                        ->where('status_verifikasi', 'Tidak Valid')
                        ->exists();

                    if (! $hasInvalid && array_diff($requiredDocs, $uploadedTypes) === []) {
                        DB::table('dokumen_pendaftaran')
                            ->where('id_pendaftaran', $registrationId)
                            ->where('status_verifikasi', 'Menunggu')
                            ->update([
                                'status_verifikasi' => 'Valid',
                                'updated_at' => now(),
                            ]);
                    }
                }

                $this->callProcedure(
                    'CALL sp_verifikasi_pendaftaran(?, ?, ?, ?)',
                    [$registrationId, 1, (int) $user->getKey(), $data['note'] ?? null],
                    'decision'
                );

                return back()->with('status', 'Berkas pendaftaran berhasil diverifikasi. Silakan pilih kelas dan guru pada form penetapan di bawah.');
            }

            if ($data['decision'] === 'reject' && $application->status === 'Diajukan') {
                $rejectNote = isset($data['note']) && trim((string) $data['note']) !== ''
                    ? trim((string) $data['note'])
                    : null;

                DB::table('dokumen_pendaftaran')
                    ->where('id_pendaftaran', $registrationId)
                    ->update([
                        'status_verifikasi' => 'Tidak Valid',
                        'updated_at' => now(),
                    ]);

                if ($rejectNote !== null) {
                    DB::table('dokumen_pendaftaran')
                        ->where('id_pendaftaran', $registrationId)
                        ->where(function ($query): void {
                            $query->whereNull('catatan')->orWhere('catatan', '');
                        })
                        ->update([
                            'catatan' => $rejectNote,
                            'updated_at' => now(),
                        ]);
                }

                $this->callProcedure(
                    'CALL sp_verifikasi_pendaftaran(?, ?, ?, ?)',
                    [$registrationId, 0, (int) $user->getKey(), $rejectNote],
                    'decision'
                );

                return back()->with('status', 'Pendaftaran telah ditolak.');
            }

            if ($data['decision'] === 'accept') {
                $existingRoster = DB::table('rombel_siswa as r')
                    ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                    ->where('r.id_siswa', $application->id_siswa)
                    ->where('k.id_tahun_ajaran', $application->id_tahun_ajaran)
                    ->first(['r.id_rombel']);

                if (! $existingRoster) {
                    $this->assertRegistrationDocumentsValid($registrationId);
                    $classId = (int) ($data['class_id'] ?? 0);
                    $this->callProcedure(
                        'CALL sp_terima_pendaftaran(?, ?, ?, ?)',
                        [$registrationId, $classId, (int) $user->getKey(), $data['due_date'] ?? null],
                        'class_id'
                    );

                    if (! empty($data['note'])) {
                        DB::table('pendaftaran')
                            ->where('id_pendaftaran', $registrationId)
                            ->update(['catatan_verifikasi' => $data['note']]);
                    }

                    if (! empty($data['teacher_id']) && Schema::hasTable('guru_kelas') && Schema::hasTable('guru')) {
                        $teacherId = (int) $data['teacher_id'];
                        if (DB::table('guru')->where('id_guru', $teacherId)->where('status', 'Aktif')->exists()) {
                            $samePairExists = DB::table('guru_kelas')
                                ->where('id_kelas', $classId)
                                ->where('id_guru', $teacherId)
                                ->exists();
                            if ($samePairExists) {
                                DB::table('guru_kelas')
                                    ->where('id_kelas', $classId)
                                    ->where('id_guru', $teacherId)
                                    ->update(['peran' => 'Wali Kelas']);
                            } else {
                                DB::table('guru_kelas')
                                    ->where('id_kelas', $classId)
                                    ->where('peran', 'Wali Kelas')
                                    ->delete();
                                DB::table('guru_kelas')->insert([
                                    'id_guru' => $teacherId,
                                    'id_kelas' => $classId,
                                    'peran' => 'Wali Kelas',
                                ]);
                            }
                        }
                    }

                    return back()->with('status', 'Calon siswa berhasil ditetapkan dan diterima ke kelas.');
                }
            }
        }

        try {
            DB::transaction(function () use ($data, $registrationId, $user): void {
                $application = DB::table('pendaftaran')
                    ->where('id_pendaftaran', $registrationId)
                    ->lockForUpdate()
                    ->first();
                abort_unless($application !== null, 404);

                if ($data['decision'] === 'verify') {
                    if ($application->status !== 'Diajukan') {
                        throw ValidationException::withMessages(['decision' => 'Hanya pendaftaran yang diajukan dapat diverifikasi.']);
                    }

                    // 1-klik Verifikasi: otomatis validkan berkas 'Menunggu' jika seluruh berkas wajib sudah diunggah dan tidak ada yang 'Tidak Valid'
                    if (Schema::hasTable('dokumen_pendaftaran')) {
                        $requiredDocs = array_values(config('registration.required_documents'));
                        $uploadedTypes = DB::table('dokumen_pendaftaran')
                            ->where('id_pendaftaran', $registrationId)
                            ->pluck('jenis')
                            ->all();
                        $hasInvalid = DB::table('dokumen_pendaftaran')
                            ->where('id_pendaftaran', $registrationId)
                            ->where('status_verifikasi', 'Tidak Valid')
                            ->exists();

                        if (! $hasInvalid && array_diff($requiredDocs, $uploadedTypes) === []) {
                            DB::table('dokumen_pendaftaran')
                                ->where('id_pendaftaran', $registrationId)
                                ->where('status_verifikasi', 'Menunggu')
                                ->update([
                                    'status_verifikasi' => 'Valid',
                                    'updated_at' => now(),
                                ]);
                        }
                    }

                    $this->assertRegistrationDocumentsValid($registrationId);

                    DB::table('pendaftaran')->where('id_pendaftaran', $registrationId)->update([
                        'status' => 'Diverifikasi',
                        'catatan_verifikasi' => $data['note'] ?? null,
                        'id_user_verifikator' => $user->getKey(),
                        'tanggal_verifikasi' => now(),
                    ]);

                    return;
                }

                if ($data['decision'] === 'reject') {
                    if (! \in_array($application->status, ['Diajukan', 'Diverifikasi'], true)) {
                        throw ValidationException::withMessages(['decision' => 'Status pendaftaran ini tidak dapat ditolak.']);
                    }

                    $rejectNote = isset($data['note']) && trim((string) $data['note']) !== ''
                        ? trim((string) $data['note'])
                        : null;

                    DB::table('dokumen_pendaftaran')
                        ->where('id_pendaftaran', $registrationId)
                        ->update([
                            'status_verifikasi' => 'Tidak Valid',
                            'updated_at' => now(),
                        ]);

                    if ($rejectNote !== null) {
                        DB::table('dokumen_pendaftaran')
                            ->where('id_pendaftaran', $registrationId)
                            ->where(function ($query): void {
                                $query->whereNull('catatan')->orWhere('catatan', '');
                            })
                            ->update([
                                'catatan' => $rejectNote,
                                'updated_at' => now(),
                            ]);
                    }

                    DB::table('pendaftaran')->where('id_pendaftaran', $registrationId)->update([
                        'status' => 'Ditolak',
                        'catatan_verifikasi' => $rejectNote,
                        'id_user_verifikator' => $user->getKey(),
                        'tanggal_verifikasi' => now(),
                    ]);

                    return;
                }

                if ($application->status !== 'Diverifikasi') {
                    throw ValidationException::withMessages(['decision' => 'Pendaftaran harus diverifikasi sebelum diterima.']);
                }
                $this->assertRegistrationDocumentsValid($registrationId);

                $class = DB::table('kelas')
                    ->where('id_kelas', $data['class_id'] ?? 0)
                    ->where('id_tahun_ajaran', $application->id_tahun_ajaran)
                    ->where('kelompok', $application->kelompok)
                    ->where('nama_kelas', '<>', 'Belum Ditentukan')
                    ->first();
                if (! $class) {
                    throw ValidationException::withMessages(['class_id' => 'Pilih kelas definitif yang sesuai dengan tahun ajaran dan kelompok pendaftar.']);
                }

                $existingRoster = DB::table('rombel_siswa as r')
                    ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                    ->where('r.id_siswa', $application->id_siswa)
                    ->where('k.id_tahun_ajaran', $application->id_tahun_ajaran)
                    ->select(['r.id_rombel', 'r.id_kelas'])
                    ->first();

                if ($existingRoster) {
                    DB::table('rombel_siswa')
                        ->where('id_rombel', $existingRoster->id_rombel)
                        ->update([
                            'id_kelas' => $class->id_kelas,
                            'status' => 'Aktif',
                            'tanggal_masuk' => now()->toDateString(),
                            'updated_at' => now(),
                        ]);
                    $rosterId = $existingRoster->id_rombel;
                } else {
                    $rosterId = DB::table('rombel_siswa')->insertGetId([
                        'id_siswa' => $application->id_siswa,
                        'id_kelas' => $class->id_kelas,
                        'status' => 'Aktif',
                        'tanggal_masuk' => now()->toDateString(),
                        'created_at' => now(),
                    ]);
                }

                if (! empty($data['teacher_id']) && Schema::hasTable('guru_kelas') && Schema::hasTable('guru')) {
                    $teacherId = (int) $data['teacher_id'];
                    $teacherExists = DB::table('guru')
                        ->where('id_guru', $teacherId)
                        ->where('status', 'Aktif')
                        ->exists();
                    if ($teacherExists) {
                        $samePairExists = DB::table('guru_kelas')
                            ->where('id_kelas', $class->id_kelas)
                            ->where('id_guru', $teacherId)
                            ->exists();

                        if ($samePairExists) {
                            DB::table('guru_kelas')
                                ->where('id_kelas', $class->id_kelas)
                                ->where('id_guru', $teacherId)
                                ->update(['peran' => 'Wali Kelas']);
                        } else {
                            DB::table('guru_kelas')
                                ->where('id_kelas', $class->id_kelas)
                                ->where('peran', 'Wali Kelas')
                                ->delete();

                            DB::table('guru_kelas')->insert([
                                'id_guru' => $teacherId,
                                'id_kelas' => $class->id_kelas,
                                'peran' => 'Wali Kelas',
                            ]);
                        }
                    }
                }

                if (! empty($data['due_date']) && $rosterId) {
                    $registrationFees = DB::table('tarif as tf')
                        ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tf.id_jenis_biaya')
                        ->where('tf.id_tahun_ajaran', $application->id_tahun_ajaran)
                        ->where('tf.kelompok', $application->kelompok)
                        ->where('jb.kategori', 'Pendaftaran')
                        ->get(['tf.id_jenis_biaya', 'tf.nominal']);

                    foreach ($registrationFees as $fee) {
                        $existsBill = DB::table('tagihan')
                            ->where('id_rombel', $rosterId)
                            ->where('id_jenis_biaya', $fee->id_jenis_biaya)
                            ->whereNull('periode')
                            ->whereNull('id_kegiatan')
                            ->exists();

                        if (! $existsBill) {
                            DB::table('tagihan')->insert([
                                'id_rombel' => $rosterId,
                                'id_jenis_biaya' => $fee->id_jenis_biaya,
                                'nominal' => $fee->nominal,
                                'diskon' => 0,
                                'jatuh_tempo' => $data['due_date'],
                                'created_at' => now(),
                            ]);
                        }
                    }
                }

                DB::table('pendaftaran')->where('id_pendaftaran', $registrationId)->update([
                    'status' => 'Diterima',
                    'catatan_verifikasi' => $data['note'] ?? null,
                    'id_user_verifikator' => $user->getKey(),
                    'tanggal_verifikasi' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? '';
            $message = $exception->errorInfo[2] ?? $exception->getMessage();
            if ($sqlState === '45000' || str_contains($message, '1644')) {
                $cleanMessage = preg_replace('/^.*1644\s*/', '', (string) $message);
                throw ValidationException::withMessages(['decision' => $cleanMessage ?: 'Keputusan pendaftaran tidak dapat diproses.']);
            }
            throw $exception;
        }

        $statusMessage = match ($data['decision']) {
            'verify' => 'Berkas pendaftaran berhasil diverifikasi. Silakan pilih kelas dan guru pada form penetapan di bawah.',
            'accept' => 'Calon siswa berhasil ditetapkan dan diterima ke kelas.',
            'reject' => 'Pendaftaran telah ditolak.',
        };

        return back()->with('status', $statusMessage);
    }

    public function uploadRegistrationDocuments(Request $request, int $registrationId): RedirectResponse
    {
        $user = $this->userFor(['parent']);
        $requiredDocuments = config('registration.required_documents');
        $rules = [
            'documents' => ['required', 'array:'.implode(',', array_keys($requiredDocuments)), 'min:1'],
        ];
        $messages = [];

        foreach ($requiredDocuments as $key => $label) {
            $rules["documents.{$key}"] = ['sometimes', 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];
            $messages["documents.{$key}.mimes"] = "Berkas {$label} harus berformat PDF, JPG, atau PNG.";
            $messages["documents.{$key}.max"] = "Ukuran berkas {$label} maksimal 5 MB.";
        }

        $data = $request->validate($rules, $messages);
        $familyId = $this->familyId($user);
        $storedPaths = [];

        try {
            $previousPaths = DB::transaction(function () use ($data, $familyId, $registrationId, $requiredDocuments, &$storedPaths): array {
                $application = DB::table('pendaftaran as p')
                    ->join('siswa as s', 's.id_siswa', '=', 'p.id_siswa')
                    ->where('p.id_pendaftaran', $registrationId)
                    ->where('s.id_keluarga', $familyId)
                    ->lockForUpdate()
                    ->first(['p.id_pendaftaran', 'p.status']);
                abort_unless($application !== null, 404);

                if (! \in_array($application->status, ['Diajukan', 'Diverifikasi'], true)) {
                    throw ValidationException::withMessages([
                        'documents' => 'Dokumen hanya dapat diperbarui selama pendaftaran masih diproses.',
                    ]);
                }

                $previousPaths = [];
                foreach ($data['documents'] as $key => $file) {
                    $label = $requiredDocuments[$key];
                    $document = DB::table('dokumen_pendaftaran')
                        ->where('id_pendaftaran', $registrationId)
                        ->where('jenis', $label)
                        ->lockForUpdate()
                        ->first();

                    if ($document && $document->status_verifikasi !== 'Tidak Valid') {
                        throw ValidationException::withMessages([
                            "documents.{$key}" => "Berkas {$label} tidak perlu diganti saat statusnya {$document->status_verifikasi}.",
                        ]);
                    }

                    $path = $this->imageUploads->store($file, 'pendaftaran', "documents.{$key}");
                    $storedPaths[] = $path;

                    if ($document) {
                        $previousPaths[] = $document->file_path;
                        DB::table('dokumen_pendaftaran')->where('id_dokumen', $document->id_dokumen)->update([
                            'file_path' => $path,
                            'status_verifikasi' => 'Menunggu',
                            'catatan' => null,
                            'updated_at' => now(),
                        ]);
                    } else {
                        DB::table('dokumen_pendaftaran')->insert([
                            'id_pendaftaran' => $registrationId,
                            'jenis' => $label,
                            'file_path' => $path,
                            'status_verifikasi' => 'Menunggu',
                            'created_at' => now(),
                        ]);
                    }
                }

                return $previousPaths;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                if (! Storage::disk('local')->delete($path)) {
                    report(new RuntimeException('Failed to clean up a replaced registration document after upload failed.'));
                }
            }

            throw $exception;
        }

        foreach ($previousPaths as $path) {
            if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
                report(new RuntimeException('Failed to remove a superseded registration document.'));
            }
        }

        return back()->with('status', 'Dokumen pendaftaran berhasil diunggah dan menunggu pemeriksaan admin.');
    }

    public function resubmitRegistration(Request $request, int $registrationId): RedirectResponse
    {
        $user = $this->userFor(['parent']);
        $requiredDocuments = config('registration.required_documents');
        $rules = [
            'student_name' => ['required', 'string', 'max:100'],
            'student_nickname' => ['nullable', 'string', 'max:100'],
            'student_gender' => ['required', Rule::in(['Laki-Laki', 'Perempuan'])],
            'student_birthplace' => ['nullable', 'string', 'max:100'],
            'student_birthdate' => ['required', 'date', 'before_or_equal:today'],
            'group' => ['required', Rule::in(['KB', 'TK A', 'TK B'])],
            'family_address' => ['required', 'string', 'max:2000'],
            'documents' => ['nullable', 'array:'.implode(',', array_keys($requiredDocuments))],
        ];
        $messages = [
            'student_birthdate.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ];

        foreach ($requiredDocuments as $key => $label) {
            $rules["documents.{$key}"] = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];
            $messages["documents.{$key}.mimes"] = "Berkas {$label} harus berformat PDF, JPG, atau PNG.";
            $messages["documents.{$key}.max"] = "Ukuran berkas {$label} maksimal 5 MB.";
        }

        $data = $request->validate($rules, $messages);
        $familyId = $this->familyId($user);
        $storedPaths = [];

        try {
            $previousPaths = DB::transaction(function () use ($data, $familyId, $registrationId, $requiredDocuments, &$storedPaths): array {
                $application = DB::table('pendaftaran as p')
                    ->join('siswa as s', 's.id_siswa', '=', 'p.id_siswa')
                    ->where('p.id_pendaftaran', $registrationId)
                    ->where('s.id_keluarga', $familyId)
                    ->lockForUpdate()
                    ->first(['p.id_pendaftaran', 'p.id_siswa', 'p.status']);
                abort_unless($application !== null, 404);

                if ($application->status !== 'Ditolak') {
                    throw ValidationException::withMessages([
                        'registration' => 'Hanya pendaftaran yang ditolak yang dapat diajukan ulang.',
                    ]);
                }

                $existingDocuments = DB::table('dokumen_pendaftaran')
                    ->where('id_pendaftaran', $registrationId)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('jenis');

                $uploadedFiles = $data['documents'] ?? [];
                $missingErrors = [];
                foreach ($requiredDocuments as $key => $label) {
                    $existing = $existingDocuments->get($label);
                    $hasNewFile = isset($uploadedFiles[$key]) && $uploadedFiles[$key] !== null;

                    if (! $hasNewFile && ! $existing) {
                        $missingErrors["documents.{$key}"] = "Berkas {$label} wajib diunggah sebelum mengajukan pendaftaran kembali.";
                    }
                }

                if ($missingErrors !== []) {
                    throw ValidationException::withMessages($missingErrors);
                }

                DB::table('siswa')
                    ->where('id_siswa', $application->id_siswa)
                    ->update([
                        'nama_lengkap' => $data['student_name'],
                        'nama_panggilan' => $data['student_nickname'] ?? null,
                        'tempat_lahir' => $data['student_birthplace'] ?? null,
                        'tanggal_lahir' => $data['student_birthdate'],
                        'jenis_kelamin' => $data['student_gender'],
                        'alamat_domisili' => $data['family_address'],
                        'updated_at' => now(),
                    ]);

                DB::table('keluarga')
                    ->where('id_keluarga', $familyId)
                    ->update([
                        'alamat' => $data['family_address'],
                        'updated_at' => now(),
                    ]);

                $previousPaths = [];
                $replacedLabels = [];
                foreach ($uploadedFiles as $key => $file) {
                    if ($file === null) {
                        continue;
                    }

                    $label = $requiredDocuments[$key];
                    $replacedLabels[] = $label;
                    $existing = $existingDocuments->get($label);
                    $path = $this->imageUploads->store($file, 'pendaftaran', "documents.{$key}");
                    $storedPaths[] = $path;

                    if ($existing) {
                        $previousPaths[] = $existing->file_path;
                        DB::table('dokumen_pendaftaran')
                            ->where('id_dokumen', $existing->id_dokumen)
                            ->update([
                                'file_path' => $path,
                                'status_verifikasi' => 'Menunggu',
                                'catatan' => null,
                                'updated_at' => now(),
                            ]);
                    } else {
                        DB::table('dokumen_pendaftaran')->insert([
                            'id_pendaftaran' => $registrationId,
                            'jenis' => $label,
                            'file_path' => $path,
                            'status_verifikasi' => 'Menunggu',
                            'created_at' => now(),
                        ]);
                    }
                }

                $keptQuery = DB::table('dokumen_pendaftaran')
                    ->where('id_pendaftaran', $registrationId)
                    ->where('status_verifikasi', 'Tidak Valid');
                if ($replacedLabels !== []) {
                    $keptQuery->whereNotIn('jenis', $replacedLabels);
                }
                $keptQuery->update([
                    'status_verifikasi' => 'Menunggu',
                    'catatan' => null,
                    'updated_at' => now(),
                ]);

                DB::table('pendaftaran')
                    ->where('id_pendaftaran', $registrationId)
                    ->update([
                        'kelompok' => $data['group'],
                        'status' => 'Diajukan',
                        'catatan_verifikasi' => null,
                        'id_user_verifikator' => null,
                        'tanggal_verifikasi' => null,
                        'updated_at' => now(),
                    ]);

                return $previousPaths;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                if (! Storage::disk('local')->delete($path)) {
                    report(new RuntimeException('Failed to clean up a registration document after resubmission failed.'));
                }
            }

            throw $exception;
        }

        foreach ($previousPaths as $path) {
            if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
                report(new RuntimeException('Failed to remove a superseded registration document after resubmission.'));
            }
        }

        return back()->with('status', 'Pendaftaran berhasil diajukan ulang dan sedang menunggu verifikasi admin.');
    }

    public function verifyRegistrationDocument(Request $request, int $documentId): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'status_verifikasi' => ['required', Rule::in(['Valid', 'Tidak Valid'])],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $document = DB::table('dokumen_pendaftaran')
            ->where('id_dokumen', $documentId)
            ->first();
        abort_unless($document !== null, 404);
        DB::table('dokumen_pendaftaran')
            ->where('id_dokumen', $documentId)
            ->update([
                'status_verifikasi' => $data['status_verifikasi'],
                'catatan' => $data['catatan'] ?? null,
                'updated_at' => now(),
            ]);

        return back()->with('status', 'Pemeriksaan dokumen berhasil disimpan.');
    }

    public function initializeAttendance(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_kelas' => ['required', 'integer', Rule::exists('kelas', 'id_kelas')],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
        ]);

        if (DB::table('kelas')
            ->where('id_kelas', $data['id_kelas'])
            ->where('nama_kelas', 'Belum Ditentukan')
            ->exists()) {
            throw ValidationException::withMessages([
                'id_kelas' => 'Pilih kelas definitif yang sudah ditentukan.',
            ]);
        }

        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $this->assertTeacherClass($teacherId, (int) $data['id_kelas']);
        }

        if ($this->isMysql()) {
            $resultSets = $this->callProcedure(
                'CALL sp_inisialisasi_absensi(?, ?, ?)',
                [(int) $data['id_kelas'], $data['tanggal'], (int) $user->getKey()],
                'tanggal'
            );
            $inserted = (int) ($resultSets[0][0]->baris_dibuat ?? 0);

            return back()->with('status', $inserted.' siswa berhasil diinisialisasi hadir untuk tanggal '.$data['tanggal'].'.');
        }

        $inserted = DB::transaction(function () use ($data, $user): int {
            $rosterIds = DB::table('rombel_siswa')
                ->where('id_kelas', $data['id_kelas'])
                ->where('status', 'Aktif')
                ->pluck('id_rombel')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $count = 0;
            foreach ($rosterIds as $rosterId) {
                $exists = DB::table('absensi')
                    ->where('id_rombel', $rosterId)
                    ->whereDate('tanggal', $data['tanggal'])
                    ->exists();
                if ($exists) {
                    continue;
                }

                DB::table('absensi')->insert([
                    'id_rombel' => $rosterId,
                    'tanggal' => $data['tanggal'],
                    'status' => 'Hadir',
                    'keterangan' => 'Inisialisasi kehadiran harian',
                    'id_user_pencatat' => $user->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $count++;
            }

            return $count;
        });

        return back()->with('status', $inserted.' siswa berhasil diinisialisasi hadir untuk tanggal '.$data['tanggal'].'.');
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_kelas' => ['required', 'integer', Rule::exists('kelas', 'id_kelas')],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'attendance' => ['required', 'array', 'min:1'],
            'attendance.*.status' => ['required', Rule::in(['Hadir', 'Izin', 'Sakit', 'Alfa'])],
            'attendance.*.keterangan' => ['nullable', 'string', 'max:255'],
        ]);
        if (DB::table('kelas')
            ->where('id_kelas', $data['id_kelas'])
            ->where('nama_kelas', 'Belum Ditentukan')
            ->exists()) {
            throw ValidationException::withMessages([
                'id_kelas' => 'Pilih kelas yang sudah ditentukan.',
            ]);
        }

        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $this->assertTeacherClass($teacherId, (int) $data['id_kelas']);
        }
        $roster = DB::table('rombel_siswa')
            ->where('id_kelas', $data['id_kelas'])
            ->where('status', 'Aktif')
            ->pluck('id_rombel')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $submittedIds = array_map('intval', array_keys($data['attendance']));
        abort_unless(array_diff($submittedIds, $roster) === [], 403);

        DB::transaction(function () use ($data, $user): void {
            foreach ($data['attendance'] as $rosterId => $attendance) {
                DB::table('absensi')->updateOrInsert(
                    ['id_rombel' => (int) $rosterId, 'tanggal' => $data['tanggal']],
                    [
                        'status' => $attendance['status'],
                        'keterangan' => $attendance['keterangan'] ?? null,
                        'id_user_pencatat' => $user->getKey(),
                        'updated_at' => now(),
                    ]
                );
            }
        });

        return back()->with('status', 'Absensi siswa berhasil disimpan.');
    }

    public function storeLessonPlan(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_kelas' => ['required', 'integer', Rule::exists('kelas', 'id_kelas')],
            'jenis' => ['nullable', Rule::in(['RPPH', 'RPPM', 'Modul Ajar'])],
            'tanggal' => ['required', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal'],
            'tema' => ['required', 'string', 'max:150'],
            'subtema' => ['nullable', 'string', 'max:150'],
            'tujuan' => ['nullable', 'string', 'max:5000'],
            'kegiatan' => ['nullable', 'string', 'max:5000'],
            'alat_bahan' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(['Draft', 'Final'])],
        ]);

        $teacherId = $this->resolveTeacherIdForClass($user, (int) $data['id_kelas']);
        $payload = [
            'id_kelas' => $data['id_kelas'],
            'id_guru' => $teacherId,
            'tanggal' => $data['tanggal'],
            'tema' => $data['tema'],
            'subtema' => $data['subtema'] ?? null,
            'kegiatan' => $data['kegiatan'] ?? null,
            'alat_bahan' => $data['alat_bahan'] ?? null,
            'status' => $data['status'],
            'created_at' => now(),
        ];
        if (Schema::hasColumn('rencana_pembelajaran', 'tujuan')) {
            $payload['tujuan'] = $data['tujuan'] ?? null;
        }
        if (Schema::hasColumn('rencana_pembelajaran', 'jenis') && filled($data['jenis'] ?? null)) {
            $payload['jenis'] = $data['jenis'];
        }
        if (Schema::hasColumn('rencana_pembelajaran', 'tanggal_selesai')) {
            $payload['tanggal_selesai'] = $data['tanggal_selesai'] ?? null;
        }

        DB::table('rencana_pembelajaran')->insert($payload);

        return back()->with('status', 'Rencana pembelajaran berhasil disimpan.');
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_kelas' => ['required', 'integer', Rule::exists('kelas', 'id_kelas')],
            'judul' => ['required', 'string', 'max:150'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'tanggal_diberikan' => ['required', 'date', 'before_or_equal:today'],
            'tenggat' => ['required', 'date', 'after_or_equal:tanggal_diberikan'],
            'lampiran' => ['nullable', 'file', 'max:5120'],
        ], [
            'lampiran.max' => 'Ukuran lampiran tugas melebihi batas maksimal 5 MB.',
            'lampiran.uploaded' => 'Lampiran gagal diunggah. Pastikan ukurannya tidak melebihi 5 MB.',
            'tenggat.after_or_equal' => 'Tenggat harus sama atau setelah tanggal diberikan.',
        ]);

        $schoolClass = DB::table('kelas')->where('id_kelas', $data['id_kelas'])->first();
        if (! $schoolClass || $schoolClass->nama_kelas === 'Belum Ditentukan') {
            throw ValidationException::withMessages([
                'id_kelas' => 'Pilih kelas definitif.',
            ]);
        }
        if ($schoolClass->kelompok === 'KB') {
            throw ValidationException::withMessages([
                'id_kelas' => 'Kelompok Bermain (PG) tidak diberi tugas. Pilih kelas TK A atau TK B.',
            ]);
        }

        $teacherId = $this->resolveTeacherIdForClass($user, (int) $data['id_kelas']);
        $path = $request->hasFile('lampiran')
            ? $this->imageUploads->store($request->file('lampiran'), 'tugas', 'lampiran')
            : null;

        $payload = [
            'id_kelas' => $data['id_kelas'],
            'id_guru' => $teacherId,
            'judul' => $data['judul'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'tanggal_diberikan' => $data['tanggal_diberikan'],
            'tenggat' => $data['tenggat'],
            'lampiran' => $path,
            'created_at' => now(),
        ];
        if (Schema::hasColumn('tugas', 'kategori')) {
            $payload['kategori'] = $data['kategori'] ?? null;
        }

        DB::table('tugas')->insert($payload);

        return back()->with('status', 'Tugas berhasil dibuat.');
    }

    public function submitTask(Request $request, int $taskId): RedirectResponse
    {
        $user = $this->userFor(['parent']);
        $data = $request->validate([
            'id_siswa' => ['required', 'integer'],
            'catatan_ortu' => ['nullable', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'max:5120'],
        ], [
            'file.max' => 'Ukuran file tugas melebihi batas maksimal 5 MB.',
            'file.uploaded' => 'File gagal diunggah. Pastikan ukurannya tidak melebihi 5 MB.',
        ]);

        $familyId = $this->familyId($user);
        $task = DB::table('tugas')->where('id_tugas', $taskId)->first();
        abort_unless($task !== null, 404);
        $roster = DB::table('rombel_siswa as r')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->where('s.id_keluarga', $familyId)
            ->where('s.id_siswa', $data['id_siswa'])
            ->where('r.id_kelas', $task->id_kelas)
            ->where('r.status', 'Aktif')
            ->first(['r.id_rombel']);
        abort_unless($roster !== null, 403);

        $submission = DB::table('pengumpulan_tugas')
            ->where('id_tugas', $taskId)
            ->where('id_rombel', $roster->id_rombel)
            ->first();
        $path = $request->hasFile('file')
            ? $this->imageUploads->store($request->file('file'), 'pengumpulan-tugas', 'file')
            : ($submission->file_path ?? null);

        if ($submission) {
            DB::table('pengumpulan_tugas')
                ->where('id_pengumpulan', $submission->id_pengumpulan)
                ->update([
                    'file_path' => $path,
                    'catatan_ortu' => $data['catatan_ortu'] ?? null,
                    'dikumpulkan_pada' => now(),
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('pengumpulan_tugas')->insert([
                'id_tugas' => $taskId,
                'id_rombel' => $roster->id_rombel,
                'file_path' => $path,
                'catatan_ortu' => $data['catatan_ortu'] ?? null,
                'dikumpulkan_pada' => now(),
                'created_at' => now(),
            ]);
        }

        return back()->with('status', 'Pengumpulan tugas berhasil dikirim.');
    }

    public function gradeTask(Request $request, int $submissionId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'nilai' => ['required', Rule::in(['BB', 'MB', 'BSH', 'BSB'])],
            'umpan_balik' => ['nullable', 'string', 'max:5000'],
        ]);
        $submission = DB::table('pengumpulan_tugas as pt')
            ->join('tugas as t', 't.id_tugas', '=', 'pt.id_tugas')
            ->where('pt.id_pengumpulan', $submissionId)
            ->first(['pt.id_pengumpulan', 't.id_kelas']);
        abort_unless($submission !== null, 404);
        $teacherId = $this->resolveTeacherIdForClass($user, (int) $submission->id_kelas);

        DB::table('pengumpulan_tugas')->where('id_pengumpulan', $submissionId)->update([
            'nilai' => $data['nilai'],
            'umpan_balik' => $data['umpan_balik'] ?? null,
            'id_guru_penilai' => $teacherId,
            'dinilai_pada' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Nilai dan umpan balik tugas berhasil disimpan.');
    }

    public function storeIqroGrade(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_rombel' => ['required', 'integer', Rule::exists('rombel_siswa', 'id_rombel')],
            'id_indikator' => ['required', 'integer', Rule::exists('indikator_iqro', 'id_indikator')],
            'semester' => ['required', Rule::in(['Ganjil', 'Genap'])],
            'skala' => ['required', Rule::in(['BB', 'MB', 'BSH', 'BSB'])],
        ]);

        $this->resolveTeacherIdForRoster($user, (int) $data['id_rombel']);
        $rosterClass = DB::table('rombel_siswa as r')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->where('r.id_rombel', $data['id_rombel'])
            ->where('r.status', 'Aktif')
            ->first(['k.kelompok']);
        abort_unless($rosterClass !== null, 403);

        $indicator = DB::table('indikator_iqro')
            ->where('id_indikator', $data['id_indikator'])
            ->first(['kelompok']);
        if (! $indicator || $indicator->kelompok !== $rosterClass->kelompok) {
            throw ValidationException::withMessages([
                'id_indikator' => "Indikator Iqro' harus sesuai dengan kelompok kelas siswa ({$rosterClass->kelompok}).",
            ]);
        }

        $key = [
            'id_rombel' => $data['id_rombel'],
            'id_indikator' => $data['id_indikator'],
            'semester' => $data['semester'],
        ];
        DB::table('nilai_iqro')->updateOrInsert($key, [
            'skala' => $data['skala'],
            'updated_at' => now(),
        ]);

        return back()->with('status', "Nilai perkembangan Iqro' berhasil disimpan.");
    }

    public function storeReport(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_rombel' => ['required', 'integer', Rule::exists('rombel_siswa', 'id_rombel')],
            'semester' => ['required', Rule::in(['Ganjil', 'Genap'])],
            'id_guru_iqro' => ['nullable', 'integer', Rule::exists('guru', 'id_guru')],
            'tanggal_rapor' => ['nullable', 'date'],
            'tinggi_badan' => ['nullable', 'numeric', 'min:30', 'max:180'],
            'berat_badan' => ['nullable', 'numeric', 'min:5', 'max:120'],
            'narasi_agama_budi_pekerti' => ['nullable', 'string', 'max:5000'],
            'narasi_jati_diri' => ['nullable', 'string', 'max:5000'],
            'narasi_literasi_steam' => ['nullable', 'string', 'max:5000'],
            'narasi_p5' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['Draft', 'Final'])],
        ]);

        if ($data['status'] === 'Final') {
            $missingNarratives = [];
            foreach ([
                'narasi_agama_budi_pekerti' => 'Narasi Agama & Budi Pekerti wajib diisi untuk rapor Final.',
                'narasi_jati_diri' => 'Narasi Jati Diri wajib diisi untuk rapor Final.',
                'narasi_literasi_steam' => 'Narasi Literasi & STEAM wajib diisi untuk rapor Final.',
                'narasi_p5' => 'Narasi P5 wajib diisi untuk rapor Final.',
            ] as $field => $message) {
                if (! filled($data[$field] ?? null)) {
                    $missingNarratives[$field] = $message;
                }
            }
            if ($missingNarratives !== []) {
                throw ValidationException::withMessages($missingNarratives);
            }
            if (empty($data['tanggal_rapor'])) {
                $data['tanggal_rapor'] = now()->toDateString();
            }
        }

        $teacherId = $this->resolveTeacherIdForRoster($user, (int) $data['id_rombel']);
        $existing = DB::table('rapor')
            ->where('id_rombel', $data['id_rombel'])
            ->where('semester', $data['semester'])
            ->first();

        $values = collect($data)->except(['id_rombel', 'id_guru_iqro'])->all() + [
            'id_guru_kelas' => $teacherId,
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('rapor', 'id_guru_iqro')) {
            $values['id_guru_iqro'] = $data['id_guru_iqro'] ?? ($existing->id_guru_iqro ?? $teacherId);
        }

        if ($existing) {
            if ($existing->status === 'Final') {
                DB::table('rapor')->where('id_rapor', $existing->id_rapor)->update(['status' => 'Draft']);
            }
            DB::table('rapor')->where('id_rapor', $existing->id_rapor)->update($values);
        } else {
            DB::table('rapor')->insert($values + [
                'id_rombel' => $data['id_rombel'],
                'created_at' => now(),
            ]);
        }

        return back()->with('status', 'Rapor berhasil disimpan.');
    }

    public function updateReportReflection(Request $request, int $reportId): RedirectResponse
    {
        $user = $this->userFor(['parent']);
        $data = $request->validate([
            'refleksi_orang_tua' => ['nullable', 'string', 'max:5000'],
        ]);
        $familyId = $this->familyId($user);
        $report = DB::table('rapor as rp')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 'rp.id_rombel')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->where('rp.id_rapor', $reportId)
            ->where('s.id_keluarga', $familyId)
            ->first(['rp.id_rapor']);
        abort_unless($report !== null, 404);

        DB::table('rapor')->where('id_rapor', $reportId)->update([
            'refleksi_orang_tua' => $data['refleksi_orang_tua'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Refleksi orang tua berhasil disimpan.');
    }

    public function storePortfolio(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_rombel' => ['required', 'integer', Rule::exists('rombel_siswa', 'id_rombel')],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'narasi' => ['required', 'string', 'max:5000'],
        ], [
            'foto.max' => 'Ukuran foto melebihi batas maksimal 5 MB.',
            'foto.image' => 'File yang dipilih harus berupa gambar (JPG, PNG, atau WEBP).',
            'foto.mimes' => 'Format foto harus JPG, PNG, atau WEBP.',
        ]);
        $teacherId = $this->resolveTeacherIdForRoster($user, (int) $data['id_rombel']);
        $path = $this->imageUploads->store($request->file('foto'), 'portofolio', 'foto');

        DB::table('portofolio')->insert([
            'id_rombel' => $data['id_rombel'],
            'tanggal' => $data['tanggal'],
            'foto' => $path,
            'narasi' => $data['narasi'],
            'id_guru' => $teacherId,
            'created_at' => now(),
        ]);

        return back()->with('status', 'Dokumentasi perkembangan siswa berhasil disimpan.');
    }

    public function storeProgressMetric(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'id_rombel' => ['required', 'integer', Rule::exists('rombel_siswa', 'id_rombel')],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'agama_budi_pekerti' => ['required', 'integer', 'min:0', 'max:100'],
            'jati_diri' => ['required', 'integer', 'min:0', 'max:100'],
            'literasi_steam' => ['required', 'integer', 'min:0', 'max:100'],
            'motorik_sosial' => ['required', 'integer', 'min:0', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        if ($user->role === 'teacher') {
            $this->assertTeacherRoster($this->teacherId($user), (int) $data['id_rombel']);
        }

        DB::table('grafik_perkembangan')->insert([
            'id_rombel' => (int) $data['id_rombel'],
            'tanggal' => $data['tanggal'],
            'agama_budi_pekerti' => (int) $data['agama_budi_pekerti'],
            'jati_diri' => (int) $data['jati_diri'],
            'literasi_steam' => (int) $data['literasi_steam'],
            'motorik_sosial' => (int) $data['motorik_sosial'],
            'catatan' => $data['catatan'] ?? null,
            'id_user_pencatat' => $user->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Data grafik perkembangan siswa berhasil disimpan.');
    }

    public function destroyProgressMetric(int $entryId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $entry = DB::table('grafik_perkembangan')->where('id', $entryId)->first();
        abort_unless($entry !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherRoster($this->teacherId($user), (int) $entry->id_rombel);
        }

        DB::table('grafik_perkembangan')->where('id', $entryId)->delete();

        return back()->with('status', 'Data grafik perkembangan berhasil dihapus.');
    }

    public function storeActivity(Request $request): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $activeYearId = DB::table('tahun_ajaran')
            ->where('is_aktif', true)
            ->value('id_tahun_ajaran');
        if ($activeYearId === null) {
            throw ValidationException::withMessages([
                'id_kelas' => 'Tahun ajaran aktif belum ditentukan.',
            ]);
        }

        $data = $request->validate([
            'id_kelas' => [
                'required',
                'integer',
                Rule::exists('kelas', 'id_kelas')->where('id_tahun_ajaran', $activeYearId),
            ],
            'nama_kegiatan' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::in(['Dalam Kelas', 'Luar Kelas', 'Field Trip'])],
            'tanggal' => ['required', 'date'],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
        ]);
        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $this->assertTeacherClass($teacherId, (int) $data['id_kelas']);
        }

        DB::transaction(function () use ($data, $user): void {
            $activityId = DB::table('kegiatan')->insertGetId([
                'nama_kegiatan' => $data['nama_kegiatan'],
                'jenis' => $data['jenis'],
                'tanggal' => $data['tanggal'],
                'lokasi' => $data['lokasi'] ?? null,
                'deskripsi' => $data['deskripsi'] ?? null,
                'seluruh_sekolah' => false,
                'id_user_pembuat' => $user->getKey(),
                'created_at' => now(),
            ]);
            DB::table('kegiatan_kelas')->insert([
                'id_kegiatan' => $activityId,
                'id_kelas' => $data['id_kelas'],
            ]);
        });

        return back()->with('status', 'Kegiatan berhasil ditambahkan.');
    }

    public function updateActivityCost(Request $request, int $activityId): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'biaya' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
        ]);

        DB::transaction(function () use ($activityId, $data): void {
            $activity = DB::table('kegiatan')
                ->where('id_kegiatan', $activityId)
                ->lockForUpdate()
                ->first();
            abort_unless($activity !== null, 404);

            if ($activity->jenis !== 'Field Trip') {
                throw ValidationException::withMessages([
                    'biaya' => 'Biaya hanya dapat ditetapkan untuk kegiatan Field Trip.',
                ]);
            }

            $hasBills = DB::table('tagihan')->where('id_kegiatan', $activityId)->exists();
            if ($hasBills && (float) $activity->biaya !== (float) $data['biaya']) {
                throw ValidationException::withMessages([
                    'biaya' => 'Biaya tidak dapat diubah setelah tagihan kegiatan diterbitkan.',
                ]);
            }

            DB::table('kegiatan')->where('id_kegiatan', $activityId)->update([
                'biaya' => $data['biaya'],
                'updated_at' => now(),
            ]);
        });

        return back()->with('status', 'Biaya Field Trip berhasil disimpan.');
    }

    public function generateActivityBills(Request $request, int $activityId): RedirectResponse
    {
        $this->userFor(['admin']);
        $activity = DB::table('kegiatan')->where('id_kegiatan', $activityId)->first();
        abort_unless($activity !== null, 404);

        if ($activity->jenis !== 'Field Trip') {
            throw ValidationException::withMessages([
                'activity' => 'Tagihan kegiatan hanya dapat dibuat untuk Field Trip.',
            ]);
        }

        if ($request->filled('biaya')) {
            $costData = $request->validate([
                'biaya' => ['required', 'numeric', 'min:0.01'],
            ]);
            $hasBills = DB::table('tagihan')->where('id_kegiatan', $activityId)->exists();
            if (! $hasBills) {
                DB::table('kegiatan')->where('id_kegiatan', $activityId)->update([
                    'biaya' => $costData['biaya'],
                    'updated_at' => now(),
                ]);
                $activity->biaya = $costData['biaya'];
            }
        }

        if ($activity->biaya === null || (float) $activity->biaya <= 0) {
            throw ValidationException::withMessages([
                'activity' => 'Tetapkan biaya Field Trip sebelum menerbitkan tagihan.',
            ]);
        }

        if ($this->isMysql()) {
            $resultSets = $this->callProcedure(
                'CALL sp_buat_tagihan_kegiatan(?)',
                [$activityId],
                'activity'
            );
            if (! isset($resultSets[0][0]->tagihan_dibuat)) {
                throw new RuntimeException('Prosedur tagihan Field Trip tidak mengembalikan jumlah tagihan.');
            }

            return back()->with('status', (int) $resultSets[0][0]->tagihan_dibuat.' tagihan Field Trip berhasil diterbitkan.');
        }

        $result = DB::select('CALL sp_buat_tagihan_kegiatan(?)', [$activityId]);
        if (! isset($result[0]->tagihan_dibuat)) {
            throw new RuntimeException('Prosedur tagihan Field Trip tidak mengembalikan jumlah tagihan.');
        }

        return back()->with('status', (int) $result[0]->tagihan_dibuat.' tagihan Field Trip berhasil diterbitkan.');
    }

    public function uploadActivityPhoto(Request $request, int $activityId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $data = $request->validate([
            'tahap' => ['required', Rule::in(['Sebelum', 'Selama', 'Sesudah'])],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'foto' => ['required', 'array', 'min:1', 'max:10'],
            'foto.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'foto.max' => 'Maksimal 10 foto per unggahan.',
            'foto.*.max' => 'Salah satu foto melebihi batas maksimal 5 MB per foto.',
            'foto.*.image' => 'Semua file harus berupa gambar (JPG, PNG, atau WEBP).',
            'foto.*.mimes' => 'Format foto harus JPG, PNG, atau WEBP.',
        ]);
        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $activity = DB::table('kegiatan as k')
                ->leftJoin('kegiatan_kelas as kk', 'kk.id_kegiatan', '=', 'k.id_kegiatan')
                ->leftJoin('guru_kelas as gk', 'gk.id_kelas', '=', 'kk.id_kelas')
                ->where('k.id_kegiatan', $activityId)
                ->where(function ($query) use ($teacherId, $user): void {
                    $query->where('k.id_user_pembuat', $user->getKey())
                        ->orWhere('gk.id_guru', $teacherId);
                })
                ->exists();
            abort_unless($activity, 403);
        } else {
            abort_unless(DB::table('kegiatan')->where('id_kegiatan', $activityId)->exists(), 404);
        }

        $storedPaths = [];
        $documents = [];

        try {
            foreach ($data['foto'] as $photo) {
                $path = $this->imageUploads->store($photo, 'kegiatan', 'foto');
                $storedPaths[] = $path;
                $documents[] = [
                    'id_kegiatan' => $activityId,
                    'tahap' => $data['tahap'],
                    'tipe' => 'Foto',
                    'file_path' => $path,
                    'keterangan' => $data['keterangan'] ?? null,
                    'id_user_upload' => $user->getKey(),
                    'created_at' => now(),
                ];
            }

            DB::table('dokumentasi_kegiatan')->insert($documents);
        } catch (Throwable $exception) {
            if ($storedPaths !== [] && ! Storage::disk('local')->delete($storedPaths)) {
                throw new RuntimeException('Unable to clean up activity photos after upload failed.', 0, $exception);
            }

            throw $exception;
        }

        return back()->with('status', \count($documents).' foto kegiatan berhasil diunggah.');
    }

    public function destroyActivityPhoto(int $documentId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $document = DB::table('dokumentasi_kegiatan as d')
            ->join('kegiatan as k', 'k.id_kegiatan', '=', 'd.id_kegiatan')
            ->where('d.id_dokumentasi', $documentId)
            ->first(['d.id_dokumentasi', 'd.file_path', 'd.id_user_upload', 'k.id_kegiatan', 'k.id_user_pembuat']);
        abort_unless($document !== null, 404);

        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $authorized = (int) $document->id_user_upload === (int) $user->getKey()
                || (int) $document->id_user_pembuat === (int) $user->getKey()
                || DB::table('kegiatan_kelas as kk')
                    ->join('guru_kelas as gk', 'gk.id_kelas', '=', 'kk.id_kelas')
                    ->where('kk.id_kegiatan', $document->id_kegiatan)
                    ->where('gk.id_guru', $teacherId)
                    ->exists();
            abort_unless($authorized, 403);
        }

        DB::table('dokumentasi_kegiatan')->where('id_dokumentasi', $documentId)->delete();
        if (! empty($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        return back()->with('status', 'Foto dokumentasi kegiatan berhasil dihapus.');
    }

    public function activityPhoto(Request $request, int $documentId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'principal', 'teacher', 'parent']);
        $document = DB::table('dokumentasi_kegiatan as d')
            ->join('kegiatan as k', 'k.id_kegiatan', '=', 'd.id_kegiatan')
            ->where('d.id_dokumentasi', $documentId)
            ->first(['d.file_path', 'd.tahap', 'k.id_kegiatan', 'k.nama_kegiatan', 'k.tanggal', 'k.id_user_pembuat', 'k.seluruh_sekolah']);
        abort_unless($document !== null, 404);

        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $authorized = $document->id_user_pembuat === $user->getKey()
                || DB::table('kegiatan_kelas as kk')
                    ->join('guru_kelas as gk', 'gk.id_kelas', '=', 'kk.id_kelas')
                    ->where('kk.id_kegiatan', $document->id_kegiatan)
                    ->where('gk.id_guru', $teacherId)
                    ->exists();
            abort_unless($authorized, 403);
        } elseif ($user->role === 'parent') {
            $familyId = $this->familyId($user);
            $visible = (bool) $document->seluruh_sekolah
                || DB::table('kegiatan_kelas as kk')
                    ->join('rombel_siswa as r', 'r.id_kelas', '=', 'kk.id_kelas')
                    ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                    ->where('kk.id_kegiatan', $document->id_kegiatan)
                    ->where('s.id_keluarga', $familyId)
                    ->where('r.status', 'Aktif')
                    ->exists();
            abort_unless($visible, 403);
        }

        $isDownload = $request->boolean('download');
        $slugName = Str::slug(trim(($document->nama_kegiatan ?? 'kegiatan').' '.($document->tanggal ?? '').' '.($document->tahap ?? '')));
        if ($slugName === '') {
            $slugName = 'dokumentasi-kegiatan';
        }

        if ($document->file_path === 'kegiatan/sample-kegiatan.png') {
            $demoPath = 'images/portfolio-demo-'.(($documentId % 3) + 1).'.jpg';

            return $this->demoImageResponse($demoPath, $isDownload, $slugName.'-'.$documentId.'.jpg');
        }

        $ext = strtolower(pathinfo((string) $document->file_path, PATHINFO_EXTENSION)) ?: 'jpg';

        return $this->privateFileResponse($document->file_path, $isDownload, $slugName.'-'.$documentId.'.'.$ext);
    }

    public function registrationDocument(int $documentId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'parent']);
        $document = DB::table('dokumen_pendaftaran as d')
            ->join('pendaftaran as p', 'p.id_pendaftaran', '=', 'd.id_pendaftaran')
            ->join('siswa as s', 's.id_siswa', '=', 'p.id_siswa')
            ->where('d.id_dokumen', $documentId)
            ->first(['d.file_path', 's.id_keluarga']);
        abort_unless($document !== null, 404);
        if ($user->role === 'parent') {
            abort_unless((int) $document->id_keluarga === $this->familyId($user), 403);
        }

        return $this->privateFileResponse($document->file_path);
    }

    public function portfolioPhoto(int $portfolioId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'principal', 'teacher', 'parent']);
        $portfolio = DB::table('portofolio as p')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 'p.id_rombel')
            ->where('p.id_portofolio', $portfolioId)
            ->first(['p.foto', 'p.narasi', 'r.id_kelas', 'r.id_siswa']);
        abort_unless($portfolio !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $portfolio->id_kelas);
        } elseif ($user->role === 'parent') {
            $studentIds = DB::table('siswa')
                ->where('id_keluarga', $this->familyId($user))
                ->pluck('id_siswa')
                ->map(fn ($id): int => (int) $id)
                ->all();
            abort_unless(\in_array((int) $portfolio->id_siswa, $studentIds, true), 403);
        }

        $demoImage = $this->resolvePortfolioDemoImage((string) $portfolio->foto, (string) ($portfolio->narasi ?? ''), $portfolioId);
        if ($demoImage !== null) {
            return $this->demoImageResponse($demoImage);
        }

        return $this->privateFileResponse($portfolio->foto);
    }

    public function taskAttachment(int $taskId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'principal', 'teacher', 'parent']);
        $task = DB::table('tugas')->where('id_tugas', $taskId)->first(['lampiran', 'id_kelas']);
        abort_unless($task !== null && $task->lampiran !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $task->id_kelas);
        } elseif ($user->role === 'parent') {
            $familyId = $this->familyId($user);
            abort_unless(DB::table('rombel_siswa as r')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->where('s.id_keluarga', $familyId)
                ->where('r.id_kelas', $task->id_kelas)
                ->where('r.status', 'Aktif')
                ->exists(), 403);
        }

        return $this->privateFileResponse($task->lampiran);
    }

    public function taskSubmissionFile(int $submissionId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'principal', 'teacher', 'parent']);
        $submission = DB::table('pengumpulan_tugas as pt')
            ->join('tugas as t', 't.id_tugas', '=', 'pt.id_tugas')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 'pt.id_rombel')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->where('pt.id_pengumpulan', $submissionId)
            ->first(['pt.file_path', 't.id_kelas', 's.id_keluarga']);
        abort_unless($submission !== null && $submission->file_path !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $submission->id_kelas);
        } elseif ($user->role === 'parent') {
            abort_unless((int) $submission->id_keluarga === $this->familyId($user), 403);
        }

        if ($submission->file_path === 'pengumpulan-tugas/hasil-karya.png') {
            return $this->demoImageResponse('images/portfolio-demo-1.jpg');
        }

        return $this->privateFileResponse($submission->file_path);
    }

    public function paymentProof(int $paymentId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'parent']);
        $payment = DB::table('pembayaran as p')
            ->join('alokasi_pembayaran as a', 'a.id_pembayaran', '=', 'p.id_pembayaran')
            ->join('tagihan as t', 't.id_tagihan', '=', 'a.id_tagihan')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 't.id_rombel')
            ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
            ->where('p.id_pembayaran', $paymentId)
            ->first(['p.bukti_transfer', 's.id_keluarga']);
        abort_unless($payment !== null && $payment->bukti_transfer !== null, 404);
        if ($user->role === 'parent') {
            abort_unless((int) $payment->id_keluarga === $this->familyId($user), 403);
        }

        return $this->privateFileResponse($payment->bukti_transfer);
    }

    public function storePayment(Request $request): RedirectResponse
    {
        $user = $this->userFor(['admin', 'parent']);
        $data = $request->validate([
            'id_tagihan' => ['required', 'integer'],
            'jumlah' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'metode' => ['required', Rule::in($user->role === 'parent' ? ['Transfer'] : ['Tunai', 'Transfer'])],
            'bukti_transfer' => [
                Rule::requiredIf($request->input('metode') === 'Transfer'),
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], [
            'bukti_transfer.max' => 'Ukuran bukti transfer melebihi batas maksimal 5 MB.',
            'bukti_transfer.mimes' => 'Bukti transfer harus berformat JPG, PNG, atau PDF.',
            'bukti_transfer.required' => 'Bukti transfer wajib diunggah untuk pembayaran transfer.',
        ]);

        $familyId = $user->role === 'parent' ? $this->familyId($user) : null;
        $proofPath = $request->hasFile('bukti_transfer')
            ? $this->imageUploads->store($request->file('bukti_transfer'), 'bukti-pembayaran', 'bukti_transfer')
            : null;

        if ($this->isMysql()) {
            $bill = DB::table('tagihan as t')
                ->join('rombel_siswa as r', 'r.id_rombel', '=', 't.id_rombel')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->where('t.id_tagihan', $data['id_tagihan'])
                ->first(['t.id_tagihan', 's.id_keluarga']);
            abort_unless($bill !== null, 404);
            if ($familyId !== null && (int) $bill->id_keluarga !== $familyId) {
                abort(403);
            }

            $resultSets = $this->callProcedure(
                'CALL sp_bayar_tagihan(?, ?, ?, ?, ?)',
                [(int) $bill->id_tagihan, $data['jumlah'], $data['metode'], $proofPath, (int) $user->getKey()],
                'jumlah'
            );
            $paymentId = (int) ($resultSets[0][0]->id_pembayaran ?? 0);
            if ($paymentId > 0) {
                $extraUpdate = [];
                if (filled($data['catatan'] ?? null)) {
                    $extraUpdate['catatan'] = $data['catatan'];
                }
                if (\in_array($user->role, ['admin', 'principal'], true) && $data['metode'] === 'Tunai') {
                    $extraUpdate['id_user_verifikator'] = $user->getKey();
                }
                if ($extraUpdate !== []) {
                    DB::table('pembayaran')->where('id_pembayaran', $paymentId)->update($extraUpdate);
                }
            }

            return back()->with('status', 'Pembayaran berhasil dicatat dan akan diproses sesuai metode pembayaran.');
        }

        DB::transaction(function () use ($data, $familyId, $proofPath, $user): void {
            $bill = DB::table('tagihan as t')
                ->join('rombel_siswa as r', 'r.id_rombel', '=', 't.id_rombel')
                ->join('siswa as s', 's.id_siswa', '=', 'r.id_siswa')
                ->where('t.id_tagihan', $data['id_tagihan'])
                ->lockForUpdate()
                ->first([
                    't.id_tagihan',
                    't.total_tagihan',
                    's.id_keluarga',
                ]);
            abort_unless($bill !== null, 404);
            if ($familyId !== null && (int) $bill->id_keluarga !== $familyId) {
                abort(403);
            }

            $allocated = DB::table('alokasi_pembayaran as a')
                ->join('pembayaran as p', 'p.id_pembayaran', '=', 'a.id_pembayaran')
                ->where('a.id_tagihan', $bill->id_tagihan)
                ->whereIn('p.status', ['Menunggu Verifikasi', 'Terverifikasi'])
                ->sum('a.jumlah');
            $remaining = (float) $bill->total_tagihan - (float) $allocated;
            if ((float) $data['jumlah'] > $remaining) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah pembayaran melebihi sisa tagihan.']);
            }

            $isCashAdminEntry = \in_array($user->role, ['admin', 'principal'], true) && $data['metode'] === 'Tunai';
            $paymentId = DB::table('pembayaran')->insertGetId([
                'metode' => $data['metode'],
                'bukti_transfer' => $proofPath,
                'status' => $isCashAdminEntry ? 'Terverifikasi' : 'Menunggu Verifikasi',
                'catatan' => $data['catatan'] ?? null,
                'id_user_pencatat' => $user->getKey(),
                'id_user_verifikator' => $isCashAdminEntry ? $user->getKey() : null,
                'tanggal_verifikasi' => $isCashAdminEntry ? now() : null,
                'created_at' => now(),
            ]);

            DB::table('alokasi_pembayaran')->insert([
                'id_pembayaran' => $paymentId,
                'id_tagihan' => $bill->id_tagihan,
                'jumlah' => $data['jumlah'],
            ]);
        });

        return back()->with('status', 'Pembayaran berhasil dicatat dan akan diproses sesuai metode pembayaran.');
    }

    public function updatePaymentSettings(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_holder' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:40'],
        ]);

        if (DB::table('payment_settings')->where('id', 1)->exists()) {
            DB::table('payment_settings')->where('id', 1)->update([
                ...$data,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('payment_settings')->insert([
                'id' => 1,
                ...$data,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return redirect()->route('dashboard.feature', ['section' => 'pembayaran'])
            ->with('status', 'Rekening pembayaran berhasil diperbarui.');
    }

    public function updatePayment(Request $request, int $paymentId): RedirectResponse
    {
        $this->userFor(['admin', 'principal']);
        $payment = DB::table('pembayaran')->where('id_pembayaran', $paymentId)->first();
        abort_unless($payment !== null, 404);

        $data = $request->validate([
            'metode' => ['required', Rule::in(['Tunai', 'Transfer', 'QRIS'])],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $payload = [
            'metode' => $data['metode'],
            'catatan' => $data['catatan'] ?? null,
        ];
        if (Schema::hasColumn('pembayaran', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        DB::table('pembayaran')->where('id_pembayaran', $paymentId)->update($payload);

        return back()->with('status', 'Data pembayaran berhasil diperbarui.');
    }

    public function reviewPayment(Request $request, int $paymentId): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verify', 'reject'])],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        if ($this->isMysql()) {
            $payment = DB::table('pembayaran')->where('id_pembayaran', $paymentId)->first();
            abort_unless($payment !== null, 404);

            $existingNote = trim((string) ($payment->catatan ?? ''));
            $adminNote = trim((string) ($data['catatan'] ?? ''));
            if ($adminNote === '') {
                $finalNote = $existingNote !== '' ? $existingNote : null;
            } elseif ($existingNote !== '') {
                $finalNote = Str::limit("Orang tua: {$existingNote} | Admin: {$adminNote}", 255, '');
            } else {
                $finalNote = $adminNote;
            }

            $this->callProcedure(
                'CALL sp_verifikasi_pembayaran(?, ?, ?, ?)',
                [$paymentId, $data['decision'] === 'verify' ? 1 : 0, (int) $user->getKey(), $finalNote],
                'decision'
            );

            return back()->with('status', 'Status pembayaran berhasil diperbarui.');
        }

        DB::transaction(function () use ($data, $paymentId, $user): void {
            $payment = DB::table('pembayaran')
                ->where('id_pembayaran', $paymentId)
                ->lockForUpdate()
                ->first();
            abort_unless($payment !== null, 404);
            if ($payment->status !== 'Menunggu Verifikasi') {
                throw ValidationException::withMessages([
                    'decision' => 'Hanya pembayaran yang menunggu verifikasi dapat diproses.',
                ]);
            }

            $existingNote = trim((string) ($payment->catatan ?? ''));
            $adminNote = trim((string) ($data['catatan'] ?? ''));
            if ($adminNote === '') {
                $finalNote = $existingNote !== '' ? $existingNote : null;
            } elseif ($existingNote !== '') {
                $finalNote = Str::limit("Orang tua: {$existingNote} | Admin: {$adminNote}", 255, '');
            } else {
                $finalNote = $adminNote;
            }

            DB::table('pembayaran')->where('id_pembayaran', $paymentId)->update([
                'status' => $data['decision'] === 'verify' ? 'Terverifikasi' : 'Ditolak',
                'id_user_verifikator' => $user->getKey(),
                'tanggal_verifikasi' => now(),
                'catatan' => $finalNote,
                'updated_at' => now(),
            ]);
        });

        return back()->with('status', 'Status pembayaran berhasil diperbarui.');
    }

    public function cancelPayment(Request $request, int $paymentId): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        $data = $request->validate([
            'catatan' => ['required', 'string', 'max:255'],
        ]);

        if ($this->isMysql()) {
            $payment = DB::table('pembayaran')->where('id_pembayaran', $paymentId)->first();
            abort_unless($payment !== null, 404);

            $existingNote = trim((string) ($payment->catatan ?? ''));
            $cancelNote = trim((string) $data['catatan']);
            $finalNote = $existingNote !== ''
                ? Str::limit("{$existingNote} | Dibatalkan: {$cancelNote}", 255, '')
                : $cancelNote;

            $this->callProcedure(
                'CALL sp_batalkan_pembayaran(?, ?, ?)',
                [$paymentId, (int) $user->getKey(), $finalNote],
                'catatan'
            );

            return back()->with('status', 'Kuitansi pembayaran berhasil dibatalkan.');
        }

        DB::transaction(function () use ($data, $paymentId, $user): void {
            $payment = DB::table('pembayaran')
                ->where('id_pembayaran', $paymentId)
                ->lockForUpdate()
                ->first();
            abort_unless($payment !== null, 404);
            if ($payment->status === 'Dibatalkan') {
                throw ValidationException::withMessages([
                    'catatan' => 'Pembayaran ini sudah berstatus dibatalkan.',
                ]);
            }

            $existingNote = trim((string) ($payment->catatan ?? ''));
            $cancelNote = trim((string) $data['catatan']);
            $finalNote = $existingNote !== ''
                ? Str::limit("{$existingNote} | Dibatalkan: {$cancelNote}", 255, '')
                : $cancelNote;

            DB::table('pembayaran')->where('id_pembayaran', $paymentId)->update([
                'status' => 'Dibatalkan',
                'catatan' => $finalNote,
                'id_user_verifikator' => $user->getKey(),
                'tanggal_verifikasi' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('status', 'Kuitansi pembayaran berhasil dibatalkan.');
    }

    public function storeSavings(Request $request): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        $data = $request->validate([
            'id_siswa' => ['required', 'integer', Rule::exists('siswa', 'id_siswa')],
            'jenis' => ['required', Rule::in(['Setor', 'Tarik'])],
            'jumlah' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'metode' => ['required', Rule::in(['Tunai', 'Transfer'])],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        if ($this->isMysql()) {
            $this->callProcedure(
                'CALL sp_transaksi_tabungan(?, ?, ?, ?, ?, ?)',
                [
                    (int) $data['id_siswa'],
                    $data['jenis'],
                    $data['jumlah'],
                    $data['metode'],
                    $data['keterangan'] ?? null,
                    (int) $user->getKey(),
                ],
                'jumlah'
            );

            return back()->with('status', 'Transaksi tabungan berhasil dicatat.');
        }

        DB::transaction(function () use ($data, $user): void {
            $student = DB::table('siswa')->where('id_siswa', $data['id_siswa'])->lockForUpdate()->first();
            abort_unless($student !== null, 404);

            $balance = DB::table('transaksi_tabungan')
                ->where('id_siswa', $student->id_siswa)
                ->selectRaw("COALESCE(SUM(CASE WHEN jenis = 'Setor' THEN jumlah ELSE -jumlah END), 0) as saldo")
                ->value('saldo');
            if ($data['jenis'] === 'Tarik' && (float) $data['jumlah'] > (float) $balance) {
                throw ValidationException::withMessages(['jumlah' => 'Saldo tabungan siswa tidak mencukupi.']);
            }

            DB::table('transaksi_tabungan')->insert([
                'id_siswa' => $student->id_siswa,
                'jenis' => $data['jenis'],
                'jumlah' => $data['jumlah'],
                'metode' => $data['metode'],
                'keterangan' => $data['keterangan'] ?? null,
                'id_user_pencatat' => $user->getKey(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Transaksi tabungan berhasil dicatat.');
    }

    public function updateSavings(Request $request, int $transactionId): RedirectResponse
    {
        $this->userFor(['admin', 'principal']);
        $transaction = DB::table('transaksi_tabungan')->where('id_transaksi', $transactionId)->first();
        abort_unless($transaction !== null, 404);

        $data = $request->validate([
            'metode' => ['required', Rule::in(['Tunai', 'Transfer'])],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $payload = [
            'metode' => $data['metode'],
            'keterangan' => $data['keterangan'] ?? null,
        ];
        if (Schema::hasColumn('transaksi_tabungan', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        DB::table('transaksi_tabungan')->where('id_transaksi', $transactionId)->update($payload);

        return back()->with('status', 'Data transaksi tabungan berhasil diperbarui.');
    }

    public function destroySavings(int $transactionId): RedirectResponse
    {
        $this->userFor(['admin']);
        $transaction = DB::table('transaksi_tabungan')
            ->where('id_transaksi', $transactionId)
            ->first();
        abort_unless($transaction !== null, 404);

        if ($transaction->jenis === 'Setor') {
            $balance = (float) DB::table('transaksi_tabungan')
                ->where('id_siswa', $transaction->id_siswa)
                ->selectRaw("COALESCE(SUM(CASE WHEN jenis = 'Setor' THEN jumlah ELSE -jumlah END), 0) as saldo")
                ->value('saldo');
            if (($balance - (float) $transaction->jumlah) < -0.0001) {
                throw ValidationException::withMessages([
                    'delete' => 'Tidak dapat menghapus setoran ini karena saldo tabungan siswa akan menjadi negatif. Hapus transaksi penarikan terkait terlebih dahulu.',
                ]);
            }
        }

        $isMysql = $this->isMysql();
        if ($isMysql) {
            DB::statement('SET @allow_delete_savings = 1');
        }

        try {
            DB::transaction(function () use ($transactionId): void {
                if (Schema::hasTable('setoran_tabungan') && Schema::hasColumn('setoran_tabungan', 'id_transaksi')) {
                    DB::table('setoran_tabungan')->where('id_transaksi', $transactionId)->delete();
                }

                DB::table('transaksi_tabungan')->where('id_transaksi', $transactionId)->delete();
            });
        } finally {
            if ($isMysql) {
                DB::statement('SET @allow_delete_savings = NULL');
            }
        }

        return back()->with('status', 'Transaksi tabungan berhasil dihapus.');
    }

    public function storeParentSavingsTransfer(Request $request): RedirectResponse
    {
        $user = $this->userFor(['parent']);
        abort_unless(Schema::hasTable('setoran_tabungan'), 503, 'Tabel setoran tabungan belum tersedia. Jalankan migrasi terlebih dahulu.');

        $data = $request->validate([
            'id_siswa' => ['required', 'integer', Rule::exists('siswa', 'id_siswa')],
            'jumlah' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'bukti_transfer' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], [
            'bukti_transfer.required' => 'Bukti transfer wajib diunggah untuk setoran tabungan.',
            'bukti_transfer.mimes' => 'Bukti transfer harus berformat JPG, PNG, atau PDF.',
            'bukti_transfer.max' => 'Ukuran bukti transfer melebihi batas maksimal 5 MB.',
        ]);

        $familyId = $this->familyId($user);
        $student = DB::table('siswa')
            ->where('id_siswa', $data['id_siswa'])
            ->first(['id_siswa', 'id_keluarga']);
        abort_unless($student !== null, 404);
        abort_unless((int) $student->id_keluarga === $familyId, 403);

        $proofPath = $this->imageUploads->store(
            $request->file('bukti_transfer'),
            'bukti-pembayaran',
            'bukti_transfer'
        );

        DB::table('setoran_tabungan')->insert([
            'id_siswa' => $student->id_siswa,
            'jumlah' => $data['jumlah'],
            'metode' => 'Transfer',
            'bukti_transfer' => $proofPath,
            'status' => 'Menunggu Verifikasi',
            'catatan' => isset($data['catatan']) && trim((string) $data['catatan']) !== '' ? trim((string) $data['catatan']) : null,
            'id_user_pencatat' => $user->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Setoran tabungan transfer berhasil dikirim dan menunggu verifikasi admin.');
    }

    public function reviewSavingsTransfer(Request $request, int $depositId): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        abort_unless(Schema::hasTable('setoran_tabungan'), 503, 'Tabel setoran tabungan belum tersedia.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['verify', 'reject'])],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data, $depositId, $user): void {
            $deposit = DB::table('setoran_tabungan')
                ->where('id', $depositId)
                ->lockForUpdate()
                ->first();
            abort_unless($deposit !== null, 404);

            if ($deposit->status !== 'Menunggu Verifikasi') {
                throw ValidationException::withMessages([
                    'decision' => 'Hanya setoran tabungan yang menunggu verifikasi dapat diproses.',
                ]);
            }

            $existingNote = trim((string) ($deposit->catatan ?? ''));
            $adminNote = trim((string) ($data['catatan'] ?? ''));
            if ($adminNote === '') {
                $finalNote = $existingNote !== '' ? $existingNote : null;
            } elseif ($existingNote !== '') {
                $finalNote = Str::limit("Orang tua: {$existingNote} | Admin: {$adminNote}", 255, '');
            } else {
                $finalNote = $adminNote;
            }

            $transactionId = null;
            if ($data['decision'] === 'verify') {
                $transactionId = DB::table('transaksi_tabungan')->insertGetId([
                    'id_siswa' => $deposit->id_siswa,
                    'jenis' => 'Setor',
                    'jumlah' => $deposit->jumlah,
                    'metode' => 'Transfer',
                    'keterangan' => $finalNote ?? 'Setoran tabungan via Transfer',
                    'id_user_pencatat' => $user->getKey(),
                    'created_at' => now(),
                ]);
            }

            DB::table('setoran_tabungan')
                ->where('id', $depositId)
                ->update([
                    'status' => $data['decision'] === 'verify' ? 'Terverifikasi' : 'Ditolak',
                    'catatan' => $finalNote,
                    'id_user_verifikator' => $user->getKey(),
                    'tanggal_verifikasi' => now(),
                    'id_transaksi' => $transactionId,
                    'updated_at' => now(),
                ]);
        });

        return back()->with('status', 'Status setoran tabungan transfer berhasil diperbarui.');
    }

    public function savingsTransferProof(int $depositId): StreamedResponse
    {
        $user = $this->userFor(['admin', 'parent']);
        abort_unless(Schema::hasTable('setoran_tabungan'), 404);

        $deposit = DB::table('setoran_tabungan as st')
            ->join('siswa as s', 's.id_siswa', '=', 'st.id_siswa')
            ->where('st.id', $depositId)
            ->first(['st.bukti_transfer', 's.id_keluarga']);
        abort_unless($deposit !== null && $deposit->bukti_transfer !== null, 404);

        if ($user->role === 'parent') {
            abort_unless((int) $deposit->id_keluarga === $this->familyId($user), 403);
        }

        return $this->privateFileResponse($deposit->bukti_transfer);
    }

    public function adjustSavingsBalance(Request $request, int $studentId): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        $data = $request->validate([
            'saldo_baru' => ['required', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:200'],
        ], [
            'saldo_baru.required' => 'Saldo baru wajib diisi.',
            'saldo_baru.numeric' => 'Saldo baru harus berupa angka.',
            'saldo_baru.min' => 'Saldo baru tidak boleh kurang dari 0.',
        ]);

        $changed = DB::transaction(function () use ($studentId, $data, $user): bool {
            $student = DB::table('siswa')
                ->where('id_siswa', $studentId)
                ->lockForUpdate()
                ->first(['id_siswa', 'nama_lengkap']);
            abort_unless($student !== null, 404);

            $currentBalance = (float) DB::table('transaksi_tabungan')
                ->where('id_siswa', $studentId)
                ->selectRaw("COALESCE(SUM(CASE WHEN jenis = 'Setor' THEN jumlah ELSE -jumlah END), 0) as saldo")
                ->value('saldo');

            $targetBalance = round((float) $data['saldo_baru'], 2);
            $diff = round($targetBalance - $currentBalance, 2);

            if (abs($diff) < 0.01) {
                return false;
            }

            $note = trim((string) ($data['keterangan'] ?? ''));
            $roleLabel = $user->role === 'principal' ? 'Kepala Sekolah' : 'Admin';
            $keterangan = $note !== ''
                ? 'Koreksi saldo: '.$note
                : 'Koreksi saldo tabungan oleh '.$roleLabel;

            DB::table('transaksi_tabungan')->insert([
                'id_siswa' => $studentId,
                'jenis' => $diff > 0 ? 'Setor' : 'Tarik',
                'jumlah' => abs($diff),
                'metode' => 'Tunai',
                'tanggal' => now('Asia/Jakarta'),
                'keterangan' => mb_substr($keterangan, 0, 255),
                'id_user_pencatat' => $user->id_user,
                'created_at' => now(),
            ]);

            return true;
        });

        return back()->with('status', $changed
            ? 'Saldo tabungan siswa berhasil diperbarui.'
            : 'Saldo tabungan tidak berubah karena nilainya sudah sama.');
    }

    public function generateMonthlyBills(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'periode' => ['required', 'date_format:Y-m'],
            'jatuh_tempo' => ['required', 'date'],
        ]);
        $schoolYear = DB::table('tahun_ajaran')->where('is_aktif', true)->first();
        abort_unless($schoolYear !== null, 503, 'Tahun ajaran aktif belum tersedia.');
        $period = $data['periode'].'-01';
        if ($data['jatuh_tempo'] < $period) {
            throw ValidationException::withMessages([
                'jatuh_tempo' => 'Tanggal jatuh tempo tidak boleh sebelum periode tagihan.',
            ]);
        }

        if ($this->isMysql()) {
            $resultSets = $this->callProcedure(
                'CALL sp_buat_tagihan_bulanan(?, ?, ?)',
                [(int) $schoolYear->id_tahun_ajaran, $period, $data['jatuh_tempo']],
                'periode'
            );
            $created = (int) ($resultSets[0][0]->tagihan_dibuat ?? 0);

            return back()->with('status', $created.' tagihan SPP baru berhasil dibuat.');
        }

        $created = DB::transaction(function () use ($data, $period, $schoolYear): int {
            $rosterColumns = ['r.id_rombel', 'k.kelompok'];
            if (Schema::hasColumn('rombel_siswa', 'id_diskon')) {
                $rosterColumns[] = 'r.id_diskon';
            }
            $rosters = DB::table('rombel_siswa as r')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->where('r.status', 'Aktif')
                ->where('k.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                ->where('k.nama_kelas', '<>', 'Belum Ditentukan')
                ->get($rosterColumns);
            $tariffs = DB::table('tarif as tf')
                ->join('jenis_biaya as jb', 'jb.id_jenis_biaya', '=', 'tf.id_jenis_biaya')
                ->where('tf.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                ->where('jb.kategori', 'Bulanan')
                ->get(['tf.id_jenis_biaya', 'tf.kelompok', 'tf.nominal']);

            $count = 0;
            foreach ($rosters as $roster) {
                foreach ($tariffs->where('kelompok', $roster->kelompok) as $tariff) {
                    $exists = DB::table('tagihan')
                        ->where('id_rombel', $roster->id_rombel)
                        ->where('id_jenis_biaya', $tariff->id_jenis_biaya)
                        ->whereDate('periode', $period)
                        ->exists();
                    if ($exists) {
                        continue;
                    }

                    $discount = $this->calculateRosterDiscount(
                        $roster->id_diskon ?? null,
                        (float) $tariff->nominal
                    );

                    DB::table('tagihan')->insert([
                        'id_rombel' => $roster->id_rombel,
                        'id_jenis_biaya' => $tariff->id_jenis_biaya,
                        'periode' => $period,
                        'nominal' => $tariff->nominal,
                        'diskon' => $discount,
                        'jatuh_tempo' => $data['jatuh_tempo'],
                        'created_at' => now(),
                    ]);
                    $count++;
                }
            }

            return $count;
        });

        return back()->with('status', $created.' tagihan SPP baru berhasil dibuat.');
    }

    public function createCustomBills(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'nama_tagihan' => ['required', 'string', 'max:60'],
            'nominal' => ['required', 'numeric', 'min:0.01'],
            'sasaran' => ['required', 'string', 'max:40'],
            'jatuh_tempo' => ['required', 'date'],
        ], [
            'nama_tagihan.required' => 'Nama tagihan wajib diisi.',
            'nama_tagihan.max' => 'Nama tagihan maksimal 60 karakter.',
            'nominal.required' => 'Nominal tagihan wajib diisi.',
            'nominal.min' => 'Nominal tagihan harus lebih dari 0.',
        ]);

        $schoolYear = DB::table('tahun_ajaran')->where('is_aktif', true)->first();
        abort_unless($schoolYear !== null, 503, 'Tahun ajaran aktif belum tersedia.');

        $billName = trim(preg_replace('/\s+/', ' ', (string) $data['nama_tagihan']));
        if ($billName === '') {
            throw ValidationException::withMessages([
                'nama_tagihan' => 'Nama tagihan wajib diisi.',
            ]);
        }

        $target = (string) $data['sasaran'];
        $hasActivityColumn = Schema::hasColumn('tagihan', 'id_kegiatan');

        $created = DB::transaction(function () use ($billName, $data, $target, $schoolYear, $hasActivityColumn): int {
            $existingFee = DB::table('jenis_biaya')
                ->whereRaw('LOWER(nama) = ?', [mb_strtolower($billName)])
                ->first(['id_jenis_biaya', 'nama', 'kategori']);

            if ($existingFee) {
                if (($existingFee->kategori ?? '') !== 'Pendaftaran') {
                    throw ValidationException::withMessages([
                        'nama_tagihan' => 'Nama biaya "'.$existingFee->nama.'" sudah terdaftar sebagai tagihan '.$existingFee->kategori.'. Gunakan form '.$existingFee->kategori.' atau nama tagihan lain.',
                    ]);
                }
                $feeTypeId = (int) $existingFee->id_jenis_biaya;
            } else {
                $feeTypeId = (int) DB::table('jenis_biaya')->insertGetId([
                    'nama' => $billName,
                    'kategori' => 'Pendaftaran',
                ]);
            }

            $rosterQuery = DB::table('rombel_siswa as r')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->where('r.status', 'Aktif')
                ->where('k.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                ->where('k.nama_kelas', '<>', 'Belum Ditentukan');

            if (str_starts_with($target, 'kelompok:')) {
                $group = substr($target, strlen('kelompok:'));
                $rosterQuery->where('k.kelompok', $group);
            } elseif (str_starts_with($target, 'kelas:')) {
                $classId = (int) substr($target, strlen('kelas:'));
                $rosterQuery->where('k.id_kelas', $classId);
            } elseif ($target !== 'all') {
                throw ValidationException::withMessages([
                    'sasaran' => 'Sasaran siswa tidak valid.',
                ]);
            }

            $rosters = $rosterQuery->get(['r.id_rombel', 'k.kelompok']);
            if ($rosters->isEmpty()) {
                throw ValidationException::withMessages([
                    'sasaran' => 'Tidak ada siswa aktif pada sasaran yang dipilih.',
                ]);
            }

            if (Schema::hasTable('tarif')) {
                foreach ($rosters->pluck('kelompok')->unique() as $group) {
                    $tariffExists = DB::table('tarif')
                        ->where('id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                        ->where('kelompok', $group)
                        ->where('id_jenis_biaya', $feeTypeId)
                        ->exists();
                    if (! $tariffExists) {
                        DB::table('tarif')->insert([
                            'id_tahun_ajaran' => $schoolYear->id_tahun_ajaran,
                            'kelompok' => $group,
                            'id_jenis_biaya' => $feeTypeId,
                            'nominal' => $data['nominal'],
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            $count = 0;
            foreach ($rosters as $roster) {
                $dupQuery = DB::table('tagihan')
                    ->where('id_rombel', $roster->id_rombel)
                    ->where('id_jenis_biaya', $feeTypeId)
                    ->whereNull('periode');
                if ($hasActivityColumn) {
                    $dupQuery->whereNull('id_kegiatan');
                }
                if ($dupQuery->exists()) {
                    continue;
                }

                $payload = [
                    'id_rombel' => $roster->id_rombel,
                    'id_jenis_biaya' => $feeTypeId,
                    'periode' => null,
                    'nominal' => $data['nominal'],
                    'diskon' => 0,
                    'jatuh_tempo' => $data['jatuh_tempo'],
                    'created_at' => now(),
                ];
                if ($hasActivityColumn) {
                    $payload['id_kegiatan'] = null;
                }

                DB::table('tagihan')->insert($payload);
                $count++;
            }

            return $count;
        });

        return back()->with('status', $created.' tagihan '.$billName.' baru berhasil dibuat.');
    }

    public function createStudentBill(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_rombel' => ['required', 'integer', Rule::exists('rombel_siswa', 'id_rombel')->where('status', 'Aktif')],
            'id_jenis_biaya' => ['required', 'integer', Rule::exists('jenis_biaya', 'id_jenis_biaya')],
            'periode' => ['nullable', 'date_format:Y-m'],
            'id_kegiatan' => ['nullable', 'integer'],
            'nominal' => ['nullable', 'numeric', 'min:0.01'],
            'jatuh_tempo' => ['required', 'date'],
        ]);

        $schoolYear = DB::table('tahun_ajaran')->where('is_aktif', true)->first();
        abort_unless($schoolYear !== null, 503, 'Tahun ajaran aktif belum tersedia.');

        $feeType = DB::table('jenis_biaya')
            ->where('id_jenis_biaya', $data['id_jenis_biaya'])
            ->first(['id_jenis_biaya', 'nama', 'kategori']);
        if (! $feeType) {
            throw ValidationException::withMessages([
                'id_jenis_biaya' => 'Jenis biaya tidak ditemukan.',
            ]);
        }

        $category = (string) ($feeType->kategori ?? 'Bulanan');
        $period = null;
        if ($category === 'Bulanan') {
            if (empty($data['periode'])) {
                throw ValidationException::withMessages([
                    'periode' => 'Periode wajib diisi untuk tagihan bulanan.',
                ]);
            }
            $period = $data['periode'].'-01';
            if ($data['jatuh_tempo'] < $period) {
                throw ValidationException::withMessages([
                    'jatuh_tempo' => 'Tanggal jatuh tempo tidak boleh sebelum periode tagihan.',
                ]);
            }
        }

        $hasActivityColumn = Schema::hasColumn('tagihan', 'id_kegiatan');

        DB::transaction(function () use ($data, $period, $schoolYear, $feeType, $category, $hasActivityColumn): void {
            $rosterColumns = ['r.id_rombel', 'k.kelompok'];
            if (Schema::hasColumn('rombel_siswa', 'id_diskon')) {
                $rosterColumns[] = 'r.id_diskon';
            }
            $roster = DB::table('rombel_siswa as r')
                ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
                ->where('r.id_rombel', $data['id_rombel'])
                ->where('r.status', 'Aktif')
                ->where('k.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                ->lockForUpdate()
                ->first($rosterColumns);

            if (! $roster) {
                throw ValidationException::withMessages([
                    'id_rombel' => 'Pilih siswa aktif pada tahun ajaran yang sedang berjalan.',
                ]);
            }

            $nominal = 0.0;
            $discount = 0.0;
            $activityId = null;

            if ($category === 'Kegiatan') {
                if (empty($data['id_kegiatan'])) {
                    throw ValidationException::withMessages([
                        'id_kegiatan' => 'Pilih kegiatan Field Trip terlebih dahulu.',
                    ]);
                }
                $activity = DB::table('kegiatan')
                    ->where('id_kegiatan', $data['id_kegiatan'])
                    ->first(['id_kegiatan', 'nama_kegiatan', 'biaya']);
                $customNominal = isset($data['nominal']) && $data['nominal'] !== '' ? (float) $data['nominal'] : null;
                $resolvedActivityCost = $customNominal ?? ($activity && $activity->biaya !== null ? (float) $activity->biaya : 0.0);
                if (! $activity || $resolvedActivityCost <= 0) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Isi nominal biaya atau tetapkan biaya kegiatan terlebih dahulu.',
                    ]);
                }

                $exists = DB::table('tagihan')
                    ->where('id_rombel', $roster->id_rombel)
                    ->where('id_jenis_biaya', $feeType->id_jenis_biaya)
                    ->where('id_kegiatan', $activity->id_kegiatan)
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages([
                        'id_kegiatan' => 'Tagihan kegiatan tersebut untuk siswa ini sudah ada.',
                    ]);
                }

                $nominal = $resolvedActivityCost;
                $activityId = (int) $activity->id_kegiatan;
            } else {
                $tariff = DB::table('tarif as tf')
                    ->where('tf.id_tahun_ajaran', $schoolYear->id_tahun_ajaran)
                    ->where('tf.id_jenis_biaya', $feeType->id_jenis_biaya)
                    ->where('tf.kelompok', $roster->kelompok)
                    ->first(['tf.id_jenis_biaya', 'tf.nominal']);

                $customNominal = isset($data['nominal']) && $data['nominal'] !== '' ? (float) $data['nominal'] : null;
                if (! $tariff && $customNominal === null) {
                    throw ValidationException::withMessages([
                        'id_jenis_biaya' => 'Tarif tidak sesuai dengan kelompok siswa ('.$roster->kelompok.') pada tahun ajaran aktif.',
                    ]);
                }

                $duplicateQuery = DB::table('tagihan')
                    ->where('id_rombel', $roster->id_rombel)
                    ->where('id_jenis_biaya', $feeType->id_jenis_biaya);

                if ($category === 'Bulanan') {
                    $duplicateQuery->whereDate('periode', $period);
                } else {
                    $duplicateQuery->whereNull('periode');
                    if ($hasActivityColumn) {
                        $duplicateQuery->whereNull('id_kegiatan');
                    }
                }

                if ($duplicateQuery->exists()) {
                    throw ValidationException::withMessages([
                        $category === 'Bulanan' ? 'periode' : 'id_jenis_biaya' => $category === 'Bulanan'
                            ? 'Tagihan untuk siswa, jenis biaya, dan periode tersebut sudah ada.'
                            : 'Tagihan '.$feeType->nama.' untuk siswa tersebut sudah ada.',
                    ]);
                }

                $nominal = $customNominal ?? (float) $tariff->nominal;
                if ($category === 'Bulanan') {
                    $discount = $this->calculateRosterDiscount(
                        $roster->id_diskon ?? null,
                        $nominal
                    );
                }
            }

            $payload = [
                'id_rombel' => $roster->id_rombel,
                'id_jenis_biaya' => $feeType->id_jenis_biaya,
                'periode' => $period,
                'nominal' => $nominal,
                'diskon' => $discount,
                'jatuh_tempo' => $data['jatuh_tempo'],
                'created_at' => now(),
            ];
            if ($hasActivityColumn) {
                $payload['id_kegiatan'] = $activityId;
            }

            DB::table('tagihan')->insert($payload);
        });

        return back()->with('status', 'Tagihan '.$feeType->nama.' untuk siswa berhasil dibuat.');
    }

    public function linkParentToFamily(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_keluarga' => ['required', 'integer', Rule::exists('keluarga', 'id_keluarga')],
            'id_user' => ['required', 'integer', Rule::exists('users', 'id_user')],
        ]);

        DB::transaction(function () use ($data): void {
            $family = DB::table('keluarga')
                ->where('id_keluarga', $data['id_keluarga'])
                ->lockForUpdate()
                ->first();
            abort_unless($family !== null, 404);

            if ($family->id_user !== null) {
                throw ValidationException::withMessages([
                    'id_keluarga' => 'Data keluarga ini sudah terhubung ke akun.',
                ]);
            }

            $parent = DB::table('users')
                ->where('id_user', $data['id_user'])
                ->where('role', 'orang_tua')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            if (! $parent) {
                throw ValidationException::withMessages([
                    'id_user' => 'Pilih akun orang tua yang aktif.',
                ]);
            }

            if (DB::table('keluarga')->where('id_user', $parent->id_user)->exists()) {
                throw ValidationException::withMessages([
                    'id_user' => 'Akun orang tua ini sudah terhubung ke data keluarga lain.',
                ]);
            }

            if (! DB::table('siswa')->where('id_keluarga', $family->id_keluarga)->exists()) {
                throw ValidationException::withMessages([
                    'id_keluarga' => 'Data keluarga belum memiliki siswa.',
                ]);
            }

            DB::table('keluarga')
                ->where('id_keluarga', $family->id_keluarga)
                ->whereNull('id_user')
                ->update([
                    'id_user' => $parent->id_user,
                    'updated_at' => now(),
                ]);
        });

        return redirect()->route('dashboard.feature', ['section' => 'keluarga'])
            ->with('status', 'Akun orang tua berhasil dihubungkan ke data keluarga.');
    }

    public function createAndLinkParent(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_keluarga' => ['required', 'integer', Rule::exists('keluarga', 'id_keluarga')],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ], [
            'password' => PasswordPolicy::MESSAGE,
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        DB::transaction(function () use ($data): void {
            $family = DB::table('keluarga')
                ->where('id_keluarga', $data['id_keluarga'])
                ->lockForUpdate()
                ->first();
            abort_unless($family !== null, 404);

            if ($family->id_user !== null) {
                throw ValidationException::withMessages([
                    'id_keluarga' => 'Data keluarga ini sudah terhubung ke akun.',
                ]);
            }

            if (! DB::table('siswa')->where('id_keluarga', $family->id_keluarga)->exists()) {
                throw ValidationException::withMessages([
                    'id_keluarga' => 'Data keluarga belum memiliki siswa.',
                ]);
            }

            $parent = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'parent',
                'must_change_password' => true,
            ]);

            DB::table('keluarga')
                ->where('id_keluarga', $family->id_keluarga)
                ->whereNull('id_user')
                ->update(['id_user' => $parent->getKey(), 'updated_at' => now()]);
        });

        return redirect()->route('dashboard.feature', ['section' => 'keluarga'])
            ->with('status', 'Akun orang tua berhasil dibuat dan dihubungkan ke data keluarga.');
    }

    public function updateTariff(Request $request, int $tariffId): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'nominal' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ]);

        $exists = DB::table('tarif')->where('id_tarif', $tariffId)->exists();
        abort_unless($exists, 404);
        DB::table('tarif')->where('id_tarif', $tariffId)->update([
            'nominal' => $data['nominal'],
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Tarif biaya berhasil diperbarui.');
    }

    public function assignStudentDiscount(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_rombel' => ['required', 'integer', Rule::exists('rombel_siswa', 'id_rombel')],
            'id_diskon' => ['required', 'integer', Rule::exists('diskon', 'id_diskon')],
        ]);

        DB::table('rombel_siswa')
            ->where('id_rombel', (int) $data['id_rombel'])
            ->update([
                'id_diskon' => (int) $data['id_diskon'],
                'updated_at' => now(),
            ]);

        return back()->with('status', 'Kategori diskon SPP siswa berhasil ditetapkan.');
    }

    public function removeStudentDiscount(int $rosterId): RedirectResponse
    {
        $this->userFor(['admin']);
        $roster = DB::table('rombel_siswa')->where('id_rombel', $rosterId)->first();
        abort_unless($roster !== null, 404);

        DB::table('rombel_siswa')
            ->where('id_rombel', $rosterId)
            ->update([
                'id_diskon' => null,
                'updated_at' => now(),
            ]);

        return back()->with('status', 'Diskon SPP siswa berhasil dicabut.');
    }

    public function storeDiscountCategory(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60', Rule::unique('diskon', 'nama')],
            'tipe' => ['required', Rule::in(['Persen', 'Nominal'])],
            'nilai' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
        ]);

        if ($data['tipe'] === 'Persen' && (float) $data['nilai'] > 100) {
            throw ValidationException::withMessages([
                'nilai' => 'Potongan bertipe Persen maksimal bernilai 100%.',
            ]);
        }

        DB::table('diskon')->insert([
            'nama' => trim($data['nama']),
            'tipe' => $data['tipe'],
            'nilai' => $data['nilai'],
            'kategori_biaya' => 'Bulanan',
        ]);

        return back()->with('status', 'Kategori diskon baru berhasil ditambahkan.');
    }

    public function storeTariff(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_tahun_ajaran' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id_tahun_ajaran')],
            'kelompok' => ['required', Rule::in(['KB', 'TK A', 'TK B'])],
            'id_jenis_biaya' => ['required', 'integer', Rule::exists('jenis_biaya', 'id_jenis_biaya')],
            'nominal' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ]);

        $exists = DB::table('tarif')
            ->where('id_tahun_ajaran', $data['id_tahun_ajaran'])
            ->where('kelompok', $data['kelompok'])
            ->where('id_jenis_biaya', $data['id_jenis_biaya'])
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'id_jenis_biaya' => 'Tarif untuk tahun ajaran, kelompok, dan jenis biaya tersebut sudah tersedia.',
            ]);
        }

        DB::table('tarif')->insert([
            ...$data,
            'created_at' => now(),
        ]);

        return back()->with('status', 'Tarif biaya berhasil ditambahkan.');
    }

    public function storeTeacher(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'nuptk' => ['nullable', 'string', 'max:16', Rule::unique('guru', 'nuptk')],
            'nik' => ['nullable', 'digits:16', Rule::unique('guru', 'nik')],
            'jenis_kelamin' => ['required', Rule::in(['Laki-Laki', 'Perempuan'])],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'no_hp' => ['nullable', 'string', 'max:16'],
            'pendidikan' => ['nullable', 'string', 'max:30'],
            'jabatan' => ['nullable', 'string', 'max:30'],
            'status_kepegawaian' => ['nullable', 'string', 'max:20'],
            'tanggal_mulai' => ['nullable', 'date'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'id_user' => ['nullable', 'integer', Rule::exists('users', 'id_user'), Rule::unique('guru', 'id_user')],
        ]);

        $payload = [
            'nama_lengkap' => $data['nama_lengkap'],
            'gelar_belakang' => $data['gelar_belakang'] ?? null,
            'nuptk' => $data['nuptk'] ?? null,
            'nik' => $data['nik'] ?? null,
            'jenis_kelamin' => $data['jenis_kelamin'],
            'tempat_lahir' => $data['tempat_lahir'] ?? null,
            'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
            'no_hp' => $data['no_hp'] ?? null,
            'pendidikan' => $data['pendidikan'] ?? 'Sarjana (S1/D4)',
            'jabatan' => $data['jabatan'] ?? 'Guru',
            'status_kepegawaian' => $data['status_kepegawaian'] ?? 'Tetap',
            'tanggal_mulai' => $data['tanggal_mulai'] ?? now()->toDateString(),
            'alamat' => $data['alamat'] ?? null,
            'id_user' => ($data['id_user'] ?? null) ?: null,
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('guru')->insert($payload);

        return back()->with('status', 'Data guru baru berhasil ditambahkan.');
    }

    public function updateTeacher(Request $request, int $teacherId): RedirectResponse
    {
        $this->userFor(['admin', 'principal']);
        $existing = DB::table('guru')->where('id_guru', $teacherId)->first();
        abort_unless($existing !== null, 404);

        $data = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'gelar_belakang' => ['nullable', 'string', 'max:50'],
            'nuptk' => ['nullable', 'string', 'max:16', Rule::unique('guru', 'nuptk')->ignore($teacherId, 'id_guru')],
            'nik' => ['nullable', 'digits:16', Rule::unique('guru', 'nik')->ignore($teacherId, 'id_guru')],
            'jenis_kelamin' => ['sometimes', 'required', Rule::in(['Laki-Laki', 'Perempuan'])],
            'no_hp' => ['nullable', 'string', 'max:16'],
            'pendidikan' => ['nullable', 'string', 'max:30'],
            'jabatan' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
            'id_user' => ['nullable', 'integer', Rule::exists('users', 'id_user'), Rule::unique('guru', 'id_user')->ignore($teacherId, 'id_guru')],
        ]);

        DB::table('guru')->where('id_guru', $teacherId)->update([
            'nama_lengkap' => $data['nama_lengkap'],
            'gelar_belakang' => array_key_exists('gelar_belakang', $data) ? ($data['gelar_belakang'] ?? null) : ($existing->gelar_belakang ?? null),
            'nuptk' => array_key_exists('nuptk', $data) ? ($data['nuptk'] ?? null) : ($existing->nuptk ?? null),
            'nik' => array_key_exists('nik', $data) ? ($data['nik'] ?? null) : ($existing->nik ?? null),
            'jenis_kelamin' => $data['jenis_kelamin'] ?? ($existing->jenis_kelamin ?? 'Perempuan'),
            'no_hp' => array_key_exists('no_hp', $data) ? ($data['no_hp'] ?? null) : ($existing->no_hp ?? null),
            'pendidikan' => array_key_exists('pendidikan', $data) ? ($data['pendidikan'] ?? null) : ($existing->pendidikan ?? null),
            'jabatan' => $data['jabatan'] ?? ($existing->jabatan ?? 'Guru'),
            'alamat' => array_key_exists('alamat', $data) ? ($data['alamat'] ?? null) : ($existing->alamat ?? null),
            'status' => $data['status'],
            'id_user' => array_key_exists('id_user', $data) ? (($data['id_user'] ?? null) ?: null) : ($existing->id_user ?? null),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Data guru berhasil diperbarui.');
    }

    public function assignTeacherClass(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_guru' => ['required', 'integer', Rule::exists('guru', 'id_guru')],
            'id_kelas' => ['required', 'integer', Rule::exists('kelas', 'id_kelas')],
            'peran' => ['required', Rule::in(['Wali Kelas', 'Pendamping'])],
        ]);

        DB::transaction(function () use ($data): void {
            DB::table('guru_kelas')->updateOrInsert(
                [
                    'id_guru' => (int) $data['id_guru'],
                    'id_kelas' => (int) $data['id_kelas'],
                ],
                [
                    'peran' => $data['peran'],
                ]
            );
        });

        return back()->with('status', 'Penugasan kelas guru berhasil disimpan.');
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_tahun_ajaran' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id_tahun_ajaran')],
            'kelompok' => ['required', Rule::in(['KB', 'TK A', 'TK B'])],
            'nama_kelas' => ['required', 'string', 'max:50'],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:30'],
            'id_wali_kelas' => ['nullable', 'integer', Rule::exists('guru', 'id_guru')],
        ]);

        $exists = DB::table('kelas')
            ->where('id_tahun_ajaran', $data['id_tahun_ajaran'])
            ->where('nama_kelas', $data['nama_kelas'])
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'nama_kelas' => 'Nama kelas sudah digunakan pada tahun ajaran tersebut.',
            ]);
        }

        DB::transaction(function () use ($data): void {
            $payload = [
                'id_tahun_ajaran' => (int) $data['id_tahun_ajaran'],
                'kelompok' => $data['kelompok'],
                'nama_kelas' => $data['nama_kelas'],
                'created_at' => now(),
            ];
            if (Schema::hasColumn('kelas', 'kapasitas')) {
                $payload['kapasitas'] = (int) $data['kapasitas'];
            }
            $classId = DB::table('kelas')->insertGetId($payload);

            if (! empty($data['id_wali_kelas']) && Schema::hasTable('guru_kelas')) {
                DB::table('guru_kelas')->updateOrInsert(
                    ['id_guru' => (int) $data['id_wali_kelas'], 'id_kelas' => $classId],
                    ['peran' => 'Wali Kelas']
                );
            }
        });

        return back()->with('status', 'Ruang kelas baru berhasil ditambahkan.');
    }

    public function updateClass(Request $request, int $classId): RedirectResponse
    {
        $this->userFor(['admin']);
        $schoolClass = DB::table('kelas')->where('id_kelas', $classId)->first();
        abort_unless($schoolClass !== null, 404);

        $data = $request->validate([
            'nama_kelas' => ['required', 'string', 'max:50'],
            'kelompok' => ['required', Rule::in(['KB', 'TK A', 'TK B'])],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:30'],
            'id_wali_kelas' => ['nullable', 'integer', Rule::exists('guru', 'id_guru')],
        ]);

        $activeCount = Schema::hasTable('rombel_siswa')
            ? DB::table('rombel_siswa')->where('id_kelas', $classId)->where('status', 'Aktif')->count()
            : 0;
        if ((int) $data['kapasitas'] < $activeCount) {
            throw ValidationException::withMessages([
                'kapasitas' => "Kapasitas tidak boleh lebih kecil dari jumlah siswa aktif saat ini ({$activeCount} siswa).",
            ]);
        }

        DB::transaction(function () use ($classId, $data): void {
            $payload = [
                'nama_kelas' => $data['nama_kelas'],
                'kelompok' => $data['kelompok'],
            ];
            if (Schema::hasColumn('kelas', 'kapasitas')) {
                $payload['kapasitas'] = (int) $data['kapasitas'];
            }
            DB::table('kelas')->where('id_kelas', $classId)->update($payload);

            if (! empty($data['id_wali_kelas']) && Schema::hasTable('guru_kelas')) {
                DB::table('guru_kelas')
                    ->where('id_kelas', $classId)
                    ->where('peran', 'Wali Kelas')
                    ->where('id_guru', '<>', (int) $data['id_wali_kelas'])
                    ->delete();
                DB::table('guru_kelas')->updateOrInsert(
                    ['id_guru' => (int) $data['id_wali_kelas'], 'id_kelas' => $classId],
                    ['peran' => 'Wali Kelas']
                );
            }
        });

        return back()->with('status', 'Data ruang kelas berhasil diperbarui.');
    }

    public function storeSchoolYear(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:20'],
            'tahun_mulai' => ['required', 'integer', 'min:2020', 'max:2099'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after:tanggal_mulai'],
            'is_aktif' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($data): void {
            if ($data['is_aktif']) {
                DB::table('tahun_ajaran')->where('is_aktif', true)->update(['is_aktif' => false]);
            }

            $existing = DB::table('tahun_ajaran')->where('nama', $data['nama'])->first();
            $payload = [
                'nama' => $data['nama'],
                'tahun_mulai' => (int) $data['tahun_mulai'],
                'is_aktif' => (bool) $data['is_aktif'],
            ];
            if (Schema::hasColumn('tahun_ajaran', 'tanggal_mulai')) {
                $payload['tanggal_mulai'] = $data['tanggal_mulai'] ?? ($data['tahun_mulai'].'-07-01');
            }
            if (Schema::hasColumn('tahun_ajaran', 'tanggal_selesai')) {
                $payload['tanggal_selesai'] = $data['tanggal_selesai'] ?? (((int) $data['tahun_mulai'] + 1).'-06-30');
            }

            if ($existing) {
                DB::table('tahun_ajaran')
                    ->where('id_tahun_ajaran', $existing->id_tahun_ajaran)
                    ->update($payload);
            } else {
                DB::table('tahun_ajaran')->insert($payload + ['created_at' => now()]);
            }
        });

        return back()->with('status', 'Data tahun ajaran berhasil disimpan.');
    }

    public function mergeDuplicateStudents(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_siswa_utama' => ['required', 'integer', Rule::exists('siswa', 'id_siswa')],
            'id_siswa_duplikat' => ['required', 'integer', Rule::exists('siswa', 'id_siswa'), 'different:id_siswa_utama'],
        ]);

        if ($this->isMysql()) {
            $this->callProcedure(
                'CALL sp_gabung_siswa(?, ?)',
                [(int) $data['id_siswa_utama'], (int) $data['id_siswa_duplikat']],
                'id_siswa_duplikat'
            );

            return back()->with('status', 'Data siswa ganda berhasil digabungkan ke data siswa utama.');
        }

        DB::transaction(function () use ($data): void {
            $primaryId = (int) $data['id_siswa_utama'];
            $duplicateId = (int) $data['id_siswa_duplikat'];

            if (Schema::hasTable('transaksi_tabungan')) {
                DB::table('transaksi_tabungan')
                    ->where('id_siswa', $duplicateId)
                    ->update(['id_siswa' => $primaryId]);
            }

            if (Schema::hasTable('pendaftaran')) {
                $duplicateApps = DB::table('pendaftaran')->where('id_siswa', $duplicateId)->get();
                foreach ($duplicateApps as $app) {
                    $conflict = DB::table('pendaftaran')
                        ->where('id_siswa', $primaryId)
                        ->where('id_tahun_ajaran', $app->id_tahun_ajaran)
                        ->exists();
                    if ($conflict) {
                        if (Schema::hasTable('dokumen_pendaftaran')) {
                            DB::table('dokumen_pendaftaran')->where('id_pendaftaran', $app->id_pendaftaran)->delete();
                        }
                        DB::table('pendaftaran')->where('id_pendaftaran', $app->id_pendaftaran)->delete();
                    } else {
                        DB::table('pendaftaran')
                            ->where('id_pendaftaran', $app->id_pendaftaran)
                            ->update(['id_siswa' => $primaryId]);
                    }
                }
            }

            if (Schema::hasTable('rombel_siswa')) {
                $hasActivePrimary = DB::table('rombel_siswa')
                    ->where('id_siswa', $primaryId)
                    ->where('status', 'Aktif')
                    ->exists();
                $duplicateRombels = DB::table('rombel_siswa')->where('id_siswa', $duplicateId)->get();
                foreach ($duplicateRombels as $rombel) {
                    $sameClassConflict = DB::table('rombel_siswa')
                        ->where('id_siswa', $primaryId)
                        ->where('id_kelas', $rombel->id_kelas)
                        ->exists();
                    if ($sameClassConflict) {
                        DB::table('rombel_siswa')->where('id_rombel', $rombel->id_rombel)->delete();
                        continue;
                    }

                    $newStatus = ($rombel->status === 'Aktif' && $hasActivePrimary) ? 'Pindah' : $rombel->status;
                    DB::table('rombel_siswa')
                        ->where('id_rombel', $rombel->id_rombel)
                        ->update([
                            'id_siswa' => $primaryId,
                            'status' => $newStatus,
                        ]);
                }
            }

            DB::table('siswa')->where('id_siswa', $duplicateId)->delete();
        });

        return back()->with('status', 'Data siswa ganda berhasil digabungkan ke data siswa utama.');
    }

    public function mergeDuplicateFamilies(Request $request): RedirectResponse
    {
        $this->userFor(['admin']);
        $data = $request->validate([
            'id_keluarga_utama' => ['required', 'integer', Rule::exists('keluarga', 'id_keluarga')],
            'id_keluarga_duplikat' => ['required', 'integer', Rule::exists('keluarga', 'id_keluarga'), 'different:id_keluarga_utama'],
        ]);

        if ($this->isMysql()) {
            $this->callProcedure(
                'CALL sp_gabung_keluarga(?, ?)',
                [(int) $data['id_keluarga_utama'], (int) $data['id_keluarga_duplikat']],
                'id_keluarga_duplikat'
            );

            return back()->with('status', 'Data keluarga ganda berhasil digabungkan.');
        }

        DB::transaction(function () use ($data): void {
            $primaryId = (int) $data['id_keluarga_utama'];
            $duplicateId = (int) $data['id_keluarga_duplikat'];

            DB::table('siswa')->where('id_keluarga', $duplicateId)->update(['id_keluarga' => $primaryId]);

            if (Schema::hasTable('wali')) {
                $duplicateWalis = DB::table('wali')->where('id_keluarga', $duplicateId)->get();
                foreach ($duplicateWalis as $wali) {
                    $conflict = DB::table('wali')
                        ->where('id_keluarga', $primaryId)
                        ->where('hubungan', $wali->hubungan)
                        ->exists();
                    if ($conflict) {
                        DB::table('wali')->where('id_wali', $wali->id_wali)->delete();
                    } else {
                        DB::table('wali')->where('id_wali', $wali->id_wali)->update(['id_keluarga' => $primaryId]);
                    }
                }
            }

            if (Schema::hasTable('kontak_keluarga')) {
                $duplicateContacts = DB::table('kontak_keluarga')->where('id_keluarga', $duplicateId)->get();
                foreach ($duplicateContacts as $contact) {
                    $conflict = DB::table('kontak_keluarga')
                        ->where('id_keluarga', $primaryId)
                        ->where('nomor', $contact->nomor)
                        ->exists();
                    if ($conflict) {
                        DB::table('kontak_keluarga')->where('id_kontak', $contact->id_kontak)->delete();
                    } else {
                        $nextOrder = ((int) DB::table('kontak_keluarga')->where('id_keluarga', $primaryId)->max('urutan')) + 1;
                        DB::table('kontak_keluarga')->where('id_kontak', $contact->id_kontak)->update([
                            'id_keluarga' => $primaryId,
                            'urutan' => $nextOrder,
                        ]);
                    }
                }
            }

            $primaryFamily = DB::table('keluarga')->where('id_keluarga', $primaryId)->first();
            $duplicateFamily = DB::table('keluarga')->where('id_keluarga', $duplicateId)->first();
            if ($primaryFamily && $duplicateFamily && $primaryFamily->id_user === null && $duplicateFamily->id_user !== null) {
                DB::table('keluarga')->where('id_keluarga', $duplicateId)->update(['id_user' => null]);
                DB::table('keluarga')->where('id_keluarga', $primaryId)->update(['id_user' => $duplicateFamily->id_user]);
            }

            DB::table('keluarga')->where('id_keluarga', $duplicateId)->delete();
        });

        return back()->with('status', 'Data keluarga ganda berhasil digabungkan.');
    }

    public function destroyTeacher(int $teacherId): RedirectResponse
    {
        $this->userFor(['admin']);
        $teacher = DB::table('guru')->where('id_guru', $teacherId)->first();
        abort_unless($teacher !== null, 404);

        $this->assertNoDeleteDependencies($teacherId, [
            ['guru_kelas', 'id_guru', 'penugasan kelas'],
            ['rencana_pembelajaran', 'id_guru', 'rencana pembelajaran'],
            ['tugas', 'id_guru', 'data tugas'],
            ['portofolio', 'id_guru', 'portofolio siswa'],
            ['rapor', 'id_guru_kelas', 'rapor siswa'],
        ], 'data guru');

        DB::table('guru')->where('id_guru', $teacherId)->delete();

        return back()->with('status', 'Data guru berhasil dihapus.');
    }

    public function destroyClass(int $classId): RedirectResponse
    {
        $this->userFor(['admin']);
        $schoolClass = DB::table('kelas')->where('id_kelas', $classId)->first();
        abort_unless($schoolClass !== null, 404);

        $this->assertNoDeleteDependencies($classId, [
            ['rombel_siswa', 'id_kelas', 'data rombel siswa'],
            ['guru_kelas', 'id_kelas', 'penugasan wali kelas'],
            ['rencana_pembelajaran', 'id_kelas', 'rencana pembelajaran'],
            ['tugas', 'id_kelas', 'data tugas'],
            ['kegiatan_kelas', 'id_kelas', 'kegiatan kelas'],
        ], 'data kelas');

        DB::table('kelas')->where('id_kelas', $classId)->delete();

        return back()->with('status', 'Data kelas berhasil dihapus.');
    }

    public function destroyTariff(int $tariffId): RedirectResponse
    {
        $this->userFor(['admin']);
        $tariff = DB::table('tarif')->where('id_tarif', $tariffId)->first();
        abort_unless($tariff !== null, 404);

        DB::table('tarif')->where('id_tarif', $tariffId)->delete();

        return back()->with('status', 'Tarif biaya berhasil dihapus.');
    }

    public function updateLessonPlan(Request $request, int $lessonPlanId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $plan = DB::table('rencana_pembelajaran')->where('id_rencana', $lessonPlanId)->first();
        abort_unless($plan !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $plan->id_kelas);
        }

        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'jenis' => ['nullable', Rule::in(['RPPH', 'RPPM', 'Modul Ajar'])],
            'tema' => ['required', 'string', 'max:150'],
            'subtema' => ['nullable', 'string', 'max:150'],
            'tujuan' => ['nullable', 'string', 'max:5000'],
            'kegiatan' => ['nullable', 'string', 'max:5000'],
            'alat_bahan' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['Draft', 'Final'])],
        ]);

        $payload = [
            'tanggal' => $data['tanggal'],
            'tema' => $data['tema'],
            'subtema' => $data['subtema'] ?? null,
            'tujuan' => $data['tujuan'] ?? null,
            'kegiatan' => $data['kegiatan'] ?? null,
            'alat_bahan' => $data['alat_bahan'] ?? null,
            'status' => $data['status'],
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('rencana_pembelajaran', 'jenis') && filled($data['jenis'] ?? null)) {
            $payload['jenis'] = $data['jenis'];
        }

        DB::table('rencana_pembelajaran')->where('id_rencana', $lessonPlanId)->update($payload);

        return back()->with('status', 'Rencana pembelajaran berhasil diperbarui.');
    }

    public function destroyLessonPlan(int $lessonPlanId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $plan = DB::table('rencana_pembelajaran')->where('id_rencana', $lessonPlanId)->first();
        abort_unless($plan !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $plan->id_kelas);
        }

        DB::table('rencana_pembelajaran')->where('id_rencana', $lessonPlanId)->delete();

        return back()->with('status', 'Rencana pembelajaran berhasil dihapus.');
    }

    public function updateTask(Request $request, int $taskId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $task = DB::table('tugas')->where('id_tugas', $taskId)->first();
        abort_unless($task !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $task->id_kelas);
        }

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'tenggat' => ['required', 'date'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($data['tenggat'] < $task->tanggal_diberikan) {
            throw ValidationException::withMessages([
                'tenggat' => 'Tenggat tidak boleh lebih awal dari tanggal diberikan.',
            ]);
        }

        DB::table('tugas')->where('id_tugas', $taskId)->update([
            'judul' => $data['judul'],
            'tenggat' => $data['tenggat'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Tugas berhasil diperbarui.');
    }

    public function destroyTask(int $taskId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $task = DB::table('tugas')->where('id_tugas', $taskId)->first();
        abort_unless($task !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $task->id_kelas);
        }

        $this->assertNoDeleteDependencies($taskId, [
            ['pengumpulan_tugas', 'id_tugas', 'pengumpulan tugas siswa'],
        ], 'tugas');

        if ($task->lampiran) {
            Storage::disk('local')->delete($task->lampiran);
        }

        DB::table('tugas')->where('id_tugas', $taskId)->delete();

        return back()->with('status', 'Tugas berhasil dihapus.');
    }

    public function updatePortfolio(Request $request, int $portfolioId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $portfolio = DB::table('portofolio as p')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 'p.id_rombel')
            ->where('p.id_portofolio', $portfolioId)
            ->first(['p.*', 'r.id_kelas']);
        abort_unless($portfolio !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $portfolio->id_kelas);
        }

        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'narasi' => ['required', 'string', 'max:5000'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'foto.max' => 'Ukuran foto melebihi batas maksimal 5 MB.',
        ]);

        $photoPath = $portfolio->foto;
        if ($request->hasFile('foto')) {
            $newPath = $this->imageUploads->store($request->file('foto'), 'portofolio', 'foto');
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }
            $photoPath = $newPath;
        }

        DB::table('portofolio')->where('id_portofolio', $portfolioId)->update([
            'tanggal' => $data['tanggal'],
            'narasi' => $data['narasi'],
            'foto' => $photoPath,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Portofolio perkembangan siswa berhasil diperbarui.');
    }

    public function destroyPortfolio(int $portfolioId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $portfolio = DB::table('portofolio as p')
            ->join('rombel_siswa as r', 'r.id_rombel', '=', 'p.id_rombel')
            ->where('p.id_portofolio', $portfolioId)
            ->first(['p.id_portofolio', 'p.foto', 'r.id_kelas']);
        abort_unless($portfolio !== null, 404);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $portfolio->id_kelas);
        }

        if ($portfolio->foto) {
            Storage::disk('local')->delete($portfolio->foto);
        }

        DB::table('portofolio')->where('id_portofolio', $portfolioId)->delete();

        return back()->with('status', 'Portofolio perkembangan siswa berhasil dihapus.');
    }

    public function updateActivity(Request $request, int $activityId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $activity = DB::table('kegiatan')->where('id_kegiatan', $activityId)->first();
        abort_unless($activity !== null, 404);

        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $authorized = (int) $activity->id_user_pembuat === $user->getKey()
                || DB::table('kegiatan_kelas as kk')
                    ->join('guru_kelas as gk', 'gk.id_kelas', '=', 'kk.id_kelas')
                    ->where('kk.id_kegiatan', $activityId)
                    ->where('gk.id_guru', $teacherId)
                    ->exists();
            abort_unless($authorized, 403);
        }

        $data = $request->validate([
            'nama_kegiatan' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::in(['Dalam Kelas', 'Luar Kelas', 'Field Trip'])],
            'tanggal' => ['required', 'date'],
            'lokasi' => ['nullable', 'string', 'max:150'],
        ]);

        DB::table('kegiatan')->where('id_kegiatan', $activityId)->update([
            'nama_kegiatan' => $data['nama_kegiatan'],
            'jenis' => $data['jenis'],
            'tanggal' => $data['tanggal'],
            'lokasi' => $data['lokasi'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Data kegiatan berhasil diperbarui.');
    }

    public function destroyActivity(int $activityId): RedirectResponse
    {
        $user = $this->userFor(['teacher', 'admin']);
        $activity = DB::table('kegiatan')->where('id_kegiatan', $activityId)->first();
        abort_unless($activity !== null, 404);

        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $authorized = (int) $activity->id_user_pembuat === $user->getKey()
                || DB::table('kegiatan_kelas as kk')
                    ->join('guru_kelas as gk', 'gk.id_kelas', '=', 'kk.id_kelas')
                    ->where('kk.id_kegiatan', $activityId)
                    ->where('gk.id_guru', $teacherId)
                    ->exists();
            abort_unless($authorized, 403);
        }

        $this->assertNoDeleteDependencies($activityId, [
            ['tagihan', 'id_kegiatan', 'tagihan kegiatan siswa'],
        ], 'kegiatan');

        $photoPaths = DB::table('dokumentasi_kegiatan')
            ->where('id_kegiatan', $activityId)
            ->pluck('file_path')
            ->filter()
            ->all();

        DB::transaction(function () use ($activityId): void {
            DB::table('dokumentasi_kegiatan')->where('id_kegiatan', $activityId)->delete();
            DB::table('kegiatan_kelas')->where('id_kegiatan', $activityId)->delete();
            DB::table('kegiatan')->where('id_kegiatan', $activityId)->delete();
        });

        if ($photoPaths !== []) {
            Storage::disk('local')->delete($photoPaths);
        }

        return back()->with('status', 'Kegiatan beserta dokumentasinya berhasil dihapus.');
    }

    public function updateStudentBill(Request $request, int $billId): RedirectResponse
    {
        $this->userFor(['admin']);
        $bill = DB::table('tagihan')->where('id_tagihan', $billId)->first();
        abort_unless($bill !== null, 404);

        $data = $request->validate([
            'nominal' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'diskon' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'jatuh_tempo' => ['required', 'date'],
        ]);

        if ((float) $data['diskon'] > (float) $data['nominal']) {
            throw ValidationException::withMessages([
                'diskon' => 'Diskon tidak boleh lebih besar dari nominal tagihan.',
            ]);
        }

        $paidAmount = (float) DB::table('alokasi_pembayaran as ap')
            ->join('pembayaran as p', 'p.id_pembayaran', '=', 'ap.id_pembayaran')
            ->where('ap.id_tagihan', $billId)
            ->where('p.status', 'Terverifikasi')
            ->sum('ap.jumlah');

        $newTotal = (float) $data['nominal'] - (float) $data['diskon'];
        if ($newTotal < $paidAmount) {
            throw ValidationException::withMessages([
                'nominal' => 'Total tagihan baru tidak boleh lebih kecil dari jumlah yang sudah dibayar (Rp '.number_format($paidAmount, 0, ',', '.').').',
            ]);
        }

        DB::table('tagihan')->where('id_tagihan', $billId)->update([
            'nominal' => $data['nominal'],
            'diskon' => $data['diskon'],
            'jatuh_tempo' => $data['jatuh_tempo'],
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Tagihan siswa berhasil diperbarui.');
    }

    public function destroyStudentBill(int $billId): RedirectResponse
    {
        $this->userFor(['admin']);
        $bill = DB::table('tagihan')->where('id_tagihan', $billId)->first();
        abort_unless($bill !== null, 404);

        if (Schema::hasTable('alokasi_pembayaran') && Schema::hasTable('pembayaran')) {
            $hasActivePayment = DB::table('alokasi_pembayaran as a')
                ->join('pembayaran as p', 'p.id_pembayaran', '=', 'a.id_pembayaran')
                ->where('a.id_tagihan', $billId)
                ->whereNotIn('p.status', ['Dibatalkan', 'Ditolak'])
                ->exists();

            if ($hasActivePayment) {
                throw ValidationException::withMessages([
                    'delete' => 'Tidak dapat menghapus tagihan karena masih memiliki pembayaran terverifikasi atau menunggu verifikasi.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($billId): void {
                if (Schema::hasTable('alokasi_pembayaran') && Schema::hasTable('pembayaran')) {
                    $canceledPaymentIds = DB::table('alokasi_pembayaran as a')
                        ->join('pembayaran as p', 'p.id_pembayaran', '=', 'a.id_pembayaran')
                        ->where('a.id_tagihan', $billId)
                        ->whereIn('p.status', ['Dibatalkan', 'Ditolak'])
                        ->pluck('a.id_pembayaran')
                        ->unique()
                        ->all();

                    if ($canceledPaymentIds !== []) {
                        DB::table('alokasi_pembayaran')
                            ->where('id_tagihan', $billId)
                            ->whereIn('id_pembayaran', $canceledPaymentIds)
                            ->delete();

                        foreach ($canceledPaymentIds as $paymentId) {
                            $stillUsed = DB::table('alokasi_pembayaran')
                                ->where('id_pembayaran', $paymentId)
                                ->exists();
                            if (! $stillUsed) {
                                DB::table('pembayaran')
                                    ->where('id_pembayaran', $paymentId)
                                    ->whereIn('status', ['Dibatalkan', 'Ditolak'])
                                    ->delete();
                            }
                        }
                    }
                }

                DB::table('tagihan')->where('id_tagihan', $billId)->delete();
            });
        } catch (QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? '';
            $message = $exception->errorInfo[2] ?? $exception->getMessage();
            if ($sqlState === '45000' || str_contains($message, '1644')) {
                $cleanMessage = preg_replace('/^.*1644\s*/', '', (string) $message);
                throw ValidationException::withMessages(['delete' => $cleanMessage ?: 'Tagihan ini tidak dapat dihapus.']);
            }
            throw $exception;
        }

        return back()->with('status', 'Tagihan siswa berhasil dihapus.');
    }

    public function updateAttendanceRecap(Request $request): RedirectResponse
    {
        $user = $this->userFor(['admin']);
        $data = $request->validate([
            'id_siswa' => ['required', 'integer'],
            'id_kelas' => ['required', 'integer'],
            'tahun' => ['required', 'integer', 'min:2020', 'max:2099'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'hadir' => ['required', 'integer', 'min:0', 'max:31'],
            'izin' => ['required', 'integer', 'min:0', 'max:31'],
            'sakit' => ['required', 'integer', 'min:0', 'max:31'],
            'alfa' => ['required', 'integer', 'min:0', 'max:31'],
        ]);

        if ($user->role === 'teacher') {
            $this->assertTeacherClass($this->teacherId($user), (int) $data['id_kelas']);
        }

        $roster = DB::table('rombel_siswa')
            ->where('id_siswa', (int) $data['id_siswa'])
            ->where('id_kelas', (int) $data['id_kelas'])
            ->first();
        abort_unless($roster !== null, 404);

        $year = (int) $data['tahun'];
        $month = (int) $data['bulan'];
        $daysInMonth = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        $today = now('Asia/Jakarta')->toDateString();
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $monthEnd = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

        $statuses = array_merge(
            array_fill(0, (int) $data['hadir'], 'Hadir'),
            array_fill(0, (int) $data['izin'], 'Izin'),
            array_fill(0, (int) $data['sakit'], 'Sakit'),
            array_fill(0, (int) $data['alfa'], 'Alfa')
        );
        $targetCount = count($statuses);

        $availableDates = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $candidate = sprintf('%04d-%02d-%02d', $year, $month, $day);
            if ($candidate <= $today) {
                $availableDates[] = $candidate;
            }
        }

        if ($targetCount > count($availableDates)) {
            throw ValidationException::withMessages([
                'hadir' => 'Total hari kehadiran melebihi jumlah hari yang sudah berjalan pada bulan tersebut (maks. '.count($availableDates).' hari).',
            ]);
        }

        DB::transaction(function () use ($roster, $monthStart, $monthEnd, $statuses, $targetCount, $availableDates, $user): void {
            $existing = DB::table('absensi')
                ->where('id_rombel', $roster->id_rombel)
                ->whereBetween('tanggal', [$monthStart, $monthEnd])
                ->orderBy('tanggal')
                ->get(['id_absensi', 'tanggal', 'status']);

            $existingCount = $existing->count();
            $usedDates = $existing->pluck('tanggal')->all();

            foreach ($existing as $index => $row) {
                if ($index < $targetCount) {
                    if ($row->status !== $statuses[$index]) {
                        DB::table('absensi')
                            ->where('id_absensi', $row->id_absensi)
                            ->update([
                                'status' => $statuses[$index],
                                'id_user_pencatat' => $user->getKey(),
                                'updated_at' => now(),
                            ]);
                    }
                } else {
                    DB::table('absensi')->where('id_absensi', $row->id_absensi)->delete();
                }
            }

            if ($targetCount > $existingCount) {
                $freeDates = array_values(array_diff($availableDates, $usedDates));
                for ($i = $existingCount; $i < $targetCount; $i++) {
                    $date = $freeDates[$i - $existingCount] ?? null;
                    if ($date === null) {
                        break;
                    }
                    DB::table('absensi')->insert([
                        'id_rombel' => $roster->id_rombel,
                        'tanggal' => $date,
                        'status' => $statuses[$i],
                        'id_user_pencatat' => $user->getKey(),
                        'created_at' => now(),
                    ]);
                }
            }
        });

        return back()->with('status', 'Rekap kehadiran siswa berhasil disesuaikan.');
    }

    private function calculateRosterDiscount(?int $discountId, float $nominal): float
    {
        if (! $discountId || ! Schema::hasTable('diskon')) {
            return 0.0;
        }

        $discount = DB::table('diskon')->where('id_diskon', $discountId)->first();
        if (! $discount) {
            return 0.0;
        }

        $type = $discount->tipe ?? $discount->jenis ?? 'Nominal';
        if ($type === 'Persen') {
            return round($nominal * ((float) $discount->nilai / 100), 2);
        }

        return min((float) $discount->nilai, $nominal);
    }

    private function assertClassHasCapacity(int $classId, int $studentId): void
    {
        $class = DB::table('kelas')->where('id_kelas', $classId)->first();
        if (! $class) {
            return;
        }
        if ($class->nama_kelas === 'Belum Ditentukan' || ! isset($class->kapasitas)) {
            return;
        }

        $currentCount = DB::table('rombel_siswa')
            ->where('id_kelas', $classId)
            ->where('status', 'Aktif')
            ->where('id_siswa', '<>', $studentId)
            ->count();

        if ($currentCount >= (int) $class->kapasitas) {
            throw ValidationException::withMessages([
                'id_kelas' => "Kapasitas kelas {$class->nama_kelas} sudah penuh ({$currentCount}/{$class->kapasitas}).",
            ]);
        }
    }

    private function resolveTeacherIdForClass(User $user, int $classId): int
    {
        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $this->assertTeacherClass($teacherId, $classId);

            return $teacherId;
        }

        if (Schema::hasColumn('kelas', 'id_wali_kelas')) {
            $waliId = DB::table('kelas')->where('id_kelas', $classId)->value('id_wali_kelas');
            if ($waliId) {
                return (int) $waliId;
            }
         }
        if (Schema::hasTable('guru_kelas')) {
            $assignedId = DB::table('guru_kelas')->where('id_kelas', $classId)->value('id_guru');
            if ($assignedId) {
                return (int) $assignedId;
            }
        }

        return (int) (DB::table('guru')->orderBy('id_guru')->value('id_guru') ?? 1);
    }

    private function resolveTeacherIdForRoster(User $user, int $rosterId): int
    {
        if ($user->role === 'teacher') {
            $teacherId = $this->teacherId($user);
            $this->assertTeacherRoster($teacherId, $rosterId);

            return $teacherId;
        }

        $classId = (int) DB::table('rombel_siswa')->where('id_rombel', $rosterId)->value('id_kelas');

        return $this->resolveTeacherIdForClass($user, $classId);
    }

    private function userFor(array $roles): User
    {
        if (\in_array('admin', $roles, true) && ! \in_array('principal', $roles, true)) {
            $roles[] = 'principal';
        }
        $user = auth()->user();
        abort_unless($user instanceof User && \in_array($user->role, $roles, true), 403);

        return $user;
    }

    private function privateFileResponse(string $path, bool $download = false, ?string $downloadName = null): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $stream = $disk->readStream($path);

        if (! \is_resource($stream)) {
            throw new RuntimeException('Unable to read stored file for response.');
        }

        $mimeType = mime_content_type($disk->path($path));
        $filename = $download && $downloadName ? $downloadName : basename($path);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType !== false ? $mimeType : 'application/octet-stream',
            'Content-Length' => (string) $disk->size($path),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $download ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $filename
            ),
        ]);
    }

    private function resolvePortfolioDemoImage(string $path, string $narasi, int $portfolioId): ?string
    {
        $base = basename($path);
        if (\in_array($base, ['portfolio-demo-1.jpg', 'portfolio-demo-2.jpg', 'portfolio-demo-3.jpg'], true)) {
            return 'images/'.$base;
        }

        if ($base !== 'sample-portofolio.png' && ! str_starts_with($base, 'demo-portfolio')) {
            return null;
        }

        $text = mb_strtolower($narasi);
        if (str_contains($text, 'sains') || str_contains($text, 'eksperimen') || str_contains($text, 'air')) {
            return 'images/portfolio-demo-2.jpg';
        }
        if (str_contains($text, 'merapikan') || str_contains($text, 'kemandirian') || str_contains($text, 'bercerita') || str_contains($text, 'doa')) {
            return 'images/portfolio-demo-3.jpg';
        }
        if (str_contains($text, 'mewarnai') || str_contains($text, 'pohon') || str_contains($text, 'geometri') || str_contains($text, 'menggambar')) {
            return 'images/portfolio-demo-1.jpg';
        }

        return 'images/portfolio-demo-'.(($portfolioId % 3) + 1).'.jpg';
    }

    private function demoImageResponse(string $publicRelativePath, bool $download = false, ?string $downloadName = null): StreamedResponse
    {
        $absolutePath = public_path($publicRelativePath);
        abort_unless(is_file($absolutePath), 404);

        $stream = fopen($absolutePath, 'rb');
        if (! \is_resource($stream)) {
            throw new RuntimeException('Unable to read demo image file.');
        }

        $mimeType = mime_content_type($absolutePath);
        $filename = $download && $downloadName ? $downloadName : basename($absolutePath);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType !== false ? $mimeType : 'image/jpeg',
            'Content-Length' => (string) filesize($absolutePath),
            'Cache-Control' => 'public, max-age=3600',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $download ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $filename
            ),
        ]);
    }

    private function assertNoDeleteDependencies(int $recordId, array $references, string $entity): void
    {
        foreach ($references as [$table, $column, $label]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            if (DB::table($table)->where($column, $recordId)->exists()) {
                throw ValidationException::withMessages([
                    'delete' => "Tidak dapat menghapus {$entity} karena masih digunakan pada {$label}.",
                ]);
            }
        }
    }

    private function teacherId(User $user): int
    {
        $teacherId = DB::table('guru')->where('id_user', $user->getKey())->value('id_guru');
        abort_unless($teacherId, 403, 'Akun guru belum terhubung ke data guru.');

        return (int) $teacherId;
    }

    private function assertTeacherClass(int $teacherId, int $classId): void
    {
        abort_unless(DB::table('guru_kelas as gk')
            ->join('kelas as k', 'k.id_kelas', '=', 'gk.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('gk.id_guru', $teacherId)
            ->where('gk.id_kelas', $classId)
            ->where('ta.is_aktif', true)
            ->exists(), 403);
    }

    private function assertTeacherRoster(int $teacherId, int $rosterId): void
    {
        abort_unless(DB::table('rombel_siswa as r')
            ->join('guru_kelas as gk', 'gk.id_kelas', '=', 'r.id_kelas')
            ->join('kelas as k', 'k.id_kelas', '=', 'r.id_kelas')
            ->join('tahun_ajaran as ta', 'ta.id_tahun_ajaran', '=', 'k.id_tahun_ajaran')
            ->where('r.id_rombel', $rosterId)
            ->where('r.status', 'Aktif')
            ->where('gk.id_guru', $teacherId)
            ->where('ta.is_aktif', true)
            ->exists(), 403);
    }

    private function familyId(User $user): int
    {
        $familyId = DB::table('keluarga')->where('id_user', $user->getKey())->value('id_keluarga');
        abort_unless($familyId, 403, 'Akun orang tua belum terhubung ke data keluarga.');

        return (int) $familyId;
    }

    private function assertRegistrationDocumentsValid(int $registrationId): void
    {
        $requiredDocuments = array_values(config('registration.required_documents'));
        $validDocuments = DB::table('dokumen_pendaftaran')
            ->where('id_pendaftaran', $registrationId)
            ->where('status_verifikasi', 'Valid')
            ->pluck('jenis')
            ->all();

        if (array_diff($requiredDocuments, $validDocuments) !== []) {
            throw ValidationException::withMessages([
                'decision' => 'Semua dokumen wajib harus tersedia dan berstatus valid sebelum pendaftaran dapat diverifikasi atau diterima.',
            ]);
        }
    }

    private function isMysql(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }

    /**
     * Execute a MySQL stored procedure, draining all result sets cleanly to avoid PDO 2014 errors,
     * and translate SQLSTATE 45000 SIGNAL messages into Laravel ValidationException.
     *
     * @param  array<int, mixed>  $bindings
     * @return array<int, array<int, object>>
     */
    private function callProcedure(string $sql, array $bindings, string $errorField): array
    {
        try {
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
        } catch (\Throwable $exception) {
            $sqlState = $exception instanceof QueryException
                ? ($exception->errorInfo[0] ?? '')
                : ($exception instanceof \PDOException ? ($exception->errorInfo[0] ?? $exception->getCode()) : '');
            $message = $exception instanceof QueryException
                ? ($exception->errorInfo[2] ?? $exception->getMessage())
                : ($exception instanceof \PDOException ? ($exception->errorInfo[2] ?? $exception->getMessage()) : $exception->getMessage());

            if ((string) $sqlState === '45000' || str_contains((string) $message, '1644')) {
                $cleanMessage = trim((string) preg_replace('/^.*1644\s*/', '', (string) $message));
                throw ValidationException::withMessages([
                    $errorField => $cleanMessage !== '' ? $cleanMessage : 'Operasi ditolak oleh aturan basis data.',
                ]);
            }

            throw $exception;
        }
    }
}
