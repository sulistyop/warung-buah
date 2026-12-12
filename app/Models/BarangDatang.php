<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BarangDatang extends Model
{
    protected $table = 'barang_datang';

    protected $fillable = [
        'kode_bd',
        'supplier_id',
        'tanggal',
        'urutan_hari',
        'catatan',
        'status',
        'dikonfirmasi_at',
        'dikonfirmasi_oleh',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'dikonfirmasi_at' => 'datetime',
        'urutan_hari' => 'integer',
    ];

    /**
     * Generate kode barang datang: BD-YYYYMMDD-NNNN (running sequence)
     */
    public static function generateKode(string $tanggal): string
    {
        $prefix = 'BD-' . str_replace('-', '', $tanggal) . '-';
        $last = self::where('kode_bd', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->first();

        $seq = $last ? ((int) substr($last->kode_bd, -4)) + 1 : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Hitung urutan kiriman hari ini dari supplier ini
     */
    public static function hitungUrutanHari(int $supplierId, string $tanggal): int
    {
        return self::where('supplier_id', $supplierId)
            ->where('tanggal', $tanggal)
            ->count() + 1;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function dikonfirmasiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikonfirmasi_oleh');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailBarangDatang::class, 'barang_datang_id');
    }

    public function biaya(): HasMany
    {
        return $this->hasMany(BiayaBarangDatang::class, 'barang_datang_id');
    }

    /**
     * Fitur biaya barang datang (ongkos, UM, dll) aktif per server via setting
     * `fitur_biaya_barang_datang` — saat ini hanya dinyalakan di warung 2.
     */
    public static function fiturBiayaAktif(): bool
    {
        return filter_var(Setting::get('fitur_biaya_barang_datang', '0'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Ganti seluruh biaya kiriman ini lalu sinkronkan kas laci.
     */
    public function simpanBiaya(array $items): void
    {
        $this->biaya()->delete();
        foreach ($items as $item) {
            $this->biaya()->create([
                'nama'    => trim($item['nama']),
                'nominal' => $item['nominal'],
                'sumber'  => $item['sumber'] ?? 'laci',
            ]);
        }
        $this->sinkronKasBiaya();
    }

    /**
     * Samakan kas laci keluar dengan biaya bersumber laci (satu entri per biaya).
     * - Semua entri kas kiriman ini bertanggal hari ini → tulis ulang per item,
     *   kecuali rinciannya sudah sama (mis. edit stok saja) → biarkan.
     * - Ada entri hari sebelumnya → jangan diubah (anti backdate), catat selisih
     *   total sebagai koreksi hari ini.
     */
    public function sinkronKasBiaya(): void
    {
        $kasList = KasLaci::where('referensi_tipe', 'barang_datang')
            ->where('referensi_id', $this->id)
            ->get();

        $biayaLaci = $this->biaya()->where('sumber', 'laci')->where('nominal', '>', 0)->orderBy('id')->get();
        $target    = (float) $biayaLaci->sum('nominal');

        $adaHariLalu = $kasList->contains(fn ($k) => !$k->tanggal->isToday());
        if (!$adaHariLalu) {
            $harapan = $biayaLaci->map(fn ($b) => 'keluar|' . $this->keteranganKasBiaya($b->nama) . '|' . (float) $b->nominal)->sort()->values();
            $ada     = $kasList->map(fn ($k) => "{$k->jenis}|{$k->keterangan}|" . (float) $k->nominal)->sort()->values();
            // Rincian tidak berubah → jangan ditulis ulang (entri pindah jam &
            // terlihat seperti pengeluaran baru).
            if ($harapan->all() === $ada->all()) {
                return;
            }

            KasLaci::whereIn('id', $kasList->pluck('id'))->delete();
            foreach ($biayaLaci as $b) {
                $this->catatKasBiaya('keluar', (float) $b->nominal, $this->keteranganKasBiaya($b->nama));
            }
            return;
        }

        $tercatat = $kasList->sum(fn ($k) => $k->jenis === 'keluar' ? $k->nominal : -$k->nominal);
        $selisih  = round($target - $tercatat, 2);
        if ($selisih > 0) {
            $this->catatKasBiaya('keluar', $selisih, "Koreksi biaya barang datang {$this->kode_bd} (tambah)");
        } elseif ($selisih < 0) {
            $this->catatKasBiaya('masuk', -$selisih, "Koreksi biaya barang datang {$this->kode_bd} (kurang)");
        }
    }

    private function keteranganKasBiaya(string $nama): string
    {
        $supplier = $this->supplier?->nama_supplier;
        return $supplier ? "{$nama} - {$supplier} ({$this->kode_bd})" : "{$nama} ({$this->kode_bd})";
    }

    private function catatKasBiaya(string $jenis, float $nominal, string $keterangan): void
    {
        KasLaci::create([
            'kode_kas'       => KasLaci::generateKode(),
            'tanggal'        => today(),
            'keterangan'     => $keterangan,
            'jenis'          => $jenis,
            'nominal'        => $nominal,
            'metode_sumber'  => 'tunai',
            'referensi_tipe' => 'barang_datang',
            'referensi_id'   => $this->id,
            'is_auto'        => true,
            'dibuat_oleh'    => auth()->id(),
        ]);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }
}
