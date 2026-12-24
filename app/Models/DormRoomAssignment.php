<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DormRoomAssignment extends Model
{
    use HasFactory;

    protected $fillable = ['dorm_room_id', 'user_id', 'check_in_date', 'check_out_date'];

    protected function casts(): array
    {
        return [
            'check_in_date' => DateOnly::class,
            'check_out_date' => DateOnly::class,
        ];
    }

    /**
     * Menginap pada malam tanggal ini: belum keluar, atau keluar setelah tanggal itu.
     *
     * @param  Builder<DormRoomAssignment>  $query
     */
    public function scopeStaying(Builder $query, CarbonInterface $date): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('check_out_date')
            ->orWhere(fn (Builder $past) => $past->whereDate('check_in_date', '<=', $date)->whereDate('check_out_date', '>', $date)));
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(DormRoom::class, 'dorm_room_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
