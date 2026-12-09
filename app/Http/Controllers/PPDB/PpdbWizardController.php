<?php

namespace App\Http\Controllers\PPDB;

use App\Http\Controllers\Controller;
use App\Models\Major;
use App\Models\PPDB\Registration;
use App\Models\PPDB\MajorChoice;
use App\Services\OcrService;
use App\Services\SawService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\PpdbPeriod;

class PpdbWizardController extends Controller
{
    /**
     * Session key untuk seluruh proses wizard PPDB.
     */
    protected string $sessionKey = 'ppdb_wizard';

    /**
     * Ambil seluruh data wizard dari session.
     */
    protected function wizardData(): array
    {
        return session($this->sessionKey, []);
    }

    /**
     * Simpan/update data wizard ke session.
     */
    protected function putWizardData(array $data): void
    {
        session([
            $this->sessionKey => array_merge(
                $this->wizardData(),
                $data
            ),
        ]);
    }

    /**
     * Ambil periode PPDB yang benar-benar sedang dibuka.
     *
     * Syarat:
     * - is_active = true
     * - tanggal mulai sudah tiba (atau tidak ditentukan)
     * - tanggal berakhir belum lewat (atau tidak ditentukan)
     */
    protected function openPpdbPeriod(): ?PpdbPeriod
    {
        $today = now()->toDateString();

        return PpdbPeriod::query()
            ->where('is_active', true)
            ->where(function ($query) use ($today) {
                $query->whereNull('start_date')
                    ->orWhereDate('start_date', '<=', $today);
            })
            ->where(function ($query) use ($today) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $today);
            })
            ->orderByDesc('start_date')
            ->first();
    }

    /**
     * Pastikan pendaftaran PPDB sedang dibuka.
     */
    protected function registrationIsOpen()
    {
        return $this->openPpdbPeriod();
    }

    // =========================================================
    // MODE UJI ADMIN: LEWATI LANGKAH 1-3
    // =========================================================

    /**
     * Khusus admin yang sedang login: isi langkah 1-3 dengan data contoh
     * lalu langsung menuju langkah Foto Rapor untuk menguji OCR.
     * Pendaftaran dari mode uji tidak akan disimpan ke basis data.
     */
    public function adminTestSkip()
    {
        abort_unless(auth()->check(), 403);

        session()->forget($this->sessionKey);

        $this->putWizardData([
            'is_test' => true,
            'token' => (string) Str::uuid(),
            'biodata' => [
                'name' => 'UJI OCR (Admin)',
                'nisn' => null,
                'nik' => null,
                'family_card_number' => null,
                'phone_number' => null,
                'place_of_birth' => 'Sebulu',
                'date_of_birth' => null,
                'gender' => null,
                'height_cm' => null,
                'weight_kg' => null,
                'religion' => null,
                'address' => 'Data contoh mode uji',
                'school_origin' => 'Data contoh mode uji',
                'has_kip' => false,
                'kip_number' => null,
            ],
            'parents' => [
                'father_name' => 'Data contoh mode uji',
                'father_nik' => null,
                'father_phone' => null,
                'father_occupation' => null,
                'mother_name' => 'Data contoh mode uji',
                'mother_nik' => null,
                'mother_phone' => null,
                'mother_occupation' => null,
                'has_guardian' => false,
                'guardian_relationship' => null,
                'guardian_name' => null,
                'guardian_nik' => null,
                'guardian_phone' => null,
                'guardian_occupation' => null,
            ],
            'documents' => [],
        ]);

        return redirect()->route('ppdb.wizard.reportCard');
    }

    /**
     * Keluar dari mode uji admin dan kosongkan data wizard.
     */
    public function adminTestExit()
    {
        abort_unless(auth()->check(), 403);

        session()->forget($this->sessionKey);

        return redirect()->route('ppdb.wizard.biodata');
    }

    // =========================================================
    // LANGKAH 1: BIODATA
    // =========================================================

    public function biodataForm()
    {
        if (!$this->registrationIsOpen()) {
            return response()->view('ppdb.wizard.ppdb-closed', [
                'message' => 'Pendaftaran PPDB sedang ditutup atau belum dibuka.',
            ], 403);
        }

        return view(
            'ppdb.wizard.step1-biodata',
            [
                'old' => $this->wizardData()['biodata'] ?? [],
            ]
        );
    }

    public function biodataStore(Request $request)
    {
        if (!$this->registrationIsOpen()) {
            return response()->view('ppdb.wizard.ppdb-closed', [
                'message' => 'Pendaftaran PPDB sedang ditutup atau belum dibuka.',
            ], 403);
        }

        $data = $request->validate([
            'nik' => 'nullable|string|max:20',
            'nisn' => 'nullable|string|max:20',
            'family_card_number' => 'nullable|string|max:20',
            'phone_number' => 'nullable|string|max:30',
            'name' => 'required|string|max:255',
            'place_of_birth' => 'nullable|string|max:100',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|in:L,P',
            'height_cm' => 'nullable|numeric|min:0|max:250',
            'weight_kg' => 'nullable|numeric|min:0|max:300',
            'religion' => 'nullable|string|max:50',
            'address' => 'nullable|string',
            'school_origin' => 'nullable|string|max:255',
            'has_kip' => 'nullable|boolean',
            'kip_number' => 'nullable|required_if:has_kip,1|string|max:30',
        ]);

        $data['has_kip'] = $request->boolean('has_kip');

        $this->putWizardData([
            'biodata' => $data,
        ]);

        return redirect()->route('ppdb.wizard.parents');
    }
    // =========================================================
    // LANGKAH 2: DATA ORANG TUA
    // =========================================================

    public function parentsForm()
    {
        if (
            empty(
                $this->wizardData()['biodata']
                ?? []
            )
        ) {
            return redirect()
                ->route('ppdb.wizard.biodata')
                ->with(
                    'error',
                    'Lengkapi biodata terlebih dahulu.'
                );
        }

        return view(
            'ppdb.wizard.step2-parents',
            [
                'old' =>
                    $this->wizardData()['parents']
                    ?? [],
            ]
        );
    }

    public function parentsStore(Request $request)
    {
        $data = $request->validate([
            // =========================
            // DATA AYAH
            // =========================
            'father_name' => 'nullable|string|max:255',
            'father_nik' => 'nullable|string|max:20',
            'father_phone' => 'nullable|string|max:30',
            'father_occupation' => 'nullable|string|max:100',

            // =========================
            // DATA IBU
            // =========================
            'mother_name' => 'nullable|string|max:255',
            'mother_nik' => 'nullable|string|max:20',
            'mother_phone' => 'nullable|string|max:30',
            'mother_occupation' => 'nullable|string|max:100',

            // =========================
            // DATA WALI
            // =========================
            'has_guardian' => 'nullable|boolean',

            'guardian_relationship' => [
                'nullable',
                'string',
                'max:50',
                'required_if:has_guardian,1',
            ],

            'guardian_name' => [
                'nullable',
                'string',
                'max:255',
                'required_if:has_guardian,1',
            ],

            'guardian_nik' => [
                'nullable',
                'string',
                'max:20',
                'required_if:has_guardian,1',
            ],

            'guardian_phone' => [
                'nullable',
                'string',
                'max:30',
                'required_if:has_guardian,1',
            ],

            'guardian_occupation' => [
                'nullable',
                'string',
                'max:100',
                'required_if:has_guardian,1',
            ],
        ]);

        // Checkbox menghasilkan true/false.
        $data['has_guardian'] = $request->boolean('has_guardian');

        // Kalau tidak menggunakan wali,
        // pastikan data wali dikosongkan.
        if (!$data['has_guardian']) {
            $data['guardian_relationship'] = null;
            $data['guardian_name'] = null;
            $data['guardian_nik'] = null;
            $data['guardian_phone'] = null;
            $data['guardian_occupation'] = null;
        }

        // Simpan seluruh data ke session wizard.
        $this->putWizardData([
            'parents' => $data,
        ]);

        return redirect()->route('ppdb.wizard.documents');
    }

    // =========================================================
    // LANGKAH 3: UPLOAD DOKUMEN
    // =========================================================

    public function documentsForm()
    {
        if (
            empty(
                $this->wizardData()['parents']
                ?? []
            )
        ) {
            return redirect()
                ->route('ppdb.wizard.parents')
                ->with(
                    'error',
                    'Lengkapi data orang tua terlebih dahulu.'
                );
        }

        return view(
            'ppdb.wizard.step3-documents',
            [
                'uploaded' =>
                    $this->wizardData()['documents']
                    ?? [],
            ]
        );
    }

    public function documentsStore(Request $request)
    {
        $request->validate([
            'doc_kk' =>
                'nullable|file|mimes:pdf,jpg,jpeg,png|max:4096',

            'doc_akte' =>
                'nullable|file|mimes:pdf,jpg,jpeg,png|max:4096',

            'doc_ijazah' =>
                'nullable|file|mimes:pdf,jpg,jpeg,png|max:4096',

            'doc_foto' =>
                'nullable|file|mimes:jpg,jpeg,png|max:2048',
        ]);

        $documentLabels = [
            'doc_kk' => 'kk',
            'doc_akte' => 'Akte Kelahiran',
            'doc_ijazah' =>
                'Ijazah / Surat Keterangan Lulus',
            'doc_foto' => 'Pas Foto',
        ];

        $uploaded =
            $this->wizardData()['documents']
            ?? [];

        $wizardToken =
            $this->wizardData()['token']
            ?? (string) Str::uuid();

        foreach (
            $documentLabels
            as $field => $label
        ) {
            if (
                !$request->hasFile($field)
            ) {
                continue;
            }

            $file =
                $request->file($field);

            $path = $file->storeAs(
                "ppdb/temp/{$wizardToken}",
                $field .
                    '_' .
                    time() .
                    '.' .
                    $file->getClientOriginalExtension(),
                'public'
            );

            $uploaded[$field] = [
                'label' =>
                    $label,

                'path' =>
                    $path,

                'name' =>
                    $file->getClientOriginalName(),

                'mime_type' =>
                    $file->getMimeType(),

                'file_size' =>
                    $file->getSize(),
            ];
        }

        $this->putWizardData([
            'documents' => $uploaded,
            'token' => $wizardToken,
        ]);

        return redirect()->route(
            'ppdb.wizard.reportCard'
        );
    }

    // =========================================================
    // LANGKAH 4: UNGGAH & POTONG FOTO RAPOR + OCR (n8n + Gemini)
    // =========================================================

    /**
     * Batas pembacaan otomatis per pendaftar (SRS FR-PPDB-010).
     */
    protected int $ocrQuotaMax = 3;

    /**
     * Kunci kuota: NISN bila sudah diisi, kalau belum pakai token sesi wizard.
     */
    protected function ocrQuotaKey(): string
    {
        $data = $this->wizardData();
        $nisn = trim((string) ($data['biodata']['nisn'] ?? ''));
        $identity = $nisn !== '' ? 'nisn:' . $nisn : 'token:' . ($data['token'] ?? session()->getId());

        return 'ppdb_ocr_quota:' . sha1($identity);
    }

    protected function ocrQuotaRemaining(): int
    {
        $used = (int) Cache::get($this->ocrQuotaKey(), 0);

        return max($this->ocrQuotaMax - $used, 0);
    }

    /**
     * Kuota hanya berkurang jika pembacaan berhasil (disimpan 24 jam).
     */
    protected function consumeOcrQuota(): void
    {
        $key = $this->ocrQuotaKey();
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->addDay());
    }

    public function reportCardForm()
    {
        if (empty($this->wizardData()['biodata'] ?? [])) {
            return redirect()
                ->route('ppdb.wizard.biodata')
                ->with('error', 'Lengkapi biodata terlebih dahulu.');
        }

        if (empty($this->wizardData()['token'] ?? null)) {
            $this->putWizardData(['token' => (string) Str::uuid()]);
        }

        return view('ppdb.wizard.step4-report-card', [
            'quotaRemaining' => $this->ocrQuotaRemaining(),
            'quotaMax' => $this->ocrQuotaMax,
        ]);
    }

    public function reportCardStore(
        Request $request,
        OcrService $ocrService
    ) {
        $request->validate([
            'cropped_image_base64' => 'nullable|string',
            'original_file_name' => 'nullable|string|max:255',
            'skip_ocr' => 'nullable|boolean',
        ]);

        $wizardToken = $this->wizardData()['token'] ?? (string) Str::uuid();
        $manual = $request->boolean('skip_ocr');

        // ---------- Ambil & simpan foto hasil potongan (bila ada) ----------
        $savedCard = null;
        $imageBase64 = null;
        $mimeType = 'image/jpeg';

        $raw = (string) $request->input('cropped_image_base64', '');
        if ($raw !== '') {
            if (preg_match('/^data:(image\/(?:jpeg|png|webp));base64,/', $raw, $m)) {
                $mimeType = $m[1];
                $raw = substr($raw, strpos($raw, ',') + 1);
            }

            $binary = base64_decode($raw, true);
            $info = $binary !== false ? @getimagesizefromstring($binary) : false;

            if ($binary === false || ! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return back()->withErrors(['cropped_image_base64' => 'Foto rapor tidak valid. Gunakan format JPG, PNG, atau WebP.']);
            }

            if (strlen($binary) > 8 * 1024 * 1024) {
                return back()->withErrors(['cropped_image_base64' => 'Ukuran foto terlalu besar (maksimal 8 MB).']);
            }

            $mimeType = $info['mime'];
            $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mimeType];
            $path = "ppdb/temp/{$wizardToken}/report_card_" . time() . ".{$extension}";
            Storage::disk('public')->put($path, $binary);

            $imageBase64 = base64_encode($binary);
            $savedCard = [
                'path' => $path,
                'name' => $request->input('original_file_name') ?: "rapor.{$extension}",
                'mime_type' => $mimeType,
                'file_size' => strlen($binary),
                'raw_text' => '',
                'grades' => [],
                'confidence' => 0,
            ];
        }

        // ---------- Isi nilai manual ----------
        if ($manual) {
            $this->putWizardData([
                'token' => $wizardToken,
                'report_cards' => $savedCard ? [$savedCard] : [],
                'manual_entry' => true,
                'ocr_confidence' => 0,
                'grades' => [],
                'grades_confirmed' => false,
            ]);

            return redirect()->route('ppdb.wizard.ocrReview');
        }

        // ---------- Baca nilai otomatis ----------
        if (! $savedCard) {
            return back()->withErrors(['cropped_image_base64' => 'Pilih dan potong foto rapor terlebih dahulu, atau gunakan tombol Isi Nilai Manual.']);
        }

        if ($this->ocrQuotaRemaining() <= 0) {
            return back()->withErrors(['quota' => 'Kuota baca otomatis sudah habis (maksimal ' . $this->ocrQuotaMax . ' kali). Silakan lanjut dengan tombol Isi Nilai Manual.']);
        }

        try {
            $ocrData = $ocrService->extractFromBase64($imageBase64, $mimeType);
        } catch (\Throwable $e) {
            report($e);
            \Log::error('OCR report card gagal.', ['path' => $savedCard['path'], 'error' => $e->getMessage()]);

            $message = $e instanceof \Illuminate\Http\Client\ConnectionException
                ? 'Pembacaan otomatis melebihi batas waktu atau layanan sedang tidak tersedia.'
                : 'Pembacaan otomatis gagal diproses.';

            return back()->withErrors(['ocr' => $message . ' Kuota Anda tidak berkurang. Silakan coba lagi atau gunakan tombol Isi Nilai Manual.']);
        }

        if (empty($ocrData['grades'] ?? [])) {
            return back()->withErrors(['ocr' => 'Tidak ada nilai yang terbaca dari foto. Pastikan kotak potong hanya menutupi tabel mapel dan nilai, lalu coba lagi, atau gunakan tombol Isi Nilai Manual. Kuota Anda tidak berkurang.']);
        }

        $this->consumeOcrQuota();

        $savedCard['raw_text'] = $ocrData['raw_text'] ?? '';
        $savedCard['grades'] = $ocrData['grades'] ?? [];
        $savedCard['confidence'] = $ocrData['confidence'] ?? 0;

        $this->putWizardData([
            'token' => $wizardToken,
            'report_cards' => [$savedCard],
            'manual_entry' => false,
            'ocr_confidence' => $ocrData['confidence'] ?? 0,
            'grades' => $ocrData['grades'] ?? [],
            'grades_confirmed' => false,
        ]);

        return redirect()->route('ppdb.wizard.ocrReview');
    }

    // =========================================================
    // LANGKAH 5: KONFIRMASI HASIL OCR
    // =========================================================

    public function ocrReviewForm(
        OcrService $ocrService
    ) {
        $data = $this->wizardData();

        if (empty($data['report_cards'] ?? []) && empty($data['manual_entry'])) {
            return redirect()
                ->route('ppdb.wizard.reportCard')
                ->with('error', 'Unggah foto rapor terlebih dahulu.');
        }

        return view('ppdb.wizard.step5-ocr-review', [
            'subjects' => $ocrService->getSubjects(),
            'optionalSubjects' => $ocrService->getOptionalSubjects(),
            'grades' => $data['grades'] ?? [],
            'confidence' => $data['ocr_confidence'] ?? 0,
            'manualEntry' => ! empty($data['manual_entry']),
        ]);
    }

    public function ocrReviewStore(
        Request $request,
        SawService $sawService,
        OcrService $ocrService
    ) {
        $rules = [
            'grades' => 'required|array',
            'grades.*' => 'nullable|numeric|min:0|max:100',
        ];
        $messages = [];
        foreach (array_diff($ocrService->getSubjects(), $ocrService->getOptionalSubjects()) as $core) {
            $rules["grades.{$core}"] = 'required|numeric|min:0|max:100';
            $messages["grades.{$core}.required"] = "Nilai {$core} wajib diisi.";
        }
        $validated = $request->validate($rules, $messages);

        // Ambil hanya nilai yang benar-benar diisi.
        $confirmedGrades = array_map(
            'floatval',
            array_filter($validated['grades'], fn ($value) => $value !== null && $value !== '')
        );

        $sawCalculation = $sawService->calculateFromGrades($confirmedGrades);

        // ---------- Susun peringkat untuk narasi ----------
        $majorsBySlug = Major::whereIn('slug', array_keys($sawCalculation['scores']))->get()->keyBy('slug');
        $fallbackMajors = collect(\App\Http\Controllers\MajorController::data())->keyBy('slug');

        $ranking = [];
        foreach ($sawCalculation['scores'] as $slug => $score) {
            $topSubjects = [];
            foreach (array_slice($sawCalculation['contributions'][$slug] ?? [], 0, 3, true) as $subject => $contribution) {
                $topSubjects[] = ['name' => $subject, 'score' => $confirmedGrades[$subject] ?? null];
            }

            $ranking[] = [
                'slug' => $slug,
                'code' => $majorsBySlug[$slug]->code ?? ($fallbackMajors[$slug]['code'] ?? strtoupper($slug)),
                'name' => $majorsBySlug[$slug]->name ?? ($fallbackMajors[$slug]['name'] ?? strtoupper($slug)),
                'score' => round($score * 100, 1),
                'top_subjects' => $topSubjects,
            ];
        }

        // ---------- Teks alasan rekomendasi (n8n + Gemini, dengan templat cadangan) ----------
        $studentName = trim((string) ($this->wizardData()['biodata']['name'] ?? 'Calon Siswa')) ?: 'Calon Siswa';
        $narrativeInput = array_map(fn ($r) => collect($r)->except('slug')->all(), $ranking);
        $reason = $ocrService->narrate($studentName, $narrativeInput);
        $reasonSource = 'ai';

        if ($reason === null) {
            $reason = $this->fallbackReason($studentName, $ranking);
            $reasonSource = 'template';
        }

        $this->putWizardData([
            'grades' => $confirmedGrades,
            'grades_confirmed' => true,
            'saw_scores' => $sawCalculation['scores'],
            'recommended_slug' => $sawCalculation['recommended_slug'],
            'saw_ranking' => $ranking,
            'recommendation_reason' => $reason,
            'recommendation_reason_source' => $reasonSource,
        ]);

        return redirect()->route('ppdb.wizard.recommendation');
    }

    /**
     * Templat cadangan berbasis dua mapel penyumbang skor tertinggi (SRS FR-SPK-008).
     */
    protected function fallbackReason(string $studentName, array $ranking): string
    {
        $first = $ranking[0] ?? null;
        if (! $first) {
            return '';
        }

        $supports = collect($first['top_subjects'] ?? [])
            ->take(2)
            ->map(fn ($s) => $s['name'] . ' (' . rtrim(rtrim(number_format((float) $s['score'], 1, ',', ''), '0'), ',') . ')')
            ->implode(' dan ');

        $text = "Halo {$studentName}! Berdasarkan nilai rapormu, jurusan {$first['name']} memiliki skor kecocokan tertinggi, yaitu "
            . number_format($first['score'], 1, ',', '') . ' dari 100.';

        if ($supports !== '') {
            $text .= " Nilai {$supports} menjadi pendukung utama rekomendasi ini.";
        }

        if (isset($ranking[1])) {
            $text .= " Jurusan {$ranking[1]['name']} dengan skor " . number_format($ranking[1]['score'], 1, ',', '')
                . ' dapat menjadi pilihan alternatif.';
        }

        return $text;
    }

    // =========================================================
    // LANGKAH 6: REKOMENDASI JURUSAN
    // =========================================================

    public function recommendationShow()
    {
        $data = $this->wizardData();

        if (empty($data['recommended_slug'] ?? null)) {
            return redirect()
                ->route('ppdb.wizard.ocrReview')
                ->with('error', 'Konfirmasi nilai terlebih dahulu.');
        }

        $recommendedMajor = Major::where('slug', $data['recommended_slug'])->first();
        $majors = Major::orderBy('name')->get();
        $grades = $data['grades'] ?? [];

        return view('ppdb.wizard.step6-recommendation', [
            'recommendedMajor' => $recommendedMajor,
            'scores' => $data['saw_scores'] ?? [],
            'majors' => $majors,
            'ranking' => $data['saw_ranking'] ?? [],
            'reason' => $data['recommendation_reason'] ?? null,
            'studentName' => $data['biodata']['name'] ?? null,
            'averageGrade' => count($grades) ? round(array_sum($grades) / count($grades), 1) : null,
        ]);
    }

    // =========================================================
    // LANGKAH 7: PILIH JURUSAN
    // =========================================================

    public function majorChoiceForm()
    {
        $data =
            $this->wizardData();

        $majors =
            Major::orderBy('name')
                ->get();

        $recommendedSlug =
            $data['recommended_slug']
            ?? null;

        return view(
            'ppdb.wizard.step7-major-choice',
            compact(
                'majors',
                'recommendedSlug'
            )
        );
    }

    // =========================================================
    // SUBMIT FINAL
    // =========================================================

    public function submitFinal(
        Request $request,
        SawService $sawService
    ) {
        $activePeriod = $this->registrationIsOpen();

        if (!$activePeriod) {
            session()->forget($this->sessionKey);

            return response()->view('ppdb.wizard.ppdb-closed', [
                'message' => 'Pendaftaran PPDB sudah ditutup atau periode pendaftaran telah berakhir.',
            ], 403);
        }

        $validated =
            $request->validate([
                'major_choice_1' =>
                    'required|exists:majors,id',

                'major_choice_2' =>
                    'nullable|exists:majors,id|different:major_choice_1',

                'major_choice_3' =>
                    'nullable|exists:majors,id|different:major_choice_1|different:major_choice_2',
            ]);

        $data =
            $this->wizardData();

        /*
         * Mode uji admin: jangan simpan pendaftaran contoh ke basis data.
         */
        if (!empty($data['is_test'])) {
            return redirect()
                ->route('ppdb.wizard.majorChoice')
                ->with(
                    'error',
                    'Mode uji admin: pendaftaran tidak disimpan. Klik "Keluar mode uji" untuk mendaftar sungguhan.'
                );
        }

        /*
         * Pastikan biodata dan orang tua sudah ada.
         */
        if (
            empty($data['biodata'] ?? []) ||
            empty($data['parents'] ?? [])
        ) {
            return redirect()
                ->route(
                    'ppdb.wizard.biodata'
                )
                ->with(
                    'error',
                    'Data pendaftaran belum lengkap, silakan ulangi dari awal.'
                );
        }

        /*
         * =========================================================
         * TRANSACTION
         * =========================================================
         */
        $registration =
            DB::transaction(
                function () use (
                    $data,
                    $validated,
                    $sawService,
                    $activePeriod
                ) {

                   // =================================================
                    // 1. BUAT REGISTRATION
                    // =================================================

                    $biodata = $data['biodata'];

                    // Periksa kembali periode PPDB di dalam transaction.
                    $currentOpenPeriod = $this->openPpdbPeriod();

                    if (
                        !$currentOpenPeriod ||
                        $currentOpenPeriod->id !== $activePeriod->id
                    ) {
                        throw new \Exception(
                            'Periode PPDB sudah ditutup atau tidak lagi tersedia.'
                        );
                    }

                    $registration = Registration::create([
                        'user_id' => auth()->id(),
                        'period_id' => $currentOpenPeriod->id,
                        'status' => 'submitted',
                    ]);

                    // =================================================
                    // 3. SIMPAN BIODATA
                    // =================================================

                    $registration
                        ->biodata()
                        ->create(
                            $data['biodata']
                        );

                    // =================================================
                    // 4. SIMPAN DATA ORANG TUA
                    // =================================================

                    $registration
                        ->parentData()
                        ->create(
                            $data['parents']
                        );

                    // =================================================
                    // 5. SIMPAN DOKUMEN
                    // =================================================

                    foreach (
                        (
                            $data['documents']
                            ?? []
                        ) as $field => $doc
                    ) {

                        $documentType =
                            match (
                                strtolower(
                                    trim(
                                        $doc['label']
                                        ?? ''
                                    )
                                )
                            ) {

                                'kartu keluarga',
                                'kk'
                                    => 'kk',

                                'akte kelahiran',
                                'akta kelahiran'
                                    => 'akta_kelahiran',

                                'rapor'
                                    => 'rapor',

                                'pas foto',
                                'pasfoto'
                                    => 'pas_foto',

                                'kip'
                                    => 'kip',

                                'surat keterangan lulus',
                                'ijazah / surat keterangan lulus'
                                    => 'surat_keterangan_lulus',

                                default
                                    => 'lainnya',
                            };

                        $registration
                            ->documents()
                            ->create([
                                'document_type' =>
                                    $documentType,

                                'file_path' =>
                                    $doc['path'],

                                'file_name' =>
                                    $doc['name']
                                    ?? null,
                            ]);
                    }

                    // =================================================
                    // 6. SIMPAN SEMUA FOTO RAPOR + OCR
                    // =================================================

                    foreach (
                        (
                            $data['report_cards']
                            ?? []
                        ) as $index => $rc
                    ) {

                        $reportCard =
                            $registration
                                ->reportCards()
                                ->create([
                                    'file_path' =>
                                        $rc['path'],

                                    'file_name' =>
                                        $rc['name']
                                        ?? 'rapor.jpg',

                                    'mime_type' =>
                                        $rc['mime_type']
                                        ?? null,

                                    'file_size' =>
                                        $rc['file_size']
                                        ?? null,
                                ]);

                        $reportCard
                            ->ocrResult()
                            ->create([
                                'raw_text' =>
                                    $rc['raw_text']
                                    ?? '',

                                'extracted_data' =>
                                    $rc['grades']
                                    ?? [],

                                'confidence_score' =>
                                    $rc['confidence']
                                    ?? 0,

                                /*
                                 * Hanya foto pertama
                                 * ditandai sebagai confirmed
                                 * sesuai struktur lama.
                                 */
                                'is_confirmed' =>
                                    $index === 0,
                            ]);
                    }

                    // =================================================
                    // 7. SIMPAN HASIL SAW
                    // =================================================

                    if (
                        !empty(
                            $data['grades']
                            ?? []
                        )
                    ) {

                        $sawService->saveResult(
                            $registration,
                            $data['grades']
                        );
                    }

                    // =================================================
                    // 8. SIMPAN PILIHAN JURUSAN
                    // =================================================

                    foreach (
                        [1, 2, 3]
                        as $order
                    ) {

                        $majorId =
                            $validated[
                                "major_choice_{$order}"
                            ]
                            ?? null;

                        if (!$majorId) {
                            continue;
                        }

                        $registration
                            ->majorChoices()
                            ->create([
                                'major_id' =>
                                    $majorId,

                                'choice_order' =>
                                    $order,
                            ]);
                    }

                    return $registration;
                }
            );

        // =========================================================
        // 9. HAPUS SESSION WIZARD
        // =========================================================

        session()->forget(
            $this->sessionKey
        );

        // =========================================================
        // 10. HALAMAN HASIL
        // =========================================================

        return redirect()->route(
            'ppdb.wizard.result',
            $registration->registration_number
        );
    }

    // =========================================================
    // HASIL AKHIR
    // =========================================================

    public function result(
        string $registrationNumber
    ) {
        $registration =
            Registration::with([
                'biodata',
                'majorChoices.major',
                'sawResult.recommendedMajor',
            ])
            ->where(
                'registration_number',
                $registrationNumber
            )
            ->firstOrFail();

        return view(
            'ppdb.wizard.result',
            compact('registration')
        );
    }

    // =========================================================
    // DOWNLOAD BUKTI PDF
    // =========================================================

    public function downloadProofPdf(
        string $registrationNumber
    ) {
        $registration =
            Registration::with([
                'biodata',
                'parentData',
                'majorChoices.major',
                'sawResult.recommendedMajor',
            ])
            ->where(
                'registration_number',
                $registrationNumber
            )
            ->firstOrFail();

        $pdf =
            \Barryvdh\DomPDF\Facade\Pdf::loadView(
                'ppdb.wizard.proof-pdf',
                compact('registration')
            )
            ->setPaper(
                'a4',
                'portrait'
            );

        return $pdf->download(
            'Bukti-Pendaftaran-' .
            $registration->registration_number .
            '.pdf'
        );
    }
}