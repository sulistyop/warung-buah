<?php

namespace Tests\Feature;

use App\Models\KasLaci;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KasLaciSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_mengembalikan_saldo_awal_dan_akhir_periode(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.id', 'password' => bcrypt('x'), 'role' => 'admin']);

        $kas = fn ($kode, $tgl, $jenis, $nominal) => KasLaci::create([
            'kode_kas' => $kode, 'tanggal' => $tgl, 'keterangan' => $kode,
            'jenis' => $jenis, 'nominal' => $nominal, 'dibuat_oleh' => $admin->id,
        ]);
        $kas('K1', '2026-12-11', 'masuk', 5295000);
        $kas('K2', '2026-12-12', 'masuk', 17283000);
        $kas('K3', '2026-12-12', 'keluar', 20280000);
        $kas('K4', '2026-12-13', 'masuk', 100000);

        $this->actingAs($admin)
            ->getJson('/api/kas-laci/summary?tanggal_dari=2026-12-12&tanggal_sampai=2026-12-12')
            ->assertOk()
            ->assertJsonPath('data.saldo_awal', 5295000)
            ->assertJsonPath('data.saldo_periode', -2997000)
            ->assertJsonPath('data.saldo_akhir', 2298000)
            ->assertJsonPath('data.saldo_kas', 2398000);
    }
}
