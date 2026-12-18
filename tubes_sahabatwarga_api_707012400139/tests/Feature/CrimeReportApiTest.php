<?php

namespace Tests\Feature;

use App\Models\CrimeCategory;
use App\Models\CrimeReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrimeReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_register_login_me_and_logout(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Palembang',
            'email' => 'budi@palembang.id',
            'password' => 'praktikum123',
        ])->assertStatus(201);

        $this->postJson('/api/auth/register', [
            'name' => 'Budi Palembang',
            'email' => 'budi@palembang.id',
            'password' => 'praktikum123',
        ])->assertStatus(409);

        $this->postJson('/api/auth/login', [
            'email' => 'budi@palembang.id',
            'password' => 'salah123',
        ])->assertStatus(401);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'budi@palembang.id',
            'password' => 'praktikum123',
        ])->assertStatus(200);

        $token = $login->json('access_token');

        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(200);
        $this->withToken($token)->postJson('/api/auth/logout')->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_categories_and_crime_reports_crud_upload_and_ownership(): void
    {
        Storage::fake('local');

        $budi = User::factory()->create();
        $andi = User::factory()->create();
        $budiToken = $budi->createToken('api-token')->plainTextToken;
        $andiToken = $andi->createToken('api-token')->plainTextToken;

        // Public read
        $this->getJson('/api/categories')->assertStatus(200);
        $this->getJson('/api/reports')->assertStatus(200);
        $this->getJson('/api/reports/9999')->assertStatus(404);

        // Unauthenticated write -> 401
        $this->postJson('/api/categories', ['nama_kategori' => 'Pencurian'])->assertStatus(401);
        $this->postJson('/api/reports', ['judul' => 'Laporan'])->assertStatus(401);

        // Budi creates category
        $cat = $this->withToken($budiToken)->postJson('/api/categories', [
            'nama_kategori' => 'Pencurian Kendaraan',
            'deskripsi' => 'Laporan curanmor di wilayah Palembang',
        ])->assertStatus(201);
        $categoryId = $cat->json('id');

        // Validation error (422) on empty/invalid report & invalid file format / size
        $this->withToken($budiToken)->postJson('/api/reports', [
            'category_id' => 9999,
            'judul' => '',
            'status' => 'Ngawur',
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id', 'judul', 'status']);

        $invalidFile = UploadedFile::fake()->create('script.exe', 100, 'application/octet-stream');
        $this->withToken($budiToken)->post('/api/reports', [
            'category_id' => $categoryId,
            'judul' => 'Curanmor Jl. Sudirman',
            'deskripsi' => 'Motor hilang di parkiran',
            'lokasi' => 'Jl. Jenderal Sudirman, Palembang',
            'tanggal_kejadian' => '2026-12-13',
            'bukti' => $invalidFile,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['bukti']);

        $tooLarge = UploadedFile::fake()->create('bukti_besar.jpg', 6000, 'image/jpeg');
        $this->withToken($budiToken)->post('/api/reports', [
            'category_id' => $categoryId,
            'judul' => 'Curanmor Jl. Sudirman',
            'deskripsi' => 'Motor hilang di parkiran',
            'lokasi' => 'Jl. Jenderal Sudirman, Palembang',
            'tanggal_kejadian' => '2026-12-13',
            'bukti' => $tooLarge,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['bukti']);

        // Valid upload
        $validBukti = UploadedFile::fake()->create('cctv.jpg', 500, 'image/jpeg');
        $created = $this->withToken($budiToken)->post('/api/reports', [
            'category_id' => $categoryId,
            'judul' => 'Curanmor Jl. Sudirman',
            'deskripsi' => 'Motor hilang di parkiran',
            'lokasi' => 'Jl. Jenderal Sudirman, Palembang',
            'tanggal_kejadian' => '2026-12-13',
            'bukti' => $validBukti,
        ], ['Accept' => 'application/json']);

        $created->assertStatus(201)->assertJsonPath('status', 'Dilaporkan');
        $reportId = $created->json('id');
        $report = CrimeReport::findOrFail($reportId);
        $oldBukti = $report->bukti;

        Storage::disk('local')->assertExists($oldBukti);
        $this->get("/api/reports/{$reportId}/bukti")->assertStatus(200);

        // Andi tries to update or delete Budi's report -> 403
        $this->app['auth']->forgetGuards();
        $this->withToken($andiToken)->patchJson("/api/reports/{$reportId}", [
            'status' => 'Selesai',
        ])->assertStatus(403);
        $this->withToken($andiToken)->deleteJson("/api/reports/{$reportId}")->assertStatus(403);

        // Budi replaces bukti via POST + _method=PATCH
        $this->app['auth']->forgetGuards();
        $newBukti = UploadedFile::fake()->create('laporan_polisi.pdf', 300, 'application/pdf');
        $this->withToken($budiToken)->post("/api/reports/{$reportId}", [
            '_method' => 'PATCH',
            'status' => 'Diproses',
            'bukti' => $newBukti,
        ], ['Accept' => 'application/json'])->assertStatus(200)->assertJsonPath('status', 'Diproses');

        $report->refresh();
        Storage::disk('local')->assertMissing($oldBukti);
        Storage::disk('local')->assertExists($report->bukti);

        // Budi deletes report -> bukti deleted
        $this->withToken($budiToken)->deleteJson("/api/reports/{$reportId}")->assertStatus(200);
        Storage::disk('local')->assertMissing($report->bukti);
        $this->assertNull(CrimeReport::find($reportId));
        $this->assertNotNull(CrimeCategory::find($categoryId));
    }
}
