<?php

namespace Tests\Feature;

use App\Models\BarangDatang;
use App\Models\KasLaci;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BiayaBarangDatangTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->admin    = User::create(['name' => 'Admin', 'email' => 'admin@test.id', 'password' => bcrypt('x'), 'role' => 'admin']);
        $this->supplier = Supplier::create(['kode_supplier' => 'SUP-0001', 'nama_supplier' => 'Pak Joko']);
        Setting::set('fitur_biaya_barang_datang', '1');
    }

    private function payload(array $biaya): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'tanggal'     => today()->toDateString(),
            'details'     => [[
                'nama_produk' => 'Jeruk', 'ukuran' => 'A', 'satuan' => 'peti',
                'harga_beli'  => 10000, 'jumlah' => 10,
            ]],
            'biaya' => $biaya,
        ];
    }

    private function kasKeluarBersih(int $bdId): float
    {
        return KasLaci::where('referensi_tipe', 'barang_datang')->where('referensi_id', $bdId)->get()
            ->sum(fn ($k) => $k->jenis === 'keluar' ? $k->nominal : -$k->nominal);
    }

    public function test_biaya_laci_masuk_kas_keluar_transfer_tidak(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
            ['nama' => 'UM', 'nominal' => 50000, 'sumber' => 'laci'],
            ['nama' => 'BON Pengirim', 'nominal' => 1000000, 'sumber' => 'transfer'],
        ]))->assertCreated();

        $bdId = $res->json('data.id');
        $this->assertCount(3, $res->json('data.biaya'));
        $this->assertEquals(550000, $this->kasKeluarBersih($bdId));
        $this->assertTrue(KasLaci::first()->is_auto);
    }

    public function test_kas_dicatat_terpisah_per_biaya_laci(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
            ['nama' => 'UM', 'nominal' => 50000, 'sumber' => 'laci'],
            ['nama' => 'BON Pengirim', 'nominal' => 1000000, 'sumber' => 'transfer'],
        ]))->assertCreated();
        $kode = $res->json('data.kode_bd');

        $kas = KasLaci::orderBy('id')->get();
        $this->assertCount(2, $kas);
        $this->assertSame("Ongkos - Pak Joko ({$kode})", $kas[0]->keterangan);
        $this->assertEquals(500000, $kas[0]->nominal);
        $this->assertSame("UM - Pak Joko ({$kode})", $kas[1]->keterangan);
        $this->assertEquals(50000, $kas[1]->nominal);
    }

    public function test_edit_hari_sama_ganti_rincian_tulis_ulang_per_item(): void
    {
        $bdId = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]))->json('data.id');

        // Total sama, rincian beda → tetap dipecah ulang
        $this->putJson("/api/barang-datang/{$bdId}", ['biaya' => [
            ['nama' => 'Ongkos', 'nominal' => 400000, 'sumber' => 'laci'],
            ['nama' => 'UM', 'nominal' => 100000, 'sumber' => 'laci'],
        ]])->assertOk();

        $this->assertEquals([400000, 100000], KasLaci::orderBy('id')->pluck('nominal')->map(fn ($n) => (float) $n)->all());
        $this->assertEquals(500000, $this->kasKeluarBersih($bdId));
    }

    public function test_fitur_mati_biaya_diabaikan(): void
    {
        Setting::set('fitur_biaya_barang_datang', '0');

        $res = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]))->assertCreated();

        $this->assertCount(0, $res->json('data.biaya'));
        $this->assertSame(0, KasLaci::count());
    }

    public function test_edit_hari_sama_tulis_ulang_kas(): void
    {
        $bdId = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]))->json('data.id');

        $this->putJson("/api/barang-datang/{$bdId}", ['biaya' => [
            ['nama' => 'Ongkos', 'nominal' => 400000, 'sumber' => 'laci'],
        ]])->assertOk();

        $this->assertSame(1, KasLaci::count());
        $this->assertEquals(400000, $this->kasKeluarBersih($bdId));
    }

    public function test_edit_tanpa_ubah_biaya_kas_tidak_ditulis_ulang(): void
    {
        $bdId = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]))->json('data.id');
        $kasAwal = KasLaci::sole();

        $this->putJson("/api/barang-datang/{$bdId}", ['biaya' => [
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]])->assertOk();

        $kas = KasLaci::sole();
        $this->assertSame($kasAwal->id, $kas->id);
        $this->assertSame($kasAwal->kode_kas, $kas->kode_kas);
    }

    public function test_edit_hari_lain_catat_koreksi_tanpa_ubah_kas_lama(): void
    {
        $bdId = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]))->json('data.id');
        KasLaci::query()->update(['tanggal' => today()->subDay()]);

        $this->putJson("/api/barang-datang/{$bdId}", ['biaya' => [
            ['nama' => 'Ongkos', 'nominal' => 300000, 'sumber' => 'laci'],
        ]])->assertOk();

        $this->assertSame(2, KasLaci::count());
        $lama = KasLaci::orderBy('id')->first();
        $this->assertEquals(500000, $lama->nominal);
        $koreksi = KasLaci::orderByDesc('id')->first();
        $this->assertSame('masuk', $koreksi->jenis);
        $this->assertEquals(200000, $koreksi->nominal);
        $this->assertTrue($koreksi->tanggal->isToday());
        $this->assertEquals(300000, $this->kasKeluarBersih($bdId));
    }

    public function test_hapus_barang_datang_kas_biaya_ikut_hilang(): void
    {
        $bdId = $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]))->json('data.id');

        $this->deleteJson("/api/barang-datang/{$bdId}")->assertOk();

        $this->assertSame(0, KasLaci::count());
    }

    public function test_kas_biaya_tidak_bisa_dihapus_manual(): void
    {
        $this->actingAs($this->admin)->postJson('/api/barang-datang', $this->payload([
            ['nama' => 'Ongkos', 'nominal' => 500000, 'sumber' => 'laci'],
        ]));

        $this->deleteJson('/api/kas-laci/' . KasLaci::first()->id)->assertForbidden();
    }

    public function test_suggestion_rekap_berisi_pengurang_dari_biaya(): void
    {
        foreach ([500000, 300000] as $ongkos) {
            $bdId = $this->actingAs($this->admin)->postJson('/api/barang-datang', array_merge($this->payload([
                ['nama' => 'Ongkos', 'nominal' => $ongkos, 'sumber' => 'laci'],
                ['nama' => 'BON Pengirim', 'nominal' => 100000, 'sumber' => 'transfer'],
            ]), ['details' => [[
                'nama_produk' => 'Jeruk', 'ukuran' => (string) $ongkos, 'satuan' => 'peti',
                'harga_beli'  => 10000, 'jumlah' => 10,
            ]]]))->json('data.id');
            $this->postJson("/api/barang-datang/{$bdId}/confirm")->assertOk();
        }

        $pengurang = collect($this->getJson("/api/rekap/suggestion/{$this->supplier->id}/" . today()->toDateString())
            ->assertOk()->json('data.pengurang'))->keyBy('nama');

        $this->assertEquals(800000, $pengurang['Ongkos']['jumlah']);
        $this->assertEquals(200000, $pengurang['BON Pengirim']['jumlah']);
    }
}
