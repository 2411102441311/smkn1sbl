@extends('layouts.public')

@section('title', 'Pendaftaran — Rekomendasi Jurusan')

@section('content')

    @include('ppdb.wizard._progress', ['currentStep' => 6])

    @php
        $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 1, ',', '.'), '0'), ',');

        // Peringkat dari sesi; kalau tidak ada (sesi lama), susun dari skor.
        if (empty($ranking)) {
            $ranking = [];
            foreach ($scores as $slug => $score) {
                $m = $majors->firstWhere('slug', $slug);
                $ranking[] = ['slug' => $slug, 'code' => $m->code ?? strtoupper($slug), 'name' => $m->name ?? strtoupper($slug),
                              'score' => round($score * 100, 1), 'top_subjects' => []];
            }
        }
        $topScore = $ranking[0]['score'] ?? null;
    @endphp

    <section class="max-w-3xl mx-auto px-6 py-10">

        <h1 class="font-display font-extrabold text-2xl text-slate-800 mb-1">
            Hasil Rekomendasi Jurusan
        </h1>

        <p class="text-sm text-slate-500 mb-6">
            Langkah 6 dari 7 — dihitung secara objektif dari bobot nilai rapor Anda.
        </p>

        {{-- Kartu rekomendasi utama --}}
        @if($recommendedMajor)
            @php
                // Data jurusan di basis data bisa saja belum lengkap (warna/logo kosong).
                // Lengkapi dari data bawaan MajorController supaya kartu tidak putih polos.
                $fallbackMajor = collect(\App\Http\Controllers\MajorController::data())
                    ->firstWhere('slug', $recommendedMajor->slug) ?? [];
                $cardColorFrom = $recommendedMajor->color_from ?: ($fallbackMajor['color_from'] ?? 'from-skblue-500');
                $cardColorTo = $recommendedMajor->color_to ?: ($fallbackMajor['color_to'] ?? 'to-skblue-700');
                $cardLogo = ($recommendedMajor->logo && file_exists(public_path($recommendedMajor->logo)))
                    ? $recommendedMajor->logo
                    : ($fallbackMajor['logo'] ?? null);
                $cardIcon = $recommendedMajor->icon ?: ($fallbackMajor['icon'] ?? 'default');
                $cardDescription = $recommendedMajor->description ?: ($fallbackMajor['desc'] ?? '');
            @endphp
            <div class="bg-gradient-to-br {{ $cardColorFrom }} {{ $cardColorTo }} rounded-3xl p-8 text-white mb-6">

                <p class="text-xs font-bold uppercase tracking-widest text-white/80 mb-4">
                    Rekomendasi Utama{{ $studentName ? ' untuk ' . $studentName : '' }}
                </p>

                <div class="flex flex-col sm:flex-row sm:items-center gap-5">
                    <div class="w-fit">
                        @include('partials.major-badge', [
                            'major' => [
                                'name' => $recommendedMajor->name,
                                'logo' => $cardLogo,
                                'icon' => $cardIcon,
                                'color_from' => $cardColorFrom,
                                'color_to' => $cardColorTo,
                            ],
                            'size' => 'lg'
                        ])
                    </div>
                    <div>
                        <h2 class="font-display font-extrabold text-2xl md:text-3xl leading-tight">
                            Kamu cocok di jurusan {{ $recommendedMajor->name }}
                        </h2>
                        <p class="text-white/90 text-sm mt-2">{{ $cardDescription }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 mt-6">
                    <div class="rounded-2xl bg-white/15 border border-white/25 px-4 py-3">
                        <p class="text-xs text-white/80">Skor Kecocokan</p>
                        <p class="font-display font-extrabold text-2xl">{{ $topScore !== null ? $fmt($topScore) : '-' }} <span class="text-base font-semibold">/ 100</span></p>
                    </div>
                    <div class="rounded-2xl bg-white/15 border border-white/25 px-4 py-3">
                        <p class="text-xs text-white/80">Rata-Rata Nilai Rapor</p>
                        <p class="font-display font-extrabold text-2xl">{{ $averageGrade !== null ? $fmt($averageGrade) : '-' }}</p>
                    </div>
                </div>
            </div>
        @endif

        {{-- Alasan rekomendasi --}}
        @if($reason)
            <div class="rounded-2xl border border-skblue-100 bg-skblue-50/60 p-6 mb-6">
                <p class="text-sm font-bold text-skblue-700 mb-2">Alasan Rekomendasi</p>
                <div class="text-sm text-slate-700 leading-relaxed space-y-3">
                    @foreach(preg_split("/\n\s*\n/", trim($reason)) as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Perbandingan skor ketiga jurusan --}}
        <div class="bg-white rounded-2xl border border-skblue-100 p-6 mb-8">

            <p class="font-semibold text-slate-800 mb-4">Perbandingan Skor Kecocokan Ketiga Jurusan</p>

            <div class="space-y-3">
                @foreach($ranking as $i => $item)
                    <div class="rounded-xl border {{ $i === 0 ? 'border-skblue-300 bg-skblue-50/50' : 'border-slate-200' }} p-4">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-xs text-slate-500">Peringkat {{ $i + 1 }}</p>
                                <p class="font-semibold text-slate-800">{{ $item['name'] }} <span class="text-xs font-normal text-slate-500">({{ $item['code'] }})</span></p>
                            </div>
                            <p class="font-display font-bold text-lg {{ $i === 0 ? 'text-skblue-600' : 'text-slate-700' }} whitespace-nowrap">{{ $fmt($item['score']) }} / 100</p>
                        </div>
                        <div class="w-full h-2 bg-skblue-50 rounded-full overflow-hidden mt-3">
                            <div class="h-full {{ $i === 0 ? 'bg-skblue-600' : 'bg-slate-400' }} rounded-full" style="width: {{ min(max($item['score'], 0), 100) }}%"></div>
                        </div>
                        @if(!empty($item['top_subjects']))
                            <p class="text-xs text-slate-500 mt-2">
                                Nilai pendukung utama:
                                {{ collect($item['top_subjects'])->map(fn ($s) => $s['name'] . ' (' . $fmt($s['score']) . ')')->implode(', ') }}
                            </p>
                        @endif
                    </div>
                @endforeach
            </div>

        </div>

        <p class="text-sm text-slate-500 text-center mb-6">
            Rekomendasi ini membantu Anda mengenali potensi akademik berdasarkan nilai rapor. Pada langkah berikutnya, Anda tetap bebas menentukan jurusan pilihan.
        </p>

        <div class="flex flex-col sm:flex-row gap-3">
            <a href="{{ route('ppdb.wizard.ocrReview') }}"
               class="text-center rounded-xl border border-skblue-200 text-skblue-700 font-semibold px-6 py-3.5 hover:bg-skblue-50 transition">
                Ubah Nilai
            </a>
            <a href="{{ route('ppdb.wizard.majorChoice') }}"
               class="flex-1 block text-center rounded-xl bg-skblue-600 hover:bg-skblue-700 text-white font-bold py-3.5 shadow-md transition-all duration-200">
                Lanjut Pilih Jurusan →
            </a>
        </div>

    </section>

@endsection
