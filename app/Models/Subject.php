<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['kode', 'nama', 'major_id'])]
class Subject extends DomainModel
{
    public function major(): BelongsTo
    {
        return $this->belongsTo(Major::class);
    }

    /** Kelas yang memiliki mapel ini di kurikulumnya. */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'class_subjects', 'subject_id', 'class_id')
            ->withTimestamps();
    }
}
