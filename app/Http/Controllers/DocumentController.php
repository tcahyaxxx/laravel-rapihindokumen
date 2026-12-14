<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

class DocumentController extends Controller
{
    // Menampilkan halaman dashboard
    public function index()
    {
        $documents = Document::latest()->get();

        return view('documents.index', compact('documents'));
    }

    // Proses upload dokumen
    public function upload(Request $request, DocumentFormatter $formatter)
    {
        // Validasi dasar
        $request->validate([
            'document' => 'required|file|max:10240',
            'format' => 'required|in:makalah,laporan',
        ]);

        $file = $request->file('document');

        // Memeriksa ekstensi DOCX
        if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
            return back()
                ->withErrors(['document' => 'File harus berformat DOCX.'])
                ->withInput();
        }

        // Memeriksa struktur asli file DOCX
        $zip = new ZipArchive();

        $opened = $zip->open($file->getRealPath());

        if ($opened !== true) {
            return back()
                ->withErrors(['document' => 'File DOCX tidak valid atau rusak.'])
                ->withInput();
        }

        $validDocx =
            $zip->locateName('[Content_Types].xml') !== false &&
            $zip->locateName('word/document.xml') !== false;

        $zip->close();

        if (!$validDocx) {
            return back()
                ->withErrors(['document' => 'Isi file bukan dokumen Word DOCX yang valid.'])
                ->withInput();
        }

        // Simpan file ke storage
        // Ekstensi ditetapkan sendiri agar tidak tersimpan sebagai .bin/.zip
        $name = Str::random(40);
        $path = $file->storeAs('documents', "$name.docx", 'local');

        // Simpan informasi dokumen ke database
        $document = Document::create([
            'original_name' => $file->getClientOriginalName(),
            'original_path' => $path,
            'status' => 'uploaded',
            'format' => $request->format,
        ]);

        // Rapikan format dokumen
        $processedPath = "processed/$name.docx";

        try {
            Storage::disk('local')->makeDirectory('processed');
            $formatter->format(
                Storage::disk('local')->path($path),
                Storage::disk('local')->path($processedPath)
            );
        } catch (Throwable $e) {
            report($e);
            Storage::disk('local')->delete($processedPath);
            $document->update(['status' => 'failed']);

            return back()
                ->withErrors(['document' => 'Dokumen tersimpan, tetapi gagal dirapikan.']);
        }

        $document->update([
            'processed_path' => $processedPath,
            'status' => 'formatted',
        ]);

        return redirect()
            ->route('documents.index')
            ->with('success', 'Dokumen berhasil dirapikan!');
    }

    // Download dokumen asli
    public function download(Document $document)
    {
        abort_unless(
            Storage::disk('local')->exists($document->original_path),
            404
        );

        return Storage::disk('local')->download(
            $document->original_path,
            $document->original_name
        );
    }

    // Download dokumen hasil perapian
    public function result(Document $document)
    {
        abort_unless(
            $document->processed_path
                && Storage::disk('local')->exists($document->processed_path),
            404
        );

        return Storage::disk('local')->download(
            $document->processed_path,
            'rapi-' . $document->original_name
        );
    }
}
