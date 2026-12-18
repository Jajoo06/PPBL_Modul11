<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCrimeCategoryRequest;
use App\Http\Requests\UpdateCrimeCategoryRequest;
use App\Models\CrimeCategory;
use Illuminate\Http\JsonResponse;

class CrimeCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(CrimeCategory::latest()->get());
    }

    public function store(StoreCrimeCategoryRequest $request): JsonResponse
    {
        $category = CrimeCategory::create($request->validated());

        return response()->json($category, 201);
    }

    public function show(int|string $id): JsonResponse
    {
        return response()->json($this->findCategory($id));
    }

    public function update(UpdateCrimeCategoryRequest $request, int|string $id): JsonResponse
    {
        $category = $this->findCategory($id);
        $category->update($request->validated());

        return response()->json($category);
    }

    public function destroy(int|string $id): JsonResponse
    {
        $this->findCategory($id)->delete();

        return response()->json(['message' => 'Kategori kriminalitas berhasil dihapus']);
    }

    private function findCategory(int|string $id): CrimeCategory
    {
        $category = CrimeCategory::find($id);

        if (! $category) {
            abort(404, 'Kategori kriminalitas tidak ditemukan');
        }

        return $category;
    }
}
