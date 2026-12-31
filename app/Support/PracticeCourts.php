<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PracticeCourts
{
    public static function rules(Request $request): array
    {
        $courts = (array) $request->input('practice_courts');
        $state = $request->integer('practice_state_id');

        return [
            'practice_present' => ['sometimes', 'boolean'],
            'practice_state_id' => ['nullable', 'integer', Rule::exists('states', 'id')->where('is_active', true)],
            'court_district_id' => [Rule::requiredIf(in_array('district', $courts, true)), 'nullable', 'integer', Rule::exists('districts', 'id')->where('is_active', true)->when($state, fn ($rule) => $rule->where('state_id', $state))],
            'practice_courts' => ['sometimes', 'array', 'max:3'],
            'practice_courts.*' => ['required', 'distinct', 'in:supreme,high,district'],
            'high_court' => [Rule::requiredIf(in_array('high', $courts, true) && ($request->has('high_court') || $request->has('practice_state_id'))), 'nullable', Rule::in(self::HIGH_COURTS)],
        ];
    }

    public static function attributes(array $data): array
    {
        $attrs = array_intersect_key($data, array_flip(['practice_state_id', 'court_district_id', 'practice_courts', 'high_court']));
        if (isset($data['practice_present']) || isset($data['practice_courts'])) {
            $attrs['practice_courts'] ??= [];
            if (! in_array('high', $attrs['practice_courts'], true)) {
                $attrs['high_court'] = null;
            }
        }
        if (! empty($attrs['court_district_id'])) {
            $attrs['practice_state_id'] = District::findOrFail($attrs['court_district_id'])->state_id;
        }

        return $attrs;
    }

    public const HIGH_COURTS = [
        'Allahabad High Court',
        'Andhra Pradesh High Court',
        'Bombay High Court',
        'Calcutta High Court',
        'Chhattisgarh High Court',
        'Delhi High Court',
        'Gauhati High Court',
        'Gujarat High Court',
        'Himachal Pradesh High Court',
        'Jammu & Kashmir and Ladakh High Court',
        'Jharkhand High Court',
        'Karnataka High Court',
        'Kerala High Court',
        'Madhya Pradesh High Court',
        'Madras High Court',
        'Manipur High Court',
        'Meghalaya High Court',
        'Orissa High Court',
        'Patna High Court',
        'Punjab and Haryana High Court',
        'Rajasthan High Court',
        'Sikkim High Court',
        'Telangana High Court',
        'Tripura High Court',
        'Uttarakhand High Court',
    ];
}
