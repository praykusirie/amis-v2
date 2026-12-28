<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\SavedViewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's named set of list filters on one page. Private to its owner. */
class SavedView extends Model
{
    /** @use HasFactory<SavedViewFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'page', 'name', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): SavedViewFactory
    {
        return SavedViewFactory::new();
    }
}
