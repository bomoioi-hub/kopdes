<?php

namespace Tests\Feature;

use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pengerasan login: akun nonaktif ditolak, dan percobaan login dibatasi.
 */
class KeamananLoginTest extends TestCase
{
    use MenyiapkanDatabaseNasional;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
    }

    private function buatAkun(string $status): void
    {
        // Status tidak termasuk kolom yang boleh diisi massal, jadi ditulis langsung ke tabel.
        DB::connection('kopdes_national')->table('users')->insert([
            'name' => 'Akun Uji',
            'email' => 'uji@uji.test',
            'password' => Hash::make('rahasia-uji'),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_akun_aktif_bisa_masuk(): void
    {
        $this->buatAkun('aktif');

        $this->post('/masuk', ['email' => 'uji@uji.test', 'password' => 'rahasia-uji'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_akun_nonaktif_ditolak_walaupun_kata_sandi_benar(): void
    {
        $this->buatAkun('nonaktif');

        $this->post('/masuk', ['email' => 'uji@uji.test', 'password' => 'rahasia-uji'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_akun_diblokir_ditolak_walaupun_kata_sandi_benar(): void
    {
        $this->buatAkun('diblokir');

        $this->post('/masuk', ['email' => 'uji@uji.test', 'password' => 'rahasia-uji'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_percobaan_login_dibatasi_setelah_lima_kali(): void
    {
        $this->buatAkun('aktif');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['email' => 'uji@uji.test', 'password' => 'salah']);
        }

        $this->post('/masuk', ['email' => 'uji@uji.test', 'password' => 'rahasia-uji'])
            ->assertStatus(429);
    }
}
