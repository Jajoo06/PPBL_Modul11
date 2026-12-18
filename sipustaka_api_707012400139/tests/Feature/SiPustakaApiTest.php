<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiPustakaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_register_login_me_and_logout(): void
    {
        // Register
        $register = $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ]);
        $register->assertStatus(201)->assertJsonPath('user.email', 'budi@example.com');

        // Duplicate email -> 409
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ])->assertStatus(409);

        // Wrong password -> 401
        $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'salah123',
        ])->assertStatus(401);

        // Login -> 200 with token
        $login = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ]);
        $login->assertStatus(200)->assertJsonStructure(['access_token', 'token_type', 'user']);
        $token = $login->json('access_token');

        // Unauthenticated /auth/me -> 401
        $this->getJson('/api/auth/me')->assertStatus(401);

        // Authenticated /auth/me -> 200
        $this->withToken($token)->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('email', 'budi@example.com');

        // Logout -> 200
        $this->withToken($token)->postJson('/api/auth/logout')->assertStatus(200);

        // Token revoked -> 401
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_books_public_read_auth_write_validation_and_cover_upload(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $token = $user->createToken('api-token')->plainTextToken;

        // Public read works without token
        $this->getJson('/api/books')->assertStatus(200);
        $this->getJson('/api/books/9999')->assertStatus(404);

        // Write without token -> 401
        $this->postJson('/api/books', [
            'judul' => 'Laravel Guide',
            'penulis' => 'Taylor',
            'penerbit' => 'Laravel Press',
            'tahun_terbit' => 2025,
            'stok' => 5,
        ])->assertStatus(401);

        // Validation error -> 422 (empty judul, non-numeric stok)
        $this->withToken($token)->postJson('/api/books', [
            'judul' => '',
            'penulis' => 'Taylor',
            'penerbit' => 'Laravel Press',
            'tahun_terbit' => 2025,
            'stok' => 'bukan-angka',
        ])->assertStatus(422)->assertJsonValidationErrors(['judul', 'stok']);

        // Invalid cover format (.ino) -> 422
        $invalidFormat = UploadedFile::fake()->create('Arduino.ino', 100, 'text/plain');
        $this->withToken($token)->post('/api/books', [
            'judul' => 'Buku Format Salah',
            'penulis' => 'Penulis',
            'penerbit' => 'Penerbit',
            'tahun_terbit' => 2025,
            'stok' => 3,
            'cover' => $invalidFormat,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['cover']);

        // Cover too large (> 2048 KB) -> 422
        $tooLarge = UploadedFile::fake()->create('besar.jpg', 2500, 'image/jpeg');
        $this->withToken($token)->post('/api/books', [
            'judul' => 'Buku Terlalu Besar',
            'penulis' => 'Penulis',
            'penerbit' => 'Penerbit',
            'tahun_terbit' => 2025,
            'stok' => 3,
            'cover' => $tooLarge,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['cover']);

        // Valid book creation with jpg cover
        $validCover = UploadedFile::fake()->create('sampul.jpg', 100, 'image/jpeg');
        $created = $this->withToken($token)->post('/api/books', [
            'judul' => 'Pemrograman Laravel',
            'penulis' => 'Andi',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2025,
            'stok' => 10,
            'cover' => $validCover,
        ], ['Accept' => 'application/json']);

        $created->assertStatus(201);
        $bookId = $created->json('id');
        $book = Book::findOrFail($bookId);
        $oldCoverPath = $book->cover;

        $this->assertNotNull($oldCoverPath);
        Storage::disk('local')->assertExists($oldCoverPath);

        // Public cover endpoint -> 200
        $this->get("/api/books/{$bookId}/cover")->assertStatus(200);

        // Replace cover using POST + _method=PATCH -> old cover deleted, new cover stored
        $newCover = UploadedFile::fake()->create('sampul-baru.png', 100, 'image/png');
        $updated = $this->withToken($token)->post("/api/books/{$bookId}", [
            '_method' => 'PATCH',
            'judul' => 'Pemrograman Laravel Edisi 2',
            'cover' => $newCover,
        ], ['Accept' => 'application/json']);

        $updated->assertStatus(200)->assertJsonPath('judul', 'Pemrograman Laravel Edisi 2');
        $book->refresh();
        $newCoverPath = $book->cover;

        Storage::disk('local')->assertMissing($oldCoverPath);
        Storage::disk('local')->assertExists($newCoverPath);

        // Delete book -> cover deleted from storage
        $this->withToken($token)->deleteJson("/api/books/{$bookId}")->assertStatus(200);
        Storage::disk('local')->assertMissing($newCoverPath);
        $this->assertDatabaseMissing('books', ['id' => $bookId]);
    }

    public function test_loans_require_auth_and_enforce_ownership(): void
    {
        $budi = User::factory()->create();
        $andi = User::factory()->create();
        $budiToken = $budi->createToken('api-token')->plainTextToken;
        $andiToken = $andi->createToken('api-token')->plainTextToken;

        $book = Book::create([
            'judul' => 'Algoritma & Struktur Data',
            'penulis' => 'Rinaldi Munir',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2023,
            'stok' => 4,
        ]);

        // Unauthenticated -> 401
        $this->getJson('/api/loans')->assertStatus(401);
        $this->postJson('/api/loans', ['book_id' => $book->id])->assertStatus(401);

        // Validation error -> 422
        $this->withToken($budiToken)->postJson('/api/loans', [
            'book_id' => 9999,
            'tanggal_pinjam' => 'bukan-tanggal',
            'status' => 'Invalid',
        ])->assertStatus(422)->assertJsonValidationErrors(['book_id', 'tanggal_pinjam', 'status']);

        // Budi creates a loan -> 201
        $created = $this->withToken($budiToken)->postJson('/api/loans', [
            'book_id' => $book->id,
            'tanggal_pinjam' => '2026-12-13',
            'status' => 'Dipinjam',
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('user_id', $budi->id)
            ->assertJsonPath('status', 'Dipinjam');
        $loanId = $created->json('id');

        // Andi tries to update or delete Budi's loan -> 403
        $this->app['auth']->forgetGuards();
        $this->withToken($andiToken)->patchJson("/api/loans/{$loanId}", [
            'status' => 'Dikembalikan',
        ])->assertStatus(403);

        $this->withToken($andiToken)->deleteJson("/api/loans/{$loanId}")->assertStatus(403);

        // Budi updates his own loan -> 200
        $this->app['auth']->forgetGuards();
        $this->withToken($budiToken)->patchJson("/api/loans/{$loanId}", [
            'tanggal_kembali' => '2026-12-20',
            'status' => 'Dikembalikan',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'Dikembalikan')
            ->assertJsonPath('tanggal_kembali', '2026-12-20');

        // Budi deletes his own loan -> 200
        $this->withToken($budiToken)->deleteJson("/api/loans/{$loanId}")->assertStatus(200);
        $this->assertNull(Loan::find($loanId));
    }
}
