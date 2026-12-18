<?php

namespace App\Http\Requests;

use App\Actions\Meals\ReportMealDelivery;
use App\Enums\DeliveryUnit;
use App\Enums\MealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MealDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('meal.manage');
    }

    public function rules(): array
    {
        return self::rulesFor(! $this->filled('meal_schedule_id'), true);
    }

    /**
     * Input konsumsi oleh tim konsumsi. Jenis & tanggal hanya diisi bila belum ada jadwal.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(bool $withoutSchedule, bool $photosRequired): array
    {
        $photo = [$photosRequired ? 'required' : 'nullable', 'image', 'max:10240'];

        return [
            'meal_schedule_id' => ['nullable', 'integer', 'exists:meal_schedules,id'],
            'vendor_id' => ['required', 'integer', Rule::exists('vendors', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'date' => [$withoutSchedule ? 'required' : 'nullable', 'date', 'after_or_equal:-'.ReportMealDelivery::BACKDATE_DAYS.' days', 'before_or_equal:+7 days'],
            'meal_type' => [$withoutSchedule ? 'required' : 'nullable', Rule::enum(MealType::class)],
            'ready_time' => ['required', 'date_format:H:i'],
            'quantity' => ['required', 'integer', 'min:1', 'max:5000'],
            'unit' => ['required', Rule::enum(DeliveryUnit::class)],
            'menu' => ['required', 'string', 'max:1000'],
            'location' => ['required', 'string', 'max:150'],
            'menu_photo' => $photo,
            'total_photo' => $photo,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributesFor(): array
    {
        return [
            'vendor_id' => __('vendor'), 'date' => __('tanggal terima'), 'meal_type' => __('waktu makan'), 'ready_time' => __('jam siap diambil'),
            'quantity' => __('jumlah'), 'unit' => __('satuan'), 'menu' => __('menu'), 'location' => __('tempat makanan tersedia'),
            'menu_photo' => __('foto menu'), 'total_photo' => __('foto total makanan'),
        ];
    }
}
