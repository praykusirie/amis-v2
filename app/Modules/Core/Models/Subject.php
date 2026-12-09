<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    protected $fillable = [
        'section_id',
        'name',
        'code',
        'subject_type',
        'category',
        'is_optional',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_optional' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return HasMany<TeacherAssignment, $this> */
    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    /** @return HasMany<StudentSubject, $this> */
    public function studentSubjects(): HasMany
    {
        return $this->hasMany(StudentSubject::class);
    }

    protected static function newFactory(): SubjectFactory
    {
        return SubjectFactory::new();
    }
}
