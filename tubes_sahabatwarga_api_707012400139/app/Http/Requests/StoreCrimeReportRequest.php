<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrimeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:crime_categories,id'],
            'judul' => ['required', 'string', 'max:200'],
            'deskripsi' => ['required', 'string'],
            'lokasi' => ['required', 'string', 'max:200'],
            'tanggal_kejadian' => ['required', 'date'],
            'status' => ['sometimes', 'required', Rule::in(['Dilaporkan', 'Diproses', 'Selesai'])],
            'bukti' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
        ];
    }

    public function messages(): array
    {
        return [
            'bukti.max' => 'Ukuran file bukti maksimal 5 MB.',
            'bukti.mimes' => 'Format file bukti harus jpg, jpeg, png, atau pdf.',
            'bukti.uploaded' => 'File bukti gagal diunggah, periksa ukuran file.',
        ];
    }
}
