<?php

namespace App\Models;

use Database\Factories\RegistrationDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Berkas pendaftar di disk private.
 *
 * @property string $label
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property-read Registration $registration
 */
class RegistrationDocument extends Model
{
    /** @use HasFactory<RegistrationDocumentFactory> */
    use HasFactory;

    protected $fillable = ['registration_id', 'label', 'path', 'mime', 'size'];

    /** @return BelongsTo<Registration, $this> */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
