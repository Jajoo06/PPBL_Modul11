<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanRequest;
use App\Http\Requests\UpdateLoanRequest;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    public function index(): JsonResponse
    {
        $loans = Loan::with(['book', 'user:id,name,email'])->latest()->get();

        return response()->json($loans);
    }

    public function store(StoreLoanRequest $request): JsonResponse
    {
        $data = $request->safe()->only([
            'book_id',
            'tanggal_pinjam',
            'tanggal_kembali',
            'status',
        ]);
        $data['status'] = $data['status'] ?? 'Dipinjam';

        $loan = $request->user()->loans()->create($data);

        return response()->json($loan->load(['book', 'user:id,name,email']), 201);
    }

    public function show(int|string $id): JsonResponse
    {
        $loan = $this->findLoan($id)->load(['book', 'user:id,name,email']);

        return response()->json($loan);
    }

    public function update(UpdateLoanRequest $request, int|string $id): JsonResponse
    {
        $loan = $this->findOwnedLoan($request, $id);
        $loan->update($request->safe()->only([
            'book_id',
            'tanggal_pinjam',
            'tanggal_kembali',
            'status',
        ]));

        return response()->json($loan->load(['book', 'user:id,name,email']));
    }

    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $this->findOwnedLoan($request, $id)->delete();

        return response()->json(['message' => 'Peminjaman berhasil dihapus']);
    }

    private function findLoan(int|string $id): Loan
    {
        $loan = Loan::find($id);

        if (! $loan) {
            abort(404, 'Peminjaman tidak ditemukan');
        }

        return $loan;
    }

    private function findOwnedLoan(Request $request, int|string $id): Loan
    {
        $loan = $this->findLoan($id);

        if ($loan->user_id != $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengubah peminjaman ini');
        }

        return $loan;
    }
}
