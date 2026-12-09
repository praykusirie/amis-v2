<?php

namespace App\Modules\Imports\Models;

use App\Modules\Imports\Factories\ImportRowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $payload
 * @property array<string, mixed>|null $messages
 * @property array<string, mixed>|null $result
 */
class ImportRow extends Model
{
    /** @use HasFactory<ImportRowFactory> */
    use HasFactory;

    protected $fillable = [
        'import_id',
        'row_number',
        'payload',
        'status',
        'messages',
        'result',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'messages' => 'array',
            'result' => 'array',
        ];
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    protected static function newFactory(): ImportRowFactory
    {
        return ImportRowFactory::new();
    }
}
