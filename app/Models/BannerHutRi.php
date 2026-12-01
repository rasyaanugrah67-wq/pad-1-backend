<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerHutRi extends Model
{
    use HasFactory;

    protected $table = 'banner_hut_ri';

    protected $primaryKey = 'id_banner';

    protected $fillable = [
        'id_periode',
        'id_logo',
        'tahun',
        'judul',
        'deskripsi',
        'tanggal_pelaksanaan',
        'gambar',
        'status',
    ];

    protected $casts = [
        'id_periode' => 'integer',
        'id_logo' => 'integer',
        'tahun' => 'integer',
        'tanggal_pelaksanaan' => 'date:Y-m-d',
    ];

    protected $appends = [
        'gambar_url',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class, 'id_periode', 'id_periode');
    }

    public function logoHutRi(): BelongsTo
    {
        return $this->belongsTo(LogoHutRi::class, 'id_logo', 'id_logo');
    }

    /**
     * Mengambil URL gambar banner (prioritas gambar banner khusus, fallback ke Logo HUT RI terkait).
     */
    public function getGambarUrlAttribute(): ?string
    {
        if (!empty($this->gambar)) {
            return $this->gambar;
        }

        if ($this->relationLoaded('logoHutRi') && $this->logoHutRi) {
            return $this->logoHutRi->gambar;
        }

        return $this->logoHutRi()->value('gambar');
    }

    /**
     * Mengambil satu banner HUT RI yang sedang aktif.
     */
    public static function aktif(): ?self
    {
        return static::with(['periode:id_periode,tahun,nama_kegiatan,status', 'logoHutRi:id_logo,tahun,nama_logo,gambar,status'])
            ->where('status', 'Aktif')
            ->orderByDesc('tahun')
            ->orderByDesc('id_banner')
            ->first();
    }
}
