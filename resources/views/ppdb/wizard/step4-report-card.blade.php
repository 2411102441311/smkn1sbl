@extends('layouts.public')

@section('title', 'Pendaftaran — Unggah & Potong Rapor')

@section('content')

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css">

    @include('ppdb.wizard._progress', ['currentStep' => 4])

    <section class="max-w-3xl mx-auto px-6 py-10">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="font-display font-extrabold text-2xl text-slate-800 mb-1">Unggah dan Potong Tabel Nilai Rapor</h1>
                <p class="text-sm text-slate-500">Langkah 4 dari 7 — potong bagian tabel nilai agar sistem membaca angka rapor Anda dengan tepat.</p>
            </div>
            <div class="shrink-0 rounded-xl border border-skblue-100 bg-white px-4 py-3 text-sm text-slate-600">
                Sisa kuota baca otomatis:
                <span class="font-bold {{ $quotaRemaining > 0 ? 'text-skblue-600' : 'text-red-600' }}">{{ $quotaRemaining }} / {{ $quotaMax }}</span>
            </div>
        </div>

        @if ($errors->any())
            <div class="mb-6 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm px-5 py-4">
                {{ $errors->first() }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm px-5 py-4">
                {{ session('error') }}
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-skblue-100 p-6 md:p-8">

            {{-- Panduan --}}
            <details open class="mb-6 rounded-2xl bg-skblue-50/60 border border-skblue-100 p-5">
                <summary class="cursor-pointer font-semibold text-slate-700">Panduan cara memotong foto rapor yang benar</summary>
                <div class="mt-4 grid md:grid-cols-[1fr_auto] gap-6 items-start">
                    <ol class="list-decimal pl-5 space-y-2 text-sm text-slate-600">
                        <li>Jika foto miring atau terbalik, tekan tombol <strong>Putar Kiri / Kanan</strong> sampai tulisannya tegak.</li>
                        <li>Tarik garis atau sudut <strong>kotak biru</strong> agar hanya menutupi <strong>tabel Mata Pelajaran dan Nilai</strong>.</li>
                        <li>Buang bagian kop sekolah di atas dan tanda tangan di bawah agar pembacaan jauh lebih akurat.</li>
                        <li>Pastikan angka terlihat jelas pada kotak <strong>Hasil Potongan</strong>, lalu tekan <strong>Baca Nilai Otomatis</strong>.</li>
                    </ol>
                    <div class="flex gap-3 text-center text-xs">
                        <div class="rounded-xl border border-slate-200 bg-white p-3 w-32">
                            <p class="font-semibold text-slate-700 mb-2">Sebelum Dipotong</p>
                            <div class="mx-auto h-24 w-20 rounded border border-slate-300 p-1.5">
                                <div class="h-2 bg-slate-200 rounded mb-1.5"></div>
                                <div class="h-12 border-2 border-dashed border-skblue-500 rounded"></div>
                                <div class="h-2 w-8 ml-auto bg-slate-200 rounded mt-1.5"></div>
                            </div>
                            <p class="text-slate-500 mt-2">Geser kotak biru ke tabel</p>
                        </div>
                        <div class="rounded-xl border border-skblue-200 bg-skblue-50 p-3 w-32">
                            <p class="font-semibold text-skblue-700 mb-2">Hasil yang Benar</p>
                            <div class="mx-auto h-24 w-20 rounded border-2 border-skblue-500 bg-white p-1.5 space-y-2">
                                <div class="h-2 bg-skblue-100 rounded"></div>
                                <div class="h-px bg-slate-300"></div>
                                <div class="h-px bg-slate-300"></div>
                                <div class="h-px bg-slate-300"></div>
                            </div>
                            <p class="text-skblue-700 mt-2">Hanya tabel mapel &amp; nilai</p>
                        </div>
                    </div>
                </div>
            </details>

            <form id="rapor-form" action="{{ route('ppdb.wizard.reportCard.store') }}" method="POST">
                @csrf
                <input type="hidden" name="cropped_image_base64" id="cropped-image-base64">
                <input type="hidden" name="original_file_name" id="original-file-name">
                <input type="hidden" name="skip_ocr" id="skip-ocr-input" value="0">
                <input type="file" id="report-file-input" accept="image/jpeg,image/png,image/webp" class="hidden">

                {{-- Area pilih foto --}}
                <label for="report-file-input" id="drop-zone"
                       class="block cursor-pointer rounded-2xl border-2 border-dashed border-skblue-200 hover:border-skblue-400 bg-skblue-50/40 px-6 py-10 text-center transition">
                    <svg class="mx-auto w-10 h-10 text-skblue-600 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4"/>
                    </svg>
                    <p class="font-semibold text-slate-700">Ketuk untuk pilih foto halaman nilai rapor (Galeri / Kamera)</p>
                    <p class="text-xs text-slate-500 mt-1">Format JPG, PNG, atau WebP — otomatis dikompres agar pengiriman cepat</p>
                </label>

                {{-- Area potong --}}
                <div id="cropper-area" class="hidden">
                    <div class="grid md:grid-cols-2 gap-5">
                        <div>
                            <p class="text-sm font-semibold text-slate-700 mb-2">Geser kotak biru agar hanya menutupi tabel Mata Pelajaran dan Nilai.</p>
                            <div class="rounded-xl overflow-hidden bg-slate-100 max-h-[460px]">
                                <img id="cropper-img" alt="Foto rapor" class="block max-w-full">
                            </div>
                            <button type="button" id="btn-reset-photo" class="mt-3 text-sm font-semibold text-skblue-700 hover:underline">Ganti / Reset Foto</button>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-slate-700 mb-1">Hasil Potongan (Yang Dibaca Sistem)</p>
                            <p class="text-xs text-slate-500 mb-2">Pastikan nama pelajaran dan angkanya terlihat jelas.</p>
                            <div class="rounded-xl border border-skblue-100 bg-slate-50 p-2 min-h-[160px] flex items-center justify-center">
                                <img id="crop-live-preview" alt="Hasil potongan" class="max-w-full max-h-[360px]">
                            </div>
                            <div class="grid grid-cols-2 gap-2 mt-3 text-sm">
                                <button type="button" data-action="rotate-left" class="rounded-lg border border-skblue-200 px-3 py-2 hover:bg-skblue-50">Putar Kiri (-90°)</button>
                                <button type="button" data-action="rotate-right" class="rounded-lg border border-skblue-200 px-3 py-2 hover:bg-skblue-50">Putar Kanan (+90°)</button>
                                <button type="button" data-action="zoom-in" class="rounded-lg border border-skblue-200 px-3 py-2 hover:bg-skblue-50">Perbesar (+)</button>
                                <button type="button" data-action="zoom-out" class="rounded-lg border border-skblue-200 px-3 py-2 hover:bg-skblue-50">Perkecil (-)</button>
                                <button type="button" data-action="reset" class="col-span-2 rounded-lg border border-skblue-200 px-3 py-2 hover:bg-skblue-50">Reset Kotak Potong</button>
                            </div>
                        </div>
                    </div>
                </div>

                <p id="client-error" class="hidden mt-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3"></p>

                {{-- Indikator proses --}}
                <div id="loading-box" class="hidden mt-6 rounded-xl bg-skblue-50 border border-skblue-100 px-4 py-3 text-sm text-skblue-800 flex items-center gap-3">
                    <svg class="w-5 h-5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3"/></svg>
                    <span id="loading-text">Sedang membaca nilai rapor… biasanya sekitar 20 detik, mohon tunggu.</span>
                </div>

                <div class="flex flex-col sm:flex-row gap-3 mt-8 pt-6 border-t border-skblue-100">
                    <a href="{{ route('ppdb.wizard.documents') }}"
                       class="text-center rounded-xl border border-skblue-200 text-skblue-700 font-semibold px-6 py-3.5 hover:bg-skblue-50 transition bg-white">
                        Kembali
                    </a>
                    <button type="button" id="btn-manual"
                            class="rounded-xl border border-skblue-200 text-slate-700 font-semibold px-6 py-3.5 hover:bg-skblue-50 transition bg-white">
                        Isi Nilai Manual
                    </button>
                    <button type="button" id="btn-submit-ocr" @disabled($quotaRemaining <= 0)
                            class="flex-1 rounded-xl bg-skblue-600 hover:bg-skblue-700 text-white font-bold py-3.5 shadow-md transition-all duration-200 disabled:opacity-50 disabled:cursor-not-allowed">
                        <span id="btn-submit-text">{{ $quotaRemaining > 0 ? 'Baca Nilai Otomatis' : 'Kuota Baca Otomatis Habis' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js"></script>
    <script>
        (function () {
            let cropper = null;
            let previewTimer = null;

            const fileInput = document.getElementById('report-file-input');
            const dropZone = document.getElementById('drop-zone');
            const cropperArea = document.getElementById('cropper-area');
            const cropperImg = document.getElementById('cropper-img');
            const livePreview = document.getElementById('crop-live-preview');
            const base64Input = document.getElementById('cropped-image-base64');
            const origNameInput = document.getElementById('original-file-name');
            const skipOcrInput = document.getElementById('skip-ocr-input');
            const form = document.getElementById('rapor-form');
            const clientError = document.getElementById('client-error');
            const submitBtn = document.getElementById('btn-submit-ocr');
            const manualBtn = document.getElementById('btn-manual');
            const loadingBox = document.getElementById('loading-box');
            const loadingText = document.getElementById('loading-text');

            function showError(message) {
                clientError.textContent = message;
                clientError.classList.toggle('hidden', !message);
            }

            function croppedDataUrl() {
                if (!cropper) return '';
                const canvas = cropper.getCroppedCanvas({
                    maxWidth: 1600,
                    maxHeight: 1600,
                    fillColor: '#ffffff',
                    imageSmoothingQuality: 'high',
                });
                return canvas ? canvas.toDataURL('image/jpeg', 0.85) : '';
            }

            function updatePreview() {
                clearTimeout(previewTimer);
                previewTimer = setTimeout(function () {
                    if (!cropper) return;
                    const canvas = cropper.getCroppedCanvas({ maxWidth: 600, imageSmoothingQuality: 'medium' });
                    if (canvas) livePreview.src = canvas.toDataURL('image/jpeg', 0.8);
                }, 120);
            }

            function resetPhoto() {
                if (cropper) { cropper.destroy(); cropper = null; }
                fileInput.value = '';
                base64Input.value = '';
                origNameInput.value = '';
                livePreview.removeAttribute('src');
                cropperArea.classList.add('hidden');
                dropZone.classList.remove('hidden');
            }

            fileInput.addEventListener('change', function () {
                showError('');
                const file = fileInput.files && fileInput.files[0];
                if (!file) return;

                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    showError('Format foto harus JPG, PNG, atau WebP.');
                    fileInput.value = '';
                    return;
                }

                origNameInput.value = file.name;
                const reader = new FileReader();
                reader.onload = function (e) {
                    if (cropper) { cropper.destroy(); cropper = null; }
                    cropperImg.src = e.target.result;
                    dropZone.classList.add('hidden');
                    cropperArea.classList.remove('hidden');
                    cropper = new Cropper(cropperImg, {
                        viewMode: 1,
                        autoCropArea: 0.85,
                        responsive: true,
                        background: false,
                        ready: updatePreview,
                        crop: updatePreview,
                    });
                };
                reader.readAsDataURL(file);
            });

            document.getElementById('btn-reset-photo').addEventListener('click', resetPhoto);

            document.querySelectorAll('[data-action]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!cropper) return;
                    const action = btn.dataset.action;
                    if (action === 'rotate-left') cropper.rotate(-90);
                    if (action === 'rotate-right') cropper.rotate(90);
                    if (action === 'zoom-in') cropper.zoom(0.1);
                    if (action === 'zoom-out') cropper.zoom(-0.1);
                    if (action === 'reset') cropper.reset();
                    updatePreview();
                });
            });

            function lockButtons(text) {
                submitBtn.disabled = true;
                manualBtn.disabled = true;
                loadingText.textContent = text;
                loadingBox.classList.remove('hidden');
            }

            submitBtn.addEventListener('click', function () {
                showError('');
                if (!cropper) {
                    showError('Pilih foto rapor terlebih dahulu, lalu potong bagian tabel nilainya.');
                    return;
                }
                base64Input.value = croppedDataUrl();
                skipOcrInput.value = '0';
                lockButtons('Sedang membaca nilai rapor… biasanya sekitar 20 detik, mohon tunggu.');
                form.submit();
            });

            manualBtn.addEventListener('click', function () {
                showError('');
                base64Input.value = croppedDataUrl();
                skipOcrInput.value = '1';
                lockButtons('Menyiapkan formulir isi nilai manual…');
                form.submit();
            });
        })();
    </script>

@endsection
