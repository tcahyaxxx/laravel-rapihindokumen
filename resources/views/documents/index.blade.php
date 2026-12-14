@extends('layouts.app')

@section('title', 'Dashboard - RapihinDokumen')

@section('content')

<div class="row justify-content-center">
    <div class="col-lg-9">

        <div class="text-center mb-5">
            <span class="badge text-primary bg-primary-subtle mb-3">
                DOCUMENT FORMATTER
            </span>

            <h1 class="fw-bold display-6">
                Dokumen Rapi,<br>
                <span class="text-primary">Tugas Lebih Mudah.</span>
            </h1>

            <p class="text-secondary mt-3">
                Upload dokumen Word dan rapikan format makalah
                atau laporan secara otomatis.
            </p>
        </div>

        @if(session('success'))
            <div class="alert alert-success">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="main-card mb-4">

            <h4 class="fw-bold mb-4">
                Upload Dokumen
            </h4>

            <form action="{{ route('documents.upload') }}"
                  method="POST"
                  enctype="multipart/form-data">

                @csrf

                <div class="upload-area mb-4">
                    <div class="upload-icon">☁</div>

                    <h5 class="fw-bold mt-3">
                        Pilih Dokumen Word
                    </h5>

                    <p class="text-secondary small">
                        Format DOCX, maksimal 10 MB
                    </p>

                    <input type="file"
                           name="document"
                           class="form-control mt-3"
                           accept=".docx"
                           required>
                </div>

                <label class="form-label fw-semibold">
                    Jenis Dokumen
                </label>

                <select name="format" class="form-select mb-4" required>
                    <option value="makalah">Makalah Mahasiswa</option>
                    <option value="laporan">Laporan Praktikum</option>
                </select>

                <button type="submit"
                        class="btn btn-primary w-100">
                    Upload &amp; Rapikan →
                </button>

            </form>

        </div>

        <div class="main-card">

            <h4 class="fw-bold mb-3">
                Riwayat Dokumen
            </h4>

            @forelse($documents as $document)

                <div class="d-flex justify-content-between
                            align-items-center border-bottom py-3">

                    <div>
                        <div class="fw-semibold">
                            📄 {{ $document->original_name }}
                        </div>

                        <small class="text-secondary">
                            {{ $document->created_at->format('d/m/Y H:i') }}
                            · {{ ucfirst($document->status) }}
                        </small>
                    </div>

                    <div class="d-flex gap-2">
                        @if($document->processed_path)
                            <a href="{{ route('documents.result', $document) }}"
                               class="btn btn-primary btn-sm">
                                Unduh Hasil
                            </a>
                        @endif

                        <a href="{{ route('documents.download', $document) }}"
                           class="btn btn-outline-primary btn-sm">
                            File Asli
                        </a>
                    </div>

                </div>

            @empty

                <div class="text-center text-secondary py-4">
                    <div style="font-size:35px;">📁</div>
                    Belum ada dokumen yang diunggah.
                </div>

            @endforelse

        </div>

    </div>
</div>

@endsection
