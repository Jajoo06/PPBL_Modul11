<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCrimeReportRequest;
use App\Http\Requests\UpdateCrimeReportRequest;
use App\Models\CrimeReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrimeReportController extends Controller
{
    public function index(): JsonResponse
    {
        $reports = CrimeReport::with(['category', 'user:id,name,email'])->latest()->get();

        return response()->json($reports);
    }

    public function store(StoreCrimeReportRequest $request): JsonResponse
    {
        $data = $request->safe()->only([
            'category_id',
            'judul',
            'deskripsi',
            'lokasi',
            'tanggal_kejadian',
            'status',
        ]);
        $data['status'] = $data['status'] ?? 'Dilaporkan';

        if ($request->hasFile('bukti')) {
            $data['bukti'] = $request->file('bukti')->store('bukti_kriminal', 'local');
        }

        $report = $request->user()->crimeReports()->create($data);

        return response()->json($report->load(['category', 'user:id,name,email']), 201);
    }

    public function show(int|string $id): JsonResponse
    {
        $report = $this->findReport($id)->load(['category', 'user:id,name,email']);

        return response()->json($report);
    }

    public function update(UpdateCrimeReportRequest $request, int|string $id): JsonResponse
    {
        $report = $this->findOwnedReport($request, $id);
        $data = $request->safe()->only([
            'category_id',
            'judul',
            'deskripsi',
            'lokasi',
            'tanggal_kejadian',
            'status',
        ]);

        if ($request->hasFile('bukti')) {
            $this->deleteBukti($report);
            $data['bukti'] = $request->file('bukti')->store('bukti_kriminal', 'local');
        } elseif ($request->boolean('remove_bukti')) {
            $this->deleteBukti($report);
            $data['bukti'] = null;
        }

        $report->update($data);

        return response()->json($report->load(['category', 'user:id,name,email']));
    }

    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $report = $this->findOwnedReport($request, $id);
        $this->deleteBukti($report);
        $report->delete();

        return response()->json(['message' => 'Laporan kriminalitas berhasil dihapus']);
    }

    public function bukti(int|string $id): StreamedResponse
    {
        $report = $this->findReport($id);

        if (! $report->bukti || ! Storage::disk('local')->exists($report->bukti)) {
            abort(404, 'File bukti tidak ditemukan');
        }

        return Storage::disk('local')->response($report->bukti, null, [], 'inline');
    }

    private function findReport(int|string $id): CrimeReport
    {
        $report = CrimeReport::find($id);

        if (! $report) {
            abort(404, 'Laporan kriminalitas tidak ditemukan');
        }

        return $report;
    }

    private function findOwnedReport(Request $request, int|string $id): CrimeReport
    {
        $report = $this->findReport($id);

        if ($report->user_id != $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengubah laporan ini');
        }

        return $report;
    }

    private function deleteBukti(CrimeReport $report): void
    {
        if ($report->bukti) {
            Storage::disk('local')->delete($report->bukti);
        }
    }
}
