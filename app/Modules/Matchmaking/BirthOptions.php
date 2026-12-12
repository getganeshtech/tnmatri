<?php

namespace App\Modules\Matchmaking;

class BirthOptions
{
    // Ashwini through Revati, in the same order used by Porutham.
    public const STARS = ['Aswini', 'Bharani', 'Karthigai', 'Rohini', 'Mirugasirisham', 'Thiruvathirai', 'Punarpoosam', 'Poosam', 'Ayilyam', 'Magam', 'Pooram', 'Uthiram', 'Hastham', 'Chithirai', 'Swathi', 'Visakam', 'Anusham', 'Kettai', 'Moolam', 'Pooradam', 'Uthiradam', 'Thiruvonam', 'Avittam', 'Sathayam', 'Poorattathi', 'Uthirattathi', 'Revathi'];
    public const RASIS = ['Mesham', 'Rishabam', 'Mithunam', 'Kadagam', 'Simmam', 'Kanni', 'Thulam', 'Viruchigam', 'Dhanusu', 'Magaram', 'Kumbam', 'Meenam'];
    public const PADAMS = [1 => '1st padham', '2nd padham', '3rd padham', '4th padham'];

    public static function rules(): array
    {
        return [
            'nakshatra' => ['nullable', 'integer', 'between:0,26'],
            'rasi' => ['nullable', 'integer', 'between:0,11'],
            'nakshatra_pada' => ['nullable', 'integer', 'between:1,4'],
        ];
    }
}
