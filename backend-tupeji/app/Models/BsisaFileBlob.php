<?php

namespace App\Models;

use Database\Factories\BsisaFileBlobFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BsisaFileBlob extends Model
{
    /** @use HasFactory<BsisaFileBlobFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'sha256',
        'content',
        'content_type',
        'byte_size',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
        ];
    }

    /** @return HasMany<BsisaFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(BsisaFile::class, 'blob_id');
    }
}
