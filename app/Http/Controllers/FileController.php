<?php

namespace App\Http\Controllers;

use App\Http\Requests\FileRequest;
use App\Jobs\ProcessKpoUploadJob;
use App\Jobs\ProcessTaxResolutionJob;
use App\Models\Document;
use App\Models\KpoUpload;
use App\Models\TaxResolution;
use App\Services\KpoBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class FileController extends Controller
{
    private function files(Request $request, string $area)
    {
        $model = match ($area) {
            'documents' => Document::class,'kpo-books' => KpoUpload::class,'tax-obligations' => TaxResolution::class,default => abort(404)
        };

        return $model::where('user_id', $request->user()->id);
    }

    public function index(Request $request, string $area)
    {
        $kpo = $area === 'kpo-books';
        $years = $kpo ? KpoBook::documents($request->user())->latest('issue_date')
            ->get(['issue_date', 'currency', 'amount', 'is_storno'])
            ->groupBy(fn ($doc) => $doc->issue_date->year)
            ->map(fn ($items, $year) => ['year' => $year, 'count' => $items->count(), 'totals' => KpoBook::totals($items)])->values() : [];
        $files = $this->files($request, $area)->latest()->latest('id');
        if ($kpo) {
            $files->withCount(['entries' => fn ($query) => $query->where('user_id', $request->user()->id)]);
        }

        return Inertia::render('Files', [
            'area' => $area, 'years' => $years, 'types' => Document::getDocumentTypes(),
            'rows' => $files->get()->map(fn ($file) => [
                ...$file->only(['id', 'name', 'description', 'document_type', 'file_name', 'file_size', 'status', 'entries_count', 'clients_created']),
                'uploaded' => $file->created_at?->format('Y-m-d'),
            ]),
        ]);
    }

    public function upload(FileRequest $request, string $area)
    {
        $file = $request->file('file');
        $uid = $request->user()->id;
        $path = $file->store("$area/$uid", ['disk' => 's3', 'visibility' => 'private']);
        abort_unless($path, 503);
        $record = $this->files($request, $area)->create([...$request->safe()->except('file'), 'user_id' => $uid, 'file_path' => $path, 'file_name' => $file->getClientOriginalName(), 'file_size' => $file->getSize(), 'mime_type' => $file->getMimeType()]);
        if ($area === 'kpo-books') {
            ProcessKpoUploadJob::dispatch($record);
        }
        if ($area === 'tax-obligations') {
            ProcessTaxResolutionJob::dispatch($record);
        }

        return back()->with('notice', $area === 'documents' ? __('Dokument je sačuvan.') : __('Dokument je poslat na obradu. Osveži stranicu za status.'));
    }

    public function download(Request $request, string $area, int $id)
    {
        $record = $this->files($request, $area)->findOrFail($id);

        return Storage::disk('s3')->download($record->file_path, $record->file_name);
    }

    public function destroy(Request $request, int $id)
    {
        $file = $this->files($request, 'documents')->findOrFail($id);
        Storage::disk('s3')->delete($file->file_path);
        $file->delete();

        return back()->with('notice', __('Dokument je obrisan.'));
    }
}
