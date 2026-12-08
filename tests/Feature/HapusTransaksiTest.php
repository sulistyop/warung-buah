<?php

namespace Tests\Feature;

use App\Models\BarangDatang;
use App\Models\Deposit;
use App\Models\DetailBarangDatang;
use App\Models\ItemTransaksi;
use App\Models\KasLaci;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Supplier;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HapusTransaksiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Pelanggan $pelanggan;
    private DetailBarangDatang $stok;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@test.id', 'password' => bcrypt('x'), 'role' => 'admin']);
        $this->pelanggan = Pelanggan::create(['kode_pelanggan' => 'PLG-0001', 'nama' => 'Bu Sri']);

        $supplier = Supplier::create(['kode_supplier' => 'SUP-0001', 'nama_supplier' => 'Pak Joko']);
        $bd = BarangDatang::create([
            'kode_bd'     => 'BD-0001',
            'supplier_id' => $supplier->id,
            'tanggal'     => today(),
            'status'      => 'confirmed',
        ]);
        $this->stok = DetailBarangDatang::create([
            'barang_datang_id' => $bd->id,
            'nama_produk'      => 'Jeruk',
            'jumlah'           => 10,
            'harga_beli'       => 0,
            'harga_jual'       => 0,
            'stok_awal'        => 10,
            'stok_terjual'     => 0,
            'stok_sisa'        => 10,
            'status_stok'      => 'available',
        ]);
    }

    private function buatTransaksi(int $peti): Transaksi
    {
        $trx = Transaksi::create([
            'kode_transaksi' => 'TRX-0001',
            'pelanggan_id'   => $this->pelanggan->id,
            'nama_pelanggan' => $this->pelanggan->nama,
            'status_bayar'   => 'tempo',
            'total_tagihan'  => 500000,
            'sisa_tagihan'   => 500000,
            'user_id'        => $this->admin->id,
        ]);
        ItemTransaksi::create([
            'transaksi_id'            => $trx->id,
            'detail_barang_datang_id' => $this->stok->id,
            'nama_supplier'           => 'Pak Joko',
            'jenis_buah'              => 'Jeruk',
            'harga_per_kg'            => 0,
            'jumlah_peti'             => $peti,
        ]);
        $this->stok->kurangiStok($peti);

        return $trx;
    }

    public function test_hapus_transaksi_mengembalikan_stok(): void
    {
        $trx = $this->buatTransaksi(10);
        $this->assertSame('habis', $this->stok->fresh()->status_stok);

        $this->actingAs($this->admin)->deleteJson("/api/transaksi/{$trx->id}")->assertOk();

        $stok = $this->stok->fresh();
        $this->assertEquals(10, $stok->stok_sisa);
        $this->assertEquals(0, $stok->stok_terjual);
        $this->assertSame('available', $stok->status_stok);
        $this->assertDatabaseMissing('transaksi', ['id' => $trx->id]);
    }

    public function test_hapus_transaksi_mengembalikan_deposit_dan_kas_cicilan(): void
    {
        $trx = $this->buatTransaksi(3);
        $deposit = Deposit::create([
            'kode_deposit' => 'DEP-0001',
            'pelanggan_id' => $this->pelanggan->id,
            'nominal'      => 300000,
            'terpakai'     => 200000,
            'sisa'         => 100000,
            'user_id'      => $this->admin->id,
        ]);
        Pembayaran::create([
            'transaksi_id'    => $trx->id,
            'kode_pembayaran' => 'BYR-0001',
            'nominal'         => 200000,
            'metode'          => 'deposit',
            'user_id'         => $this->admin->id,
        ]);
        $tunai = Pembayaran::create([
            'transaksi_id'    => $trx->id,
            'kode_pembayaran' => 'BYR-0002',
            'nominal'         => 50000,
            'metode'          => 'tunai',
            'user_id'         => $this->admin->id,
        ]);
        $this->actingAs($this->admin);
        KasLaci::catatDariPembayaran($tunai);

        $this->deleteJson("/api/transaksi/{$trx->id}")->assertOk();

        $deposit->refresh();
        $this->assertEquals(0, $deposit->terpakai);
        $this->assertEquals(300000, $deposit->sisa);
        $this->assertDatabaseMissing('kas_laci', ['referensi_tipe' => 'pembayaran', 'referensi_id' => $tunai->id]);
    }

    public function test_non_admin_tanpa_izin_tidak_bisa_hapus(): void
    {
        $trx = $this->buatTransaksi(2);
        $kasir = User::create([
            'name'        => 'Kasir',
            'email'       => 'kasir@test.id',
            'password'    => bcrypt('x'),
            'role'        => 'kasir',
            'permissions' => ['transaksi' => ['read', 'create']],
        ]);

        $this->actingAs($kasir)->deleteJson("/api/transaksi/{$trx->id}")->assertForbidden();

        $this->assertEquals(8, $this->stok->fresh()->stok_sisa);
    }
}
