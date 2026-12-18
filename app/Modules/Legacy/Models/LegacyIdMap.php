<?php

namespace App\Modules\Legacy\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyIdMap extends Model
{
    protected $table = 'legacy_id_map';

    protected $fillable = ['source', 'entity', 'legacy_id', 'new_id', 'checksum'];
}
