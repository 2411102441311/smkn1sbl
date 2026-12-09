<?php

namespace App\Services;

use App\Models\Major;
use App\Models\PPDB\Registration;
use App\Models\PPDB\SawResult;

/**
 * Engine SAW (Simple Additive Weighting) untuk merekomendasikan jurusan.
 *
 * Ada 2 cara pakai:
 * - calculateFromGrades()  → dipakai di WIZARD PENDAFTARAN, sebelum ada record Registration
 *   (dihitung dari nilai yang sudah dikonfirmasi siswa di session, sebelum submit final).
 * - calculate()            → dipakai untuk hitung ulang & SIMPAN hasil SAW ke database,
 *   dipanggil saat submit final wizard (atau re-hitung manual oleh admin nanti).
 */
class SawService
{
    /**
     * Bobot mata pelajaran (dalam persen) untuk setiap jurusan, sesuai SRS v2.2
     * Lampiran D (kesepakatan dengan Waka Kurikulum SMKN 1 Sebulu).
     * Semua kriteria bertipe benefit dengan skala nilai 0-100.
     */
    protected array $weightProfiles = [
        'tkj' => [
            'Matematika' => 30, 'Bahasa Indonesia' => 0, 'Bahasa Inggris' => 20, 'IPA' => 15,
            'IPS' => 0, 'Informatika' => 30, 'Prakarya' => 5, 'PPKn' => 0,
        ],
        'mp' => [
            'Matematika' => 15, 'Bahasa Indonesia' => 25, 'Bahasa Inggris' => 20, 'IPA' => 0,
            'IPS' => 25, 'Informatika' => 5, 'Prakarya' => 0, 'PPKn' => 10,
        ],
        'atp' => [
            'Matematika' => 15, 'Bahasa Indonesia' => 10, 'Bahasa Inggris' => 0, 'IPA' => 35,
            'IPS' => 15, 'Informatika' => 0, 'Prakarya' => 25, 'PPKn' => 0,
        ],
    ];

    protected float $maxGrade = 100.0;

    public function weightProfiles(): array
    {
        return $this->weightProfiles;
    }

    /**
     * Dipakai di wizard: hitung skor SAW langsung dari array nilai (belum ada Registration).
     *
     * Rumus: r = nilai / 100, lalu V = (Σ w × r) / (Σ w mapel yang nilainya tersedia).
     * Mapel yang dikosongkan (mis. Informatika/Prakarya/PPKn) tidak ikut dihitung.
     *
     * Return: ['scores' => ['tkj' => 0.8457, ...], 'recommended_slug' => 'tkj',
     *          'contributions' => ['tkj' => ['Matematika' => 26.7, ...], ...]]
     */
    public function calculateFromGrades(array $grades): array
    {
        $scoresByMajorSlug = [];
        $contributions = [];

        foreach ($this->weightProfiles as $majorSlug => $weights) {
            $weightedSum = 0.0;
            $availableWeight = 0.0;
            $contributions[$majorSlug] = [];

            foreach ($weights as $subject => $weight) {
                $rawGrade = $grades[$subject] ?? null;
                if ($rawGrade === null || $rawGrade === '' || ! is_numeric($rawGrade)) {
                    continue;
                }

                $normalized = min(max((float) $rawGrade, 0) / $this->maxGrade, 1);
                $weightedSum += $weight * $normalized;
                $availableWeight += $weight;

                if ($weight > 0) {
                    $contributions[$majorSlug][$subject] = round($weight * $normalized, 2);
                }
            }

            $scoresByMajorSlug[$majorSlug] = $availableWeight > 0
                ? round($weightedSum / $availableWeight, 4)
                : 0.0;

            arsort($contributions[$majorSlug]);
        }

        arsort($scoresByMajorSlug);

        return [
            'scores' => $scoresByMajorSlug,
            'recommended_slug' => array_key_first($scoresByMajorSlug),
            'contributions' => $contributions,
        ];
    }

    /**
     * Dipakai saat submit final wizard: simpan hasil perhitungan SAW ke database,
     * terhubung ke Registration yang baru saja dibuat.
     */
    public function saveResult(Registration $registration, array $grades): ?SawResult
    {
        $calculated = $this->calculateFromGrades($grades);

        if (empty($grades)) {
            return null;
        }

        $bestMajor = Major::where('slug', $calculated['recommended_slug'])->first();

        return SawResult::create([
            'registration_id' => $registration->id,
            'criteria_scores' => $calculated['scores'],
            'total_score' => $calculated['scores'][$calculated['recommended_slug']],
            'recommended_major_id' => $bestMajor?->id,
        ]);
    }

    /**
     * Dipakai untuk hitung ULANG (bukan wizard) — misal admin klik "Hitung Ulang SAW"
     * pada pendaftaran yang sudah ada di database.
     */
    public function calculate(Registration $registration): ?SawResult
    {
        $reportCard = $registration->reportCards()
            ->whereHas('ocrResult', fn ($q) => $q->where('is_confirmed', true))
            ->latest('uploaded_at')
            ->first();

        $grades = $reportCard?->ocrResult?->extracted_data ?? [];

        return $this->saveResult($registration, $grades);
    }
}