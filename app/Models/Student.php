<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use BelongsToSchool, SoftDeletes;

    protected $fillable = [
        'school_id', 'user_id', 'class_id', 'section_id', 'house_id', 'guardian_id',
        'admission_no', 'roll_no', 'first_name', 'middle_name', 'last_name',
        'gender', 'date_of_birth', 'blood_group', 'religion',
        'nationality', 'phone', 'email', 'address', 'photo',
        'category', 'status', 'admission_date', 'previous_school',
    ];

    protected $casts = [
        'date_of_birth'  => 'date',
        'admission_date' => 'date',
    ];

    protected $appends = ['full_name', 'photo_url'];

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name], fn ($name) => trim((string) $name) !== '')));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        // Photos sit on the private disk and are served through a route that checks who is asking
        return $this->photo ? url("/photos/students/{$this->id}").'?v='.substr(md5($this->photo), 0, 8) : null;
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class)->withTrashed();
    }

    public function clubMemberships(): HasMany
    {
        return $this->hasMany(ClubMember::class);
    }

    /** The student's ID cards, newest first */
    public function idCards(): HasMany
    {
        return $this->hasMany(StudentIdCard::class)->latest('id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    /** End-of-year moves (promoted, repeated, graduated), oldest first */
    public function promotions(): HasMany
    {
        return $this->hasMany(StudentPromotion::class)->orderBy('id');
    }

    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (Student $student) {
            if (empty($student->admission_no)) {
                $student->admission_no = NumberSequence::next($student->school_id, 'ADM-'.now()->format('Y').'-', 4,
                    static::withoutGlobalScopes()->where('school_id', $student->school_id), 'admission_no');
            }
        });
    }
}
