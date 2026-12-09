@extends('layouts.public')

@section('title', 'Pendaftaran — Konfirmasi Nilai')

@section('content')

    @include('ppdb.wizard._progress', ['currentStep' => 5])

    <section class="max-w-3xl mx-auto px-6 py-10">
        <h1 class="font-display font-extrabold text-2xl text-slate-800 mb-1">Konfirmasi Nilai Rapor</h1>

        @if($manualEntry)
            <p class="text-sm text-slate-500 mb-4">Langkah 5 dari 7 — isi nilai rapor Anda secara manual.</p>
            <div class="mb-2 rounded-xl bg-skblue-50 border border-skblue-100 text-skblue-800 text-sm px-4 py-3">
                Anda memilih <strong>Isi Nilai Manual</strong>. Ketik nilai sesuai rapor atau Surat Keterangan Lulus (SKL).
            </div>
        @else
            <p class="text-sm text-slate-500 mb-4">Langkah 5 dari 7 — sistem sudah membaca nilai dari foto rapor Anda.</p>
            @if($confidence < 100)
                <div class="mb-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-3">
                    ⚠ Sebagian mapel inti belum terbaca ({{ round($confidence) }}% mapel inti terdeteksi). Mohon lengkapi dan periksa kembali nilai di bawah.
                </div>
            @else
                <div class="mb-2 rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm px-4 py-3">
                    Pembacaan tabel rapor berhasil (100% mapel inti terdeteksi). Pastikan kembali setiap angkanya sudah tepat.
                </div>
            @endif
        @endif

        @if ($errors->any())
            <div class="mt-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">
                {{ $errors->first() }}
            </div>
        @endif

        <form id="review-form" action="{{ route('ppdb.wizard.ocrReview.store') }}" method="POST" class="bg-white rounded-2xl border border-skblue-100 p-6 md:p-8 mt-4">
            @csrf

            <div class="flex justify-between text-xs font-semibold uppercase tracking-wide text-slate-400 pb-3 border-b border-skblue-50 mb-2">
                <span>Mata Pelajaran</span>
                <span>Nilai Rapor (0–100)</span>
            </div>

            <div class="divide-y divide-skblue-50">
                @foreach($subjects as $subject)
                    @php $isOptional = in_array($subject, $optionalSubjects, true); @endphp
                    <div class="flex items-center justify-between gap-4 py-3">
                        <div class="flex-1">
                            <label for="grade-{{ $loop->index }}" class="text-sm font-semibold text-slate-700">{{ $subject }}</label>
                            <p class="text-xs text-slate-400">{{ $isOptional ? 'Kosongkan jika tidak ada di rapor' : 'Mata pelajaran inti SMP/MTs (wajib)' }}</p>
                        </div>
                        <input id="grade-{{ $loop->index }}" type="number" name="grades[{{ $subject }}]" min="0" max="100" step="0.01"
                               value="{{ old('grades.'.$subject, $grades[$subject] ?? '') }}"
                               placeholder="{{ $isOptional ? 'Kosong' : 'Wajib' }}"
                               @unless($isOptional) required @endunless
                               class="w-32 rounded-xl border border-skblue-200 px-4 py-2.5 text-sm text-center focus:ring-2 focus:ring-skblue-400 focus:outline-none">
                    </div>
                @endforeach
            </div>

            <div id="review-loading" class="hidden mt-6 rounded-xl bg-skblue-50 border border-skblue-100 px-4 py-3 text-sm text-skblue-800">
                Menghitung rekomendasi jurusan dan menyusun alasannya… mohon tunggu sebentar.
            </div>

            <div class="flex flex-col sm:flex-row gap-3 mt-8">
                <a href="{{ route('ppdb.wizard.reportCard') }}"
                   class="text-center rounded-xl border border-skblue-200 text-skblue-700 font-semibold px-6 py-3.5 hover:bg-skblue-50 transition">
                    ← {{ $manualEntry ? 'Kembali' : 'Upload Ulang Foto' }}
                </a>
                <button type="submit" id="review-submit"
                        class="flex-1 rounded-xl bg-skblue-600 hover:bg-skblue-700 text-white font-bold py-3.5 shadow-md transition-all duration-200 disabled:opacity-60">
                    Konfirmasi &amp; Lihat Rekomendasi →
                </button>
            </div>
        </form>
    </section>

    <script>
        document.getElementById('review-form').addEventListener('submit', function () {
            document.getElementById('review-submit').disabled = true;
            document.getElementById('review-loading').classList.remove('hidden');
        });
    </script>

@endsection
