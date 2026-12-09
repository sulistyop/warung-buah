<?php

namespace Tests\Feature;

use App\Models\KasLaci;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KasLaciTanggalTest extends TestCase
{
    use RefreshDatabase;

    public function test_tanggal_kas_manual_selalu_hari_ini_walau_client_kirim_tanggal_lampau(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.id', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->postJson('/api/kas-laci', [
            'tanggal'    => '2026-11-01',
            'keterangan' => 'Beli plastik',
            'jenis'      => 'keluar',
            'nominal'    => 50000,
        ])->assertCreated();

        $this->assertSame(today()->toDateString(), KasLaci::first()->tanggal->toDateString());
    }

    public function test_kas_manual_tanpa_tanggal_tetap_bisa_disimpan(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.id', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->postJson('/api/kas-laci', [
            'keterangan' => 'Modal awal',
            'jenis'      => 'masuk',
            'nominal'    => 100000,
        ])->assertCreated();

        $this->assertSame(today()->toDateString(), KasLaci::first()->tanggal->toDateString());
    }
}
